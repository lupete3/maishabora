<?php

namespace Tests\Feature;

use App\Models\Repayment;
use App\Models\User;
use App\Services\RepaymentClosureService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * Clôture d'une échéance sur décision de la gérance (pénalité annulée) et annulation de la clôture.
 * Base SQLite en mémoire.
 */
class RepaymentClosureTest extends TestCase
{
    private RepaymentClosureService $service;

    private User $gerant;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('code')->nullable();
            $t->string('name');
            $t->string('postnom')->nullable();
            $t->string('email')->nullable();
            $t->string('password')->nullable();
            $t->string('role')->default('membre');
            $t->timestamps();
        });
        Schema::create('credits', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('currency')->default('USD');
            $t->decimal('amount', 15, 2)->default(0);
            $t->decimal('interest_rate', 8, 2)->default(0);
            $t->string('credit_type')->nullable();
            $t->boolean('is_paid')->default(false);
            $t->timestamps();
        });
        Schema::create('repayments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('credit_id');
            $t->date('due_date');
            $t->date('paid_date')->nullable();
            $t->decimal('expected_amount', 15, 2);
            $t->decimal('principal_amount', 15, 2)->nullable();
            $t->decimal('interest_amount', 15, 2)->nullable();
            $t->decimal('penalty', 15, 3)->default(0);
            $t->decimal('total_due', 15, 3);
            $t->decimal('paid_amount', 15, 3)->default(0);
            $t->decimal('paid_principal', 15, 3)->default(0);
            $t->decimal('paid_interest', 15, 3)->default(0);
            $t->decimal('paid_penalty', 15, 3)->default(0);
            $t->boolean('is_paid')->default(false);
            $t->date('last_penalty_calculation_date')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->unsignedBigInteger('closed_by')->nullable();
            $t->string('closure_reason', 500)->nullable();
            $t->decimal('closure_reallocated', 15, 3)->nullable();
            $t->decimal('closure_penalty_cancelled', 15, 3)->nullable();
            $t->json('closure_snapshot')->nullable();
            $t->timestamps();
        });
        Schema::create('agent_accounts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('currency');
            $t->decimal('balance', 15, 3)->default(0);
            $t->decimal('missing_or_surplus', 15, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('account_id')->nullable();
            $t->unsignedBigInteger('agent_account_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('type');
            $t->string('currency');
            $t->decimal('amount', 15, 3);
            $t->decimal('balance_after', 15, 3)->nullable();
            $t->text('description')->nullable();
            $t->timestamps();
        });

        DB::table('users')->insert([['id' => 1, 'name' => 'Gérant', 'code' => null], ['id' => 10, 'name' => 'Client', 'code' => 'C10']]);
        DB::table('agent_accounts')->insert([
            ['user_id' => RepaymentClosureService::COMPTE_PENALITES, 'currency' => 'USD', 'balance' => 50],
            ['user_id' => RepaymentClosureService::COMPTE_INTERETS, 'currency' => 'USD', 'balance' => 500],
        ]);

        $this->service = app(RepaymentClosureService::class);
        $this->gerant = User::find(1);
    }

    /** Échéance déjà prélevée par le remboursement automatique (Pénalité → Intérêt → Capital). */
    private function echeance(float $capital, float $interet, float $penalite, float $paye, bool $derniere = true): Repayment
    {
        $creditId = DB::table('credits')->insertGetId(['user_id' => 10, 'currency' => 'USD', 'amount' => 1000, 'is_paid' => false]);
        $pen = min($paye, $penalite);
        $int = min($paye - $pen, $interet);
        $pri = min($paye - $pen - $int, $capital);

        if (! $derniere) {
            DB::table('repayments')->insert(['credit_id' => $creditId, 'due_date' => '2026-12-28', 'expected_amount' => 300, 'principal_amount' => 280, 'interest_amount' => 20, 'total_due' => 300]);
        }

        $id = DB::table('repayments')->insertGetId([
            'credit_id' => $creditId, 'due_date' => '2026-11-28', 'expected_amount' => $capital + $interet,
            'principal_amount' => $capital, 'interest_amount' => $interet, 'penalty' => $penalite,
            'total_due' => $capital + $interet + $penalite, 'paid_amount' => $paye,
            'paid_penalty' => $pen, 'paid_interest' => $int, 'paid_principal' => $pri, 'is_paid' => false,
        ]);

        return Repayment::find($id);
    }

    private function solde(int $compte): float
    {
        return (float) DB::table('agent_accounts')->where('user_id', $compte)->value('balance');
    }

    public function test_cas_de_la_gerance_300_usd_et_penalite_de_1_2(): void
    {
        // 300 USD dus le 28/11 (280 capital + 20 intérêt), pénalité 1,2, prélèvement de 300 le 30/11
        $r = $this->echeance(280, 20, 1.2, 300);
        $this->assertEquals(278.8, $r->paid_principal); // il manque 1,2 de capital

        $apercu = $this->service->apercu($r);
        $this->assertTrue($apercu['possible']);
        $this->assertEquals(1.2, $apercu['report_capital']);
        $this->assertEquals(0, $apercu['report_interet']);
        $this->assertTrue($apercu['derniere']);

        $r = $this->service->cloturer($r, Carbon::parse('2026-11-28'), 'Envoyé le 28/11, déposé le 30/11', $this->gerant);

        $this->assertTrue((bool) $r->is_paid);
        $this->assertSame('2026-11-28', Carbon::parse($r->paid_date)->toDateString());
        $this->assertEquals(280, $r->paid_principal);
        $this->assertEquals(20, $r->paid_interest);
        $this->assertEquals(0, $r->penalty);
        $this->assertEquals(0, $r->paid_penalty);
        $this->assertEquals(300, $r->total_due);
        $this->assertEquals(300, $r->paid_amount);
        $this->assertEquals(1.2, $r->closure_penalty_cancelled);
        $this->assertSame(1, (int) $r->closed_by);

        // Compte des pénalités corrigé, compte des intérêts inchangé
        $this->assertEquals(48.8, $this->solde(RepaymentClosureService::COMPTE_PENALITES));
        $this->assertEquals(500, $this->solde(RepaymentClosureService::COMPTE_INTERETS));
        $this->assertEquals(-1.2, (float) DB::table('transactions')->where('user_id', RepaymentClosureService::COMPTE_PENALITES)->value('amount'));

        // Dernière échéance : le crédit est payé
        $this->assertTrue((bool) DB::table('credits')->where('id', $r->credit_id)->value('is_paid'));
    }

    public function test_report_sur_l_interet_puis_le_capital(): void
    {
        // 10 capital + 100 intérêt, pénalité 30, payé 110 → pénalité 30, intérêt 80, capital 0
        $r = $this->service->cloturer($this->echeance(10, 100, 30, 110), Carbon::parse('2026-11-28'), 'Décision de la gérance', $this->gerant);

        $this->assertEquals(100, $r->paid_interest);
        $this->assertEquals(10, $r->paid_principal);
        $this->assertEquals(0, $r->penalty);
        $this->assertEquals(20, $this->solde(RepaymentClosureService::COMPTE_PENALITES));   // 50 − 30
        $this->assertEquals(520, $this->solde(RepaymentClosureService::COMPTE_INTERETS));  // 500 + 20
    }

    public function test_refus_si_le_client_n_a_pas_couvert_l_echeance(): void
    {
        $r = $this->echeance(280, 20, 1.2, 250); // il manque 51,2 hors pénalité

        $this->assertFalse($this->service->apercu($r)['possible']);
        $this->expectException(RuntimeException::class);
        $this->service->cloturer($r, Carbon::parse('2026-11-28'), 'Essai', $this->gerant);
    }

    public function test_credit_reste_en_cours_s_il_reste_des_echeances(): void
    {
        $r = $this->echeance(280, 20, 1.2, 300, derniere: false);

        $this->assertFalse($this->service->apercu($r)['derniere']);
        $r = $this->service->cloturer($r, Carbon::parse('2026-11-28'), 'Décision de la gérance', $this->gerant);

        $this->assertTrue((bool) $r->is_paid);
        $this->assertFalse((bool) DB::table('credits')->where('id', $r->credit_id)->value('is_paid'));
    }

    public function test_annulation_de_la_cloture_retablit_tout(): void
    {
        $r = $this->echeance(10, 100, 30, 110);
        $avant = $r->only(['penalty', 'paid_penalty', 'paid_interest', 'paid_principal', 'total_due', 'paid_amount']);

        $this->service->cloturer($r, Carbon::parse('2026-11-28'), 'Décision de la gérance', $this->gerant);
        $r = $this->service->annuler($r, $this->gerant);

        $this->assertFalse((bool) $r->is_paid);
        $this->assertNull($r->paid_date);
        $this->assertNull($r->closed_at);
        foreach ($avant as $champ => $valeur) {
            $this->assertEquals((float) $valeur, (float) $r->$champ, $champ);
        }
        $this->assertEquals(50, $this->solde(RepaymentClosureService::COMPTE_PENALITES));
        $this->assertEquals(500, $this->solde(RepaymentClosureService::COMPTE_INTERETS));
        $this->assertFalse((bool) DB::table('credits')->where('id', $r->credit_id)->value('is_paid'));

        // On ne peut pas annuler une échéance qui n'a pas été clôturée
        $this->expectException(RuntimeException::class);
        $this->service->annuler($r, $this->gerant);
    }
}
