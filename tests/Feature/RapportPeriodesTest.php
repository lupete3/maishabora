<?php

namespace Tests\Feature;

use App\Services\ReportPeriodService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** /rapport-hebdomadaire : choix des deux périodes à comparer. */
class RapportPeriodesTest extends TestCase
{
    private ReportPeriodService $periods;

    private array $options;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('transactions', function (Blueprint $t) {
            $t->id();
            $t->timestamps();
        });
        DB::table('transactions')->insert(['created_at' => '2025-05-20 08:00:00']);

        $this->travelTo('2026-12-28 09:00:00'); // un lundi
        $this->periods = new ReportPeriodService;
        $this->options = $this->periods->options();
    }

    private function dates(array $query): array
    {
        $s = $this->periods->resolve($query, $this->options);

        return [
            $s['start']->toDateString(), $s['end']->toDateString(),
            $s['compare_start']?->toDateString(), $s['compare_end']?->toDateString(),
        ];
    }

    public function test_sans_choix_la_derniere_semaine_terminee_est_comparee_a_la_precedente(): void
    {
        $this->assertSame(['2026-12-19', '2026-12-25', '2026-12-12', '2026-12-18'], $this->dates([]));
    }

    public function test_semaine_mois_trimestre_et_annee(): void
    {
        $this->assertSame(['2026-12-05', '2026-12-11', '2026-10-03', '2026-10-09'],
            $this->dates(['type' => 'week', 'period' => '2026-12-05', 'compare' => '2026-10-03']));
        $this->assertSame(['2026-02-01', '2026-02-28', '2025-12-01', '2025-12-31'],
            $this->dates(['type' => 'month', 'period' => '2026-02', 'compare' => '2025-12']));
        $this->assertSame(['2026-10-01', '2026-12-31', '2025-10-01', '2025-12-31'],
            $this->dates(['type' => 'quarter', 'period' => '2026-T4', 'compare' => '2025-T4']));
        $this->assertSame(['2026-01-01', '2026-12-31', '2025-01-01', '2025-12-31'],
            $this->dates(['type' => 'year', 'period' => '2026']));
    }

    public function test_dates_personnalisees_et_anciens_liens(): void
    {
        $this->assertSame(['2026-12-01', '2026-12-10', '2025-12-01', '2025-12-10'], $this->dates([
            'type' => 'custom', 'start_date' => '2026-12-01', 'end_date' => '2026-12-10',
            'compare_start_date' => '2025-12-01', 'compare_end_date' => '2025-12-10',
        ]));
        $this->assertSame(['2026-09-12', '2026-09-18', null, null],
            $this->dates(['start_date' => '2026-09-12', 'end_date' => '2026-09-18']));
    }

    public function test_une_periode_inconnue_prend_la_valeur_par_defaut(): void
    {
        $this->assertSame(['2026-10-01', '2026-12-31', '2026-07-01', '2026-09-30'],
            $this->dates(['type' => 'quarter', 'period' => 'abc', 'compare' => '1890-T9']));
    }

    public function test_les_listes_couvrent_les_donnees_et_signalent_la_periode_en_cours(): void
    {
        $this->assertSame([2026 => 'Année 2026 (en cours)', 2025 => 'Année 2025', 2024 => 'Année 2024'], $this->options['year']);
        $this->assertSame('Du 26/12/2026 au 01/01/2027 (en cours)', reset($this->options['week']));
        $this->assertSame('2025-T1', array_key_last($this->options['quarter']));
    }
}
