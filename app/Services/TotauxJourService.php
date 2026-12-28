<?php

namespace App\Services;

use App\Models\ClotureMois;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Totaux par jour, calculés une fois puis relus : un rapport sur dix ans additionne
 * des lignes déjà prêtes au lieu de toutes les opérations. Voir docs/clotures-mensuelles.md.
 */
class TotauxJourService
{
    /** Les derniers jours sont recalculés chaque nuit : une opération peut être corrigée peu après. */
    public const JOURS_REVUS = 7;

    /** Jours calculés par appel du cron : l'historique se remplit petit à petit. */
    public const PAR_APPEL = 60;

    /**
     * Calcule les jours manquants, du plus récent au plus ancien, puis les derniers jours.
     *
     * @return int nombre de jours calculés
     */
    public function mettreAJour(int $max = self::PAR_APPEL): int
    {
        $verrou = Cache::lock('totaux-jour', 900);
        if (! $verrou->get()) {
            return 0;
        }
        try {
            $jours = $this->aCalculer($max);
            foreach ($jours as $jour) {
                $this->calculer(Carbon::parse($jour));
            }

            return count($jours);
        } finally {
            $verrou->release();
        }
    }

    /** @return string[] */
    public function aCalculer(int $max = self::PAR_APPEL): array
    {
        $premier = $this->premierJour();
        $hier = now()->subDay()->startOfDay();
        if (! $premier || $premier->gt($hier)) {
            return [];
        }

        $calcules = DB::table('jours_calcules')->get()->keyBy(fn ($j) => substr($j->jour, 0, 10));
        $clos = ClotureMois::actives()->pluck('mois')->mapWithKeys(fn ($m) => [$m->format('Y-m') => true]);
        $minuit = now()->startOfDay()->toDateTimeString();
        $revoir = $hier->copy()->subDays(self::JOURS_REVUS - 1);
        $jours = [];

        for ($jour = $hier->copy(); $jour->gte($premier) && count($jours) < $max; $jour->subDay()) {
            $fait = $calcules->get($jour->toDateString());
            if (isset($clos[$jour->format('Y-m')])) {
                continue;
            }
            if (! $fait || $fait->version_regles < CaptureService::VERSION_REGLES || ($jour->gte($revoir) && $fait->calcule_a < $minuit)) {
                $jours[] = $jour->toDateString();
            }
        }

        return $jours;
    }

    /** Recalcule un jour. L'appelant vérifie que le mois n'est pas clos. */
    public function calculer(Carbon $jour): void
    {
        $date = $jour->toDateString();
        // Service neuf : il garde en mémoire ce qu'il a mesuré
        $flux = app(FluxService::class);
        $lignes = [];
        foreach ($flux->calculer($jour, $jour, FluxService::personnel(), FluxService::additifs()) as $l) {
            if ($l['valeur'] != 0.0) {
                $lignes[] = ['jour' => $date, 'agent_id' => $l['portee'], 'code' => $l['code'], 'devise' => $l['devise'], 'valeur' => round($l['valeur'], 3)];
            }
        }

        DB::transaction(function () use ($date, $lignes) {
            DB::table('totaux_jour')->where('jour', $date)->delete();
            foreach (array_chunk($lignes, 500) as $lot) {
                DB::table('totaux_jour')->insert($lot);
            }
            DB::table('jours_calcules')->updateOrInsert(['jour' => $date], ['version_regles' => CaptureService::VERSION_REGLES, 'calcule_a' => now()]);
        });
    }

    /** @return array<string, float> ["code|devise" => total], zéros absents ; agent 0 = institution */
    public function somme(Carbon $debut, Carbon $fin, int $agent = 0): array
    {
        return DB::table('totaux_jour')->where('agent_id', $agent)
            ->whereBetween('jour', [$debut->toDateString(), $fin->toDateString()])
            ->groupBy('code', 'devise')->selectRaw('code, devise, SUM(valeur) AS v')->get()
            ->mapWithKeys(fn ($l) => ["{$l->code}|{$l->devise}" => (float) $l->v])->all();
    }

    /** Nombre de jours de la période qui ne sont pas encore calculés. */
    public function manquants(Carbon $debut, Carbon $fin): int
    {
        $attendus = (int) $debut->copy()->startOfDay()->diffInDays($fin->copy()->startOfDay()) + 1;

        return max(0, $attendus - DB::table('jours_calcules')->whereBetween('jour', [$debut->toDateString(), $fin->toDateString()])->count());
    }

    /** Premier jour d'activité connu de l'application. */
    public function premierJour(): ?Carbon
    {
        $dates = array_filter([
            DB::table('transactions')->min('created_at'),
            DB::table('credits')->min('created_at'),
        ]);

        return $dates ? Carbon::parse(min($dates))->startOfDay() : null;
    }
}
