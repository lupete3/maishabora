<div>
    @if (!$credits->isEmpty())
    <div class="card mb-4">
        <div class="card-header fw-bold">
            Situation des crédits - {{ $user->name }}
            <ul class="nav nav-tabs card-header-tabs" id="creditTabs" role="tablist">
                <li class="nav-item">
                    <button class="nav-link active" id="encourscredit-tab" data-bs-toggle="tab"
                        data-bs-target="#encourscredit" type="button" role="tab">
                        Encours
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link" id="clotures-tab" data-bs-toggle="tab"
                        data-bs-target="#cloturescredit" type="button" role="tab">
                        Remboursés
                    </button>
                </li>
            </ul>
        </div>
        <div class="card-body">
            <div class="tab-content" id="creditTabsContent">
                <div class="tab-pane fade show active" id="encourscredit" role="tabpanel"
                    aria-labelledby="encourscredit-tab">
                    <div class="row">
                        @foreach ($credits->where('is_paid', false) as $credit)
                            <div class="col-md-4 mb-4">
                                <div class="card h-100 shadow-sm">
                                    <div class="card-body">
                                        <h5 class="card-title">
                                            Crédit #{{ $credit['id'] }} ({{ $credit['currency'] }})
                                        </h5>
                                        <p><strong>Montant initial : </strong>
                                            {{ number_format($credit['amount'], 2) }} {{ $credit['currency'] }}
                                        </p>
                                        <p><strong>Taux intérêt : </strong>{{ $credit['interest_rate'] }}%</p>
                                        <p><strong>Date début :
                                            </strong>{{ \Carbon\Carbon::parse($credit['start_date'])->format('d/m/Y') }}</p>
                                        <p><strong>Date échéance :
                                            </strong>{{ \Carbon\Carbon::parse($credit['due_date'])->format('d/m/Y') }}</p>
                                        <hr>
                                        <p><strong>Total payé : </strong>
                                            <span class="text-success">{{ number_format($credit['total_paid'], 2) }}
                                                {{ $credit['currency'] }}</span>
                                        </p>
                                        <p><strong>Montant restant : </strong>
                                            <span class="text-danger">{{ number_format($credit['remaining'], 2) }}
                                                {{ $credit['currency'] }}</span>
                                        </p>
                                        <p><strong>Pénalités cumulées : </strong>
                                            <span class="text-warning">{{ number_format($credit['penalties'], 2) }}
                                                {{ $credit['currency'] }}</span>
                                        </p>
                                        <p><strong>Nombre de retards : </strong>
                                            <span class="badge bg-danger">{{ $credit['late_count'] }}</span>
                                        </p>

                                        <div class="d-flex justify-content-between align-items-center">
                                            <span class="badge bg-warning">Encours</span>
                                            <button class="btn btn-sm btn-outline-primary"
                                                wire:click="showRepayments({{ $credit['id'] }})">
                                                Voir remboursements
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="tab-pane fade" id="cloturescredit" role="tabpanel"
                    aria-labelledby="clotures-tab">
                    <div class="row">
                        @foreach ($credits->where('is_paid', true) as $credit)
                            <div class="col-md-4 mb-4">
                                <div class="card h-100 shadow-sm">
                                    <div class="card-body">
                                        <h5 class="card-title">
                                            Crédit #{{ $credit['id'] }} ({{ $credit['currency'] }})
                                        </h5>
                                        <p><strong>Montant initial : </strong>
                                            {{ number_format($credit['amount'], 2) }} {{ $credit['currency'] }}
                                        </p>
                                        <p><strong>Taux intérêt : </strong>{{ $credit['interest_rate'] }}%</p>
                                        <p><strong>Date début :
                                            </strong>{{ \Carbon\Carbon::parse($credit['start_date'])->format('d/m/Y') }}</p>
                                        <p><strong>Date échéance :
                                            </strong>{{ \Carbon\Carbon::parse($credit['due_date'])->format('d/m/Y') }}</p>
                                        <hr>
                                        <p><strong>Total payé : </strong>
                                            <span class="text-success">{{ number_format($credit['total_paid'], 2) }}
                                                {{ $credit['currency'] }}</span>
                                        </p>
                                        <p><strong>Montant restant : </strong>
                                            <span class="text-danger">{{ number_format($credit['remaining'], 2) }}
                                                {{ $credit['currency'] }}</span>
                                        </p>
                                        <p><strong>Pénalités cumulées : </strong>
                                            <span class="text-warning">{{ number_format($credit['penalties'], 2) }}
                                                {{ $credit['currency'] }}</span>
                                        </p>
                                        <p><strong>Nombre de retards : </strong>
                                            <span class="badge bg-danger">{{ $credit['late_count'] }}</span>
                                        </p>

                                        <div class="d-flex justify-content-between align-items-center">
                                            <span class="badge bg-success">Payé</span>
                                            <button class="btn btn-sm btn-outline-primary"
                                                wire:click="showRepayments({{ $credit['id'] }})">
                                                Voir remboursements
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>
    @endif

    <!-- Modal -->
    <div wire:ignore.self class="modal fade" id="repaymentsModal" tabindex="-1" aria-labelledby="repaymentsModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-lg  modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="repaymentsModalLabel">Détails des remboursements</h5>
                    <div class="d-flex align-items-center gap-2 ms-auto me-2">
                        @if ($selectedCreditId)
                            <a href="{{ route('credit.situation.pdf', ['creditId' => $selectedCreditId]) }}" target="_blank"
                                class="btn btn-sm btn-danger">
                                <i class="icon-base bx bxs-file-pdf me-1"></i>Situation PDF
                            </a>
                        @endif
                    </div>
                    <button type="button" class="btn-close" wire:click="closeRepaymentsModal()"
                        aria-label="Fermer"></button>
                </div>
                <div class="modal-body">
                    @if (empty($selectedRepayments))
                        <p>Aucune échéance trouvée.</p>
                    @else
                        <div class="table-responsive">
                            <table class="table table-bordered">
                                <thead>
                                    <tr>
                                        <th>Date d'échéance</th>
                                        <th>Principal</th>
                                        <th>Intérêt</th>
                                        <th>Montant dû</th>
                                        <th>Pénalité</th>
                                        <th>Total</th>
                                        <th>Total Payé</th>
                                        <th>Total Restant</th>
                                        <th>Status</th>
                                        <th>Retard (jours)</th>
                                        @canany(['modifier-transaction-compte', 'cloturer-echeance-credit'])<th>Action</th>@endcanany
                                    </tr>
                                </thead>
                                <tbody>
                                    @php
                                        $remainingCapital = floatval($selectedCredit->amount);
                                    @endphp
                                    @forelse($selectedCredit->repayments->sortBy('due_date') as $r)
                                        @php
                                            if ($selectedCredit->credit_type === 'degressif') {
                                                $interest = round(
                                                    $remainingCapital *
                                                        (floatval($selectedCredit->interest_rate) / 100),
                                                    2,
                                                );
                                            } else {
                                                $interest = round(
                                                    floatval($selectedCredit->amount) *
                                                        (floatval($selectedCredit->interest_rate) / 100),
                                                    2,
                                                );
                                            }
                                            $capital = round(floatval($r->expected_amount) - $interest, 2);
                                            $remainingCapital = round($remainingCapital - $capital, 2);
                                        @endphp
                                        <tr>
                                            <td>{{ \Carbon\Carbon::parse($r->due_date)->format('d/m/Y') }}</td>
                                            <td>{{ number_format($capital, 2) }}</td>
                                            <td>{{ number_format($interest, 2) }}</td>
                                            <td>{{ number_format($r->expected_amount, 2) }}</td>
                                            <td>{{ number_format($r->penalty, 2) }}</td>
                                            <td>{{ number_format($r->total_due, 2) }}</td>
                                            <td>{{ number_format($r->paid_amount, 2) }}</td>
                                            <td>{{ number_format($r->total_due - $r->paid_amount, 2) }}</td>
                                            <td>
                                                @if ($r->is_paid && $r->closed_at)
                                                    <span class="badge bg-success">Payé</span>
                                                    <span class="badge bg-label-info d-block mt-1" title="Clôturée le {{ \Carbon\Carbon::parse($r->closed_at)->format('d/m/Y H:i') }} : {{ $r->closure_reason }}">Clôturée (gérance)</span>
                                                @elseif ($r->is_paid)
                                                    <span class="badge bg-success">Payé</span>
                                                @elseif ($paidTotal > 0 && $remaining > 0)
                                                    <span class="badge bg-warning text-dark">Partiel</span>
                                                @else
                                                    <span class="badge bg-warning">En attente</span>
                                                @endif
                                            </td>
                                            <td>
                                                @php
                                                    $daysLate = \Carbon\Carbon::parse($r->due_date)->diffInDays(
                                                        $r->paid_date,
                                                    );
                                                @endphp
                                                @if ($daysLate > 0)
                                                    <span class="text-danger">{{ number_format($daysLate, 0) }}
                                                        jours</span>
                                                @else
                                                    <span class="text-muted">0</span>
                                                @endif
                                            </td>
                                            @canany(['modifier-transaction-compte', 'cloturer-echeance-credit'])
                                            <td class="text-nowrap">
                                                @if (!$r->is_paid)
                                                    @can('modifier-transaction-compte')
                                                        <button class="btn btn-sm btn-outline-success"
                                                            wire:click="showEditRepaymentMaodal({{ $r->id }})">
                                                            Modifier
                                                        </button>
                                                    @endcan
                                                    @can('cloturer-echeance-credit')
                                                        <button class="btn btn-sm btn-outline-primary"
                                                            wire:click="prepareClosure({{ $r->id }})"
                                                            title="Marquer l'échéance payée en annulant la pénalité (décision de la gérance)">
                                                            <i class="bx bx-check-double"></i> Clôturer
                                                        </button>
                                                    @endcan
                                                @elseif ($r->closed_at)
                                                    @can('cloturer-echeance-credit')
                                                        <button class="btn btn-sm btn-outline-danger"
                                                            wire:click="cancelClosure({{ $r->id }})"
                                                            wire:confirm="Annuler la clôture de cette échéance ? La pénalité et les montants d'origine seront rétablis, et le crédit repassera en cours s'il avait été soldé par cette clôture.">
                                                            <i class="bx bx-undo"></i> Annuler la clôture
                                                        </button>
                                                    @endcan
                                                @else
                                                    <span class="text-muted">Aucune action</span>
                                                @endif
                                            </td>
                                            @endcanany
                                        @empty
                                        <tr>
                                            <td colspan="10" class="text-center">Aucune échéance trouvée.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div wire:ignore.self class="modal fade" id="editRepaymentModal" tabindex="-1"
        aria-labelledby="editRepaymentModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editRepaymentModalLabel">Modifier le remboursement</h5>
                    <button type="button" class="btn-close" wire:click="closeRepaymentsEditModal()"
                        aria-label="Fermer"></button>
                </div>
                <div class="modal-body">
                    @if (!empty($selectedRepaymentEdit))
                        <form wire:submit.prevent="updateRepayment({{ $selectedRepaymentEdit->id }})">
                            <div class="mb-3">

                                <label for="due_date" class="form-label">Date d'échéance</label>
                                <input type="date" id="due_date"
                                    wire:model="edit_due_date"
                                    class="form-control">
                                @error('edit_due_date')
                                    <span class="text-danger">{{ $message }}</span>
                                @enderror
                            </div>
                            <div class="mb-3">
                                <label for="expected_amount" class="form-label">Montant à payer</label>
                                <input type="number" step="0.01" id="expected_amount"
                                    wire:model.defer="edit_expected_amount" class="form-control">
                                @error('edit_expected_amount')
                                    <span class="text-danger">{{ $message }}</span>
                                @enderror
                            </div>
                            <div class="mb-3">
                                <label for="penalty" class="form-label">Pénalité</label>
                                <input type="number" step="0.01" id="penalty"
                                    wire:model.defer="edit_penalty" class="form-control">
                                @error('edit_penalty')
                                    <span class="text-danger">{{ $message }}</span>
                                @enderror
                            </div>
                            <div class="mb-3">
                                <label for="total_due" class="form-label">Total dû</label>
                                <input type="number" step="0.01" id="total_due"
                                    wire:model.defer="edit_total_due" class="form-control">
                                @error('edit_total_due')
                                    <span class="text-danger">{{ $message }}</span>
                                @enderror
                            </div>
                            <button type="submit" class="btn btn-primary">Mettre à jour</button>
                        </form>
                    @else
                        <p>Aucune échéance sélectionnée.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Clôture d'une échéance sur décision de la gérance --}}
    <div wire:ignore.self class="modal fade" id="closeRepaymentModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Clôturer l'échéance (décision de la gérance)</h5>
                    <button type="button" class="btn-close" wire:click="closeClosureModal()" aria-label="Fermer"></button>
                </div>
                <div class="modal-body">
                    @if (!empty($closureApercu))
                        @php
                            $deviseCloture = $selectedCredit?->currency;
                            $fCloture = fn ($v) => number_format((float) $v, 2, ',', ' ') . ' ' . $deviseCloture;
                        @endphp
                        @if (! $closureApercu['possible'])
                            <div class="alert alert-danger mb-0">{{ $closureApercu['motif_refus'] }}</div>
                        @else
                            <p class="small text-muted">La pénalité est annulée : ce que le client a payé comme pénalité est reporté sur l'échéance, qui devient entièrement payée.</p>
                            <table class="table table-sm mb-3">
                                <tr><td>Reste dû sur l'échéance (hors pénalité)</td><td class="text-end fw-bold">{{ $fCloture($closureApercu['reste_sans_penalite']) }}</td></tr>
                                <tr><td>Pénalité déjà payée par le client</td><td class="text-end">{{ $fCloture($closureApercu['penalite_payee']) }}</td></tr>
                                <tr><td>Reportée sur l'intérêt</td><td class="text-end">{{ $fCloture($closureApercu['report_interet']) }}</td></tr>
                                <tr><td>Reportée sur le capital</td><td class="text-end">{{ $fCloture($closureApercu['report_capital']) }}</td></tr>
                                <tr><td>Pénalité annulée</td><td class="text-end text-danger">{{ $fCloture($closureApercu['penalite_annulee']) }}</td></tr>
                            </table>
                            @if ($closureApercu['derniere'])
                                <div class="alert alert-info py-2">C'est la dernière échéance non payée : <strong>le crédit sera aussi marqué payé</strong>.</div>
                            @endif
                            <form wire:submit.prevent="confirmClosure">
                                <div class="mb-3">
                                    <label class="form-label" for="closure_date">Date réelle du paiement par le client</label>
                                    <input type="date" id="closure_date" wire:model="closure_date" class="form-control" max="{{ now()->toDateString() }}">
                                    @error('closure_date') <span class="text-danger small">{{ $message }}</span> @enderror
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="closure_reason">Motif (décision de la gérance)</label>
                                    <textarea id="closure_reason" wire:model="closure_reason" class="form-control" rows="2"
                                        placeholder="Ex. : montant envoyé le 28/11, déposé le 30/11 ; pénalité annulée sur ordre de la gérance"></textarea>
                                    @error('closure_reason') <span class="text-danger small">{{ $message }}</span> @enderror
                                </div>
                                <div class="d-flex justify-content-end gap-2">
                                    <button type="button" class="btn btn-outline-secondary" wire:click="closeClosureModal()">Annuler</button>
                                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">
                                        <i class="bx bx-check-double me-1"></i> Confirmer la clôture
                                    </button>
                                </div>
                            </form>
                        @endif
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
