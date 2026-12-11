@extends('layouts.backend')

@section('title', 'Inventaire des carnets')

@section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <h4 class="fw-bold mb-0">Inventaire des carnets d’épargne</h4>
            <a href="{{ route('card-inventories.create') }}" class="btn btn-primary">
                <i class="bx bx-plus me-1"></i> Nouvel inventaire
            </a>
        </div>

        @error('reason')
            <div class="alert alert-danger">Suppression non effectuée : {{ $message }}</div>
        @enderror

        <div class="card mb-4">
            <div class="card-body">
                <form method="GET" action="{{ route('card-inventories.index') }}" class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label for="from" class="form-label">Du</label>
                        <input id="from" name="from" type="date" class="form-control" value="{{ $filters['from'] ?? '' }}">
                    </div>
                    <div class="col-md-3">
                        <label for="to" class="form-label">Au</label>
                        <input id="to" name="to" type="date" class="form-control" value="{{ $filters['to'] ?? '' }}">
                    </div>
                    <div class="col-md-4">
                        <label for="agent_id" class="form-label">Agent concerné</label>
                        <select id="agent_id" name="agent_id" class="form-select">
                            <option value="">Tous les agents</option>
                            @foreach ($agents as $agentOption)
                                <option value="{{ $agentOption->id }}" @selected(($filters['agent_id'] ?? '') == $agentOption->id)>
                                    {{ trim($agentOption->name . ' ' . $agentOption->postnom . ' ' . $agentOption->prenom) }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-outline-primary">Filtrer</button>
                        <a href="{{ route('card-inventories.index') }}" class="btn btn-outline-secondary">Effacer</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Agent concerné</th>
                            <th>Lignes traitées</th>
                            <th>Statut</th>
                            <th>Enregistré par</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($inventories as $inventory)
                            <tr>
                                <td>{{ $inventory->inventory_date->format('d/m/Y') }}</td>
                                <td>{{ $inventory->agent_name }}</td>
                                <td>{{ $inventory->processed_items_count }} / {{ $inventory->items_count }}</td>
                                <td>
                                    <span class="badge {{ $inventory->status === 'recorded' ? 'bg-label-success' : 'bg-label-warning' }}">
                                        {{ $inventory->status === 'recorded' ? 'Enregistré' : 'Brouillon' }}
                                    </span>
                                </td>
                                <td>{{ $inventory->creator?->name ?? '—' }}{{ $inventory->creator?->postnom ?? '—' }}</td>
                                <td class="text-end">
                                    <a href="{{ route('card-inventories.show', $inventory) }}" class="btn btn-sm btn-outline-primary">
                                        {{ $inventory->status === 'recorded' ? 'Détail' : 'Continuer' }}
                                    </a>
                                    <a href="{{ route('card-inventories.export', $inventory) }}" class="btn btn-sm btn-outline-secondary">
                                        {{ $inventory->status === 'recorded' ? 'PDF' : 'PDF provisoire' }}
                                    </a>
                                    @can('supprimer-inventaire-carnets')
                                        <button type="button" class="btn btn-sm btn-outline-danger js-supprimer-inventaire"
                                            data-bs-toggle="modal" data-bs-target="#supprimerInventaireModal"
                                            data-action="{{ route('card-inventories.destroy', $inventory) }}"
                                            data-libelle="{{ $inventory->inventory_date->format('d/m/Y') }} — {{ $inventory->agent_name }} ({{ $inventory->status === 'recorded' ? 'enregistré' : 'brouillon' }}, {{ $inventory->items_count }} carnet(s))">
                                            <i class="bx bx-trash"></i> Supprimer
                                        </button>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">Aucun inventaire ne correspond aux filtres.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($inventories->hasPages())
                <div class="card-body">{{ $inventories->links('pagination::bootstrap-5') }}</div>
            @endif
        </div>
    </div>

    @can('supprimer-inventaire-carnets')
        {{-- Confirmation de suppression (une seule fenêtre, remplie selon la ligne cliquée) --}}
        <div class="modal fade" id="supprimerInventaireModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form method="POST" action="" class="modal-content" id="supprimerInventaireForm">
                    @csrf
                    @method('DELETE')
                    @foreach (['from', 'to', 'agent_id', 'page'] as $champ)
                        @if (request($champ))<input type="hidden" name="{{ $champ }}" value="{{ request($champ) }}">@endif
                    @endforeach
                    <div class="modal-header">
                        <h5 class="modal-title">Supprimer l'inventaire</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-2">Inventaire : <strong id="supprimerInventaireLibelle"></strong></p>
                        <div class="alert alert-warning small">
                            L'inventaire et toutes ses lignes seront supprimés définitivement. Les carnets, les mises et les comptes
                            ne sont pas touchés. Un résumé de l'inventaire est conservé dans le journal d'activité.
                        </div>
                        <label for="supprimerInventaireMotif" class="form-label">Motif de la suppression</label>
                        <textarea id="supprimerInventaireMotif" name="reason" class="form-control" rows="2" required minlength="5" maxlength="500"
                            placeholder="Ex. : inventaire créé en double, erreur d'agent…"></textarea>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                        <button type="submit" class="btn btn-danger"><i class="bx bx-trash me-1"></i> Supprimer définitivement</button>
                    </div>
                </form>
            </div>
        </div>

        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const form = document.getElementById('supprimerInventaireForm');
                document.querySelectorAll('.js-supprimer-inventaire').forEach(function (bouton) {
                    bouton.addEventListener('click', function () {
                        form.action = bouton.dataset.action;
                        document.getElementById('supprimerInventaireLibelle').textContent = bouton.dataset.libelle;
                        document.getElementById('supprimerInventaireMotif').value = '';
                    });
                });
            });
        </script>
    @endcan
@endsection
