@extends('layouts.backend')

@section('title', 'Clôture des mois')

@php
    use App\Services\ClotureMoisService;
    use App\Support\CaptureRapport;

    $couleurs = ['ouvert' => 'secondary', 'provisoire' => 'warning', 'clos' => 'success'];
    $clos = collect($mois)->where('statut', 'clos')->count();
@endphp

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
        <h4 class="mb-0"><i class="bx bx-lock-alt me-1"></i> Clôture des mois</h4>
        <form method="GET">
            <select name="annee" class="form-select" aria-label="Exercice" onchange="this.form.submit()">
                @foreach ($annees as $a)
                    <option value="{{ $a }}" @selected($annee === $a)>Exercice {{ $a }}</option>
                @endforeach
            </select>
        </form>
    </div>
    <p class="text-muted">
        Clore un mois fige ses chiffres pour les rapports. Exercice {{ $annee }} :
        <strong>{{ $clos }} mois clos sur 12</strong>{{ $clos === 12 ? ', l\'exercice est clos.' : '.' }}
    </p>

    <div class="card">
        <div class="table-responsive">
            <table class="table mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Mois</th>
                        <th>État</th>
                        <th class="text-end">Épargne déposée</th>
                        <th class="text-end">Crédits octroyés</th>
                        <th>Capture de fin de mois</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($mois as $m)
                        <tr>
                            <td class="text-nowrap">{{ ucfirst($m['debut']->locale('fr')->isoFormat('MMMM YYYY')) }}</td>
                            <td>
                                <span class="badge bg-{{ $couleurs[$m['statut']] }}">{{ ClotureMoisService::STATUTS[$m['statut']] }}</span>
                                @if ($m['manquants'])<div class="small text-muted">{{ $m['manquants'] }} jour(s) à calculer</div>@endif
                            </td>
                            @foreach (['collecte_totale', 'credits_montant'] as $code)
                                <td class="text-end text-nowrap">
                                    {{ CaptureRapport::nombre($m['chiffres']["{$code}|CDF"] ?? 0, 0) }} CDF<br>
                                    {{ CaptureRapport::nombre($m['chiffres']["{$code}|USD"] ?? 0) }} USD
                                </td>
                            @endforeach
                            <td>{{ $m['capture'] ? 'Capture n° ' . $m['capture']->id : 'Aucune' }}</td>
                            <td class="text-end"><a href="{{ route('clotures-mois.show', [$m['debut']->year, $m['debut']->month]) }}" class="btn btn-sm btn-outline-primary">Ouvrir</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">Aucune opération pour cet exercice.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
