<?php

namespace Tests\Feature;

use App\Exports\PayrollExport;
use App\Livewire\PayrollComponent;
use App\Models\User;
use App\Services\PayrollReportService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Maatwebsite\Excel\Excel as Format;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * /paie-salarie : exports « masse salariale » et « salaires versés » selon les filtres de l'historique.
 * Base SQLite en mémoire, « aujourd'hui » = 29/12/2026.
 */
class ExportPaieTest extends TestCase
{
    private bool $autorise = true;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Carbon::setTestNow('2026-12-29 12:00:00');

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('code')->nullable();
            $t->string('name');
            $t->string('postnom')->nullable();
            $t->string('prenom')->nullable();
            $t->string('profession')->nullable();
            $t->string('role')->default('membre');
            $t->boolean('status')->default(true);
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
        foreach (['2025_09_13_205658_create_salaries_table', '2025_09_13_205813_create_payrolls_table',
            '2026_04_18_104959_add_agent_id_to_payrolls_table', '2026_04_18_110828_add_retenu_rate_to_payrolls_table',
            '2025_06_29_094036_create_permission_tables'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        DB::table('users')->insert([
            ['id' => 1, 'code' => '0001', 'name' => 'Admin', 'postnom' => null, 'profession' => null, 'role' => 'admin'],
            ['id' => 2, 'code' => '0002', 'name' => 'Caisse', 'postnom' => 'Un', 'profession' => null, 'role' => 'caissier'],
            ['id' => 10, 'code' => '0010', 'name' => 'Amani', 'postnom' => 'Bisimwa', 'profession' => 'Comptable', 'role' => 'membre'],
            ['id' => 11, 'code' => '0011', 'name' => '=Furaha', 'postnom' => 'Cikuru', 'profession' => 'Agent', 'role' => 'membre'],
            ['id' => 12, 'code' => '0012', 'name' => 'Neema', 'postnom' => 'Baraka', 'profession' => null, 'role' => 'membre'],
        ]);
        DB::table('salaries')->insert([
            ['user_id' => 10, 'currency' => 'USD', 'amount' => 300],
            ['user_id' => 11, 'currency' => 'CDF', 'amount' => 500000],
            ['user_id' => 12, 'currency' => 'USD', 'amount' => 200],
        ]);
        $paie = fn ($user, $devise, $montant, $taux, $statut, $date) => [
            'user_id' => $user, 'agent_id' => 2, 'currency' => $devise, 'amount' => $montant, 'retenu_rate' => $taux,
            'status' => $statut, 'period' => substr($date, 0, 7), 'created_at' => $date, 'updated_at' => $date,
        ];
        DB::table('payrolls')->insert([
            $paie(10, 'USD', 300, 10, 'paid', '2026-12-29 09:00:00'),
            $paie(11, 'CDF', 500000, 5, 'paid', '2026-12-10 09:00:00'),
            $paie(10, 'USD', 300, 10, 'cancelled', '2026-12-09 09:00:00'),
            $paie(10, 'USD', 280, 10, 'paid', '2026-11-30 23:30:00'),
        ]);

        View::share('company', null);
        Gate::before(fn () => $this->autorise ? true : null);
        $this->actingAs(User::find(1));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function service(): PayrollReportService
    {
        return app(PayrollReportService::class);
    }

    public function test_listing_du_mois_sans_annules_avec_total_par_devise(): void
    {
        $r = $this->service()->listing(['type' => 'month']);

        $this->assertSame('Du 01/12/2026 au 31/12/2026', $r['periode']);
        $this->assertSame([
            [1, '29/12/2026 09:00', '0010', 'Amani Bisimwa', 'Caisse Un', '2026-12', 'USD', 300.0, 10.0, 30.0, 270.0],
            [2, '10/12/2026 09:00', '0011', '=Furaha Cikuru', 'Caisse Un', '2026-12', 'CDF', 500000.0, 5.0, 25000.0, 475000.0],
        ], $r['lignes']);
        $this->assertSame(['CDF', 500000.0, 25000.0, 475000.0], [$r['totaux'][0][6], $r['totaux'][0][7], $r['totaux'][0][9], $r['totaux'][0][10]]);
        $this->assertSame(['USD', 300.0, 30.0, 270.0], [$r['totaux'][1][6], $r['totaux'][1][7], $r['totaux'][1][9], $r['totaux'][1][10]]);
    }

    public function test_masse_salariale_garde_les_agents_non_payes_et_les_salaires_supprimes(): void
    {
        DB::table('salaries')->where('user_id', 11)->delete();
        $r = $this->service()->masseSalariale(['type' => 'month']);

        $this->assertSame([
            [1, '0011', '=Furaha Cikuru', 'Agent', 'CDF', 0.0, 1, 500000.0, 25000.0, 475000.0],
            [2, '0010', 'Amani Bisimwa', 'Comptable', 'USD', 300.0, 1, 300.0, 30.0, 270.0],
            [3, '0012', 'Neema Baraka', '—', 'USD', 200.0, 0, 0.0, 0.0, 0.0],
        ], $r['lignes']);
        $this->assertSame([500.0, 1, 300.0, 30.0, 270.0], array_slice($r['totaux'][1], 5));
    }

    public function test_periodes_et_recherche(): void
    {
        $nb = fn (array $f) => count($this->service()->listing($f)['lignes']);

        $this->assertSame(1, $nb(['type' => 'day']));
        $this->assertSame(1, $nb(['type' => 'week']));
        $this->assertSame(1, $nb(['type' => 'range', 'debut' => '2026-11-01', 'fin' => '2026-11-30']));
        $this->assertSame(3, $nb(['type' => 'range']));
        $this->assertSame('Toutes les dates', $this->service()->periode(['type' => 'range']));
        $this->assertSame(1, $nb(['type' => 'month', 'recherche' => 'bisimwa amani']));
        $this->assertSame(1, $nb(['type' => 'month', 'recherche' => '0011']));
        $this->assertCount(1, $this->service()->masseSalariale(['type' => 'month', 'recherche' => 'neema'])['lignes']);
    }

    public function test_fichier_excel_nombres_et_texte(): void
    {
        $chemin = tempnam(sys_get_temp_dir(), 'paie') . '.xlsx';
        file_put_contents($chemin, Excel::raw(new PayrollExport($this->service()->listing(['type' => 'month'])), Format::XLSX));
        Cell::setValueBinder(new DefaultValueBinder()); // sinon la relecture reprend le lecteur de l'export
        $f = IOFactory::load($chemin)->getActiveSheet();
        unlink($chemin);

        $this->assertSame('Date de paiement', $f->getCell('B5')->getValue());
        $this->assertSame('0010', $f->getCell('C6')->getValue());
        $this->assertSame('=Furaha Cikuru', $f->getCell('D7')->getValue());
        $this->assertSame('s', $f->getCell('D7')->getDataType());
        $this->assertEquals(270, $f->getCell('K6')->getValue());
        $this->assertSame('n', $f->getCell('K6')->getDataType());
        $this->assertStringStartsWith('TOTAL CDF', $f->getCell('B8')->getValue());
    }

    public function test_l_ecran_exporte_selon_ses_filtres_et_journalise(): void
    {
        $c = Livewire::test(PayrollComponent::class)
            ->set('searchHistory', 'Amani')
            ->assertSee('0010')
            ->assertSet('results', []);

        foreach (['masse' => 'masse-salariale_', 'listing' => 'salaires-verses_'] as $type => $nom) {
            $c->call('exporter', $type, 'excel')->assertFileDownloaded("{$nom}2026-12-29_120000.xlsx");
            $c->call('exporter', $type, 'pdf')->assertFileDownloaded("{$nom}2026-12-29_120000.pdf");
        }

        $this->assertSame(4, DB::table('user_logs')->where('action', 'export_paie')->count());
    }

    public function test_export_refuse_sans_permission_ou_type_inconnu(): void
    {
        $c = Livewire::test(PayrollComponent::class);
        $c->call('exporter', 'autre', 'excel')->assertStatus(404);

        $this->autorise = false;
        Livewire::test(PayrollComponent::class)->call('exporter', 'masse', 'excel')->assertForbidden();
        $this->assertSame(0, DB::table('user_logs')->count());
    }
}
