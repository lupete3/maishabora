<?php

namespace Tests\Feature;

use App\Livewire\Members\MemberDetails;
use App\Livewire\PurchaseMembershipCard;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * /membres/vendre-carnet : correction d'un carnet mal saisi (client, devise, mise, agent).
 *  - sans mise payée : tout se corrige ;
 *  - avec mises payées : client et devise bloqués ; la mise peut changer, l'argent déjà versé
 *    est réparti en mises du nouveau montant et la retenue de la 1re mise suit la nouvelle mise.
 */
class ModificationCarnetTest extends TestCase
{
    private const RETENUS = MemberDetails::RETAINED_ACCOUNT_USER_ID;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::connection()->getPdo()->sqliteCreateFunction('DAYOFWEEK', fn ($d) => ((int) date('w', strtotime($d))) + 1, 1);

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('code')->nullable();
            $t->string('name');
            $t->string('postnom')->nullable();
            $t->string('prenom')->nullable();
            $t->string('telephone')->nullable();
            $t->string('email')->nullable();
            $t->string('role')->default('membre');
            $t->boolean('status')->default(true);
            $t->timestamps();
        });
        Schema::create('membership_cards', function (Blueprint $t) {
            $t->id();
            $t->string('code');
            $t->unsignedBigInteger('member_id');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('card_stock_item_id')->nullable();
            $t->string('currency')->default('CDF');
            $t->string('price_currency')->nullable();
            $t->decimal('price', 15, 2)->default(0);
            $t->decimal('subscription_amount', 15, 2)->default(0);
            $t->string('card_type')->default('epargne');
            $t->boolean('is_active')->default(true);
            $t->boolean('first_mise_retained')->default(false);
            $t->date('start_date')->nullable();
            $t->date('end_date')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->timestamps();
        });
        Schema::create('daily_contributions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('membership_card_id');
            $t->date('contribution_date')->nullable();
            $t->decimal('amount', 15, 2);
            $t->boolean('is_paid')->default(false);
            $t->timestamps();
        });
        Schema::create('accounts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('currency');
            $t->string('type')->default('current');
            $t->decimal('balance', 15, 2)->default(0);
            $t->string('status')->default('Actif');
            $t->timestamps();
        });
        Schema::create('agent_accounts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('currency');
            $t->decimal('balance', 15, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('membership_card_id')->nullable();
            $t->unsignedBigInteger('account_id')->nullable();
            $t->unsignedBigInteger('agent_account_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('type');
            $t->string('currency');
            $t->decimal('amount', 15, 2);
            $t->decimal('balance_after', 15, 2)->nullable();
            $t->text('description')->nullable();
            $t->timestamps();
        });
        Schema::create('card_stock_items', function (Blueprint $t) {
            $t->id();
            $t->string('status')->nullable();
            $t->unsignedBigInteger('collector_id')->nullable();
            $t->string('card_type')->nullable();
            $t->timestamps();
        });
        Schema::create('user_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('action');
            $t->text('description')->nullable();
            $t->string('device')->nullable();
            $t->string('ip_address')->nullable();
            $t->timestamps();
        });

        DB::table('users')->insert([
            ['id' => 1, 'code' => null, 'name' => 'Admin', 'role' => 'admin', 'email' => 'a@x.cd'],
            ['id' => 2, 'code' => null, 'name' => 'Ancien', 'role' => 'recouvreur', 'email' => 'b@x.cd'],
            ['id' => 3, 'code' => null, 'name' => 'Nouveau', 'role' => 'recouvreur', 'email' => 'c@x.cd'],
            ['id' => 10, 'code' => 'M10', 'name' => 'Bon', 'role' => 'membre', 'email' => 'd@x.cd'],
            ['id' => 11, 'code' => 'M11', 'name' => 'Mauvais', 'role' => 'membre', 'email' => 'e@x.cd'],
            ['id' => 12, 'code' => 'M12', 'name' => 'SansCompteUSD', 'role' => 'membre', 'email' => 'f@x.cd'],
            ['id' => self::RETENUS, 'code' => null, 'name' => 'Retenus', 'role' => 'admin', 'email' => 'r@x.cd'],
        ]);
        DB::table('accounts')->insert([
            ['id' => 1, 'user_id' => 10, 'currency' => 'CDF', 'type' => 'savings', 'balance' => 0],
            ['id' => 2, 'user_id' => 10, 'currency' => 'USD', 'type' => 'savings', 'balance' => 0],
            ['id' => 3, 'user_id' => 11, 'currency' => 'CDF', 'type' => 'savings', 'balance' => 10000],
            ['id' => 4, 'user_id' => 12, 'currency' => 'CDF', 'type' => 'savings', 'balance' => 0],
        ]);
        DB::table('agent_accounts')->insert(['id' => 1, 'user_id' => self::RETENUS, 'currency' => 'CDF', 'balance' => 10000]);

        $now = now();
        // Carnet 20 : aucune mise payée (mal saisi : mauvais client, mauvaise devise, mauvaise mise)
        // Carnet 21 : mise de 10 000, 2 mises payées (20 000 versés), 1re mise retenue
        DB::table('membership_cards')->insert([
            ['id' => 20, 'code' => 'K-20', 'member_id' => 11, 'user_id' => 2, 'card_stock_item_id' => 7, 'currency' => 'CDF',
                'price' => 1000, 'subscription_amount' => 1000, 'first_mise_retained' => false, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 21, 'code' => 'K-21', 'member_id' => 11, 'user_id' => 2, 'card_stock_item_id' => 8, 'currency' => 'CDF',
                'price' => 1000, 'subscription_amount' => 10000, 'first_mise_retained' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
        foreach ([20 => [1000, 0], 21 => [10000, 2]] as $carte => [$mise, $payees]) {
            for ($i = 0; $i < 31; $i++) {
                DB::table('daily_contributions')->insert([
                    'membership_card_id' => $carte, 'contribution_date' => $now->copy()->addDays($i)->toDateString(),
                    'amount' => $mise, 'is_paid' => $i < $payees,
                ]);
            }
        }

        (require database_path('migrations/2025_06_29_094036_create_permission_tables.php'))->up();
        Gate::define('afficher-carnet', fn () => true);
        Gate::define('modifier-carnet', fn () => true);
        $this->actingAs(User::find(1));
    }

    public function test_carnet_sans_mise_payee_tout_se_corrige(): void
    {
        Livewire::test(PurchaseMembershipCard::class)
            ->call('editCard', 20)
            ->assertSet('edit_agent_only', false)
            ->assertSet('edit_has_money', false)
            ->call('selectEditMember', 10)
            ->set('edit_currency', 'USD')
            ->set('edit_subscription_amount', 2)
            ->set('edit_agent_id', 3)
            ->call('updateCard')
            ->assertHasNoErrors()
            ->assertSet('editModal', false);

        $carnet = DB::table('membership_cards')->find(20);
        $this->assertSame(10, (int) $carnet->member_id);
        $this->assertSame('USD', $carnet->currency);
        $this->assertEquals(2, $carnet->subscription_amount);
        $this->assertSame(3, (int) $carnet->user_id);
        $this->assertSame('K-20', $carnet->code);
        $this->assertEquals(1000, $carnet->price);
        $this->assertSame([2.0], DB::table('daily_contributions')->where('membership_card_id', 20)->distinct()->pluck('amount')->map(fn ($a) => (float) $a)->all());

        $log = DB::table('user_logs')->latest('id')->first();
        $this->assertSame('modification_carte_adhesion', $log->action);
        $this->assertStringContainsString('client : M11 Mauvais', $log->description);
        $this->assertStringContainsString('devise : CDF → USD', $log->description);
        $this->assertStringContainsString('mise journalière : 1 000,00 → 2,00', $log->description);
    }

    public function test_nouveau_client_sans_compte_dans_la_devise_refuse(): void
    {
        Livewire::test(PurchaseMembershipCard::class)
            ->call('editCard', 20)
            ->call('selectEditMember', 12)
            ->set('edit_currency', 'USD')
            ->call('updateCard')
            ->assertHasErrors('edit_member_id');

        $this->assertSame(11, (int) DB::table('membership_cards')->find(20)->member_id);
    }

    public function test_mises_payees_bloquent_client_et_devise(): void
    {
        Livewire::test(PurchaseMembershipCard::class)
            ->call('editCard', 21)
            ->assertSet('edit_has_money', true)
            ->set('edit_member_id', 10)
            ->call('updateCard')
            ->assertHasErrors('edit_member_id');

        $this->assertSame(11, (int) DB::table('membership_cards')->find(21)->member_id);
    }

    public function test_mise_de_10000_vers_5000_repartit_l_argent_et_ajuste_la_retenue(): void
    {
        Livewire::test(PurchaseMembershipCard::class)
            ->call('editCard', 21)
            ->set('edit_subscription_amount', 5000)
            ->assertCount('edit_paid_ids', 4)
            ->call('updateCard')
            ->assertHasNoErrors();

        $lignes = DB::table('daily_contributions')->where('membership_card_id', 21)->orderBy('id')->get();
        $this->assertSame(4, $lignes->where('is_paid', true)->count());
        $this->assertEquals(20000, $lignes->where('is_paid', true)->sum('amount'));
        $this->assertSame([5000.0], $lignes->pluck('amount')->map(fn ($a) => (float) $a)->unique()->values()->all());
        $this->assertEquals(5000, DB::table('membership_cards')->find(21)->subscription_amount);

        // Retenue : 10 000 retenus avec l'ancienne mise, 5 000 rendus au client
        $this->assertEquals(15000, DB::table('accounts')->find(3)->balance);
        $this->assertEquals(5000, DB::table('agent_accounts')->find(1)->balance);
        $this->assertSame(
            [5000.0, -5000.0],
            DB::table('transactions')->where('type', 'ajustement_retenu_carnet')->orderBy('id')->pluck('amount')->map(fn ($a) => (float) $a)->all()
        );
        $this->assertStringContainsString('5 000,00 CDF rendus au client', DB::table('user_logs')->latest('id')->value('description'));
    }

    public function test_lignes_cochees_a_la_main_doivent_egaler_l_argent_verse(): void
    {
        $ids = DB::table('daily_contributions')->where('membership_card_id', 21)->orderBy('id')->pluck('id')->map(fn ($id) => (string) $id);

        // 3 lignes de 5 000 = 15 000 au lieu de 20 000 : refusé, rien ne change
        Livewire::test(PurchaseMembershipCard::class)
            ->call('editCard', 21)
            ->set('edit_subscription_amount', 5000)
            ->set('edit_paid_ids', $ids->slice(0, 3)->values()->all())
            ->call('updateCard')
            ->assertHasErrors('edit_paid_ids');
        $this->assertEquals(10000, DB::table('membership_cards')->find(21)->subscription_amount);
        $this->assertEquals(10000, DB::table('accounts')->find(3)->balance);

        // Choix manuel de 4 autres lignes : accepté
        Livewire::test(PurchaseMembershipCard::class)
            ->call('editCard', 21)
            ->set('edit_subscription_amount', 5000)
            ->set('edit_paid_ids', $ids->slice(5, 4)->values()->all())
            ->call('updateCard')
            ->assertHasNoErrors();
        $payees = DB::table('daily_contributions')->where('membership_card_id', 21)->where('is_paid', true)->orderBy('id')->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->assertSame($ids->slice(5, 4)->values()->all(), $payees);
    }

    public function test_mise_qui_ne_tombe_pas_juste_est_refusee(): void
    {
        Livewire::test(PurchaseMembershipCard::class)
            ->call('editCard', 21)
            ->set('edit_subscription_amount', 3000)
            ->call('updateCard')
            ->assertHasErrors('edit_paid_ids');

        $this->assertEquals(10000, DB::table('membership_cards')->find(21)->subscription_amount);
    }

    public function test_hausse_de_mise_refusee_si_solde_insuffisant_pour_la_retenue(): void
    {
        DB::table('accounts')->where('id', 3)->update(['balance' => 1000]);

        Livewire::test(PurchaseMembershipCard::class)
            ->call('editCard', 21)
            ->set('edit_subscription_amount', 20000)
            ->assertCount('edit_paid_ids', 1)
            ->call('updateCard')
            ->assertHasErrors('edit_subscription_amount');

        $this->assertEquals(10000, DB::table('membership_cards')->find(21)->subscription_amount);
        $this->assertSame(2, DB::table('daily_contributions')->where('membership_card_id', 21)->where('is_paid', true)->count());
    }
}
