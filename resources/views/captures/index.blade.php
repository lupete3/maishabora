@extends('layouts.backend')

@section('title', 'Captures de la situation')

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">

    <h4 class="mb-1"><i class="bx bx-camera me-1"></i> Captures de la situation</h4>
    <p class="text-muted">
        Une capture garde les crédits en cours, les soldes des comptes, les caisses et les chiffres clés tels qu'ils sont
        à cet instant. Elle ne change plus ensuite et ne modifie aucune opération.
    </p>

    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-warning">{{ session('error') }}</div>
    @endif
    @if ($manquante)
        <div class="alert alert-warning">
            Aucune capture n'existe pour la fin du mois, le {{ $manquante->format('d/m/Y') }}. Les chiffres de ce jour
            ne peuvent plus être capturés ici : il faut les reconstituer depuis la sauvegarde complète de cette date.
        </div>
    @endif
    @if ($errors->any())
        <div class="alert alert-warning">{{ $errors->first() }}</div>
    @endif

    @can('capturer-situation')
    <div class="card mb-4">
        <div class="card-header"><h5 class="mb-0">Prendre une capture</h5></div>
        <div class="card-body">
            <form method="POST" action="{{ route('captures.store') }}" class="row g-3 align-items-end"
                onsubmit="this.querySelector('button').disabled = true; this.querySelector('button').textContent = 'Capture en cours…';">
                @csrf
                <div class="col-md-5">
                    <label class="form-label" for="libelle">Nom de la capture</label>
                    <input type="text" class="form-control" id="libelle" name="libelle" maxlength="150" required
                        value="{{ old('libelle', 'Situation au ' . now()->format('d/m/Y')) }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="jour">Situation</label>
                    <select class="form-select" id="jour" name="jour">
                        <option value="aujourdhui">Aujourd'hui, {{ now()->format('d/m/Y') }}</option>
                        <option value="hier" @selected(old('jour') === 'hier')>Hier soir, {{ now()->subDay()->format('d/m/Y') }}</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary w-100">Prendre la capture</button>
                </div>
            </form>
            <p class="small text-muted mt-3 mb-0">
                À faire après la dernière opération de la journée. « Hier soir » n'est accepté que si aucune opération n'a encore été
                enregistrée aujourd'hui. Le dernier jour du mois, une capture se prend aussi toute seule à partir de {{ \App\Services\CaptureFinDeMoisService::HEURE }} h. La capture ne remplace pas la sauvegarde complète de la base.
            </p>
        </div>
    </div>
    @endcan

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h5 class="mb-0">Captures enregistrées</h5>
            <form method="GET">
                <select name="annee" class="form-select form-select-sm" aria-label="Année" onchange="this.form.submit()">
                    <option value="">Toutes les années</option>
                    @foreach ($annees as $a)
                        <option value="{{ $a }}" @selected($annee === $a)>{{ $a }}</option>
                    @endforeach
                </select>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Situation au</th>
                        <th>Nom</th>
                        <th>Prise le</th>
                        @can('voir-captures')
                            <th class="text-end">Crédits</th>
                            <th class="text-end">Comptes</th>
                            <th class="text-end">Caisses</th>
                        @endcan
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($captures as $c)
                        <tr>
                            <td class="text-nowrap">{{ $c->date_situation->format('d/m/Y') }}</td>
                            <td>{{ $c->libelle }}</td>
                            <td class="small">{{ $c->prise_a->format('d/m/Y H:i') }}@if ($c->prise_par_nom), {{ $c->prise_par_nom }}@endif</td>
                            @can('voir-captures')
                                <td class="text-end">{{ number_format($c->nb_credits, 0, ',', ' ') }}</td>
                                <td class="text-end">{{ number_format($c->nb_comptes, 0, ',', ' ') }}</td>
                                <td class="text-end">{{ $c->nb_caisses }}</td>
                            @endcan
                            <td class="text-end">
                                @can('voir-captures')
                                    <a href="{{ route('captures.show', $c) }}" class="btn btn-sm btn-outline-primary">Consulter</a>
                                @elsecan('saisir-argent-compte')
                                    <a href="{{ route('captures.saisie', $c) }}" class="btn btn-sm btn-outline-primary">Saisir l'argent compté</a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">Aucune capture pour l'instant.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($captures->hasPages())
            <div class="card-footer">{{ $captures->links() }}</div>
        @endif
    </div>
</div>
@endsection
