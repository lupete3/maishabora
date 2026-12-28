@extends('layouts.backend')

@section('title', $capture->libelle)

@php
    use App\Models\CaptureReleve;
    use App\Services\CaptureService;
    use App\Support\CaptureRapport;
    use App\Support\CaptureResume;

    $n = fn ($v, int $d = 2) => CaptureRapport::nombre($v === null ? null : (float) $v, $d);
    $numero = 0;
@endphp

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">

    <a href="{{ route('captures.index') }}" class="small"><i class="bx bx-arrow-back"></i> Toutes les captures</a>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-1">
        <h4 class="mb-1">{{ $capture->libelle }}</h4>
        <a href="{{ route('captures.pdf', [$capture] + ($reference ? ['avec' => $reference->id] : [])) }}" class="btn btn-primary">
            <i class="bx bx-download me-1"></i> Télécharger en PDF
        </a>
    </div>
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

    {{-- Résumé en langage simple ; le détail complet reste dessous --}}
    @foreach ($resumes as $devise => $cartes)
        <section class="card border-start border-3 border-primary mb-4">
            <div class="card-header pb-2"><h5 class="mb-0">{{ ++$numero }}. L'essentiel en {{ $devise === 'CDF' ? 'francs congolais (CDF)' : 'dollars (USD)' }}</h5></div>
            <div class="card-body">
                <div class="row g-3">
                    @foreach ($cartes as $carte)
                        <div class="col-md-6 col-xl-4">
                            <div class="border rounded p-3 h-100">
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <span class="text-muted">{{ $carte['titre'] }}</span>
                                    @if ($carte['signal'] !== 'info')
                                        <span class="badge bg-{{ $carte['signal'] }}">{{ CaptureResume::SIGNAUX[$carte['signal']] }}</span>
                                    @endif
                                </div>
                                <div class="h4 my-2 text-nowrap">{{ $carte['valeur'] }}</div>
                                <p class="small mb-0">{{ $carte['phrase'] }}</p>
                                @if ($carte['evolution'])<p class="small text-muted mb-0 mt-1">{{ $carte['evolution'] }}</p>@endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endforeach
    <details class="small text-muted mb-4">
        <summary>D'où viennent les signaux vert, orange et rouge ?</summary>
        @include('captures._seuils')
    </details>

    @foreach ($blocs as $bloc)
        <section class="card border-start border-3 mb-4">
            <div class="card-header pb-2">
                <h5 class="mb-1">{{ ++$numero }}. {{ $bloc['titre'] }}</h5>
                <p class="small text-muted mb-0">{{ $bloc['aide'] }}</p>
            </div>
            @if ($bloc['lignes'])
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
                            @foreach ($bloc['lignes'] as $ligne)
                                <tr>
                                    <td>{{ $ligne['nom'] }}</td>
                                    @foreach ($ligne['cellules'] as $cellule)
                                        <td class="text-end text-nowrap">{{ $cellule['valeur'] }}</td>
                                        @if ($reference)<td class="text-end text-nowrap text-muted">{{ $cellule['evolution'] }}</td>@endif
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            {{-- Nombres sans devise : à part, pour ne pas être lus comme des dollars --}}
            @if ($bloc['nombres'])
                <div class="card-body d-flex flex-wrap gap-4">
                    @foreach ($bloc['nombres'] as $nombre)
                        <div>
                            <div class="small text-muted">{{ $nombre['nom'] }}</div>
                            <span class="fw-semibold">{{ $nombre['valeur'] }}</span>
                            @if ($reference)<span class="small text-muted ms-1">{{ $nombre['evolution'] }}</span>@endif
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    @endforeach
    <p class="small text-muted">« — » : chiffre absent de cette capture ou impossible à calculer.</p>

    <section class="card border-start border-3 mb-4">
        <div class="card-header">
            <h5 class="mb-1">{{ ++$numero }}. Montants constatés</h5>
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
    </section>

    @foreach ($groupesCaisses as $groupe => $lignes)
        <section class="card border-start border-3 mb-4">
            <div class="card-header pb-2"><h5 class="mb-0">{{ ++$numero }}. {{ $groupe }}</h5></div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead class="table-light"><tr><th>Nom</th><th>Devise</th><th class="text-end">Solde</th><th class="text-end">Écart enregistré</th></tr></thead>
                    <tbody>
                        @forelse ($lignes as $c)
                            <tr>
                                <td>{{ $c->nom }}</td>
                                <td>{{ $c->devise }}</td>
                                <td class="text-end">{{ $n($c->solde) }}</td>
                                <td class="text-end">{{ $n($c->ecart) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted">Aucune ligne.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endforeach

    <section class="card border-start border-3">
        <div class="card-header pb-2"><h5 class="mb-0">{{ ++$numero }}. Par agent</h5></div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Agent</th>
                        @foreach (CaptureService::DEVISES as $devise)
                            <th class="text-end">Argent prêté {{ $devise }}</th>
                            <th class="text-end">dont retard de plus de 30 jours</th>
                            <th class="text-end">Dépôts {{ $devise }}</th>
                            <th class="text-end">Collecte de l'année {{ $devise }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($agents as $agent)
                        <tr>
                            <td class="text-nowrap">{{ $agent['nom'] }}</td>
                            @foreach (CaptureService::DEVISES as $devise)
                                @foreach (['encours', 'risque_30', 'depots_dus', 'collecte_totale'] as $code)
                                    <td class="text-end text-nowrap">{{ $n($agent['valeurs']["{$code}|{$devise}"] ?? 0) }}</td>
                                @endforeach
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-center text-muted">Aucun chiffre par agent.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
