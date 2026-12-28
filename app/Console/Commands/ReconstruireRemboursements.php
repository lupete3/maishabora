<?php

namespace App\Console\Commands;

use App\Services\RemboursementsRecusService;
use Illuminate\Console\Command;

class ReconstruireRemboursements extends Command
{
    protected $signature = 'remboursements:reconstruire';

    protected $description = "Refait la table des remboursements reçus à partir des écritures (aucune opération n'est modifiée)";

    public function handle(RemboursementsRecusService $service): int
    {
        $bilan = $service->reconstruire();

        $this->info("{$bilan['lignes']} lignes pour {$bilan['credits']} crédits ayant reçu un paiement.");
        $this->line("Crédits ajustés pour correspondre à leurs échéances : {$bilan['ajustes']}");
        foreach ($bilan['montant_ajuste'] as $devise => $montant) {
            $this->line('  ' . number_format($montant, 2, ',', ' ') . " {$devise}");
        }

        return self::SUCCESS;
    }
}
