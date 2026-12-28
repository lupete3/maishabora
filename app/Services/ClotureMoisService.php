<?php

namespace App\Services;

use App\Models\Capture;
use App\Models\ClotureMois;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Clôture d'un mois : ses totaux par jour ne sont plus recalculés. Voir docs/clotures-mensuelles.md. */
class ClotureMoisService
{
    public const STATUTS = ['ouvert' => 'En cours', 'provisoire' => 'Provisoire', 'clos' => 'Clos'];

    public function __construct(private TotauxJourService $totaux)
    {
    }

    public function active(Carbon $mois): ?ClotureMois
    {
        return ClotureMois::actives()->whereDate('mois', $mois->copy()->startOfMonth())->latest('id')->first();
    }

    public function statut(Carbon $mois): string
    {
        return $this->active($mois) ? 'clos' : (self::estFini($mois) ? 'provisoire' : 'ouvert');
    }

    /** Capture du dernier jour du mois, la plus récente. */
    public function captureDe(Carbon $mois): ?Capture
    {
        return Capture::whereDate('date_situation', $mois->copy()->endOfMonth())->latest('id')->first();
    }

    public function clore(Carbon $mois, User $auteur, ?string $note = null): ClotureMois
    {
        $debut = $mois->copy()->startOfMonth();
        $fin = $debut->copy()->endOfMonth()->startOfDay();
        if (! self::estFini($debut)) {
            throw new RuntimeException('Ce mois n\'est pas terminé : il ne peut pas encore être clos.');
        }
        $premier = $this->totaux->premierJour();
        if (! $premier || $fin->lt($premier)) {
            throw new RuntimeException('Aucune opération n\'existe pour ce mois.');
        }

        return $this->avecVerrou(function () use ($debut, $fin, $auteur, $note) {
            if ($this->active($debut)) {
                throw new RuntimeException('Ce mois est déjà clos.');
            }

            return DB::transaction(function () use ($debut, $fin, $auteur, $note) {
                for ($jour = $debut->copy(); $jour->lte($fin); $jour->addDay()) {
                    $this->totaux->calculer($jour->copy());
                }
                $somme = $this->totaux->somme($debut, $fin);
                if ($this->comparer($somme, $this->direct($debut, $fin))) {
                    throw new RuntimeException('La somme des jours ne correspond pas au total du mois : une opération est peut-être en cours. Réessayez ; si l\'erreur revient, prévenez l\'administrateur.');
                }

                return ClotureMois::create([
                    'mois' => $debut->toDateString(),
                    'capture_id' => $this->captureDe($debut)?->id,
                    'version_regles' => CaptureService::VERSION_REGLES,
                    'chiffres' => $somme,
                    'note' => $note,
                    'close_a' => now(),
                    'close_par' => $auteur->id,
                    'close_par_nom' => $auteur->name,
                ]);
            });
        });
    }

    public function rouvrir(Carbon $mois, User $auteur, string $motif): ClotureMois
    {
        return $this->avecVerrou(function () use ($mois, $auteur, $motif) {
            $cloture = $this->active($mois) ?? throw new RuntimeException('Ce mois n\'est pas clos.');
            $cloture->update(['rouverte_a' => now(), 'rouverte_par_nom' => $auteur->name, 'motif_reouverture' => $motif]);

            return $cloture;
        });
    }

    /**
     * Opérations du mois modifiées, ajoutées ou supprimées après la clôture.
     *
     * @return array<string, array{clos: float, actuel: float}>
     */
    public function ecarts(ClotureMois $cloture): array
    {
        return $this->comparer($cloture->chiffres, $this->direct($cloture->mois, $cloture->mois->copy()->endOfMonth()));
    }

    public static function estFini(Carbon $mois): bool
    {
        return $mois->copy()->endOfMonth()->lt(now());
    }

    /** @return array<string, float> */
    private function direct(Carbon $debut, Carbon $fin): array
    {
        $chiffres = [];
        foreach (app(FluxService::class)->calculer($debut, $fin, [], FluxService::additifs()) as $l) {
            $chiffres["{$l['code']}|{$l['devise']}"] = $l['valeur'];
        }

        return $chiffres;
    }

    private function comparer(array $clos, array $actuel): array
    {
        $ecarts = [];
        foreach (array_unique([...array_keys($clos), ...array_keys($actuel)]) as $cle) {
            // Tolérance : chaque total par jour est arrondi au millième
            if (abs(($clos[$cle] ?? 0) - ($actuel[$cle] ?? 0)) > 0.05) {
                $ecarts[$cle] = ['clos' => (float) ($clos[$cle] ?? 0), 'actuel' => (float) ($actuel[$cle] ?? 0)];
            }
        }

        return $ecarts;
    }

    /** Même verrou que le calcul des totaux : un mois ne se clôt pas pendant qu'on le recalcule. */
    private function avecVerrou(callable $action): ClotureMois
    {
        $verrou = Cache::lock('totaux-jour', 900);
        if (! $verrou->get()) {
            throw new RuntimeException('Un calcul est déjà en cours. Réessayez dans une minute.');
        }
        try {
            return $action();
        } finally {
            $verrou->release();
        }
    }
}
