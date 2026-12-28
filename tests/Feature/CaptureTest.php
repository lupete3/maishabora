<?php

namespace Tests\Feature;

use App\Models\Capture;
use App\Models\User;
use App\Services\CaptureService;
use App\Services\DecisionDashboardService;
use App\Support\ClientBalanceRanking;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Captures : mêmes chiffres que le tableau décisionnel, figées, et réservées à la permission. */
class CaptureTest extends TestCase
{
    use RefreshDatabase;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        if (DB::getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction('GREATEST', fn (...$v) => max($v), -1);
            DB::connection()->getPdo()->sqliteCreateFunction('LEAST', fn (...$v) => min($v), -1);
        }
        Carbon::setTestNow('2026-12-31 18:00:00');

        $this->agent = $this->personne('Agent', ['role' => 'recouvreur']);
        $client = $this->personne('Cliente', ['agent_id' => $this->agent->id, 'sexe' => 'Féminin']);
        $debiteur = $this->personne('Débiteur', ['agent_id' => $this->agent->id]);
        $test = $this->personne('Test', ['client_category' => 'test']);

        $compte = $this->compte($client, 'CDF', 10000);
        $this->compte($debiteur, 'CDF', -500);
        $this->compte($test, 'CDF', 99999);
        $this->compte($client, 'USD', 50);

        DB::table('agent_accounts')->insert(['user_id' => $this->agent->id, 'currency' => 'CDF', 'balance' => 700, 'missing_or_surplus' => -20]);
        DB::table('main_cash_registers')->insert(['currency' => 'CDF', 'balance' => 3000]);
        DB::table('exchange_rates')->insert(['from_currency' => 'USD', 'to_currency' => 'CDF', 'rate' => 2300, 'created_at' => now(), 'updated_at' => now()]);

        // Crédit en retard de 60 jours : 1000 de capital, 400 déjà payés sur la première échéance
        $retard = $this->credit($debiteur, $compte, 1000);
        $this->echeance($retard, '2026-11-01', ['principal_amount' => 500, 'paid_principal' => 400, 'interest_amount' => 50, 'paid_interest' => 50, 'penalty' => 30, 'paid_penalty' => 10]);
        $this->echeance($retard, '2027-01-15', ['principal_amount' => 500, 'interest_amount' => 50]);
        // Crédit à jour et crédit soldé (non capturé)
        $this->echeance($this->credit($client, $compte, 800), '2027-02-01', ['principal_amount' => 800, 'interest_amount' => 80]);
        $this->credit($client, $compte, 300, true);

