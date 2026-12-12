<?php

namespace App\Livewire\Objectifs;

use App\Models\Objectif;
use App\Services\ObjectifProgressService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Suivi des objectifs : progression globale entreprise + classement et détail par agent.
 *
 * Vue personnelle : un utilisateur qui a seulement « voir-mes-objectifs » (Receptionniste, Recouvreur)
 * voit uniquement ses propres objectifs. L'agent est imposé côté serveur à chaque rendu :
 * changer ?agentId= ou ?vue= dans l'adresse ne donne jamais accès aux objectifs d'un collègue.
 */
class ObjectifsSuivi extends Component
{
    #[Url]
    public string $periodType = 'month';

    #[Url]
    public string $reference = '';

    #[Url]
    public string $vue = 'global'; // global | agents

    #[Url]
    public ?int $agentId = null;   // détail d'un agent

    public function mount(): void
    {
        abort_unless(Gate::any(['afficher-objectifs', 'voir-mes-objectifs']), 403);
        $this->imposerAgent();

        if (!array_key_exists($this->periodType, config('objectifs.periodes'))) {
            $this->periodType = 'month';
        }
        $this->reference = $this->validDate($this->reference) ?? now()->toDateString();
    }

    private function validDate(?string $date): ?string
    {
        try {
            return $date ? Carbon::parse($date)->toDateString() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function updatedPeriodType(): void
    {
        $this->validate(['periodType' => Rule::in(array_keys(config('objectifs.periodes')))]);
    }

    public function updatedReference(): void
    {
        $this->reference = $this->validDate($this->reference) ?? now()->toDateString();
    }

    public function precedente(): void
    {
        [$start] = ObjectifProgressService::periode($this->periodType, $this->reference);
        $this->reference = ObjectifProgressService::periodePrecedente($this->periodType, $start)->toDateString();
    }

    public function suivante(): void
    {
        [, $end] = ObjectifProgressService::periode($this->periodType, $this->reference);
        $this->reference = $end->copy()->addDay()->toDateString();
    }

    public function aujourdHui(): void
    {
        $this->reference = now()->toDateString();
    }

    public function voirAgent(?int $id): void
    {
        $this->agentId = $id;
        $this->vue = 'agents';
        $this->imposerAgent();
    }

    /** Vrai si l'utilisateur ne voit que ses propres objectifs. */
    private function vuePersonnelle(): bool
    {
        return ! Gate::allows('afficher-objectifs');
    }

    /** En vue personnelle, force l'agent connecté, quelles que soient l'adresse et les actions. */
    private function imposerAgent(): void
    {
        if ($this->vuePersonnelle()) {
            $this->vue = 'agents';
            $this->agentId = (int) Auth::id();
        }
    }

    /**
     * « À quoi me concentrer » : objectifs à atteindre (pas les plafonds) en vigilance ou en retard,
     * du plus en retard au moins en retard, avec le reste à faire et, pour un flux, le rythme par jour.
     */
    private function priorites(Collection $lignes, Carbon $end): array
    {
        $joursRestants = now()->startOfDay()->gt($end) ? 0 : now()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1;

        return $lignes
            ->filter(fn ($l) => $l['def']['direction'] === 'up' && in_array($l['statut'], ['danger', 'warning'], true) && $l['reste'] > 0)
            ->sortBy(fn ($l) => [$l['statut'] === 'danger' ? 0 : 1, $l['score']])
            ->take(3)
            ->map(fn ($l) => $l + [
                'jours_restants' => (int) $joursRestants,
                'par_jour' => $l['def']['nature'] === 'flux' && $joursRestants > 0 ? $l['reste'] / $joursRestants : null,
            ])
            ->values()
            ->all();
    }

    /** Regroupe les lignes de progression par groupe d'indicateurs, dans l'ordre du catalogue. */
    private function parGroupe(Collection $lignes, array $catalogue): array
    {
        $ordre = array_flip(array_keys($catalogue));
        $groupes = [];

        foreach ($lignes->sortBy(fn ($l) => [$ordre[$l['objectif']->indicator] ?? 999, $l['objectif']->currency]) as $ligne) {
            $groupes[$ligne['def']['group']][] = $ligne;
        }

        return $groupes;
    }

    public function render(ObjectifProgressService $service)
    {
        $this->imposerAgent();
        $personnel = $this->vuePersonnelle();

        [$start, $end, $label] = ObjectifProgressService::periode($this->periodType, $this->reference);
        $catalogue = $service->indicateurs(null, false);

        $objectifs = Objectif::with('agent:id,name,postnom,prenom')
            ->forPeriod($this->periodType, $start->toDateString())
            ->get();

        $progression = $service->progression($objectifs);

        $globales = $progression->filter(fn ($l) => $l['objectif']->user_id === null);
        $parAgent = $progression->filter(fn ($l) => $l['objectif']->user_id !== null)
            ->groupBy(fn ($l) => $l['objectif']->user_id);

        // Classement des agents : score moyen (réalisé plafonné à 100 % par objectif)
        $classement = $parAgent->map(function (Collection $lignes, $id) {
            $agent = $lignes->first()['objectif']->agent;

            return [
                'id'        => (int) $id,
                'nom'       => trim(($agent->name ?? '') . ' ' . ($agent->postnom ?? '') . ' ' . ($agent->prenom ?? '')),
                'total'     => $lignes->count(),
                'atteints'  => $lignes->where('statut_label', 'Atteint')->count(),
                'ok'        => $lignes->where('statut', 'success')->count(),
                'vigilance' => $lignes->where('statut', 'warning')->count(),
                'retard'    => $lignes->where('statut', 'danger')->count(),
                'score'     => round($lignes->avg('score'), 1),
            ];
        })->sortByDesc('score')->values();

        $agentDetail = null;
        if ($this->agentId && $parAgent->has($this->agentId)) {
            $agentDetail = [
                'info'    => $classement->firstWhere('id', $this->agentId),
                'groupes' => $this->parGroupe($parAgent->get($this->agentId), $catalogue),
            ];
        }

        // Vue personnelle : rang sans le nom des collègues + priorités ; rien d'autre ne part vers la vue.
        $monRang = null;
        $priorites = [];
        if ($personnel) {
            if ($agentDetail) {
                $monRang = ['position' => $classement->search(fn ($r) => $r['id'] === $this->agentId) + 1, 'total' => $classement->count()];
                $priorites = $this->priorites($parAgent->get($this->agentId), $end);
            }
            $classement = collect();
            $globales = collect();
        }

        return view('livewire.objectifs.objectifs-suivi', [
            'periodes'       => config('objectifs.periodes'),
            'groupesDef'     => config('objectifs.groupes'),
            'periodLabel'    => $label,
            'start'          => $start,
            'end'            => $end,
            'tempsEcoule'    => round(ObjectifProgressService::tempsEcoule($start, $end) * 100, 1),
            'globalGroupes'  => $this->parGroupe($globales, $catalogue),
            'scoreGlobal'    => $globales->isNotEmpty() ? round($globales->avg('score'), 1) : null,
            'classement'     => $classement,
            'agentDetail'    => $agentDetail,
            'canManage'      => Gate::allows('gerer-objectifs'),
            'personnel'      => $personnel,
            'monRang'        => $monRang,
            'priorites'      => $priorites,
        ]);
    }
}
