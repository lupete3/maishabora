<?php

namespace Tests\Feature;

use App\Livewire\Repports\TransactionReport;
use App\Models\Credit;
use App\Models\Repayment;
use App\Models\Transaction;
use App\Models\User;
use App\Services\DecisionDashboardService;
use App\Services\ManagementRatioService;
use App\Services\ObjectifProgressService;
use App\Services\ProvisionCalculator;
use App\Services\RemboursementsRecusService;
use App\Services\RepaymentClosureService;
use App\Services\WeeklyManagementReportService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Une seule règle pour les remboursements, le PAR et les produits, quel que soit l'écran. */
class ReglesDeCalculTest extends TestCase
{
    use RefreshDatabase;

    private User $agent;

    private User $client;

    private int $compte;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction('GREATEST', fn (...$v) => max($v), -1);
            DB::connection()->getPdo()->sqliteCreateFunction('LEAST', fn (...$v) => min($v), -1);
        }
        Carbon::setTestNow('2026-11-10 10:00:00');
        $this->agent = $this->personne('Agent', ['role' => 'recouvreur']);
        $this->client = $this->personne('Cliente', ['agent_id' => $this->agent->id]);
        foreach ([95 => 'INTERETS', 195 => 'RETENU', 472 => 'PENALITES', 951 => 'ADHESION'] as $id => $nom) {
            $this->personne($nom, ['id' => $id, 'role' => 'comptable']);
        }
        $this->compte = DB::table('accounts')->insertGetId(['user_id' => $this->client->id, 'currency' => 'CDF', 'balance' => 100000]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_un_paiement_partiel_compte_le_jour_ou_l_argent_est_recu(): void
    {
        $credit = $this->credit(1000);
        $echeance = $this->echeance($credit, '2026-11-01', 500, 50, 20);

        $this->payer($echeance, '2026-11-20', capital: 130, interet: 50, penalite: 20);
        $this->payer($echeance, '2026-12-05', capital: 370);
        $this->assertTrue((bool) $echeance->fresh()->is_paid);

        $attendu = ['2026-11' => [130, 50, 20], '2026-12' => [370, 0, 0]];
        $this->assertSame($attendu, $this->parMois());

        // Refaite à partir des écritures, la table donne les mêmes montants aux mêmes dates
        $bilan = app(RemboursementsRecusService::class)->reconstruire();
        $this->assertSame(0, $bilan['ajustes']);
        $this->assertSame($attendu, $this->parMois());

        $novembre = $this->hebdo('2026-11-01', '2026-11-30');
        $this->assertSame(200.0, $novembre['repayments']['paid_total']['CDF']);
        $this->assertSame(1, $novembre['repayments']['count']['CDF']);
        $this->assertSame(20.0, $novembre['profitability']['products']['penalites']['CDF']);

        // L'encours d'une date passée tient compte du paiement partiel
        $cockpit = app(DecisionDashboardService::class);
        $this->assertEquals(500, $cockpit->encoursAu(Carbon::parse('2026-11-15'), 'CDF'));
        $this->assertEquals(370, $cockpit->encoursAu(Carbon::parse('2026-11-25'), 'CDF'));
    }

    public function test_la_cloture_d_une_echeance_reporte_la_penalite(): void
    {
        $credit = $this->credit(1000);
        $echeance = $this->echeance($credit, '2026-11-01', 500, 50, 20);
        $this->payer($echeance, '2026-11-20', capital: 480, interet: 50, penalite: 20);

        Carbon::setTestNow('2026-12-02 09:00:00');
        app(RepaymentClosureService::class)->cloturer($echeance->fresh(), Carbon::parse('2026-11-01'), 'Dépôt saisi en retard', $this->agent);

        $attendu = ['2026-11' => [480, 50, 20], '2026-12' => [20, 0, -20]];
        $this->assertSame($attendu, $this->parMois());
        app(RemboursementsRecusService::class)->reconstruire();
        $this->assertSame($attendu, $this->parMois());
    }

    public function test_l_historique_sans_ecriture_ou_incoherent_suit_les_echeances(): void
    {
        $ancien = $this->credit(1000);
        // Payée avant que les écritures existent
        DB::table('repayments')->insert(['credit_id' => $ancien->id, 'due_date' => '2026-01-10', 'expected_amount' => 550, 'principal_amount' => 500,
            'interest_amount' => 50, 'total_due' => 550, 'paid_amount' => 550, 'paid_principal' => 500, 'paid_interest' => 50, 'is_paid' => true, 'paid_date' => '2026-01-12']);
        // Pénalité inscrite deux fois au compte 472 par une ancienne version
        $credit = $this->credit(1000);
        $echeance = $this->echeance($credit, '2026-11-01', 500, 50, 20);
        $this->payer($echeance, '2026-11-20', capital: 500, interet: 50, penalite: 20);
        $this->ecrire(472, 'encaissement_agent', 20, "Pénalité échéance #{$echeance->id} — client X");

        $bilan = app(RemboursementsRecusService::class)->reconstruire();

        $this->assertSame(1, $bilan['ajustes']);
        $this->assertSame(['2026-01' => [500, 50, 0], '2026-11' => [500, 50, 20]], $this->parMois());
    }

    public function test_le_par_est_le_meme_partout(): void
    {
        $retard = $this->credit(1000);
        $this->echeance($retard, '2026-09-15', 500, 50);   // 56 jours de retard
        $this->echeance($retard, '2027-01-15', 500, 50);
        $partiel = $this->credit(600);
        $this->payer($this->echeance($partiel, '2026-11-05', 600, 0), '2026-11-08', capital: 200); // 5 jours de retard
        $this->echeance($this->credit(800), '2027-02-01', 800, 0);
        Carbon::setTestNow('2026-11-10 10:00:00');

        $cockpit = app(DecisionDashboardService::class);
        $this->assertEquals(45.45, $cockpit->par(30, 'CDF'));   // 1 000 / 2 200

        $provisions = app(ProvisionCalculator::class)->calculatePARIndicators('CDF');
        $this->assertEquals([2200, 1000, 0], [$provisions['total_outstanding'], $provisions['par30'], $provisions['par60']]);
        $this->assertEquals(45.45, round($provisions['par30_rate'], 2));

        $ratios = app(ManagementRatioService::class)->getRatios('CDF', '2026-11-10');
        $this->assertEquals(45.45, round($ratios['ratios']['par30'], 2));
        $this->assertEquals(1400, $ratios['creditStats']['total_overdue']);

        // La ventilation des provisions utilise le capital réellement restant
        $classes = app(ProvisionCalculator::class)->getStatsByClassification('CDF');
        $this->assertEquals([400, 500], [$classes['1-30']['outstanding'], $classes['31-60']['outstanding']]);
        $this->assertEquals(2200, $classes->sum('outstanding'));
    }

    public function test_les_produits_sont_les_memes_dans_le_rapport_et_le_tableau_de_bord(): void
    {
        $credit = $this->credit(1000, 7);
        $this->payer($this->echeance($credit, '2026-11-01', 500, 50, 20), '2026-11-20', capital: 100, interet: 50, penalite: 20);
        $this->ecrire(195, 'encaissement', 11, 'Retenue');
        $this->ecrire(951, 'encaissement', 13, 'Adhésion');
        // Argent sorti du compte des intérêts : ce n'est pas un produit
        $this->ecrire(95, 'virement_sortant', 999, 'Virement');
        Carbon::setTestNow('2026-12-01 08:00:00');

        $cockpit = app(DecisionDashboardService::class);
        $periode = $cockpit->periode('month', '2026-11-15');
        $produits = $cockpit->synthese($periode, 'CDF')['activite'];
        $rapport = $this->hebdo('2026-11-01', '2026-11-30')['profitability'];

        $this->assertEquals(50 + 20 + 20 + 7 + 11 + 13, $produits['produits']['valeur']);   // frais : 2 % de 1 000
        $this->assertEquals($produits['produits']['valeur'], $rapport['products_total']['CDF']);
        $this->assertEquals(20, $produits['produits_detail']['Pénalités']);
        $this->assertArrayNotHasKey('Ventes de carnets', $produits['produits_detail']);

        $agent = $cockpit->synthese($periode, 'CDF', $this->agent->id)['activite'];
        $this->assertEquals(50 + 20 + 20 + 7, $agent['produits']['valeur']);
    }

    public function test_le_filtre_mois_ne_melange_pas_les_annees(): void
    {
        foreach (['2025-11-10 08:00:00', '2026-11-02 08:00:00', '2026-11-09 23:30:00'] as $quand) {
            DB::table('transactions')->insert(['account_id' => $this->compte, 'user_id' => $this->client->id, 'type' => 'dépôt', 'currency' => 'CDF',
                'amount' => 100, 'balance_after' => 0, 'created_at' => $quand, 'updated_at' => $quand]);
        }
        $rapport = new TransactionReport();
        $rapport->filterType = 'month';
        $this->assertSame(2, $rapport->getFilteredQuery()->count());

        $rapport->filterType = 'custom';
        [$rapport->dateStart, $rapport->dateEnd] = ['2026-11-01', '2026-11-09'];
        $this->assertSame(2, $rapport->getFilteredQuery()->count());
    }

    /** Capital, intérêt et pénalité reçus par mois, lus comme le font les écrans. */
    private function parMois(): array
    {
        $mesures = new ObjectifProgressService();
        $mois = [];
        foreach (range(1, 12) as $m) {
            $debut = Carbon::create(2026, $m, 1);
            $parts = array_map(
                fn ($code) => (int) $mesures->mesurer($code, $debut, $debut->copy()->endOfMonth(), 'CDF'),
                ['remboursements_capital', 'interets_encaisses', 'penalites_encaissees']
            );
            if (array_filter($parts)) {
                $mois[$debut->format('Y-m')] = $parts;
            }
        }

        return $mois;
    }

    private function hebdo(string $debut, string $fin): array
    {
        return app(WeeklyManagementReportService::class)->build($debut, $fin)['current'];
    }

    /** Mêmes écritures que ManageRepayments. */
    private function payer(Repayment $echeance, string $jour, float $capital = 0, float $interet = 0, float $penalite = 0): void
    {
        Carbon::setTestNow("{$jour} 11:00:00");
        $echeance->refresh();
        if ($penalite > 0) {
            $this->ecrire(472, 'encaissement_agent', $penalite, "Pénalité échéance #{$echeance->id} — client X");
        }
        $this->ecrire($this->client->id, 'remboursement_de_credit', $capital + $interet + $penalite,
            "Remboursement avec intérêts — échéance #{$echeance->id}, crédit #{$echeance->credit_id}", $this->compte);
        $echeance->paid_principal += $capital;
        $echeance->paid_interest += $interet;
        $echeance->paid_penalty += $penalite;
        $echeance->paid_amount += $capital + $interet + $penalite;
        $echeance->is_paid = $echeance->paid_amount >= $echeance->total_due;
        $echeance->paid_date = $echeance->is_paid ? $jour : null;
        $echeance->save();
        if ($interet > 0) {
            $this->ecrire(95, 'encaissement_agent', $interet, "Encaissement agent pour l’échéance #{$echeance->id} du client X");
        }
    }

    private function ecrire(int $userId, string $type, float $montant, string $description, ?int $compte = null): void
    {
        Transaction::create(['account_id' => $compte, 'user_id' => $userId, 'type' => $type, 'currency' => 'CDF',
            'amount' => $montant, 'balance_after' => 0, 'description' => $description]);
    }

    private function personne(string $nom, array $plus = []): User
    {
        $user = new User();
        $user->forceFill($plus + [
            'name' => $nom, 'postnom' => 'X', 'date_naissance' => '1990-01-01', 'telephone' => uniqid(),
            'email' => uniqid() . '@example.test', 'password' => 'secret', 'role' => 'membre', 'status' => true,
        ])->save();

        return $user;
    }

    private function credit(float $montant, float $mutuelle = 0): Credit
    {
        $id = DB::table('credits')->insertGetId([
            'user_id' => $this->client->id, 'agent_id' => $this->agent->id, 'account_id' => $this->compte, 'currency' => 'CDF', 'amount' => $montant,
            'interest_rate' => 5, 'installments' => 2, 'frais_credit' => 2, 'mutuelle' => $mutuelle, 'credit_type' => 'constant', 'repayment_type' => 'mensuel',
            'start_date' => '2026-11-01', 'due_date' => '2027-02-01', 'is_paid' => false,
            'created_at' => '2026-11-01 09:00:00', 'updated_at' => '2026-11-01 09:00:00',
        ]);

        return Credit::findOrFail($id);
    }

    private function echeance(Credit $credit, string $date, float $capital, float $interet, float $penalite = 0): Repayment
    {
        return Repayment::create([
            'credit_id' => $credit->id, 'due_date' => $date, 'expected_amount' => $capital + $interet, 'principal_amount' => $capital,
            'interest_amount' => $interet, 'penalty' => $penalite, 'total_due' => $capital + $interet + $penalite, 'is_paid' => false,
        ])->refresh();
    }
}
