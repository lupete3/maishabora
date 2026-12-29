@php
    use App\Services\PayrollReportService as Paie;
    $afficher = fn ($valeur, $type) => match (true) {
        $valeur === null => '',
        $type === Paie::MONTANT => number_format($valeur, 2, ',', ' '),
        default => $valeur,
    };
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>{{ $rapport['titre'] }}</title>
    <style>
        @page { margin: 22px 22px 35px 22px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.5px; color: #222; line-height: 1.3; }
        .text-center { text-align: center; }
        .text-end { text-align: right; white-space: nowrap; }
        .filtres { margin: 6px 0 10px; padding: 6px 8px; background: #f8f9fa; border: 1px solid #e3e3e3; }
        .filtres span { margin-right: 14px; }
        .note { margin-top: 6px; font-size: 8px; color: #444; }
        .table { width: 100%; border-collapse: collapse; }
        .table th, .table td { border: 1px solid #bbb; padding: 4px; }
        .table th { background: #f1c206; color: #000; font-size: 7.5px; text-transform: uppercase; }
        .table tr { page-break-inside: avoid; }
        .total td { background: #fff4d6; font-weight: bold; }
        .signatures { width: 100%; margin-top: 18px; border-collapse: collapse; page-break-inside: avoid; }
        .signatures td { width: 33%; padding: 4px 10px 35px; }
        .footer { position: fixed; bottom: -22px; left: 0; right: 0; text-align: center; font-size: 7.5px; color: #777; border-top: 1px solid #eee; padding-top: 3px; }
    </style>
</head>
<body>
    <div class="footer">
        Généré le {{ now()->format('d/m/Y H:i') }} par {{ Auth::user()->name ?? 'Système' }} {{ Auth::user()->postnom ?? '' }} – {{ $company->name ?? config('app.name') }}
    </div>

    @include('partials.pdf-header', ['reportTitle' => $rapport['titre']])

    <div class="filtres">
        <span><strong>Paiements :</strong> {{ $rapport['periode'] }}</span>
        @if ($rapport['recherche'] !== '')<span><strong>Recherche :</strong> {{ $rapport['recherche'] }}</span>@endif
    </div>

    <table class="table">
        <thead>
            <tr>
                @foreach ($rapport['colonnes'] as [$libelle])
                    <th>{{ $libelle }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rapport['lignes'] as $ligne)
                <tr>
                    @foreach ($rapport['colonnes'] as $i => [, $type])
                        <td class="{{ ['montant' => 'text-end', 'entier' => 'text-center'][$type] ?? '' }}">{{ $afficher($ligne[$i], $type) }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($rapport['colonnes']) }}" class="text-center">Aucun salaire pour ces filtres.</td></tr>
            @endforelse
            @foreach ($rapport['totaux'] as $total)
                <tr class="total">
                    {{-- Le libellé occupe les colonnes jusqu'au premier montant. --}}
                    @php $premier = collect($rapport['colonnes'])->search(fn ($c) => $c[1] === Paie::MONTANT); @endphp
                    <td colspan="{{ $premier }}">{{ $total[1] }}</td>
                    @foreach ($rapport['colonnes'] as $i => [, $type])
                        @continue($i < $premier)
                        <td class="{{ $type === Paie::ENTIER ? 'text-center' : 'text-end' }}">{{ $afficher($total[$i], $type) }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="note">{{ $rapport['note'] }}</div>

    <table class="signatures">
        <tr>
            <td>Établi par :</td>
            <td>Visa Ressources Humaines :</td>
            <td>Visa Responsable Gérant :</td>
        </tr>
    </table>
</body>
</html>
