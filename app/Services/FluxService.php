<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Activité d'une période (collecte, crédits, produits...), pour l'institution et par agent.
 * Une seule source pour les captures, les totaux par jour et les clôtures.
 */
class FluxService
{
    /** Produits lus dans ProduitsService, pour l'institution seulement. */
    private const PRODUITS = ['mutuelle', 'retenue_mise', 'adhesions'];

    /** Personnes distinctes : le total du mois n'est pas la somme des jours. */
    public const NON_ADDITIFS = ['clients_actifs'];

    public function __construct(private ObjectifProgressService $mesures, private ProduitsService $produits)
    {
    }

    /** @return string[] indicateurs dont le total d'une période est la somme de ses jours */
    public static function additifs(): array
    {
        return array_values(array_diff(array_keys(CaptureService::ACTIVITE), self::NON_ADDITIFS));
    }

    /**
     * @param int[] $agents aucun = institution seulement
     * @param string[]|null $codes indicateurs voulus, tous par défaut
     * @return array<int, array{portee: int, code: string, devise: string, valeur: float}> portée 0 = institution
     */
    public function calculer(Carbon $debut, Carbon $fin, array $agents = [], ?array $codes = null): array
    {
        $lignes = [];
        $noter = function (int $portee, string $code, string $devise, float $valeur) use (&$lignes) {
            $lignes[] = compact('portee', 'code', 'devise', 'valeur');
        };
        $produits = [];
        foreach (CaptureService::DEVISES as $devise) {
            $produits[$devise] = $this->produits->detail($debut, $fin, $devise);
        }

        foreach (CaptureService::ACTIVITE as $code => [, $unite]) {
            if ($codes !== null && ! in_array($code, $codes, true)) {
                continue;
            }
            if (in_array($code, self::PRODUITS, true)) {
                foreach (CaptureService::DEVISES as $devise) {
                    $noter(0, $code, $devise, $produits[$devise][$code]);
                }
                continue;
            }
            foreach ($unite === 'nombre' ? [''] : CaptureService::DEVISES as $devise) {
                $noter(0, $code, $devise, $this->mesures->mesurer($code, $debut, $fin, $devise ?: null));
                if ($agents) {
                    foreach ($this->mesures->mesurer($code, $debut, $fin, $devise ?: null, $agents) as $id => $valeur) {
                        $noter((int) $id, $code, $devise, $valeur);
                    }
                }
            }
        }

        return $lignes;
    }

    /** @return int[] tout le personnel, même inactif : l'historique doit rester complet */
    public static function personnel(): array
    {
        return DB::table('users')->where('role', '!=', 'membre')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }
}
