<?php

namespace App\Livewire;

use App\Helpers\UserLogHelper;
use Livewire\Component;
use App\Models\User;
use App\Models\Account;
use App\Models\AgentAccount;
use App\Models\MembershipCard;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\WithPagination;

class PurchaseMembershipCard extends Component
{
    use WithPagination;
    protected $paginationTheme = 'bootstrap';

    public $perPage = 10;
    public $search = '';
    public $searchCard;
    public $member_id;
    public $currency = 'CDF';
    public $price_currency = 'CDF';
    public $price = 1000;
    public $subscription_amount = 0;
    public $code; // Complément manuel ; la référence physique est reconstruite côté serveur.
    public $stock_item_id;
    public $filterType = '30days';
    public $startDate;
    public $endDate;

    public $members = [];
    public $results = [];

    public $agent_id;
    public $agents;

    public $showConfirmationModal = false;
    public $selectedMemberName;

    public $editModal = false;
    public $editCardId;
    public $edit_code;
    public $edit_currency;
    public $edit_price_currency;
    public $edit_price;
    public $edit_subscription_amount;
    public $edit_agent_id;
    public $edit_card_type;
    /** Affichage seulement : vrai si seul l'agent peut être changé (le serveur le recalcule toujours). */
    public $edit_agent_only = false;
    /** Affichage seulement : vrai si des mises sont déjà payées (client et devise bloqués). */
    public $edit_has_money = false;
    public $edit_member_id;
    public $edit_member_label;
    public $edit_member_search = '';
    public $edit_member_results = [];
    /** Argent déjà versé sur le carnet (somme des mises payées), recalculé côté serveur à l'enregistrement. */
    public $edit_paid_total = 0;
    /** Lignes de mises du carnet : id, date, payée à l'ouverture du formulaire. */
    public $edit_lines = [];
    /** Lignes cochées comme payées dans le formulaire. */
    public $edit_paid_ids = [];

    public $finalCodeForm;

    protected $rules = [
        'agent_id' => 'required|exists:users,id',
        'member_id' => 'required|exists:users,id',
        'code' => 'required|string|unique:membership_cards,code',
        'currency' => 'required|string',
        'price' => 'required|numeric|min:0',
        'subscription_amount' => 'required|numeric|min:0',
        'card_type' => 'required|in:epargne,simple',
    ];

    public function mount()
    {
        Gate::authorize('afficher-carnet', User::class);

        $this->members = User::where('role', 'membre')->get();
        $this->agents = User::whereIn('role', ['recouvreur', 'admin'])->where('status', true)->get();
    }

    public function updatedSearch()
    {
        $query = trim($this->search);

        if ($query !== '') {
            // Découper la recherche en mots séparés
            $terms = preg_split('/\s+/', $query); // gère plusieurs espaces

            $users = User::where('role', 'membre')
                ->where(function ($mainQuery) use ($terms) {
                    foreach ($terms as $term) {
                        $mainQuery->where(function ($q) use ($term) {
                            $q->where('code', 'like', "%{$term}%")
                                ->orWhere('name', 'like', "%{$term}%")
                                ->orWhere('postnom', 'like', "%{$term}%")
                                ->orWhere('prenom', 'like', "%{$term}%")
                                ->orWhere('telephone', 'like', "%{$term}%");
                        });
                    }
                })
                ->limit(10)
                ->get(['id', 'code', 'name', 'postnom', 'prenom'])
                ->toArray();

            $this->results = $users;
        } else {
            $this->results = [];
        }
    }
    public function selectResult(int $id)
    {
        $user = User::find($id);
        if ($user) {
            $this->search = "{$user->name} {$user->postnom}";
            $this->results = [];

            $this->member_id = $user->id;
            $this->dispatch('userSelected', $user->id);
        }
    }
    public $card_type = 'epargne'; // 'epargne' or 'simple'

    public function updatedAgentId()
    {
        $this->reset(['stock_item_id']);
    }

    public function updatedCardType($value)
    {
        $this->reset(['stock_item_id']);
        if ($value === 'simple') {
            $this->currency = 'USD';
            $this->price_currency = 'USD';
            $this->price = 1;
            $this->subscription_amount = 0;
        } else {
            $this->currency = 'CDF';
            $this->price_currency = 'CDF';
            $this->price = 1000;
            $this->subscription_amount = 0; // Or whatever default was
        }
    }

    public function updatedPrice($value)
    {
        if (! is_numeric($value)) {
            $this->price = 0;
            return;
        }

        $this->price = (float) $value;
    }

    public function updatedSubscriptionAmount($value)
    {
        if (! is_numeric($value)) {
            $this->subscription_amount = 0;
            return;
        }

        $this->subscription_amount = (float) $value;
    }

