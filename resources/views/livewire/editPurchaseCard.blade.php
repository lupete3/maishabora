<!-- Modal de modification -->
@if ($editModal)
    @php
        $miseSaisie = is_numeric($edit_subscription_amount) ? (float) $edit_subscription_amount : 0;
        $nbCoches = count($edit_paid_ids ?? []);
        $totalCoche = round($nbCoches * $miseSaisie, 2);
        $ecart = round($totalCoche - (float) $edit_paid_total, 2);
    @endphp
    <div class="modal fade show d-block" tabindex="-1" wire:ignore.self style="background: rgba(0,0,0,.4);">
        <div class="modal-dialog {{ !$edit_agent_only && $edit_card_type === 'epargne' && $edit_paid_total > 0 ? 'modal-lg' : '' }} modal-dialog-scrollable">
            <div class="modal-content">
                <form wire:submit.prevent="updateCard">
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title">
                            Modifier le carnet {{ $edit_code }}
                            @if ($edit_card_type === 'epargne')
                                <span class="badge bg-warning text-dark ms-2">Carnet Épargne</span>
                            @else
                                <span class="badge bg-info text-dark ms-2">Carnet Simple</span>
                            @endif
                        </h5>
                        <button type="button" class="btn-close" wire:click="$set('editModal', false)"></button>
                    </div>
                    <div class="modal-body">
                        @if ($edit_agent_only)
                            {{-- Carnet retiré ou clôturé : seul l'agent peut changer --}}
                            <div class="alert alert-info py-2 small">
                                Ce carnet est retiré ou clôturé : seul l'<strong>agent collecteur</strong> peut être changé.
                            </div>
                            <ul class="list-unstyled small mb-3">
                                <li><strong>Client :</strong> {{ $edit_member_label }}</li>
                                <li><strong>Devise :</strong> {{ $edit_currency }}</li>
                                @if ($edit_card_type === 'epargne')
                                    <li><strong>Mise quotidienne :</strong> {{ number_format((float) $edit_subscription_amount, 2, ',', ' ') }} {{ $edit_currency }}</li>
                                @endif
                            </ul>
                        @else
                            <p class="small text-muted mb-3">
                                Le code et le prix restent ceux du carnet vendu
                                ({{ number_format((float) $edit_price, 2, ',', ' ') }} {{ $edit_price_currency }}).
                            </p>

                            {{-- Client --}}
                            <div class="mb-3 position-relative">
                                <label class="form-label">Client</label>
                                <div class="form-control bg-light">{{ $edit_member_label }}</div>
                                @if ($edit_has_money)
                                    <small class="text-muted">Des mises sont déjà payées : le client ne peut plus changer.</small>
                                @else
                                    <input type="search" wire:model.live.debounce.300ms="edit_member_search" class="form-control mt-2"
                                        placeholder="Rechercher un autre client (nom, code, téléphone)" autocomplete="off">
                                    @if (!empty($edit_member_results))
                                        <ul class="list-group w-100" style="z-index: 1000;">
                                            @foreach ($edit_member_results as $membre)
                                                <li class="list-group-item list-group-item-action" style="cursor: pointer;"
                                                    wire:click="selectEditMember({{ $membre['id'] }})">
                                                    {{ "{$membre['code']} {$membre['name']} {$membre['postnom']} {$membre['prenom']}" }}
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                @endif
                                @error('edit_member_id')
                                    <span class="text-danger small d-block">{{ $message }}</span>
                                @enderror
                            </div>

                            {{-- Devise --}}
                            <div class="mb-3">
                                <label class="form-label">Devise des mises</label>
                                <select wire:model="edit_currency" class="form-select" @disabled($edit_has_money)>
                                    <option value="CDF">CDF</option>
                                    <option value="USD">USD</option>
                                </select>
                                @if ($edit_has_money)
                                    <small class="text-muted">Des mises sont déjà payées : la devise ne peut plus changer.</small>
                                @endif
                                @error('edit_currency')
                                    <span class="text-danger small d-block">{{ $message }}</span>
                                @enderror
                            </div>

                            {{-- Mise journalière : uniquement pour les carnets d'épargne --}}
                            @if ($edit_card_type === 'epargne')
                                <div class="mb-3">
                                    <label class="form-label">Mise journalière</label>
                                    <input type="number" step="0.01" min="0" wire:model.live.debounce.500ms="edit_subscription_amount"
                                        class="form-control">
                                    @error('edit_subscription_amount')
                                        <span class="text-danger small d-block">{{ $message }}</span>
                                    @enderror
                                    <small class="text-muted">Toutes les lignes de mises prennent ce montant.</small>
                                </div>

                                @if ($edit_paid_total > 0)
                                    <div class="mb-2">
                                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                                            <strong>Mises payées</strong>
                                            <span class="small">
                                                Déjà versé : <strong>{{ number_format((float) $edit_paid_total, 2, ',', ' ') }} {{ $edit_currency }}</strong>
                                                · Coché : <strong class="{{ abs($ecart) < 0.001 ? 'text-success' : 'text-danger' }}">
                                                    {{ $nbCoches }} × {{ number_format($miseSaisie, 2, ',', ' ') }} = {{ number_format($totalCoche, 2, ',', ' ') }}
                                                </strong>
                                            </span>
                                        </div>
                                        @if (abs($ecart) >= 0.001)
                                            <div class="alert alert-warning py-2 small mb-2">
                                                Le total des mises cochées doit être égal à l'argent déjà versé.
                                                Cochez ou décochez des lignes, ou choisissez une autre mise.
                                            </div>
                                        @endif
                                        @error('edit_paid_ids')
                                            <div class="alert alert-danger py-2 small mb-2">{{ $message }}</div>
                                        @enderror
                                        <div class="table-responsive" style="max-height: 260px; overflow-y: auto;">
                                            <table class="table table-sm table-bordered mb-0">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>N°</th>
                                                        <th>Date</th>
                                                        <th>Montant</th>
                                                        <th class="text-center">Payée</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach ($edit_lines as $i => $ligne)
                                                        <tr wire:key="ligne-mise-{{ $ligne['id'] }}">
                                                            <td>{{ $i + 1 }}</td>
                                                            <td>{{ $ligne['date'] }}</td>
                                                            <td>{{ number_format($miseSaisie, 2, ',', ' ') }} {{ $edit_currency }}</td>
                                                            <td class="text-center">
                                                                <input type="checkbox" class="form-check-input" value="{{ $ligne['id'] }}"
                                                                    wire:model.live="edit_paid_ids">
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                @endif
                            @endif
                        @endif

                        {{-- Agent --}}
                        <div class="mb-3 mt-3">
                            <label class="form-label">{{ $edit_agent_only ? 'Nouvel agent collecteur' : 'Agent collecteur' }}</label>
                            <select wire:model="edit_agent_id" class="form-select">
                                <option value="">-- Choisir --</option>
                                @foreach ($agents as $agent)
                                    <option value="{{ $agent->id }}">{{ $agent->name }} {{ $agent->postnom }} ({{ $agent->email }})</option>
                                @endforeach
                            </select>
                            @error('edit_agent_id')
                                <span class="text-danger small d-block">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary"
                            wire:click="$set('editModal', false)">Annuler</button>
                        <button type="submit" class="btn btn-success" wire:loading.attr="disabled" wire:target="updateCard">
                            <span wire:loading wire:target="updateCard" class="spinner-border spinner-border-sm me-1"></span>
                            Enregistrer les modifications
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endif
