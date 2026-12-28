@php
    use App\Models\CaptureReleve;
    use App\Services\CaptureService;
    use App\Support\CaptureRapport;
    use App\Support\CaptureResume;

    $n = fn ($v, int $d = 2) => CaptureRapport::nombre($v === null ? null : (float) $v, $d);
    $numero = 0;
    $logo = public_path('assets/img/logo.jpg');
    $couleurs = ['success' => '#2e7d32', 'warning' => '#b26a00', 'danger' => '#c62828'];
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $capture->libelle }}</title>
    <style>
        @page { margin: 28px 30px 42px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8.5px; color: #263238; line-height: 1.35; margin: 0; }
        h1 { font-size: 16px; margin: 10px 0 2px; }
        h2 { font-size: 11px; margin: 0 0 2px; color: #8a5a00; }
        p { margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        .aide { color: #5b6778; margin-bottom: 4px; }
        .entete td { vertical-align: middle; }
        .entete { border-bottom: 2px solid #ed8d0f; }
        .bloc { border: 1px solid #d7dee8; border-left: 3px solid #ed8d0f; padding: 8px 10px; margin-top: 10px; }
        .entier { page-break-inside: avoid; }
        .donnees th { background: #f1f4f8; text-align: left; padding: 3px 5px; }
        .donnees td { border-bottom: 1px solid #e6ebf1; padding: 3px 5px; }
        .donnees tr { page-break-inside: avoid; }
        .donnees .d { text-align: right; white-space: nowrap; }
        .cartes { table-layout: fixed; border-spacing: 5px; border-collapse: separate; }
        .cartes td { border: 1px solid #d7dee8; padding: 7px; vertical-align: top; }
        .valeur { font-size: 13px; font-weight: bold; margin: 3px 0; }
        .signal { color: #fff; padding: 1px 5px; font-size: 7.5px; font-weight: bold; }
        .barre td { text-decoration: line-through; color: #8a94a3; }
        .petit { font-size: 7.5px; }
        .pied { position: fixed; bottom: -28px; left: 0; right: 0; font-size: 7px; color: #5b6778; border-top: 1px solid #d7dee8; padding-top: 3px; }
        .page:after { content: counter(page); }
        .annexe { page-break-before: always; }
    </style>
</head>
<body>
<div class="pied">Capture n° {{ $capture->id }}, situation au {{ $capture->date_situation->format('d/m/Y') }}, règles de calcul version {{ $capture->version_regles }}. Page <span class="page"></span></div>

<table class="entete">
    <tr>
        @if (is_file($logo))<td style="width: 60px"><img src="data:image/jpeg;base64,{{ base64_encode(file_get_contents($logo)) }}" style="width: 50px" alt=""></td>@endif
        <td>
            <strong style="font-size: 11px">{{ $company?->name ?? config('app.name') }}</strong>
            @if ($company?->address)<div class="aide">{{ $company->address }}</div>@endif
        </td>
    </tr>
</table>

<h1>{{ $capture->libelle }}</h1>
<p class="aide">
    Prise le {{ $capture->prise_a->format('d/m/Y à H:i') }}@if ($capture->prise_par_nom) par {{ $capture->prise_par_nom }}@endif.
    @if ($capture->taux_usd_cdf) Taux enregistré dans l'application : 1 USD = {{ $n($capture->taux_usd_cdf) }} CDF ({{ $capture->taux_date?->format('d/m/Y') }}).@endif
    Les francs et les dollars ne sont jamais additionnés.
    @if ($reference) Comparée à « {{ $reference->libelle }} » du {{ $reference->date_situation->format('d/m/Y') }}.@endif
</p>

@foreach ($resumes as $devise => $cartes)
    <div class="bloc entier">
        <h2>{{ ++$numero }}. L'essentiel en {{ $devise === 'CDF' ? 'francs congolais (CDF)' : 'dollars (USD)' }}</h2>
        <table class="cartes">
            @foreach (array_chunk($cartes, 3) as $rangee)
                <tr>
                    @foreach ($rangee as $carte)
                        <td>
                            <div class="aide">{{ $carte['titre'] }}</div>
                            <div class="valeur">{{ $carte['valeur'] }}</div>
                            @if ($carte['signal'] !== 'info')<div style="margin-bottom: 3px"><span class="signal" style="background: {{ $couleurs[$carte['signal']] }}">{{ CaptureResume::SIGNAUX[$carte['signal']] }}</span></div>@endif
                            <p>{{ $carte['phrase'] }}</p>
                            @if ($carte['evolution'])<p class="aide">{{ $carte['evolution'] }}</p>@endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </table>
    </div>
@endforeach
<div class="bloc entier petit">
    <h2>D'où viennent les signaux vert, orange et rouge ?</h2>
    @include('captures._seuils')
</div>

@foreach ($blocs as $bloc)
    <div class="bloc entier">
        <h2>{{ ++$numero }}. {{ $bloc['titre'] }}</h2>
        <p class="aide">{{ $bloc['aide'] }}</p>
        @if ($bloc['lignes'])
            <table class="donnees">
                <tr>
                    <th>Indicateur</th>
                    @foreach (CaptureService::DEVISES as $devise)
                        <th class="d">{{ $devise }}</th>
                        @if ($reference)<th class="d">Évolution {{ $devise }}</th>@endif
                    @endforeach
                </tr>
                @foreach ($bloc['lignes'] as $ligne)
                    <tr>
                        <td>{{ $ligne['nom'] }}</td>
                        @foreach ($ligne['cellules'] as $cellule)
                            <td class="d">{{ $cellule['valeur'] }}</td>
                            @if ($reference)<td class="d">{{ $cellule['evolution'] }}</td>@endif
                        @endforeach
                    </tr>
                @endforeach
            </table>
        @endif
        @if ($bloc['nombres'])
            <p style="margin-top: 5px">
                @foreach ($bloc['nombres'] as $nombre)
                    {{ $nombre['nom'] }} : <strong>{{ $nombre['valeur'] }}</strong>@if ($reference) ({{ $nombre['evolution'] }})@endif{{ $loop->last ? '' : ' ; ' }}
                @endforeach
            </p>
        @endif
    </div>
@endforeach
<p class="aide petit" style="margin-top: 5px">« — » : chiffre absent de cette capture ou impossible à calculer.</p>

<div class="bloc annexe">
    <h2>{{ ++$numero }}. Montants constatés</h2>
    <p class="aide">Argent réellement compté et soldes des banques, notés à la main. Une ligne barrée a été annulée.</p>
    <table class="donnees">
        @forelse ($releves as $r)
            <tr @class(['barre' => $r->annule_a])>
                <td>{{ CaptureReleve::NATURES[$r->nature] ?? $r->nature }}</td>
                <td>{{ $r->libelle }}@if ($r->note) ({{ $r->note }})@endif</td>
                <td class="d">{{ $n($r->montant) }} {{ $r->devise }}</td>
                <td>{{ $r->saisi_par_nom }}, {{ $r->saisi_a->format('d/m/Y H:i') }}</td>
            </tr>
        @empty
            <tr><td>Aucun montant noté.</td></tr>
        @endforelse
    </table>
</div>

@foreach ($groupesCaisses as $groupe => $lignes)
    <div class="bloc">
        <h2>{{ ++$numero }}. {{ $groupe }}</h2>
        <table class="donnees">
            <tr><th>Nom</th><th>Devise</th><th class="d">Solde</th><th class="d">Écart enregistré</th></tr>
            @forelse ($lignes as $c)
                <tr><td>{{ $c->nom }}</td><td>{{ $c->devise }}</td><td class="d">{{ $n($c->solde) }}</td><td class="d">{{ $n($c->ecart) }}</td></tr>
            @empty
                <tr><td colspan="4">Aucune ligne.</td></tr>
            @endforelse
        </table>
    </div>
@endforeach

@foreach (CaptureService::DEVISES as $devise)
    <div class="bloc">
        <h2>{{ ++$numero }}. Par agent, en {{ $devise }}</h2>
        <table class="donnees">
            <tr><th>Agent</th><th class="d">Argent prêté</th><th class="d">dont retard de plus de 30 jours</th><th class="d">Dépôts</th><th class="d">Collecte de l'année</th></tr>
            @forelse ($agents as $agent)
                <tr>
                    <td>{{ $agent['nom'] }}</td>
                    @foreach (['encours', 'risque_30', 'depots_dus', 'collecte_totale'] as $code)
                        <td class="d">{{ $n($agent['valeurs']["{$code}|{$devise}"] ?? 0) }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="5">Aucun chiffre par agent.</td></tr>
            @endforelse
        </table>
    </div>
@endforeach
</body>
</html>
