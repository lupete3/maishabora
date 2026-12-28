@extends('layouts.backend')

@section('title', $title)

@section('content')
@php
    $money = fn ($value, $currency) => number_format((float) $value, $currency === 'CDF' ? 0 : 2, ',', ' ') . ' ' . $currency;
    $count = fn ($value) => number_format((int) $value, 0, ',', ' ');
    $variation = function ($value) {
        if ($value === null) {
            return 'N/A';
        }

        return ($value > 0 ? '+' : '') . number_format((float) $value, 1, ',', ' ') . ' %';
    };
    // Vert : évolution favorable. $inverse pour les charges, retraits et retards, où une hausse est défavorable.
    $trend = function ($value, bool $inverse = false) {
        if ($value === null || (float) $value === 0.0) {
            return 'text-muted';
        }

        return ((float) $value > 0) !== $inverse ? 'text-success' : 'text-danger';
    };
    $total = fn (array $amounts) => $amounts['CDF'] + $amounts['USD'];
    $current = $report['current'];
    $previous = $report['previous'];
    $vars = $report['variations'];
    $products = $current['profitability']['products'];
    $previousProducts = $previous['profitability']['products'];

    // Sections à deux devises. Ligne : libellé, période comparée, période analysée, variation, options.
    $sections = [
        '2. Ventes des carnets et commissions' => [
            ['Nombre de carnets vendus', $previous['membership_cards']['count'], $current['membership_cards']['count'], $vars['membership_cards_count'], 'count' => true],
            ['Montant des carnets vendus - compte 97', $previous['membership_cards']['price_total'], $current['membership_cards']['price_total'], $vars['membership_cards_price_total']],
            ['Retenu mise - compte 195', $previous['retenu_mise'], $current['retenu_mise'], $vars['retenu_mise']],
        ],
        '3. Situation des dépôts et retraits des membres' => [
            ['Dépôts', $previous['deposits_withdrawals']['deposits'], $current['deposits_withdrawals']['deposits'], $vars['deposits']],
            ['Retraits', $previous['deposits_withdrawals']['withdrawals'], $current['deposits_withdrawals']['withdrawals'], $vars['withdrawals'], 'inverse' => true],
            ['Reste', $previous['deposits_withdrawals']['net'], $current['deposits_withdrawals']['net'], $vars['net'], 'class' => 'table-light fw-bold'],
        ],
        '4. Situation des crédits' => [
            ['Nombre de crédits octroyés', $previous['granted_credits']['count'], $current['granted_credits']['count'], $vars['granted_credits_count'], 'count' => true],
            ['Crédits octroyés', $previous['granted_credits']['amount_total'], $current['granted_credits']['amount_total'], $vars['granted_credits']],
            ['Frais dossiers crédits', $previous['granted_credits']['fees_total'], $current['granted_credits']['fees_total'], $vars['credit_fees']],
            ['Mutuelle crédit', $previous['granted_credits']['mutuelle_total'], $current['granted_credits']['mutuelle_total'], $vars['mutuelle_credit']],
            ['Crédits en retard en fin de période', $previous['overdue_credits']['count'], $current['overdue_credits']['count'], $vars['overdue_credits'], 'count' => true, 'inverse' => true],
            ['Retards supérieurs à 30 jours', $previous['overdue_credits']['over_30_count'], $current['overdue_credits']['over_30_count'], $vars['overdue_credits_over_30'], 'count' => true, 'inverse' => true],
        ],
        '5. Remboursements, adhésions et charges' => [
            ['Remboursements crédits', $previous['repayments']['paid_total'], $current['repayments']['paid_total'], $vars['repayments']],
            ['Commission adhésion membre - compte 951', $previous['adhesion_member'], $current['adhesion_member'], $vars['adhesion_member']],
            ['Charges - compte 452', $previous['charges'], $current['charges'], $vars['charges'], 'inverse' => true],
        ],
        '6. Situation du bénéfice' => [
            ['Montant des carnets vendus - compte 97', $previousProducts['membership_cards'], $products['membership_cards'], $vars['membership_cards_price_total']],
            ['Retenu mise - compte 195', $previousProducts['retenu_mise'], $products['retenu_mise'], $vars['retenu_mise']],
            ['Mutuelle crédit', $previousProducts['mutuelle_credit'], $products['mutuelle_credit'], $vars['mutuelle_credit']],
            ['Frais dossiers crédits', $previousProducts['credit_fees'], $products['credit_fees'], $vars['credit_fees']],
            ['Commission adhésion membre - compte 951', $previousProducts['adhesion_member'], $products['adhesion_member'], $vars['adhesion_member']],
            ['Intérêts crédits - compte 95', $previousProducts['interet_credit'], $products['interet_credit'], $vars['interet_credit']],
            ['Pénalités de retard - compte 472', $previousProducts['penalites'], $products['penalites'], $vars['penalites']],
            ['Total produits', $previous['profitability']['products_total'], $current['profitability']['products_total'], $vars['profitability_products'], 'class' => 'table-light fw-bold'],
            ['Charges - compte 452', $previous['profitability']['charges_total'], $current['profitability']['charges_total'], $vars['profitability_charges'], 'inverse' => true],
            ['Bénéfice net', $previous['profitability']['net_profit'], $current['profitability']['net_profit'], $vars['profitability_net_profit'], 'class' => 'table-primary fw-bold'],
        ],
    ];

    $pdfQuery = $selection['type'] === 'custom'
        ? [
            'type' => 'custom',
            'start_date' => $selection['start']->toDateString(),
            'end_date' => $selection['end']->toDateString(),
            'compare_start_date' => $report['comparison_period']['start']->toDateString(),
            'compare_end_date' => $report['comparison_period']['end']->toDateString(),
        ]
        : ['type' => $selection['type'], 'period' => $selection['period'], 'compare' => $selection['compare']];