    public function submit()
    {
        Gate::authorize('ajouter-carnet', User::class);

        $this->validate();

        try {
            DB::beginTransaction();

            $stockService = app(\App\Services\CardStockService::class);
            $stockItem = $stockService->lockForSale((int) $this->stock_item_id, (int) $this->agent_id, $this->card_type);
            $finalCode = $stockService->composeCode($stockItem, $this->code);
            if (MembershipCard::withoutGlobalScope('not_cancelled')->where('code', $finalCode)->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['code' => 'Ce code existe déjà.']);
            }
            // Verrouiller les propriétaires avant de créer ou modifier leurs soldes.
            User::whereIn('id', [Auth::id(), 97])->orderBy('id')->lockForUpdate()->get();


            // Récupération du membre
            $member = User::findOrFail($this->member_id);

            if ($member->role !== 'membre') {
                throw \Illuminate\Validation\ValidationException::withMessages(['member_id' => 'Le bénéficiaire doit être un membre.']);
            }
            if ($this->card_type === 'simple') {
                $this->subscription_amount = 0;
                if (!$member->accounts()->where('type', 'current')->where('currency', $this->currency)->where('status', 'Actif')->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['member_id' => 'Ce membre ne possède aucun compte courant actif dans cette devise.']);
                }
            }
            if ($this->card_type === 'epargne') {

                $hasActiveSavingsAccount = $member->accounts()
                    ->where('type', 'savings')
                    ->where('currency', $this->currency)
                    ->where('status', 'Actif')
                    ->exists();

                if (!$hasActiveSavingsAccount) {
                    notyf()->error("Ce membre ne possède aucun compte épargne actif en {$this->currency}.");
                    DB::rollBack();
                    return;
                }
                if($this->subscription_amount <= 0) {
                    notyf()->error("Le montant quotidien à épargner doit être supérieur à zéro pour un carnet d'épargne.");
                    DB::rollBack();
                    return;
                }
            }

            // Définition des dates
            $startDate = now();

            // Si carte simple, pas de date de fin spécifique requise pour les cotisations, mais on garde la logique par défaut ou on adapte
            $endDate = $startDate->copy()->addDays(30);

            // Création de la carte
            $card = MembershipCard::create([
                'code' => $finalCode,
                'manual_code' => trim((string) $this->code),
                'card_stock_item_id' => $stockItem->id,
                'sold_by' => Auth::id(),
                'member_id' => $member->id,
                'user_id' => $this->agent_id,
                'currency' => $this->currency,
                'price' => $this->price,
                'subscription_amount' => $this->subscription_amount,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'is_active' => true,
                'card_type' => $this->card_type,
            ]);

            // Génération des mises UNIQUEMENT pour le carnet épargne
            if ($this->card_type === 'epargne' && $this->subscription_amount > 0 && $member->accounts()->where('type', 'savings')->where('currency', $this->currency)->where('status', 'Actif')->exists()) {
                for ($i = 0; $i < 31; $i++) {
                    $card->contributions()->create([
                        'membership_card_id' => $card->id,
                        'contribution_date' => $startDate->copy()->addDays($i),
                        'amount' => $this->subscription_amount,
                        'is_paid' => false,
                    ]);
                }
            }

            // Débit/Crédit Agent et Caisse (Logique existante conservée)
            // Note: Si devise USD, on devrait adapter les comptes, mais la demande spécifie "la logique de transactions reste la même"
            // On suppose ici que le système gère le multi-devise ou convertit.
            // Le code original force 'CDF'.

            $transactionCurrency = $this->card_type == 'epargne' ? 'CDF' : 'USD'; // Utiliser la devise de la carte

            // Débit du compte agent
            $agentAccount = AgentAccount::firstOrCreate(
                ['user_id' => Auth::user()->id, 'currency' => $transactionCurrency], // Créer compte en USD si besoin
                ['balance' => 0]
            );
            $agentAccount = AgentAccount::whereKey($agentAccount->id)->lockForUpdate()->firstOrFail();
            $agentAccount->balance += $this->price;
            $agentAccount->save();

            // Débit du compte agent des profits des carnets
            $membershipCardAccount = AgentAccount::firstOrCreate(
                ['user_id' => 97, 'currency' => $transactionCurrency],
                ['balance' => 0]
            );
            $membershipCardAccount = AgentAccount::whereKey($membershipCardAccount->id)->lockForUpdate()->firstOrFail();
            $membershipCardAccount->balance += $this->price;
            $membershipCardAccount->save();

            // Enregistrement de la transaction agent
            Transaction::create([
                'membership_card_id' => $card->id,
                'account_id' => null,
                'agent_account_id' => $agentAccount->id,
                'user_id' => Auth::user()->id,
                'type' => 'vente_carte_adhesion',
                'currency' => $transactionCurrency,
                'amount' => $this->price,
                'balance_after' => $agentAccount->balance,
                'description' => "Vente de carte ({$this->card_type}) #{$finalCode} à {$member->name} - Montant: {$this->price} {$transactionCurrency}",
            ]);

