@extends('layouts.backend')

@section('title', $capture->libelle)

@php
    use App\Models\CaptureReleve;
    use App\Services\CaptureService;

    $n = fn ($v, int $d = 2) => $v === null ? '—' : number_format((float) $v, $d, ',', ' ');
    $ecart = function ($v, $ref, int $d) use ($n) {
        if ($v === null || $ref === null) {
            return '—';
        }
        $diff = $v - $ref;

        return ($diff > 0 ? '+' : '') . $n($diff, $d) . ($ref != 0.0 ? ' (' . ($diff > 0 ? '+' : '') . $n($diff / abs($ref) * 100, 1) . ' %)' : '');
    };
    $par = fn (array $vals, int $seuil, string $devise) => ($vals["situation|encours|{$devise}"] ?? 0) > 0
        ? $vals["situation|risque_{$seuil}|{$devise}"] / $vals["situation|encours|{$devise}"] * 100 : null;
    $blocs = [
        'situation' => ['Situation au ' . $capture->date_situation->format('d/m/Y'), CaptureService::SITUATION],
        'mois' => ['Activité du mois, du ' . $capture->date_situation->copy()->startOfMonth()->format('d/m/Y') . ' au ' . $capture->date_situation->format('d/m/Y'), CaptureService::ACTIVITE],
        'annee' => ['Activité de l\'année, du ' . $capture->date_situation->copy()->startOfYear()->format('d/m/Y') . ' au ' . $capture->date_situation->format('d/m/Y'), CaptureService::ACTIVITE],
    ];