@endphp

<div class="container-xxl flex-grow-1 container-p-y">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h4 class="mb-1">{{ $title }} global</h4>
            <div><span class="text-muted">Période analysée :</span> <strong>{{ $report['period']['label'] }}</strong></div>
            <div><span class="text-muted">Comparée à :</span> <strong>{{ $report['comparison_period']['label'] }}</strong></div>
        </div>
        <a href="{{ route('reports.weekly-management.export-pdf', $pdfQuery) }}" target="_blank" class="btn btn-danger">
            <i class="bx bx-file"></i> Exporter PDF
        </a>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger">
            @foreach (array_unique($errors->all()) as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('reports.weekly-management') }}" class="row g-3 align-items-end" id="report-period-form">
                <div class="col-md-2">
                    <label class="form-label" for="report-type">Comparer par</label>
                    <select name="type" id="report-type" class="form-select">
                        @foreach ($periodTypes as $value => $label)
                            <option value="{{ $value }}" @selected($selection['type'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                @foreach ($periodOptions as $type => $choices)
                    @foreach (['period' => 'Période analysée', 'compare' => 'Comparer à'] as $field => $label)
                        <div class="col-md-4 {{ $selection['type'] === $type ? '' : 'd-none' }}" data-period-type="{{ $type }}">
                            <label class="form-label" for="{{ $field }}-{{ $type }}">{{ $label }}</label>
                            {{-- Sans choix fait, on propose la période en cours et celle d'avant. --}}
                            <select name="{{ $field }}" id="{{ $field }}-{{ $type }}" class="form-select" @disabled($selection['type'] !== $type)>
                                @foreach ($choices as $key => $choice)
                                    <option value="{{ $key }}" @selected($selection['type'] === $type ? $selection[$field] === (string) $key : $loop->index === ($field === 'compare' ? 1 : 0))>{{ $choice }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                @endforeach

                @php $custom = $selection['type'] === 'custom'; @endphp
                @foreach ([
                    'start_date' => ['Analysée : du', $report['period']['start']],
                    'end_date' => ['au', $report['period']['end']],
                    'compare_start_date' => ['Comparée à : du', $report['comparison_period']['start']],
                    'compare_end_date' => ['au', $report['comparison_period']['end']],
                ] as $field => [$label, $date])
                    <div class="col-6 col-md-2 {{ $custom ? '' : 'd-none' }}" data-period-type="custom">
                        <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                        <input type="date" name="{{ $field }}" id="{{ $field }}" value="{{ $date->toDateString() }}" class="form-control" required @disabled(! $custom)>
                    </div>
                @endforeach

                <div class="col-md-2">
                    <button class="btn btn-primary w-100" type="submit">
                        <i class="bx bx-filter"></i> Comparer
                    </button>
                </div>
            </form>
        </div>
    </div>

    @foreach ($report['warnings'] as $warning)
        <div class="alert alert-warning">{{ $warning }}</div>
    @endforeach

    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted small">Nouveaux clients</div>
                    <h3 class="mb-1">{{ $count($current['new_clients']['total']) }}</h3>
                    <div class="small">Période comparée : {{ $count($previous['new_clients']['total']) }} <strong class="{{ $trend($vars['new_clients_total']) }}">({{ $variation($vars['new_clients_total']) }})</strong></div>
                    <div class="small">Objectif : {{ $current['new_clients']['target_rate'] }} %</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted small">Carnets vendus</div>
                    <h3 class="mb-1">{{ $count($total($current['membership_cards']['count'])) }}</h3>
                    <div class="small">Période comparée : {{ $count($total($previous['membership_cards']['count'])) }}</div>
                    <div class="small">{{ $money($current['membership_cards']['price_total']['CDF'], 'CDF') }} | {{ $money($current['membership_cards']['price_total']['USD'], 'USD') }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted small">Crédits octroyés</div>
                    <h3 class="mb-1">{{ $count($total($current['granted_credits']['count'])) }}</h3>
                    <div class="small">Période comparée : {{ $count($total($previous['granted_credits']['count'])) }}</div>
                    <div class="small">{{ $money($current['granted_credits']['amount_total']['CDF'], 'CDF') }} | {{ $money($current['granted_credits']['amount_total']['USD'], 'USD') }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted small">Crédits en retard</div>
                    <h3 class="mb-1">{{ $count($total($current['overdue_credits']['count'])) }}</h3>
                    <div class="small">Période comparée : {{ $count($total($previous['overdue_credits']['count'])) }}</div>
                    <div class="small">&gt; 30 jours : {{ $count($total($current['overdue_credits']['over_30_count'])) }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header fw-bold">1. Effectif nouveaux clients</div>
        <div class="table-responsive">
            <table class="table table-bordered mb-0">
                <thead><tr><th>Période</th><th>Hommes</th><th>Femmes</th><th>Total</th><th>Objectif</th><th>Objectif en %</th></tr></thead>
                <tbody>
                    @foreach ([[$report['comparison_period'], $previous], [$report['period'], $current]] as [$period, $data])
                        <tr><td>{{ $period['label'] }}</td><td>{{ $data['new_clients']['men'] }}</td><td>{{ $data['new_clients']['women'] }}</td><td>{{ $data['new_clients']['total'] }}</td><td>{{ $data['new_clients']['target'] }}</td><td>{{ $data['new_clients']['target_rate'] }} %</td></tr>
                    @endforeach
                    <tr class="table-light fw-bold">
                        <td>Évolution</td>
                        @foreach (['new_clients_men', 'new_clients_women', 'new_clients_total'] as $key)
                            <td class="{{ $trend($vars[$key]) }}">{{ $variation($vars[$key]) }}</td>
                        @endforeach
                        <td colspan="2"></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    @foreach ($sections as $heading => $rows)
        <div class="card mb-4">
            <div class="card-header fw-bold">{{ $heading }}</div>
            <div class="table-responsive">
                <table class="table table-bordered mb-0">
                    <thead>
                        <tr>
                            <th rowspan="2" class="align-middle">Indicateur</th>
                            <th colspan="3" class="text-center">CDF</th>
                            <th colspan="3" class="text-center">USD</th>
                        </tr>
                        <tr>
                            @foreach (['CDF', 'USD'] as $currency)
                                <th class="text-end">Comparée</th><th class="text-end">Analysée</th><th class="text-end">Évolution</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr class="{{ $row['class'] ?? '' }}">
                                <td>{{ $row[0] }}</td>
                                @foreach (['CDF', 'USD'] as $currency)
                                    @foreach ([$row[1], $row[2]] as $amounts)
                                        <td class="text-end text-nowrap">{{ ($row['count'] ?? false) ? $count($amounts[$currency]) : $money($amounts[$currency], $currency) }}</td>
                                    @endforeach
                                    <td class="text-end text-nowrap fw-bold {{ $trend($row[3][$currency], $row['inverse'] ?? false) }}">{{ $variation($row[3][$currency]) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach

    <p class="text-muted small mb-0">
        Vert : évolution favorable. Rouge : évolution défavorable (une hausse des charges, des retraits ou des retards est en rouge).
        N/A : pas de pourcentage possible, car la période de comparaison est à zéro.
    </p>
</div>
@endsection

@push('scripts')
<script>
    // N'affiche et n'envoie que les champs du type de période choisi.
    (function () {
        const type = document.getElementById('report-type');
        const groups = document.querySelectorAll('#report-period-form [data-period-type]');
        const refresh = () => groups.forEach((group) => {
            const active = group.dataset.periodType === type.value;
            group.classList.toggle('d-none', !active);
            group.querySelectorAll('select, input').forEach((field) => { field.disabled = !active; });
        });
        type.addEventListener('change', refresh);
        refresh();
    })();
</script>
@endpush