            // Enregistrement de la transaction profit
            Transaction::create([
                'membership_card_id' => $card->id,
                'account_id' => null,
                'agent_account_id' => $membershipCardAccount->id,
                'user_id' => 97,
                'type' => 'vente_carte_adhesion',
                'currency' => $transactionCurrency,
                'amount' => $this->price,
                'balance_after' => $membershipCardAccount->balance,
                'description' => "Vente de carte ({$this->card_type}) #{$finalCode} à {$member->name} - Montant: {$this->price} {$transactionCurrency}",
            ]);

            UserLogHelper::log_user_activity(
                action: 'achat_carte_adhesion',
                description: "Achat de la carte #{$card->id} ({$this->card_type}) pour le membre {$member->name} ({$member->code}), montant {$this->price} {$this->price_currency}"
            );

            $stockService->markSold($stockItem);
            DB::commit();

            $this->reset(['code', 'member_id', 'currency', 'price', 'subscription_amount', 'card_type']);

            // Remettre les valeurs par défaut pour éviter un état incohérent
            $this->updatedCardType('epargne');

            $this->dispatch('$refresh');
            $this->resetPage();
            notyf()->success('Carte achetée avec succès !');
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);
            notyf()->error('La vente n a pas pu etre enregistree. Veuillez reessayer ou contacter un administrateur.');
        }
    }

    public function showConfirmation()
    {
        Gate::authorize('ajouter-carnet', User::class);
        $this->validate();
        $member = User::find($this->member_id);
        $this->selectedMemberName = $member ? "{$member->name} {$member->postnom}" : 'Inconnu';
        $this->finalCodeForm = app(\App\Services\CardStockService::class)->composeCode(
            \App\Models\CardStockItem::find($this->stock_item_id),
            $this->code
        );

        $this->showConfirmationModal = true;
    }

    public function confirmPurchase()
    {
        $this->showConfirmationModal = false;
        $this->submit();
    }

    public function updatedFilterType()
    {
        $this->resetPage();
        if ($this->filterType !== 'range') {
            $this->reset(['startDate', 'endDate']);
        }
    }

    public function updatedStartDate()
    {
        $this->resetPage();
    }

    public function updatedEndDate()
    {
        $this->resetPage();
    }

    public function render()
    {
        // Construction des statistiques pour ApexCharts
        $labels = ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'];
        $totals = [0, 0, 0, 0, 0, 0, 0];

        $startOfWeek = now()->startOfWeek();
        $endOfWeek   = now()->endOfWeek();

        $weeklyCards = MembershipCard::whereBetween('created_at', [$startOfWeek, $endOfWeek])
            ->selectRaw('DAYOFWEEK(created_at) as day, count(*) as count')
            ->groupBy('day')
            ->pluck('count', 'day')
            ->toArray();

        // Réaligner avec lundi (2 dans DAYOFWEEK MySQL)
        foreach ($weeklyCards as $dayOfWeek => $count) {
            $index = ($dayOfWeek == 1) ? 6 : $dayOfWeek - 2;
            if (isset($totals[$index])) {
                $totals[$index] = $count;
            }
        }

        $trends = [
            'labels' => $labels,
            'total'  => $totals,
        ];

        // Filtrage de la liste des cartes
        $query = MembershipCard::with(['member', 'agent']);

        if (!empty($this->searchCard)) {
            $query->where('code', 'like', '%' . $this->searchCard . '%')
                ->orWhereHas('member', function ($q) {
                    $q->where('name', 'like', '%' . $this->searchCard . '%')
                      ->orWhere('postnom', 'like', '%' . $this->searchCard . '%');
                });
        }

        $cards = $query->latest()->paginate($this->perPage);

        return view('livewire.purchase-membership-card', [
            'cards'  => $cards,
            'trends' => $trends,
            'availableStock' => \App\Models\CardStockItem::where('status', 'with_collector')->where('collector_id', $this->agent_id)->where('card_type', $this->card_type)->orderBy('id')->get(),
        ]);
    }

    private function getWeeklyTrends()
    {
        $startOfWeek = now()->startOfWeek();
        $endOfWeek = now()->endOfWeek();

        // Compter le nombre de carnets créés par jour
        $salesByDay = MembershipCard::select(
                DB::raw('DATE(created_at) as date'),
                DB::raw('COUNT(*) as total')
            )
            ->whereBetween('created_at', [$startOfWeek, $endOfWeek])
            ->groupBy('date')
            ->pluck('total', 'date');

        $labels = [];
        $totals = [];

        // Boucle du Lundi au Dimanche
        for ($i = 0; $i < 7; $i++) {
            $date = $startOfWeek->copy()->addDays($i);
            $dateString = $date->format('Y-m-d');

            // Exemple d'étiquette : "Lun 20/05"
            $labels[] = ucfirst($date->locale('fr')->isoFormat('ddd D/MM'));
            $totals[] = (int) $salesByDay->get($dateString, 0);
        }

        return [
            'labels' => $labels,
            'total'  => $totals,
        ];
    }

    // Ouvre le modal de modification
    public function editCard($cardId)
    {
        Gate::authorize('modifier-carnet', User::class);
        $card = MembershipCard::with(['member', 'contributions'])->find($cardId);

        if (!$card) {
            notyf()->error('Carte introuvable.');
            return;
        }

        $this->resetErrorBag();
        $this->resetEditForm();

        // Carnet retiré ou clôturé : seul l'agent collecteur peut encore changer.
        $this->edit_agent_only = $this->agentSeulModifiable($card);
        // Argent déjà reçu sur ce carnet : le client et la devise ne peuvent plus changer.
        $this->edit_has_money = $this->argentDejaRecu($card);

        $this->editCardId = $card->id;
        $this->edit_code = $card->code;
        $this->edit_currency = $card->currency;
        $this->edit_price_currency = $card->price_currency ?? ($card->card_type === 'epargne' ? 'CDF' : 'USD');
        $this->edit_price = $card->price;
        $this->edit_subscription_amount = $card->subscription_amount;
        $this->edit_agent_id = $card->user_id;
        $this->edit_card_type = $card->card_type;
        $this->edit_member_id = $card->member_id;
        $this->edit_member_label = $this->libelleMembre($card->member);
        $this->edit_paid_total = (float) $card->contributions->where('is_paid', true)->sum('amount');
        $this->edit_lines = $card->contributions
            ->sortBy([['contribution_date', 'asc'], ['id', 'asc']])
            ->values()
            ->map(fn ($c) => [
                'id' => $c->id,
                'date' => $c->contribution_date ? Carbon::parse($c->contribution_date)->format('d/m/Y') : '-',
                'was_paid' => (bool) $c->is_paid,
            ])->all();
        $this->edit_paid_ids = $card->contributions->where('is_paid', true)->pluck('id')->map(fn ($id) => (string) $id)->values()->all();

        $this->editModal = true;
    }

    /** Recherche du client dans le formulaire de modification. */
    public function updatedEditMemberSearch()
    {
        $query = trim((string) $this->edit_member_search);
        if ($query === '' || $this->edit_has_money) {
            $this->edit_member_results = [];
            return;
        }

        $terms = preg_split('/\s+/', $query);
        $this->edit_member_results = User::where('role', 'membre')
            ->where(function ($mainQuery) use ($terms) {
                foreach ($terms as $term) {
                    $mainQuery->where(function ($q) use ($term) {
                        $q->where('code', 'like', "%{$term}%")
                            ->orWhere('name', 'like', "%{$term}%")
                            ->orWhere('postnom', 'like', "%{$term}%")
                            ->orWhere('prenom', 'like', "%{$term}%")
                            ->orWhere('telephone', 'like', "%{$term}%");
                    });
                }
            })
            ->limit(10)
            ->get(['id', 'code', 'name', 'postnom', 'prenom'])
            ->toArray();
    }

    public function selectEditMember(int $id)
    {
        $user = User::where('role', 'membre')->find($id);
        if ($user) {
            $this->edit_member_id = $user->id;
            $this->edit_member_label = $this->libelleMembre($user);
        }
        $this->edit_member_search = '';
        $this->edit_member_results = [];
    }

    /**
     * Nouvelle mise sur un carnet qui a déjà des mises payées : l'argent reçu est réparti
     * en mises du nouveau montant (ex. 2 x 10 000 = 4 x 5 000). Les lignes déjà payées restent
     * cochées en premier, puis les plus anciennes lignes impayées. L'utilisateur peut ensuite
     * cocher ou décocher les lignes à la main ; le serveur revérifie tout à l'enregistrement.
     */
    public function updatedEditSubscriptionAmount($value)
    {
        if ($this->edit_paid_total <= 0 || !is_numeric($value) || (float) $value <= 0) {
            return;
        }

        $nombre = $this->nombreDeMises((float) $this->edit_paid_total, (float) $value);
        if ($nombre === null || $nombre > count($this->edit_lines)) {
            return; // Le message d'écart s'affiche dans le formulaire.
        }

        $dejaPayees = collect($this->edit_lines)->where('was_paid', true)->pluck('id');
        $impayees = collect($this->edit_lines)->where('was_paid', false)->pluck('id');
        $this->edit_paid_ids = $dejaPayees->concat($impayees)->take($nombre)->map(fn ($id) => (string) $id)->values()->all();
    }

    // Validation et mise à jour
    public function updateCard()
    {
        Gate::authorize('modifier-carnet', User::class);

        $carnet = MembershipCard::find($this->editCardId);
        if (!$carnet) {
            notyf()->error('Carte introuvable.');
            return;
        }

        if ($this->agentSeulModifiable($carnet)) {
            $this->reaffecterAgent($carnet);
            return;
        }

        $this->validate([
            'edit_member_id' => 'required|exists:users,id',
            'edit_currency' => 'required|in:CDF,USD',
            'edit_subscription_amount' => 'required|numeric|min:0',
            'edit_agent_id' => 'required|exists:users,id',
            'edit_paid_ids' => 'array',
        ], [
            'edit_member_id.required' => 'Choisissez le client.',
            'edit_agent_id.required' => 'Choisissez l\'agent collecteur.',
        ]);

        try {
            $changements = DB::transaction(fn () => $this->appliquerModification());
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            notyf()->error('La modification n\'a pas pu être enregistrée. Veuillez réessayer.');
            return;
        }

        $this->editModal = false;
        $this->resetEditForm();
        $this->dispatch('$refresh');
        notyf()->success($changements ? 'Carnet modifié avec succès.' : 'Aucune modification à enregistrer.');
    }

    /**
     * Applique la modification dans une transaction, carnet verrouillé (un versement simultané
     * attend la fin). Tout est revérifié à partir de la base, pas du formulaire.
     *
     * @return bool vrai si quelque chose a changé
     */
    private function appliquerModification(): bool
    {
        $card = MembershipCard::whereKey($this->editCardId)->lockForUpdate()->firstOrFail();
        $card->load(['member', 'agent']);
        $lignes = $card->contributions()->lockForUpdate()->orderBy('contribution_date')->orderBy('id')->get();
        $argentRecu = round((float) $lignes->where('is_paid', true)->sum('amount'), 2);
        $aDeLArgent = $this->argentDejaRecu($card);
        $estEpargne = $card->card_type === 'epargne';

        $nouveauMembre = User::findOrFail($this->edit_member_id);
        $nouvelAgent = User::findOrFail($this->edit_agent_id);
        $nouvelleDevise = $this->edit_currency;
        $nouvelleMise = $estEpargne ? round((float) $this->edit_subscription_amount, 2) : (float) $card->subscription_amount;
        $ancienneMise = round((float) $card->subscription_amount, 2);

        $membreChange = (int) $nouveauMembre->id !== (int) $card->member_id;
        $deviseChange = $nouvelleDevise !== $card->currency;
        $agentChange = (int) $nouvelAgent->id !== (int) $card->user_id;
        $miseChange = $estEpargne && abs($nouvelleMise - $ancienneMise) > 0.001;

        if ($nouveauMembre->role !== 'membre') {
            throw \Illuminate\Validation\ValidationException::withMessages(['edit_member_id' => 'Le carnet doit appartenir à un membre.']);
        }
        if ($agentChange && !in_array($nouvelAgent->role, ['recouvreur', 'admin'], true)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['edit_agent_id' => 'L\'agent doit être un collecteur ou un admin.']);
        }
        if (($membreChange || $deviseChange) && $aDeLArgent) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'edit_member_id' => 'Des mises sont déjà payées sur ce carnet : le client et la devise ne peuvent plus changer.',
            ]);
        }
        if ($membreChange || $deviseChange) {
            $typeCompte = $this->typeCompteDuCarnet($card);
            $compteActif = $nouveauMembre->accounts()->where('type', $typeCompte)->where('currency', $nouvelleDevise)->where('status', 'Actif')->exists();
            if (!$compteActif) {
                $libelle = $typeCompte === 'savings' ? 'épargne' : 'courant';
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'edit_member_id' => "Ce membre ne possède aucun compte {$libelle} actif en {$nouvelleDevise}.",
                ]);
            }
        }
        if ($estEpargne && $nouvelleMise <= 0) {
            throw \Illuminate\Validation\ValidationException::withMessages(['edit_subscription_amount' => 'La mise journalière doit être supérieure à zéro.']);
        }

        // Lignes de mises : quelles lignes sont payées après la modification
        $idsPayes = $lignes->where('is_paid', true)->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $idsCoches = collect($this->edit_paid_ids)->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
        $lignesChangent = $estEpargne && $idsCoches !== $idsPayes;

        if ($estEpargne && ($miseChange || $lignesChangent)) {
            $inconnus = array_diff($idsCoches, $lignes->pluck('id')->map(fn ($id) => (int) $id)->all());
            if ($inconnus) {
                throw \Illuminate\Validation\ValidationException::withMessages(['edit_paid_ids' => 'Ligne de mise inconnue pour ce carnet.']);
            }
            $totalCoche = round(count($idsCoches) * $nouvelleMise, 2);
            if (abs($totalCoche - $argentRecu) > 0.001) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'edit_paid_ids' => 'Les mises cochées font ' . $this->montant($totalCoche) . " {$card->currency} alors que le client a déjà versé "
                        . $this->montant($argentRecu) . " {$card->currency}. Cochez exactement " . $this->nombreAttendu($argentRecu, $nouvelleMise) . '.',
                ]);
            }
        }

        if (!$membreChange && !$deviseChange && !$agentChange && !$miseChange && !$lignesChangent) {
            return false;
        }

        $details = [];
        $ancienMembre = $card->member;
        $ancienAgent = $card->agent;

        if ($estEpargne && ($miseChange || $lignesChangent)) {
            foreach ($lignes as $ligne) {
                $payee = in_array((int) $ligne->id, $idsCoches, true);
                $ligne->update(['amount' => $nouvelleMise, 'is_paid' => $payee]);
            }
            if ($lignesChangent && $argentRecu > 0) {
                $details[] = 'mises payées : ' . count($idsPayes) . ' → ' . count($idsCoches)
                    . ' (total versé inchangé : ' . $this->montant($argentRecu) . " {$card->currency})";
            }
        }

        if ($miseChange) {
            $details[] = 'mise journalière : ' . $this->montant($ancienneMise) . ' → ' . $this->montant($nouvelleMise) . " {$card->currency}";
            if ($card->first_mise_retained) {
                $details[] = $this->ajusterRetenue($card, $ancienneMise, $nouvelleMise);
            }
        }
        if ($membreChange) {
            $details[] = 'client : ' . $this->libelleMembre($ancienMembre) . ' → ' . $this->libelleMembre($nouveauMembre);
        }
        if ($deviseChange) {
            $details[] = "devise : {$card->currency} → {$nouvelleDevise}";
        }
        if ($agentChange) {
            $details[] = 'agent : ' . ($ancienAgent ? trim("{$ancienAgent->name} {$ancienAgent->postnom}") . " (#{$ancienAgent->id})" : 'aucun')
                . ' → ' . trim("{$nouvelAgent->name} {$nouvelAgent->postnom}") . " (#{$nouvelAgent->id})";
        }

        $card->update([
            'member_id' => $nouveauMembre->id,
            'currency' => $nouvelleDevise,
            'subscription_amount' => $nouvelleMise,
            'user_id' => $nouvelAgent->id,
        ]);

        UserLogHelper::log_user_activity(
            action: 'modification_carte_adhesion',
            description: "Modification du carnet #{$card->id} ({$card->code}) : " . implode(' ; ', $details)
        );

        return true;
    }

    /**
     * La 1re mise a déjà été retenue (commission) avec l'ancien montant : la retenue suit la
     * nouvelle mise. La différence passe entre le compte du client et le compte des retenus,
     * avec une écriture de chaque côté.
     */
    private function ajusterRetenue(MembershipCard $card, float $ancienneMise, float $nouvelleMise): string
    {
        $difference = round($ancienneMise - $nouvelleMise, 2); // > 0 : rendu au client ; < 0 : retenu en plus
        $typeCompte = $this->typeCompteDuCarnet($card);

        $compte = Account::firstOrCreate(
            ['user_id' => $card->member_id, 'currency' => $card->currency, 'type' => $typeCompte],
            ['balance' => 0]
        );
        $compte = Account::whereKey($compte->id)->lockForUpdate()->firstOrFail();

        if ($difference < 0 && (float) $compte->balance < abs($difference)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'edit_subscription_amount' => 'Solde insuffisant sur le compte du client pour compléter la retenue de la 1re mise ('
                    . $this->montant(abs($difference)) . " {$card->currency}).",
            ]);
        }

        $compteRetenus = AgentAccount::firstOrCreate(
            ['user_id' => \App\Livewire\Members\MemberDetails::RETAINED_ACCOUNT_USER_ID, 'currency' => $card->currency],
            ['balance' => 0]
        );
        $compteRetenus = AgentAccount::whereKey($compteRetenus->id)->lockForUpdate()->firstOrFail();

        $compte->balance = round((float) $compte->balance + $difference, 2);
        $compte->save();
        $compteRetenus->balance = round((float) $compteRetenus->balance - $difference, 2);
        $compteRetenus->save();

        $client = $card->member;
        $auteur = Auth::user();
        $description = "Ajustement retenu de la carte #{$card->id} ({$card->code}) Client: {$client?->code} {$client?->name} {$client?->postnom} : mise "
            . $this->montant($ancienneMise) . ' → ' . $this->montant($nouvelleMise) . " {$card->currency} par {$auteur->name} {$auteur->postnom}";

        Transaction::create([
            'membership_card_id' => $card->id,
            'account_id' => $compte->id,
            'agent_account_id' => null,
            'user_id' => $card->member_id,
            'type' => 'ajustement_retenu_carnet',
            'currency' => $card->currency,
            'amount' => $difference,
            'balance_after' => $compte->balance,
            'description' => $description,
        ]);
        Transaction::create([
            'membership_card_id' => $card->id,
            'account_id' => null,
            'agent_account_id' => $compteRetenus->id,
            'user_id' => \App\Livewire\Members\MemberDetails::RETAINED_ACCOUNT_USER_ID,
            'type' => 'ajustement_retenu_carnet',
            'currency' => $card->currency,
            'amount' => -$difference,
            'balance_after' => $compteRetenus->balance,
            'description' => $description,
        ]);

        return $difference > 0
            ? 'retenue 1re mise : ' . $this->montant($difference) . " {$card->currency} rendus au client"
            : 'retenue 1re mise : ' . $this->montant(abs($difference)) . " {$card->currency} retenus en plus";
    }

    /** Vrai si le carnet est retiré ou clôturé : seul l'agent collecteur peut alors changer. */
    private function agentSeulModifiable(MembershipCard $card): bool
    {
        return !$card->is_active;
    }

    /** Vrai si de l'argent a déjà été reçu sur ce carnet (mise payée ou 1re mise retenue). */
    private function argentDejaRecu(MembershipCard $card): bool
    {
        return (bool) $card->first_mise_retained || $card->contributions()->where('is_paid', true)->exists();
    }

    /** Compte du client qui reçoit les mises de ce carnet (même règle que les versements). */
    private function typeCompteDuCarnet(MembershipCard $card): string
    {
        if ($card->card_type !== 'epargne') {
            return 'current';
        }

        return $card->created_at && $card->created_at->lt(Carbon::parse(\App\Livewire\Members\MemberDetails::CARD_MIGRATION_DATE))
            ? 'current'
            : 'savings';
    }

    /** Nombre de mises que représente l'argent reçu, ou null si le montant ne tombe pas juste. */
    private function nombreDeMises(float $argentRecu, float $mise): ?int
    {
        if ($mise <= 0) {
            return null;
        }
        $nombre = (int) round($argentRecu / $mise);

        return abs($nombre * $mise - $argentRecu) < 0.001 ? $nombre : null;
    }

    private function nombreAttendu(float $argentRecu, float $mise): string
    {
        $nombre = $this->nombreDeMises($argentRecu, $mise);

        return $nombre === null
            ? 'un nombre de mises dont le total égale ce montant (impossible avec cette mise : choisissez une autre mise)'
            : "{$nombre} mise(s)";
    }

    private function montant(float $valeur): string
    {
        return number_format($valeur, 2, ',', ' ');
    }

    private function libelleMembre(?User $membre): string
    {
        return $membre ? trim("{$membre->code} {$membre->name} {$membre->postnom} {$membre->prenom}") . " (#{$membre->id})" : 'aucun';
    }

    private function resetEditForm(): void
    {
        $this->reset([
            'editCardId', 'edit_code', 'edit_currency', 'edit_price_currency', 'edit_price', 'edit_subscription_amount',
            'edit_agent_id', 'edit_card_type', 'edit_agent_only', 'edit_has_money', 'edit_member_id', 'edit_member_label',
            'edit_member_search', 'edit_member_results', 'edit_paid_total', 'edit_lines', 'edit_paid_ids',
        ]);
    }

    /**
     * Réaffecte le carnet à un autre agent collecteur, sans toucher au reste
     * (code, devise, prix, mises, transactions passées). Trace : ancien et nouvel agent.
     */
    private function reaffecterAgent(MembershipCard $card): void
    {
        $this->validate(['edit_agent_id' => 'required|exists:users,id'], [
            'edit_agent_id.required' => 'Choisissez le nouvel agent collecteur.',
        ]);

        $ancien = $card->agent;
        $nouveau = User::find($this->edit_agent_id);

        if ((int) $card->user_id !== (int) $nouveau->id) {
            $card->update(['user_id' => $nouveau->id]);

            UserLogHelper::log_user_activity(
                action: 'reaffectation_agent_carnet',
                description: "Carnet #{$card->id} ({$card->code}) du membre {$card->member?->name} : agent "
                    . ($ancien ? trim("{$ancien->name} {$ancien->postnom}") . " (#{$ancien->id})" : 'aucun')
                    . ' → ' . trim("{$nouveau->name} {$nouveau->postnom}") . " (#{$nouveau->id})"
            );
        }

        $this->editModal = false;
        $this->resetEditForm();
        $this->dispatch('$refresh');
        notyf()->success('Agent collecteur du carnet modifié.');
    }

    public function desactivateorActivateMembershipCard($cardId, $action)
    {
        Gate::authorize('supprimer-carnet', User::class);

        $card = MembershipCard::find($cardId);
        if (!$card) {
            notyf()->error("Carte non trouvée.");
            return;
        }

        if ($card->cancelled_at) {
            notyf()->error('Une vente annulée ne peut pas être réactivée.');
            return;
        }

        if ($action === 'activate') {
            if ($card->is_active) {
                notyf()->error("La carte est déjà active.");
                return;
            }

            $card->is_active = true;
            $card->save();

            UserLogHelper::log_user_activity(
                action: 'activation_carte_adhesion',
                description: "Activation de la carte #{$card->id} pour le membre {$card->member->name} {$card->member->postnom} ({$card->member->code})"
            );

            $this->dispatch('$refresh');
            $this->resetPage();
            notyf()->success("Carte activée avec succès.");
            return;
        } elseif ($action === 'desactivate') {

            if (!$card->is_active) {
                notyf()->error("La carte est déjà désactivée.");
                return;
            }

            $card->is_active = false;
            $card->save();

            UserLogHelper::log_user_activity(
                action: 'desactivation_carte_adhesion',
                description: "Désactivation de la carte #{$card->id} pour le membre {$card->member->name} {$card->member->postnom} ({$card->member->code})"
            );

            $this->dispatch('$refresh');
            $this->resetPage();
            notyf()->success("Carte désactivée avec succès.");
            return;
        } else {
            notyf()->error("Action invalide.");
            return;
        }
    }

    public function deleteCard($cardId)
    {
        Gate::authorize('supprimer-carnet', User::class);

        $card = MembershipCard::with(['contributions', 'member'])->find($cardId);

        if (!$card) {
            notyf()->error("Carte non trouvée.");
            return;
        }

        // Vérifier si des contributions ont été payées
        if ($card->contributions()->where('is_paid', true)->exists()) {
            notyf()->error("Impossible de supprimer un carnet dont les contributions ont déjà commencé.");
            return;
        }

        if ($card->card_stock_item_id) {
            notyf()->error('Utilisez l annulation depuis la gestion du stock.');
            return;
        }

        try {
            DB::beginTransaction();

            $transactionCurrency = $card->price_currency ?? ($card->card_type === 'epargne' ? 'CDF' : 'USD');
            $price = $card->price;

            // Rechercher les transactions originales de vente liées à cette carte
            // On cherche par le type, la devise, le montant et le code de la carte dans la description
            $originalTransactions = Transaction::where('type', 'vente_carte_adhesion')
                ->where('currency', $transactionCurrency)
                ->where('amount', $price)
                ->where('description', 'like', "%#{$card->code}%")
                ->get();

            if ($originalTransactions->isEmpty()) {
                // Fallback: Recherche par nom du membre si le code n'est pas dans la description (pour les anciens carnets)
                $originalTransactions = Transaction::where('type', 'vente_carte_adhesion')
                    ->where('currency', $transactionCurrency)
                    ->where('amount', $price)
                    ->where('description', 'like', "%{$card->member->name}%")
                    ->whereBetween('created_at', [
                        $card->created_at->subMinutes(5),
                        $card->created_at->addMinutes(5)
                    ])
                    ->get();
            }

            if ($originalTransactions->isEmpty()) {
                throw new \Exception("Transactions de vente originales non trouvées. Impossible de déterminer les comptes à débiter.");
            }

            foreach ($originalTransactions as $origTrans) {
                $account = AgentAccount::find($origTrans->agent_account_id);
                if ($account) {
                    $account->balance -= $price;
                    $account->save();

                    // Créer la transaction d'annulation
                    Transaction::create([
                        'account_id' => null,
                        'agent_account_id' => $account->id,
                        'user_id' => $account->user_id, // L'agent propriétaire du compte
                        'type' => 'annulation_vente_carte_adhesion',
                        'currency' => $transactionCurrency,
                        'amount' => -$price,
                        'balance_after' => $account->balance,
                        'description' => "Annulation vente de carte ({$card->card_type}) #{$card->code} - Membre: {$card->member->name}",
                    ]);
                }
            }

            // Supprimer les contributions et la carte
            $card->contributions()->delete();
            $card->delete();

            UserLogHelper::log_user_activity(
                action: 'suppression_carte_adhesion',
                description: "Suppression de la carte #{$cardId} ({$card->code}) et annulation des transactions financières."
            );

            DB::commit();

            $this->dispatch('$refresh');
            $this->resetPage();
            notyf()->success("Carnet supprimé avec succès et montants débités des comptes correspondants.");
        } catch (\Throwable $e) {
            DB::rollBack();
            notyf()->error("Erreur lors de la suppression : " . $e->getMessage());
        }
    }
}
