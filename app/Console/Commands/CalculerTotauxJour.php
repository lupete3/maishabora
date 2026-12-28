<?php

namespace App\Console\Commands;

use App\Models\Notification;
use App\Models\User;
use App\Services\TotauxJourService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 *   php artisan totaux:jour              jours manquants, 60 au plus (appel horaire)
 *   php artisan totaux:jour --max=5000   tout l'historique en une fois
 */
class CalculerTotauxJour extends Command
{
    protected $signature = 'totaux:jour {--max=' . TotauxJourService::PAR_APPEL . ' : Nombre maximum de jours à calculer}';

    protected $description = 'Calcule les totaux par jour manquants, sans toucher aux mois clos';

    public function handle(TotauxJourService $service): int
    {
        @set_time_limit(900);
        try {
            $nb = $service->mettreAJour(max(1, (int) $this->option('max')));
        } catch (Throwable $e) {
            report($e);
            $this->prevenir();
            $this->error('Totaux par jour non calculés : ' . $e->getMessage());

            return self::FAILURE;
        }
        $this->info("{$nb} jour(s) calculé(s).");

        return self::SUCCESS;
    }

    /** Une seule notification par jour, même si l'appel horaire échoue à chaque fois. */
    private function prevenir(): void
    {
        try {
            if (! Cache::add('totaux-jour-echec-' . now()->toDateString(), true, 86400)) {
                return;
            }
            foreach (User::role('SUPER IT')->get(['id']) as $user) {
                Notification::create([
                    'user_id' => $user->id,
                    'title' => 'Totaux par jour non calculés',
                    'message' => 'Le calcul automatique du ' . now()->format('d/m/Y H:i') . ' a échoué. Il sera retenté au prochain appel ; le détail est dans le journal de l\'application.',
                    'read' => false,
                ]);
            }
        } catch (Throwable) {
            // Le signalement ne doit jamais masquer l'erreur d'origine
        }
    }
}
