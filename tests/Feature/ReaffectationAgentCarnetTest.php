<?php

namespace Tests\Feature;

use App\Livewire\PurchaseMembershipCard;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * /membres/vendre-carnet : un carnet retiré ou clôturé peut seulement être réaffecté à un autre
 * agent collecteur. Seul l'agent change : code, devise, prix et mises restent intacts, même si le
 * formulaire envoie d'autres valeurs. Trace dans le journal.
 */
class ReaffectationAgentCarnetTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::connection()->getPdo()->sqliteCreateFunction('DAYOFWEEK', fn ($d) => ((int) date('w', strtotime($d))) + 1, 1);

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('postnom')->nullable();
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
            ['id' => 1, 'name' => 'Admin', 'postnom' => null, 'role' => 'admin', 'email' => 'a@x.cd'],
            ['id' => 2, 'name' => 'Ancien', 'postnom' => 'Agent', 'role' => 'recouvreur', 'email' => 'b@x.cd'],
            ['id' => 3, 'name' => 'Nouveau', 'postnom' => 'Agent', 'role' => 'recouvreur', 'email' => 'c@x.cd'],
            ['id' => 10, 'name' => 'Client', 'postnom' => null, 'role' => 'membre', 'email' => 'd@x.cd'],
        ]);
        DB::table('membership_cards')->insert([
            ['id' => 5, 'code' => 'K-5', 'member_id' => 10, 'user_id' => 2, 'card_stock_item_id' => null,
                'currency' => 'CDF', 'price' => 1000, 'subscription_amount' => 1000, 'card_type' => 'epargne', 'is_active' => false],
            ['id' => 6, 'code' => 'K-6', 'member_id' => 10, 'user_id' => 2, 'card_stock_item_id' => 99,
                'currency' => 'USD', 'price' => 1, 'subscription_amount' => 2, 'card_type' => 'epargne', 'is_active' => false],
        ]);
        DB::table('daily_contributions')->insert([
            ['membership_card_id' => 5, 'amount' => 1000, 'is_paid' => true],
            ['membership_card_id' => 5, 'amount' => 1000, 'is_paid' => false],
        ]);

        (require database_path('migrations/2025_06_29_094036_create_permission_tables.php'))->up();
        Gate::define('afficher-carnet', fn () => true);
        Gate::define('modifier-carnet', fn () => true);
        $this->actingAs(User::find(1));
    }

    public function test_carnet_retire_seul_l_agent_change(): void
    {
        Livewire::test(PurchaseMembershipCard::class)
            ->call('editCard', 5)
            ->assertSet('editModal', true)
            ->assertSet('edit_agent_only', true)
            ->assertSee('seul l\'<strong>agent collecteur</strong> peut être changé', false)
            // Valeurs modifiées dans le formulaire : elles doivent être ignorées
            ->set('edit_code', 'PIRATE')
            ->set('edit_subscription_amount', 5)
            ->set('edit_agent_id', 3)
            ->call('updateCard')
            ->assertSet('editModal', false);

        $carnet = DB::table('membership_cards')->find(5);
        $this->assertSame(3, (int) $carnet->user_id);
        $this->assertSame('K-5', $carnet->code);
        $this->assertEquals(1000, $carnet->subscription_amount);
        $this->assertSame([1000.0, 1000.0], DB::table('daily_contributions')->pluck('amount')->map(fn ($a) => (float) $a)->all());

        $log = DB::table('user_logs')->first();
        $this->assertSame('reaffectation_agent_carnet', $log->action);
        $this->assertStringContainsString('Ancien Agent (#2) → Nouveau Agent (#3)', $log->description);
    }

    public function test_carnet_du_stock_retire_peut_changer_d_agent(): void
    {
        Livewire::test(PurchaseMembershipCard::class)
            ->call('editCard', 6)
            ->assertSet('edit_agent_only', true)
            ->set('edit_price', 999)
            ->set('edit_agent_id', 3)
            ->call('updateCard');

        $carnet = DB::table('membership_cards')->find(6);
        $this->assertSame(3, (int) $carnet->user_id);
        $this->assertEquals(1, $carnet->price);
    }

    public function test_le_nouvel_agent_est_obligatoire(): void
    {
        Livewire::test(PurchaseMembershipCard::class)
            ->call('editCard', 5)
            ->set('edit_agent_id', null)
            ->call('updateCard')
            ->assertHasErrors(['edit_agent_id' => 'required']);

        $this->assertSame(2, (int) DB::table('membership_cards')->find(5)->user_id);
    }
}
