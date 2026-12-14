<?php

namespace App\Livewire\Credit;

use App\Models\LoanApplication;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class LoanApplicationsList extends Component
{
    use WithPagination;


    protected $paginationTheme = 'bootstrap';

    public $search;
    public $statusFilter = null;

    protected $listeners = ['loanSaved' => '$refresh'];

    public function mount()
    {
        Gate::authorize('afficher-demandes-credit', User::class);
    }

    public function updatingSearch()
    {
        $this->resetPage();
    }

    public function delete($id)
    {
        $loan = LoanApplication::find($id);
        if ($loan) {
            $loan->delete();
            session()->flash('message', 'Demande de crédit supprimée avec succès.');
        }
    }

    public function render()
    {
        $query = LoanApplication::query();
        if ($this->search) {
            $query->whereHas('user', function ($q) {
                $q->where('name', 'like', "%{$this->search}%")
                    ->orWhere('postnom', 'like', "%{$this->search}%")
                    ->orWhere('prenom', 'like', "%{$this->search}%")
                    ->orWhere('code', 'like', "%{$this->search}%");
            });
        }
        if ($this->statusFilter)
            $query->where('statut', $this->statusFilter);

        $stats = [
            'total' => LoanApplication::count(),
            'pending' => LoanApplication::where('statut', 'en_analyse')->count(),
            'total_usd' => LoanApplication::where('currency', 'USD')->sum('montant_demande'),
            'total_cdf' => LoanApplication::where('currency', 'CDF')->sum('montant_demande'),
        ] + $this->indicateursDecisions();

        $loans = $query
            ->orderByRaw("
                CASE
                    WHEN statut = 'en_analyse' THEN 0
                    ELSE 1
                END
            ")
            ->orderBy('id', 'asc')
            ->paginate(10);
            
        return view('livewire.credit.loan-applications-list', [
            'loans' => $loans,
            'stats' => $stats
        ]);
    }

    /**
     * Dossiers clôturés = dossiers décidés par le comité (approuvés + rejetés), avec leurs taux.
     * Montant réellement accordé = montant proposé dans la fiche d'analyse (« montant accordé »)
     * des dossiers approuvés, par devise, comparé au montant qu'ils avaient demandé.
     */
    private function indicateursDecisions(): array
    {
        $approuves = LoanApplication::where('statut', 'approuve')->count();
        $rejetes = LoanApplication::where('statut', 'rejete')->count();
        $clotures = $approuves + $rejetes;

        $montants = DB::table('loan_applications as la')
            ->leftJoin('loan_agent_proposals as p', 'p.loan_application_id', '=', 'la.id')
            ->where('la.statut', 'approuve')
            ->groupBy('la.currency')
            ->selectRaw('la.currency, SUM(COALESCE(p.proposed_amount, 0)) as accorde, SUM(la.montant_demande) as demande')
            ->get()
            ->keyBy(fn ($ligne) => strtoupper((string) $ligne->currency));

        $parDevise = function (string $devise) use ($montants) {
            $accorde = (float) ($montants[$devise]->accorde ?? 0);
            $demande = (float) ($montants[$devise]->demande ?? 0);

            return [$accorde, $demande > 0 ? round($accorde / $demande * 100, 1) : null];
        };
        [$accordeUsd, $partUsd] = $parDevise('USD');
        [$accordeCdf, $partCdf] = $parDevise('CDF');

        return [
            'approuves' => $approuves,
            'rejetes' => $rejetes,
            'clotures' => $clotures,
            'taux_approbation' => $clotures > 0 ? round($approuves / $clotures * 100, 1) : null,
            'taux_rejet' => $clotures > 0 ? round($rejetes / $clotures * 100, 1) : null,
            'accorde_usd' => $accordeUsd,
            'accorde_cdf' => $accordeCdf,
            'part_accordee_usd' => $partUsd,
            'part_accordee_cdf' => $partCdf,
        ];
    }
}