        foreach (['2026-12-31 10:00:00' => 250, '2026-03-10 10:00:00' => 1000, '2025-12-31 10:00:00' => 7777] as $quand => $montant) {
            DB::table('transactions')->insert([
                'account_id' => $compte, 'user_id' => $this->agent->id, 'type' => 'dépôt', 'currency' => 'CDF',
                'amount' => $montant, 'balance_after' => 0, 'created_at' => $quand, 'updated_at' => $quand,
            ]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_les_chiffres_sont_ceux_du_tableau_decisionnel(): void
    {
        $capture = app(CaptureService::class)->prendre('Fin 2026');
        $cockpit = app(DecisionDashboardService::class);
        $s = $cockpit->synthese($cockpit->periode('year', '2026-12-31'), 'CDF');

        $this->assertEquals(1400, $this->valeur($capture, 'encours'));
        $this->assertEquals($s['portefeuille']['encours'], $this->valeur($capture, 'encours'));
        $this->assertEquals($s['portefeuille']['emprunteurs'], $this->valeur($capture, 'emprunteurs'));
        $this->assertEquals($s['portefeuille']['en_retard'], $this->valeur($capture, 'credits_en_retard'));
        foreach ([1, 30, 90] as $seuil) {
            $this->assertEquals($s['portefeuille']["par{$seuil}"], round($this->valeur($capture, "risque_{$seuil}") / 1400 * 100, 2));
        }
        $this->assertEquals(600, $this->valeur($capture, 'risque_30'));
        $this->assertEquals(ClientBalanceRanking::liabilities()['CDF']['du'], $this->valeur($capture, 'depots_dus'));
        $this->assertEquals(-500, $this->valeur($capture, 'soldes_negatifs'));
        $this->assertEquals($s['liquidite']['caisse_centrale'], $this->valeur($capture, 'caisse_centrale'));
        $this->assertEquals($s['liquidite']['caisses_agents'], $this->valeur($capture, 'caisses_agents'));
        $this->assertEquals($s['activite']['collecte']['valeur'], $this->valeur($capture, 'collecte_totale', 'annee'));
        $this->assertEquals(1250, $this->valeur($capture, 'collecte_totale', 'annee'));
        $this->assertEquals(250, $this->valeur($capture, 'collecte_totale', 'mois'));
        $this->assertEquals(50, $this->valeur($capture, 'depots_dus', 'situation', 'USD'));
        $this->assertEquals($s['portee']['membres'], $this->valeur($capture, 'membres', 'situation', null));
        $this->assertEquals(1, $this->valeur($capture, 'femmes', 'situation', null));
        // Par agent
        $this->assertEquals(1400, $this->valeur($capture, 'encours', 'situation', 'CDF', $this->agent->id));
        $this->assertEquals(1250, $this->valeur($capture, 'collecte_totale', 'annee', 'CDF', $this->agent->id));
        $this->assertEquals(2300, $capture->taux_usd_cdf);
    }

    public function test_le_detail_est_conserve_et_ne_change_plus(): void
    {
        $capture = app(CaptureService::class)->prendre('Fin 2026');

        $this->assertSame([2, 4, 2], [$capture->nb_credits, $capture->nb_comptes, $capture->nb_caisses]);
        $ligne = DB::table('capture_credits')->where('capture_id', $capture->id)->orderBy('credit_id')->first();
        $this->assertEquals([600, 50, 20, 60, 1], [$ligne->capital_restant, $ligne->interet_restant, $ligne->penalite_restante, $ligne->jours_retard, $ligne->echeances_retard]);

        DB::table('accounts')->update(['balance' => 0]);
        DB::table('users')->update(['agent_id' => null]);
        DB::table('repayments')->delete();

        $this->assertEquals(10000, $this->valeur($capture, 'depots_dus'));
        $this->assertEquals(2, DB::table('capture_credits')->where('agent_id', $this->agent->id)->count());
        $this->assertEquals([-500, 50, 10000, 99999], DB::table('capture_comptes')->orderBy('solde')->pluck('solde')->map(fn ($v) => (float) $v)->all());
    }

    public function test_hier_n_est_accepte_que_sans_operation_aujourd_hui(): void
    {
        Carbon::setTestNow('2027-01-01 07:00:00');
        $service = app(CaptureService::class);

        $capture = $service->prendre('Fin 2026', now()->subDay());
        $this->assertSame('2026-12-31', $capture->date_situation->toDateString());
        $this->assertEquals(1250, $this->valeur($capture, 'collecte_totale', 'annee'));

        DB::table('repayments')->limit(1)->update(['last_penalty_calculation_date' => '2027-01-01']);
        try {
            $service->prendre('Trop tard', now()->subDay());
            $this->fail('La capture devait être refusée.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('déjà été enregistrées', $e->getMessage());
        }
        $this->expectException(RuntimeException::class);
        $service->prendre('Trop ancien', now()->subDays(2));
    }

    public function test_la_page_est_reservee_et_affiche_la_capture(): void
    {
        $this->agent->assignRole(Role::findOrCreate('Recouvreur'));
        $this->actingAs($this->agent)->get('/captures')->assertForbidden();

        $comptable = $this->personne('Comptable', ['role' => 'comptable']);
        $comptable->assignRole(Role::findOrCreate('Comptable')->givePermissionTo('capturer-situation', 'voir-captures', 'saisir-argent-compte'));
        $this->flushSession();
        $this->actingAs($comptable);

        $this->get('/captures')->assertOk()->assertSee('Aucune capture');
        $this->post('/captures', ['libelle' => 'Premier', 'jour' => 'aujourdhui'])->assertSessionHasNoErrors()->assertRedirect();
        $this->post('/captures', ['libelle' => 'Second', 'jour' => 'aujourdhui']);
        [$a, $b] = Capture::orderBy('id')->get()->all();

        $this->get("/captures/{$b->id}?avec={$a->id}")->assertOk()->assertSee('Second')->assertSee('1 400,00')->assertSee('42,86 %')->assertSee('Évolution CDF')
            // Résumé : 42,9 % de retard et 3 700 en caisse pour 10 000 de dépôts
            ->assertSee('Critique')->assertSee('au moins le double du maximum de 5 %')->assertSee('37,0 %')->assertSee('Sans changement');
        $pdf = $this->get("/captures/{$b->id}/pdf?avec={$a->id}")->assertOk()->assertDownload("capture-{$b->id}-2026-12-31.pdf");
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->get('/captures?annee=2026')->assertOk()->assertSee('Premier');
        $this->get('/captures?annee=2025')->assertOk()->assertDontSee('Premier');

        $this->post("/captures/{$a->id}/releves", ['nature' => 'banque', 'libelle' => 'Banque X', 'devise' => 'USD', 'montant' => '1200.50'])->assertSessionHasNoErrors();
        $releve = $a->releves()->first();
        $this->post("/captures/{$b->id}/releves/{$releve->id}/annuler")->assertNotFound();
        $this->post("/captures/{$a->id}/releves/{$releve->id}/annuler")->assertRedirect();
        $this->assertNotNull($releve->fresh()->annule_a);
        $this->get("/captures/{$a->id}")->assertSee('1 200,50');
    }

    private function valeur(Capture $capture, string $code, string $periode = 'situation', ?string $devise = 'CDF', ?int $agent = null): float
    {
        return (float) DB::table('capture_indicateurs')->where('capture_id', $capture->id)
            ->where('code', $code)->where('periode', $periode)
            ->where('devise', $devise)->where('agent_id', $agent)->sole()->valeur;
    }

    public function test_prendre_ou_saisir_ne_donne_pas_acces_aux_chiffres(): void
    {
        $capture = app(CaptureService::class)->prendre('Fin 2026');
        $autre = $capture->releves()->create(['nature' => 'caisse_agent', 'libelle' => 'Caisse du collègue', 'devise' => 'CDF', 'montant' => 4321, 'saisi_par' => $this->agent->id, 'saisi_par_nom' => 'Agent', 'saisi_a' => now()]);

        $preneur = $this->personne('Preneur', ['role' => 'caissier']);
        $preneur->assignRole(Role::findOrCreate('Preneur')->givePermissionTo('capturer-situation'));
        $this->actingAs($preneur);
        $this->get('/captures')->assertOk()->assertSee('Prendre une capture')->assertDontSee('Consulter');
        $this->post('/captures', ['libelle' => 'Du caissier', 'jour' => 'aujourdhui'])->assertRedirect('/captures');
        foreach (['', '/pdf', '/saisie'] as $page) {
            $this->get("/captures/{$capture->id}{$page}")->assertForbidden();
        }
        $this->post("/captures/{$capture->id}/releves", [])->assertForbidden();

        $compteur = $this->personne('Compteur', ['role' => 'caissier']);
        $compteur->assignRole(Role::findOrCreate('Compteur')->givePermissionTo('saisir-argent-compte'));
        $this->flushSession();
        $this->actingAs($compteur);
        $this->get('/captures')->assertOk()->assertDontSee('Prendre une capture');
        $this->post('/captures', ['libelle' => 'X', 'jour' => 'aujourdhui'])->assertForbidden();
        $this->get("/captures/{$capture->id}")->assertForbidden();
        $this->get("/captures/{$capture->id}/pdf")->assertForbidden();
        $this->post("/captures/{$capture->id}/releves", ['nature' => 'caisse_agent', 'libelle' => 'Ma caisse', 'devise' => 'CDF', 'montant' => '700'])
            ->assertSessionHasNoErrors()->assertRedirect("/captures/{$capture->id}/saisie");
        $this->get("/captures/{$capture->id}/saisie")->assertOk()->assertSee('Ma caisse')->assertDontSee('Caisse du collègue')->assertDontSee('1 400,00');
        $this->post("/captures/{$capture->id}/releves/{$autre->id}/annuler")->assertForbidden();

        $lecteur = $this->personne('Lecteur', ['role' => 'comptable']);
        $lecteur->assignRole(Role::findOrCreate('Lecteur')->givePermissionTo('voir-captures'));
        $this->flushSession();
        $this->actingAs($lecteur)->get("/captures/{$capture->id}")->assertOk()->assertSee('Caisse du collègue')->assertDontSee('releve-libelle', false);
        $this->post("/captures/{$capture->id}/releves/{$autre->id}/annuler")->assertForbidden();
    }

    public function test_la_separation_des_permissions_ne_retire_aucun_acces(): void
    {
        $migration = require database_path('migrations/2026_12_28_170000_split_capture_permissions.php');
        $migration->down();
        $role = Role::findOrCreate('Comptable')->givePermissionTo('capturer-situation');
        $this->agent->givePermissionTo('capturer-situation');
        $caissier = Role::findOrCreate('Caissier');

        $migration->up();
        $migration->up();

        foreach (['voir-captures', 'saisir-argent-compte', 'capturer-situation'] as $permission) {
            $this->assertTrue($role->fresh()->hasPermissionTo($permission));
            $this->assertTrue($this->agent->fresh()->hasPermissionTo($permission));
            $this->assertFalse($caissier->fresh()->hasPermissionTo($permission));
        }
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

    private function compte(User $user, string $devise, float $solde): int
    {
        return DB::table('accounts')->insertGetId(['user_id' => $user->id, 'currency' => $devise, 'balance' => $solde]);
    }

    private function credit(User $user, int $compte, float $montant, bool $solde = false): int
    {
        return DB::table('credits')->insertGetId([
            'user_id' => $user->id, 'agent_id' => $this->agent->id, 'account_id' => $compte, 'currency' => 'CDF', 'amount' => $montant,
            'interest_rate' => 5, 'installments' => 2, 'frais_credit' => 2, 'credit_type' => 'constant', 'repayment_type' => 'mensuel', 'start_date' => '2026-10-01', 'due_date' => '2027-02-01',
            'is_paid' => $solde, 'created_at' => '2026-10-01 09:00:00', 'updated_at' => '2026-10-01 09:00:00',
        ]);
    }

    private function echeance(int $credit, string $date, array $plus): void
    {
        DB::table('repayments')->insert($plus + [
            'credit_id' => $credit, 'due_date' => $date, 'expected_amount' => $plus['principal_amount'] + $plus['interest_amount'],
            'total_due' => $plus['principal_amount'] + $plus['interest_amount'], 'is_paid' => false,
        ]);
    }
}
