<?php

namespace Tests\Feature;

use App\Models\ClotureMois;
use App\Models\User;
use App\Services\ClotureMoisService;
use App\Services\FluxService;
use App\Services\TotauxJourService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Totaux par jour et clôture des mois. */
class ClotureMoisTest extends TestCase
{
    use RefreshDatabase;

    private User $agent;
    private int $compte;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Carbon::setTestNow('2027-01-05 09:00:00');

        $this->agent = User::factory()->create(['role' => 'recouvreur', 'status' => true]);
        $client = User::factory()->create(['role' => 'membre', 'status' => true]);
        $this->compte = DB::table('accounts')->insertGetId(['user_id' => $client->id, 'currency' => 'CDF', 'balance' => 0, 'type' => 'current']);

        foreach (['2026-11-30 23:59:59' => 100, '2026-12-01 00:00:00' => 200, '2026-12-31 23:59:59' => 300, '2027-01-04 10:00:00' => 400] as $quand => $montant) {
            $this->depot($quand, $montant);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_la_somme_des_jours_est_le_total_de_la_periode(): void
    {
        $service = app(TotauxJourService::class);
        $this->assertSame(36, $service->mettreAJour(100)); // du 30/11 au 04/01
        $this->assertSame(0, $service->mettreAJour(100));

        [$debut, $fin] = [Carbon::parse('2026-11-01'), Carbon::parse('2027-01-04')];
        foreach (app(FluxService::class)->calculer($debut, $fin, [$this->agent->id], FluxService::additifs()) as $l) {
            $this->assertEqualsWithDelta($l['valeur'], $service->somme($debut, $fin, $l['portee'])["{$l['code']}|{$l['devise']}"] ?? 0, 0.01, $l['code']);
        }
        $this->assertEquals(500, $service->somme(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'))['collecte_totale|CDF']);
        $this->assertSame(0, $service->manquants(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31')));

        // Le lendemain : le nouveau jour et les derniers jours, qui tiennent compte des corrections
        Carbon::setTestNow('2027-01-06 01:00:00');
        $this->depot('2027-01-04 11:00:00', 5);
        $this->assertSame(TotauxJourService::JOURS_REVUS, $service->mettreAJour(100));
        $this->assertEquals(405, $service->somme(Carbon::parse('2027-01-04'), Carbon::parse('2027-01-04'))['collecte_totale|CDF']);
    }

    public function test_un_mois_clos_ne_change_plus_et_signale_les_ecarts(): void
    {
        $clotures = app(ClotureMoisService::class);
        $totaux = app(TotauxJourService::class);
        $decembre = Carbon::parse('2026-12-01');

        $cloture = $clotures->clore($decembre, $this->agent, 'Fin 2026');
        $this->assertSame('clos', $clotures->statut($decembre));
        $this->assertEquals(500, $cloture->fresh()->chiffres['collecte_totale|CDF']);
        $this->assertSame([], $clotures->ecarts($cloture->fresh()));

        $this->depot('2026-12-31 15:00:00', 50);
        $totaux->mettreAJour(100);
        $this->assertEquals(500, $totaux->somme($decembre, Carbon::parse('2026-12-31'))['collecte_totale|CDF']);
        $this->assertEquals(['clos' => 500, 'actuel' => 550], $clotures->ecarts($cloture->fresh())['collecte_totale|CDF']);

        $clotures->rouvrir($decembre, $this->agent, 'Dépôt oublié');
        $this->assertSame('provisoire', $clotures->statut($decembre));
        $clotures->clore($decembre, $this->agent);
        $this->assertEquals([500, 550], ClotureMois::orderBy('id')->get()->map(fn ($c) => $c->chiffres['collecte_totale|CDF'])->all());
    }

    public function test_un_mois_en_cours_ou_deja_clos_est_refuse(): void
    {
        $clotures = app(ClotureMoisService::class);
        $clotures->clore(Carbon::parse('2026-12-01'), $this->agent);
        foreach (['2027-01-01', '2026-12-01', '2020-05-01'] as $mois) {
            try {
                $clotures->clore(Carbon::parse($mois), $this->agent);
                $this->fail($mois);
            } catch (RuntimeException) {
                $this->assertSame(1, ClotureMois::count());
            }
        }
    }

    public function test_les_droits_et_les_pages(): void
    {
        $personne = function (string $role, array $permissions): User {
            $user = User::factory()->create(['role' => 'comptable', 'status' => true]);
            $user->assignRole(Role::findOrCreate($role)->givePermissionTo($permissions));

            return $user;
        };
        $url = '/clotures-mensuelles/2026/12';

        $this->actingAs($personne('Aucun', []))->get('/clotures-mensuelles')->assertForbidden();

        $this->flushSession();
        $this->actingAs($personne('Cloture', ['cloturer-periode']));
        $this->get('/clotures-mensuelles?annee=2026')->assertOk()->assertSee('Décembre 2026')->assertSee('Provisoire');
        $this->get($url)->assertOk()->assertSee('Clore Décembre 2026');
        $this->post("{$url}/clore", ['note' => 'Contrôlé'])->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee('Clos')->assertSee('500,00')->assertSee('Contrôlé')->assertDontSee('Rouvrir');
        $this->post("{$url}/rouvrir", ['motif' => 'Essai refusé'])->assertForbidden();
        $this->get('/clotures-mensuelles/2027/2')->assertNotFound();

        $this->flushSession();
        $this->actingAs($personne('Reouverture', ['rouvrir-periode']));
        $this->post("{$url}/rouvrir", [])->assertSessionHasErrors('motif');
        $this->post("{$url}/rouvrir", ['motif' => 'Dépôt oublié'])->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee('Dépôt oublié')->assertDontSee('Clore Décembre');
    }

    private function depot(string $quand, float $montant): void
    {
        DB::table('transactions')->insert([
            'account_id' => $this->compte, 'user_id' => $this->agent->id, 'type' => 'dépôt', 'currency' => 'CDF',
            'amount' => $montant, 'balance_after' => 0, 'created_at' => $quand, 'updated_at' => $quand,
        ]);
    }
}
