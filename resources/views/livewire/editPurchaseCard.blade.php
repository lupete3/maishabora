<!-- Modal de modification -->
@if ($editModal)
    <div class="modal fade  show d-block " tabindex="-1" wire:ignore.self>
        <div class="modal-dialog">
            <div class="modal-content">
                <form wire:submit.prevent="updateCard">
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title">
                            Modifier la Carte d'Adhésion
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
                            {{-- Carnet avec mises payées ou vendu depuis le stock : seul l'agent peut changer --}}
                            <div class="alert alert-info py-2 small">
                                Ce carnet a déjà des mises ou provient du stock : seul l'<strong>agent collecteur</strong> peut être changé.
                                Le code, la devise, le prix et la mise restent inchangés.
                            </div>
                            <ul class="list-unstyled small mb-3">
                                <li><strong>Code :</strong> {{ $edit_code }}</li>
                                <li><strong>Devise :</strong> {{ $edit_currency }}</li>
                                @if ($edit_card_type === 'epargne')
                                    <li><strong>Mise quotidienne :</strong> {{ number_format((float) $edit_subscription_amount, 2, ',', ' ') }} {{ $edit_currency }}</li>
                                @endif
                            </ul>
                        @else
                        <div class="mb-3">
                            <label>Code</label>
                            <input type="text" wire:model="edit_code" class="form-control">
                            @error('edit_code')
                                <span class="text-danger">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="mb-3">
                            <label>Devise</label>
                            <select wire:model="edit_currency" class="form-select">
                                <option value="USD">USD</option>
                                <option value="CDF">CDF</option>
                            </select>
                            @error('edit_currency')
                                <span class="text-danger">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="mb-3">
                            <label>Prix de la carte</label>
                            <input type="number" step="0.01" wire:model="edit_price" class="form-control">
                            @error('edit_price')
                                <span class="text-danger">{{ $message }}</span>
                            @enderror
                        </div>

                        {{-- Champ montant quotidien : uniquement pour les carnets d'épargne --}}
                        @if ($edit_card_type === 'epargne')
                            <div class="mb-3">
                                <label>Montant quotidien de la mise</label>
                                <input type="number" step="0.01" wire:model="edit_subscription_amount"
                                    class="form-control">
                                @error('edit_subscription_amount')
                                    <span class="text-danger">{{ $message }}</span>
                                @enderror
                                <small class="text-muted">
                                    <i class="fas fa-info-circle me-1"></i>
                                    Cette modification mettra à jour toutes les mises journalières <strong>non encore payées</strong>.
                                </small>
                            </div>
                        @endif
                        @endif

                        <div class="mb-3">
                            <label>{{ $edit_agent_only ? 'Nouvel agent collecteur' : 'Agent' }}</label>
                            <select wire:model="edit_agent_id" class="form-select">
                                <option value="">{{ $edit_agent_only ? '-- Choisir --' : '-- Aucun --' }}</option>
                                @foreach ($agents as $agent)
                                    <option value="{{ $agent->id }}">{{ $agent->name }} ({{ $agent->email }})
                                    </option>
                                @endforeach
                            </select>
                            @error('edit_agent_id')
                                <span class="text-danger">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary"
                            wire:click="$set('editModal', false)">Annuler</button>
                        <button type="submit" class="btn btn-success">Enregistrer les modifications</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endif
