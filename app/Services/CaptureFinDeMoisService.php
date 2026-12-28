<?php

namespace App\Services;

use App\Models\Capture;
use Carbon\Carbon;

/**
 * Capture automatique du dernier jour du mois.
 *
 * Appelée toutes les heures (adresse cron de la sauvegarde ou planificateur), elle ne fait rien
 * tant qu'il n'y a rien à prendre. Elle est donc sans danger à répéter.
 */
class CaptureFinDeMoisService
{
    /** Heure à partir de laquelle la journée est considérée comme terminée. */
    public const HEURE = 22;

    public function __construct(private CaptureService $captures)
    {
    }

    /**
     * Fin de mois à capturer maintenant, ou null.
     * Le soir du dernier jour, ou le lendemain si l'appel du soir a manqué.
     */
    public function aPrendre(): ?Carbon
    {
        $maintenant = now();
        $jour = match (true) {
            $maintenant->isLastOfMonth() && $maintenant->hour >= self::HEURE => $maintenant->copy()->startOfDay(),
            $maintenant->day === 1 => $maintenant->copy()->subDay()->startOfDay(),
            default => null,
        };

        return $jour && ! $this->existe($jour) ? $jour : null;
    }

    /** @throws \RuntimeException si les soldes de la veille ne sont plus disponibles */
    public function prendre(): ?Capture
    {
        $jour = $this->aPrendre();

        return $jour ? $this->captures->prendre($this->libelle($jour), $jour) : null;
    }

    /** Dernière fin de mois passée sans aucune capture, depuis la première capture de l'application. */
    public function manquante(): ?Carbon
    {
        $fin = now()->startOfMonth()->subDay()->startOfDay();
        $premiere = Capture::min('date_situation');

        return $premiere && Carbon::parse($premiere)->lte($fin) && ! Capture::whereDate('date_situation', $fin)->exists()
            ? $fin : null;
    }

    /** Une capture prise à la main dans la journée ne remplace pas celle du soir. */
    private function existe(Carbon $jour): bool
    {
        return Capture::whereDate('date_situation', $jour)->whereNull('prise_par')
            ->where('libelle', $this->libelle($jour))->exists();
    }

    private function libelle(Carbon $jour): string
    {
        return ($jour->month === 12 ? 'Fin d\'année' : 'Fin de mois') . ' au ' . $jour->format('d/m/Y') . ' (automatique)';
    }
}
