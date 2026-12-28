{{-- Montants constatés : formulaire et lignes déjà saisies --}}
@php
    use App\Models\CaptureReleve;
    use App\Services\CaptureService;
    $n = fn ($v) => \App\Support\CaptureRapport::nombre((float) $v);
@endphp
<div class="card-body">
    @can('saisir-argent-compte')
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
    @endcan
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
                            @if (! $r->annule_a && auth()->user()->can('saisir-argent-compte'))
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
