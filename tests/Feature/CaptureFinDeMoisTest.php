<?php

namespace Tests\Feature;

use App\Models\Capture;
use App\Services\CaptureFinDeMoisService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CaptureFinDeMoisTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_une_seule_capture_le_soir_du_dernier_jour(): void
    {
        foreach (['2026-12-30 23:00:00', '2026-12-31 21:59:00'] as $trop_tot) {
            Carbon::setTestNow($trop_tot);
            $this->artisan('captures:fin-de-mois')->assertSuccessful();
        }
        $this->assertSame(0, Capture::count());

        foreach (['2026-12-31 22:00:00', '2026-12-31 23:00:00', '2027-01-01 00:10:00'] as $heure) {
            Carbon::setTestNow($heure);
            $this->artisan('captures:fin-de-mois')->assertSuccessful();
        }
        $capture = Capture::sole();
        $this->assertSame(['2026-12-31', 'Fin d\'année au 31/12/2026 (automatique)'], [$capture->date_situation->toDateString(), $capture->libelle]);
    }

    public function test_le_rattrapage_du_premier_s_arrete_des_qu_il_y_a_une_operation(): void
    {
        Carbon::setTestNow('2027-02-28 12:00:00');
        app(\App\Services\CaptureService::class)->prendre('À la main');

        Carbon::setTestNow('2027-04-01 06:00:00');
        $this->assertSame('2027-03-31', app(CaptureFinDeMoisService::class)->manquante()->toDateString());
        $user = \App\Models\User::factory()->create();
        $compte = DB::table('accounts')->insertGetId(['user_id' => $user->id, 'currency' => 'CDF', 'balance' => 0, 'type' => 'current']);
        $operation = DB::table('transactions')->insertGetId(['account_id' => $compte, 'user_id' => $user->id, 'type' => 'dépôt', 'currency' => 'CDF', 'amount' => 1, 'balance_after' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->artisan('captures:fin-de-mois')->assertFailed();
        $this->assertSame(1, Capture::count());

        DB::table('transactions')->where('id', $operation)->delete();
        $this->artisan('captures:fin-de-mois')->assertSuccessful();
        $this->assertSame('2027-03-31', Capture::latest('id')->first()->date_situation->toDateString());
        $this->assertNull(app(CaptureFinDeMoisService::class)->manquante());
    }

    public function test_l_adresse_de_sauvegarde_declenche_la_capture(): void
    {
        config(['sauvegarde.jeton_cron' => 'jeton-de-test']);
        $this->mock(\App\Services\AutomaticBackupService::class, function ($m) {
            $m->shouldReceive('estNecessaire')->andReturnFalse();
            $m->shouldReceive('ageDerniereHeures')->andReturn(1.0);
        });
        Carbon::setTestNow('2026-12-31 22:05:00');

        $this->get('/cron/sauvegarde/faux')->assertForbidden();
        $this->assertSame(0, Capture::count());
        $this->get('/cron/sauvegarde/jeton-de-test')->assertOk();
        $this->assertSame(1, Capture::count());
    }
}