@endphp

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">

    <a href="{{ route('captures.index') }}" class="small"><i class="bx bx-arrow-back"></i> Toutes les captures</a>
    <h4 class="mb-1 mt-1">{{ $capture->libelle }}</h4>
    <p class="text-muted">
        Prise le {{ $capture->prise_a->format('d/m/Y à H:i') }}@if ($capture->prise_par_nom) par {{ $capture->prise_par_nom }}@endif.
        {{ $n($capture->nb_credits, 0) }} crédits en cours, {{ $n($capture->nb_comptes, 0) }} comptes et {{ $capture->nb_caisses }} caisses conservés.
        @if ($capture->taux_usd_cdf)
            Taux enregistré dans l'application : 1 USD = {{ $n($capture->taux_usd_cdf) }} CDF ({{ $capture->taux_date?->format('d/m/Y') }}).
        @else
            Aucun taux USD/CDF n'était enregistré dans l'application.
        @endif
    </p>

    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-warning">{{ $errors->first() }}</div>
    @endif

    @if ($autres->isNotEmpty())
        <form method="GET" class="row g-2 mb-3">
            <div class="col-md-6">
                <label class="form-label" for="avec">Comparer avec</label>
                <select name="avec" id="avec" class="form-select" onchange="this.form.submit()">
                    <option value="">Aucune comparaison</option>
                    @foreach ($autres as $a)
                        <option value="{{ $a->id }}" @selected($reference?->id === $a->id)>{{ $a->date_situation->format('d/m/Y') }} : {{ $a->libelle }}</option>
                    @endforeach
                </select>
            </div>
        </form>
    @endif

    @foreach ($blocs as $periode => [$titre, $definitions])
        <div class="card mb-4">
            <div class="card-header"><h5 class="mb-0">{{ $titre }}</h5></div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Indicateur</th>
                            @foreach (CaptureService::DEVISES as $devise)
                                <th class="text-end">{{ $devise }}</th>
                                @if ($reference)<th class="text-end">Évolution {{ $devise }}</th>@endif
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($definitions as $code => [$nom, $unite])
                            <tr>
                                <td>{{ $nom }}</td>
                                @if ($unite === 'nombre')
                                    @php($cle = "{$periode}|{$code}|")
                                    <td class="text-end" colspan="{{ $reference ? 4 : 2 }}">
                                        {{ $n($valeurs[$cle] ?? null, 0) }}
                                        @if ($reference)<span class="text-muted ms-2">{{ $ecart($valeurs[$cle] ?? null, $valeursReference[$cle] ?? null, 0) }}</span>@endif
                                    </td>
                                @else
                                    @foreach (CaptureService::DEVISES as $devise)
                                        @php($cle = "{$periode}|{$code}|{$devise}")
                                        @php($d = $unite === 'montant' ? 2 : 0)
                                        <td class="text-end text-nowrap">{{ $n($valeurs[$cle] ?? null, $d) }}</td>
                                        @if ($reference)<td class="text-end text-nowrap text-muted">{{ $ecart($valeurs[$cle] ?? null, $valeursReference[$cle] ?? null, $d) }}</td>@endif
                                    @endforeach
                                @endif
                            </tr>
                        @endforeach
                        @if ($periode === 'situation')
                            @foreach ([1, 30, 90] as $seuil)
                                <tr>
                                    <td>PAR {{ $seuil }} en % de l'encours</td>
                                    @foreach (CaptureService::DEVISES as $devise)
                                        @php($p = $par($valeurs, $seuil, $devise))
                                        <td class="text-end">{{ $n($p) }}{{ $p === null ? '' : ' %' }}</td>
                                        @if ($reference)
                                            @php($pr = $par($valeursReference, $seuil, $devise))
                                            <td class="text-end text-muted">{{ $p === null || $pr === null ? '—' : ($p > $pr ? '+' : '') . $n($p - $pr) . ' point(s)' }}</td>
                                        @endif
                                    @endforeach
                                </tr>
                            @endforeach
                        @endif
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach

    <div class="card mb-4">
        <div class="card-header">
            <h5 class="mb-1">Montants constatés</h5>
            <p class="small text-muted mb-0">L'argent réellement compté et les soldes des banques ne sont pas dans l'application : notez-les ici le jour même.</p>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('captures.releves.store', $capture) }}" class="row g-2 align-items-end mb-3">
                @csrf
                <div class="col-md-3">
                    <label class="form-label" for="nature">Nature</label>
                    <select name="nature" id="nature" class="form-select">
                        @foreach (CaptureReleve::NATURES as $cle => $nom)
                            <option value="{{ $cle }}" @selected(old('nature') === $cle)>{{ $nom }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="releve-libelle">Nom de la caisse ou du compte</label>
                    <input type="text" name="libelle" id="releve-libelle" class="form-control" maxlength="150" required value="{{ old('libelle') }}">
                </div>
                <div class="col-md-1">
                    <label class="form-label" for="devise">Devise</label>
                    <select name="devise" id="devise" class="form-select px-2">
                        @foreach (CaptureService::DEVISES as $devise)
                            <option @selected(old('devise') === $devise)>{{ $devise }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="montant">Montant</label>
                    <input type="number" step="0.01" name="montant" id="montant" class="form-control" required value="{{ old('montant') }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="note">Note</label>
                    <input type="text" name="note" id="note" class="form-control" maxlength="500" value="{{ old('note') }}">
                </div>
                <div class="col-md-1"><button type="submit" class="btn btn-primary w-100 px-1">Ajouter</button></div>
            </form>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <tbody>
                        @forelse ($releves as $r)
                            <tr @class(['text-decoration-line-through text-muted' => $r->annule_a])>
                                <td>{{ CaptureReleve::NATURES[$r->nature] ?? $r->nature }}</td>
                                <td>{{ $r->libelle }}@if ($r->note)<div class="small text-muted">{{ $r->note }}</div>@endif</td>
                                <td class="text-end text-nowrap">{{ $n($r->montant) }} {{ $r->devise }}</td>
                                <td class="small">{{ $r->saisi_par_nom }}, {{ $r->saisi_a->format('d/m/Y H:i') }}</td>
                                <td class="text-end">
                                    @if (! $r->annule_a)
                                        <form method="POST" action="{{ route('captures.releves.cancel', [$capture, $r]) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-secondary">Annuler</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td class="text-center text-muted">Aucun montant noté.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header"><h5 class="mb-0">Caisses</h5></div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead class="table-light"><tr><th>Caisse</th><th>Devise</th><th class="text-end">Solde</th><th class="text-end">Écart enregistré</th></tr></thead>
                <tbody>
                    @forelse ($caisses as $c)
                        <tr>
                            <td>{{ $c->nom }}</td>
                            <td>{{ $c->devise }}</td>
                            <td class="text-end">{{ $n($c->solde) }}</td>
                            <td class="text-end">{{ $n($c->ecart) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted">Aucune caisse.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h5 class="mb-0">Par agent</h5></div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Agent</th>
                        @foreach (CaptureService::DEVISES as $devise)
                            <th class="text-end">Encours {{ $devise }}</th>
                            <th class="text-end">dont PAR 30</th>
                            <th class="text-end">Dépôts {{ $devise }}</th>
                            <th class="text-end">Collecte de l'année {{ $devise }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($agents as $id => $v)
                        <tr>
                            <td class="text-nowrap">{{ $noms[$id] ?? "Agent n° {$id}" }}</td>
                            @foreach (CaptureService::DEVISES as $devise)
                                @foreach (['encours', 'risque_30', 'depots_dus', 'collecte_totale'] as $code)
                                    <td class="text-end text-nowrap">{{ $n($v["{$code}|{$devise}"] ?? 0) }}</td>
                                @endforeach
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-center text-muted">Aucun chiffre par agent.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
