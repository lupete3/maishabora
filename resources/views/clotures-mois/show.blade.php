@extends('layouts.backend')

@php
    use App\Services\CaptureService;
    use App\Services\ClotureMoisService;
    use App\Services\FluxService;
    use App\Support\CaptureRapport;

    $nom = ucfirst($debut->locale('fr')->isoFormat('MMMM YYYY'));
    $couleurs = ['ouvert' => 'secondary', 'provisoire' => 'warning', 'clos' => 'success'];
    $indicateurs = array_intersect_key(CaptureService::ACTIVITE, array_flip(FluxService::additifs()));
    $n = fn ($v, $unite) => CaptureRapport::nombre((float) $v, $unite === 'montant' ? 2 : 0);
@endphp

@section('title', 'Clôture de ' . $nom)

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    <a href="{{ route('clotures-mois.index', ['annee' => $debut->year]) }}" class="small"><i class="bx bx-arrow-back"></i> Exercice {{ $debut->year }}</a>
    <h4 class="mt-1">{{ $nom }} <span class="badge bg-{{ $couleurs[$statut] }}">{{ ClotureMoisService::STATUTS[$statut] }}</span></h4>

    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if (session('error') || $errors->any())
        <div class="alert alert-warning">{{ session('error') ?: $errors->first() }}</div>
    @endif

    @if ($ecarts)
        <div class="alert alert-danger">
            <strong>Des opérations de ce mois ont changé après la clôture.</strong> Les chiffres clos restent ceux du tableau ci-dessous.
            <ul class="mb-0 mt-1">
                @foreach ($ecarts as $cle => $e)
                    @php([$code, $devise] = explode('|', $cle))
                    <li>{{ $indicateurs[$code][0] ?? $code }} : {{ $n($e['clos'], $indicateurs[$code][1] ?? 'montant') }} à la clôture, {{ $n($e['actuel'], $indicateurs[$code][1] ?? 'montant') }} {{ $devise }} aujourd'hui</li>
                @endforeach
            </ul>
        </div>
    @endif
    @if ($manquants)
        <div class="alert alert-info">{{ $manquants }} jour(s) de ce mois ne sont pas encore calculés : les totaux affichés sont incomplets. Le calcul est automatique ; la clôture le termine aussi.</div>
    @endif

    <section class="card mb-4">
        <div class="card-header pb-2">
            <h5 class="mb-1">1. Activité du mois</h5>
            <p class="small text-muted mb-0">{{ $cloture ? 'Chiffres figés à la clôture.' : 'Chiffres provisoires, recalculés chaque nuit pour les derniers jours.' }}</p>
        </div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead class="table-light"><tr><th>Indicateur</th><th class="text-end">CDF</th><th class="text-end">USD</th></tr></thead>
                <tbody>
                    @foreach (array_filter($indicateurs, fn ($d) => $d[1] !== 'nombre') as $code => [$libelle, $unite])
                        <tr>
                            <td>{{ $libelle }}</td>
                            @foreach (CaptureService::DEVISES as $devise)
                                <td class="text-end text-nowrap">{{ $n($chiffres["{$code}|{$devise}"] ?? 0, $unite) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="card-body d-flex flex-wrap gap-4">
            @foreach (array_filter($indicateurs, fn ($d) => $d[1] === 'nombre') as $code => [$libelle, $unite])
                <div><div class="small text-muted">{{ $libelle }}</div><span class="fw-semibold">{{ $n($chiffres["{$code}|"] ?? 0, $unite) }}</span></div>
            @endforeach
        </div>
    </section>

    <section class="card mb-4">
        <div class="card-header pb-2"><h5 class="mb-0">2. Situation au {{ $debut->copy()->endOfMonth()->format('d/m/Y') }}</h5></div>
        <div class="card-body">
            @if ($capture)
                Crédits, dépôts et caisses de ce jour sont dans la capture n° {{ $capture->id }}, « {{ $capture->libelle }} ».
                @can('voir-captures')<a href="{{ route('captures.show', $capture) }}">Consulter la capture</a>@endcan
            @else
                Aucune capture {{ $statut === 'ouvert' ? 'pour l\'instant : elle se prend le dernier soir du mois.' : 'n\'existe pour ce jour. La clôture fige l\'activité du mois, mais pas l\'encours, les retards ni les soldes.' }}
            @endif
        </div>
    </section>

    @if ($statut === 'provisoire')
        @can('cloturer-periode')
            <section class="card mb-4">
                <div class="card-header pb-2"><h5 class="mb-0">3. Clore le mois</h5></div>
                <div class="card-body">
                    <p>À faire une fois les corrections terminées. La clôture n'empêche pas de modifier une opération dans l'application, mais tout changement tardif sera signalé ici et n'entrera pas dans les chiffres clos.</p>
                    <form method="POST" action="{{ route('clotures-mois.clore', [$debut->year, $debut->month]) }}" class="row g-2 align-items-end" onsubmit="this.querySelector('button').disabled = true;">
                        @csrf
                        <div class="col-md-8">
                            <label class="form-label" for="note">Note (facultative)</label>
                            <input type="text" class="form-control" id="note" name="note" maxlength="500" value="{{ old('note') }}">
                        </div>
                        <div class="col-md-4"><button type="submit" class="btn btn-primary w-100">Clore {{ $nom }}</button></div>
                    </form>
                </div>
            </section>
        @endcan
    @elseif ($statut === 'clos')
        @can('rouvrir-periode')
            <section class="card mb-4">
                <div class="card-header pb-2"><h5 class="mb-0">3. Rouvrir le mois</h5></div>
                <div class="card-body">
                    <p>Les chiffres seront recalculés avec les opérations actuelles. La clôture précédente et ses chiffres restent gardés dans l'historique.</p>
                    <form method="POST" action="{{ route('clotures-mois.rouvrir', [$debut->year, $debut->month]) }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-md-8">
                            <label class="form-label" for="motif">Motif</label>
                            <input type="text" class="form-control" id="motif" name="motif" minlength="5" maxlength="500" required value="{{ old('motif') }}">
                        </div>
                        <div class="col-md-4"><button type="submit" class="btn btn-outline-danger w-100">Rouvrir {{ $nom }}</button></div>
                    </form>
                </div>
            </section>
        @endcan
    @endif

    @if ($historique->isNotEmpty())
        <section class="card">
            <div class="card-header pb-2"><h5 class="mb-0">Historique</h5></div>
            <div class="card-body">
                @foreach ($historique as $h)
                    <p class="mb-2">
                        Clos le {{ $h->close_a->format('d/m/Y à H:i') }} par {{ $h->close_par_nom }}, règles de calcul version {{ $h->version_regles }}.@if ($h->note) Note : {{ $h->note }}@endif
                        @if ($h->rouverte_a)<br><span class="text-muted">Rouvert le {{ $h->rouverte_a->format('d/m/Y à H:i') }} par {{ $h->rouverte_par_nom }}. Motif : {{ $h->motif_reouverture }}</span>@endif
                    </p>
                @endforeach
            </div>
        </section>
    @endif
</div>
@endsection
