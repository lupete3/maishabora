<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * La seule liste des produits de l'institution, utilisée par le rapport hebdomadaire,
 * le tableau de bord décisionnel et les captures. Voir docs/regles-de-calcul.md.
 */
class ProduitsService
{
    public const LIBELLES = [
        'interets' => 'Intérêts',
        'penalites' => 'Pénalités',
        'frais_credit' => 'Frais de crédit',
        'mutuelle' => 'Mutuelle crédit',
        'retenue_mise' => 'Retenues sur mises',
        'adhesions' => 'Commissions adhésion',
        'carnets' => 'Ventes de carnets',
    ];

    private const COMPTE_RETENUE_MISE = 195;
    private const COMPTE_ADHESION = 951;

    public function __construct(private ObjectifProgressService $mesures)
    {
    }

    /**
     * Produits de la période, par rubrique. Pour un agent, les retenues sur mises et les commissions
     * d'adhésion sont à zéro : leurs écritures ne disent pas de quel agent elles viennent.
     *
     * @return array<string, float>
     */
    public function detail(Carbon $debut, Carbon $fin, string $devise, ?int $agentId = null): array
    {
        $mesurer = function (string $code) use ($debut, $fin, $devise, $agentId) {
            $valeur = $this->mesures->mesurer($code, $debut, $fin, $devise, $agentId ? [$agentId] : null);

            return (float) (is_array($valeur) ? ($valeur[$agentId] ?? 0) : $valeur);
        };

        return [
            'interets' => $mesurer('interets_encaisses'),
            'penalites' => $mesurer('penalites_encaissees'),
            'frais_credit' => $mesurer('frais_credit'),
            'mutuelle' => (float) DB::table('credits')->where('currency', $devise)
                ->whereBetween('created_at', [$debut->copy()->startOfDay(), $fin->copy()->endOfDay()])
                ->when($agentId, fn ($q) => $q->where('agent_id', $agentId))
                ->sum('mutuelle'),
            'retenue_mise' => $agentId ? 0.0 : $this->compte(self::COMPTE_RETENUE_MISE, $debut, $fin, $devise),
            'adhesions' => $agentId ? 0.0 : $this->compte(self::COMPTE_ADHESION, $debut, $fin, $devise),
            'carnets' => $mesurer('carnets_montant'),
        ];
    }

    private function compte(int $compte, Carbon $debut, Carbon $fin, string $devise): float
    {
        return (float) DB::table('transactions')->where('user_id', $compte)->where('currency', $devise)
            ->whereBetween('created_at', [$debut->copy()->startOfDay(), $fin->copy()->endOfDay()])
            ->sum('amount');
    }
}
