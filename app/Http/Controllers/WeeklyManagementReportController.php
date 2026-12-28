<?php

namespace App\Http\Controllers;

use App\Models\CompanyInformation;
use App\Services\ReportPeriodService;
use App\Services\WeeklyManagementReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class WeeklyManagementReportController extends Controller
{
    private const TITLES = [
        'week' => 'Rapport hebdomadaire',
        'month' => 'Rapport mensuel',
        'quarter' => 'Rapport trimestriel',
        'year' => 'Rapport annuel',
        'custom' => 'Rapport de gestion',
    ];

    private const FILENAMES = [
        'week' => 'rapport-hebdomadaire',
        'month' => 'rapport-mensuel',
        'quarter' => 'rapport-trimestriel',
        'year' => 'rapport-annuel',
        'custom' => 'rapport-periode',
    ];

    public function index(Request $request, WeeklyManagementReportService $service, ReportPeriodService $periods)
    {
        $options = $periods->options();
        [$selection, $report] = $this->report($request, $service, $periods, $options);

        return view('reports.weekly-management', [
            'report' => $report,
            'selection' => $selection,
            'periodTypes' => ReportPeriodService::TYPES,
            'periodOptions' => $options,
            'title' => self::TITLES[$selection['type']],
        ]);
    }

    public function exportPdf(Request $request, WeeklyManagementReportService $service, ReportPeriodService $periods)
    {
        [$selection, $report] = $this->report($request, $service, $periods, $periods->options());

        $pdf = Pdf::loadView('pdf.weekly-management-report', [
            'report' => $report,
            'title' => self::TITLES[$selection['type']],
            'company' => CompanyInformation::first(),
        ])->setPaper('A4', 'landscape');

        $filename = self::FILENAMES[$selection['type']] . '-' .
            $report['period']['start']->format('Ymd') . '-' .
            $report['period']['end']->format('Ymd') . '.pdf';

        return $pdf->stream($filename);
    }

    /** Périodes choisies et rapport correspondant. */
    private function report(Request $request, WeeklyManagementReportService $service, ReportPeriodService $periods, array $options): array
    {
        $query = $request->validate([
            'type' => 'nullable|string',
            'period' => 'nullable|string',
            'compare' => 'nullable|string',
            'start_date' => 'nullable|date_format:Y-m-d|required_if:type,custom',
            'end_date' => 'nullable|date_format:Y-m-d|required_if:type,custom|after_or_equal:start_date',
            'compare_start_date' => 'nullable|date_format:Y-m-d|required_with:compare_end_date',
            'compare_end_date' => 'nullable|date_format:Y-m-d|required_with:compare_start_date|after_or_equal:compare_start_date',
        ], [
            'required_if' => 'Indiquez les deux dates de la période analysée.',
            'required_with' => 'Indiquez les deux dates de la période de comparaison, ou laissez les deux vides.',
            'after_or_equal' => 'La date de fin doit venir après la date de début.',
            'date_format' => 'Une des dates n\'est pas valide.',
        ]);

        $selection = $periods->resolve($query, $options);
        $report = $service->build(
            $selection['start']->toDateString(),
            $selection['end']->toDateString(),
            $selection['compare_start']?->toDateString(),
            $selection['compare_end']?->toDateString()
        );

        // « Trimestre 4 2026 (du 01/10/2026 au 31/12/2026) »
        foreach (['period' => 'name', 'comparison_period' => 'compare_name'] as $key => $name) {
            $report[$key]['name'] = $selection[$name];
            if ($selection[$name]) {
                $report[$key]['label'] = $selection[$name] . ' (' . lcfirst($report[$key]['label']) . ')';
            }
        }

        return [$selection, $report];
    }
}
