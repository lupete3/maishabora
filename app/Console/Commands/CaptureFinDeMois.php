<?php

namespace App\Console\Commands;

use App\Services\CaptureFinDeMoisService;
use Illuminate\Console\Command;
use Throwable;

class CaptureFinDeMois extends Command
{
    protected $signature = 'captures:fin-de-mois';

    protected $description = 'Prend la capture du dernier jour du mois, si elle est due et n\'existe pas encore';

    public function handle(CaptureFinDeMoisService $service): int
    {
        @set_time_limit(300);
        try {
            $capture = $service->prendre();
        } catch (Throwable $e) {
            report($e);
            $this->error('Capture de fin de mois non prise : ' . $e->getMessage());

            return self::FAILURE;
        }
        $this->info($capture ? "Capture n° {$capture->id} enregistrée : {$capture->libelle}." : 'Aucune capture de fin de mois à prendre.');

        return self::SUCCESS;
    }
}
