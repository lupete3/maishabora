<?php

namespace Tests\Feature;

use App\Livewire\Objectifs\ObjectifsSuivi;
use App\Models\User;
use App\Services\ObjectifProgressService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Objectifs, vue personnelle : un agent qui a seulement « voir-mes-objectifs » ne voit que ses
 * objectifs (même en changeant ?agentId= ou ?vue=), son rang sans le nom des collègues, et
 * « À quoi me concentrer ». La gérance (« afficher-objectifs ») garde le classement complet.
 * Base SQLite en mémoire ; les mesures réalisées sont simulées (agent 1 : 5 000, agent 2 : 20 000).
 */
class ObjectifsVuePersonnelleTest extends TestCase
{
    private const PERMISSION_TOUT = 'afficher-objectifs';
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Carbon::setTestNow('2026-03-15 12:00:00');

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('postnom')->nullable();
            $t->string('prenom')->nullable();
            $t->string('role')->default('membre');
            $t->timestamps();
        });
        Schema::create('objectifs', function (Blueprint $t) {
            $t->id();
            $t->string('indicator');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('period_type');
            $t->date('period_start');
            $t->date('period_end');
            $t->string('currency')->nullable();
            $t->decimal('target_value', 15, 2);
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Agent A', 'role' => 'recouvreur'],
            ['id' => 2, 'name' => 'Agent B', 'role' => 'receptionniste'],
        ]);
        $this->permissions();
        User::find(1)->assignRole('Recouvreur');
        User::find(2)->assignRole('Receptionniste');
        foreach ([1, 2] as $agent) {
            DB::table('objectifs')->insert([
                'indicator' => 'collecte', 'user_id' => $agent, 'period_type' => 'month',
                'period_start' => '2026-03-01', 'period_end' => '2026-03-31', 'currency' => 'CDF', 'target_value' => 31000,
            ]);
        }

        // Service simulé : même calcul de statut que la production, mesures fixées par agent.
        $this->app->instance(ObjectifProgressService::class, new class extends ObjectifProgressService {
            public const DEF = [
                'label' => 'Collecte', 'description' => 'Mises collectées', 'group' => 'collecte',
                'unit' => 'amount', 'direction' => 'up', 'nature' => 'flux',
            ];

            public function __construct()
            {
            }

            public function indicateurs(?string $scope = null, bool $activeOnly = true): array
            {
                return ['collecte' => self::DEF];
            }

            public function progression(Collection $objectifs, ?Carbon $today = null): Collection
            {
                $realise = [1 => 5000.0, 2 => 20000.0];

                return $objectifs->map(fn ($o) => $this->evaluer(self::DEF, (float) $o->target_value, $realise[$o->user_id] ?? 0.0, $o->period_start, $o->period_end)
                    + ['objectif' => $o, 'def' => self::DEF]);
            }
        });
    }

    /** Tables de permissions + vraie migration « mes données » (rôles Receptionniste et Recouvreur). */
    private function permissions(): void
    {
        (require database_path('migrations/2025_06_29_094036_create_permission_tables.php'))->up();
        foreach (['Admin', 'Receptionniste', 'Recouvreur'] as $role) {
            DB::table('roles')->insert(['name' => $role, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        }
        (require database_path('migrations/2026_12_12_100000_add_agent_own_view_permissions.php'))->up();
        \Spatie\Permission\Models\Permission::findOrCreate(self::PERMISSION_TOUT, 'web');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_un_agent_ne_voit_que_ses_objectifs_meme_en_changeant_l_adresse(): void
    {
        $this->actingAs(User::find(1)); // Recouvreur : « voir-mes-objectifs » donné par la migration

        $test = Livewire::withQueryParams(['vue' => 'global', 'agentId' => 2])->test(ObjectifsSuivi::class)
            ->assertSet('agentId', 1)
            ->assertSet('vue', 'agents')
            ->assertViewHas('personnel', true)
            ->assertViewHas('classement', fn ($c) => $c->isEmpty())          // pas le classement des collègues
            ->assertViewHas('globalGroupes', [])                               // pas les objectifs de l'entreprise
            ->assertViewHas('agentDetail', fn ($d) => $d['info']['id'] === 1)
            ->assertViewHas('monRang', ['position' => 2, 'total' => 2])
            ->assertSee('Mes objectifs')
            ->assertSee('À quoi me concentrer')
            ->assertDontSee('Agent B');

        // 31 000 - 5 000 = 26 000 restants sur 17 jours (15 → 31 mars)
        $priorite = $test->viewData('priorites')[0];
        $this->assertSame('danger', $priorite['statut']);
        $this->assertEquals(26000, $priorite['reste']);
        $this->assertSame(17, $priorite['jours_restants']);
        $this->assertEqualsWithDelta(1529.41, $priorite['par_jour'], 0.01);

        // Une action Livewire ne permet pas non plus de voir un collègue
        $test->call('voirAgent', 2)->assertSet('agentId', 1);
    }

    public function test_agent_sans_objectif_voit_un_message(): void
    {
        DB::table('users')->insert(['id' => 3, 'name' => 'Agent C', 'role' => 'recouvreur']);
        User::find(3)->assignRole('Recouvreur');
        $this->actingAs(User::find(3));

        Livewire::test(ObjectifsSuivi::class)
            ->assertViewHas('agentDetail', null)
            ->assertSee('Aucun objectif ne vous est assigné pour cette période.');
    }

    public function test_la_gerance_garde_le_classement_complet(): void
    {
        DB::table('users')->insert(['id' => 4, 'name' => 'Gérante', 'role' => 'admin']);
        User::find(4)->givePermissionTo('afficher-objectifs');
        $this->actingAs(User::find(4));

        Livewire::withQueryParams(['vue' => 'agents', 'agentId' => 2])->test(ObjectifsSuivi::class)
            ->assertSet('agentId', 2)
            ->assertViewHas('personnel', false)
            ->assertViewHas('classement', fn ($c) => $c->count() === 2)
            ->assertViewHas('agentDetail', fn ($d) => $d['info']['id'] === 2);
    }

    public function test_sans_aucune_des_deux_permissions_l_acces_est_refuse(): void
    {
        DB::table('users')->insert(['id' => 5, 'name' => 'Caissière', 'role' => 'caissier']);
        $this->actingAs(User::find(5)); // aucun rôle concerné

        Livewire::test(ObjectifsSuivi::class)->assertForbidden();
    }
}
