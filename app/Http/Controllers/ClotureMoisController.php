<?php

namespace App\Http\Controllers;

use App\Helpers\UserLogHelper;
use App\Models\ClotureMois;
use App\Services\ClotureMoisService;
use App\Services\TotauxJourService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use RuntimeException;

/** Clôture des mois. Permissions vérifiées sur les routes : voir, cloturer-periode, rouvrir-periode. */
class ClotureMoisController extends Controller
{
    public function __construct(private ClotureMoisService $clotures, private TotauxJourService $totaux)
    {
    }

    public function index(Request $request)
    {
        $premier = $this->totaux->premierJour() ?? now();
        $annees = range(now()->year, min($premier->year, now()->year));
        $annee = in_array($request->integer('annee'), $annees, true) ? $request->integer('annee') : now()->year;

        $mois = [];
        for ($m = 1; $m <= 12; $m++) {
            $debut = Carbon::create($annee, $m, 1)->startOfDay();
            if ($debut->isFuture() || $debut->copy()->endOfMonth()->lt($premier)) {
                continue;
            }
            $cloture = $this->clotures->active($debut);
            $fin = $debut->copy()->endOfMonth();
            $mois[] = [
                'debut' => $debut,
                'statut' => $this->clotures->statut($debut),
                'cloture' => $cloture,
                'capture' => $cloture ? $cloture->capture : $this->clotures->captureDe($debut),
                'manquants' => $cloture ? 0 : $this->totaux->manquants($debut->max($premier), $fin->min(now()->subDay())),
                'chiffres' => $cloture ? $cloture->chiffres : $this->totaux->somme($debut, $fin),
            ];
        }

        return view('clotures-mois.index', compact('annees', 'annee', 'mois'));
    }

    public function show(int $annee, int $mois)
    {
        $debut = $this->mois($annee, $mois);
        $cloture = $this->clotures->active($debut);
        $fin = $debut->copy()->endOfMonth();

        return view('clotures-mois.show', [
            'debut' => $debut,
            'statut' => $this->clotures->statut($debut),
            'cloture' => $cloture,
            'capture' => $cloture ? $cloture->capture : $this->clotures->captureDe($debut),
            'chiffres' => $cloture ? $cloture->chiffres : $this->totaux->somme($debut, $fin),
            'manquants' => $cloture ? 0 : $this->totaux->manquants($debut->max($this->totaux->premierJour() ?? $debut), $fin->min(now()->subDay())),
            'ecarts' => $cloture ? $this->clotures->ecarts($cloture) : [],
            'historique' => ClotureMois::whereDate('mois', $debut)->orderByDesc('id')->get(),
        ]);
    }

    public function clore(Request $request, int $annee, int $mois)
    {
        $donnees = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $debut = $this->mois($annee, $mois);
        @set_time_limit(300);

        return $this->executer($debut, 'Mois clos.', "Clôture du mois {$debut->format('m/Y')}",
            fn () => $this->clotures->clore($debut, $request->user(), $donnees['note'] ?? null));
    }

    public function rouvrir(Request $request, int $annee, int $mois)
    {
        $donnees = $request->validate(['motif' => ['required', 'string', 'min:5', 'max:500']]);
        $debut = $this->mois($annee, $mois);

        return $this->executer($debut, 'Mois rouvert.', "Réouverture du mois {$debut->format('m/Y')} : {$donnees['motif']}",
            fn () => $this->clotures->rouvrir($debut, $request->user(), $donnees['motif']));
    }

    private function executer(Carbon $debut, string $succes, string $journal, callable $action)
    {
        $retour = redirect()->route('clotures-mois.show', [$debut->year, $debut->month]);
        try {
            $action();
        } catch (RuntimeException $e) {
            // Les erreurs de base héritent aussi de RuntimeException : leur détail ne s'affiche pas
            if ($e::class !== RuntimeException::class) {
                report($e);

                return $retour->withInput()->with('error', 'L\'opération a échoué et rien n\'a été enregistré. Réessayez.');
            }

            return $retour->withInput()->with('error', $e->getMessage());
        }
        UserLogHelper::log_user_activity('Cloture_mois', $journal);

        return $retour->with('success', $succes);
    }

    private function mois(int $annee, int $mois): Carbon
    {
        abort_unless($mois >= 1 && $mois <= 12 && $annee >= 2000 && $annee <= now()->year, 404);
        $debut = Carbon::create($annee, $mois, 1)->startOfDay();
        abort_if($debut->isFuture(), 404);

        return $debut;
    }
}
