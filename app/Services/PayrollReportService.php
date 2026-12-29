<?php

namespace App\Services;

use App\Models\Payroll;
use App\Models\Salary;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Paie du personnel : filtres de l'historique (/paie-salarie) et contenu des deux exports.
 *
 * L'écran et les exports passent par requete() : ce qui est exporté suit toujours
 * les filtres affichés. Les exports ne gardent que les paiements « paid » (pas les annulés).
 *
 * Filtres : ['type' => day|week|month|range, 'debut' => Y-m-d, 'fin' => Y-m-d, 'recherche' => texte].
 * La période porte sur la date de paiement (created_at), pas sur le mois de paie (period).
 */
class PayrollReportService
{
    public const TEXTE = 'texte';
    public const ENTIER = 'entier';
    public const MONTANT = 'montant';

    /** Paiements correspondant aux filtres, annulés compris (comme à l'écran). */
    public function requete(array $filtres): Builder
    {
        $bornes = $this->bornes($filtres);

        return Payroll::query()
            ->with(['user', 'agent'])
            ->when($this->mots($filtres), fn ($q) => $q->whereHas('user', fn ($u) => $this->rechercher($u, $filtres)))
            ->when($bornes, fn ($q) => $q->whereBetween('created_at', $bornes));
    }

    /** Libellé de la période, repris en tête des fichiers. */
    public function periode(array $filtres): string
    {
        $bornes = $this->bornes($filtres);

        if (! $bornes) {
            return 'Toutes les dates';
        }

        [$debut, $fin] = [$bornes[0]->format('d/m/Y'), $bornes[1]->format('d/m/Y')];

        return $debut === $fin ? "Le {$debut}" : "Du {$debut} au {$fin}";
    }

    /** Une ligne par salaire versé. */
    public function listing(array $filtres): array
    {
        $paiements = $this->requete($filtres)->where('status', 'paid')->orderByDesc('created_at')->orderByDesc('id')->get();

        $lignes = $paiements->values()->map(function (Payroll $p, int $i) {
            [$brut, $retenue, $net] = $this->montants($p);

            return [
                $i + 1,
                $p->created_at->format('d/m/Y H:i'),
                (string) $p->user?->code,
                $this->nom($p->user),
                $this->nom($p->agent) ?: '—',
                (string) $p->period,
                $p->currency,
                $brut,
                $this->taux($p),
                $retenue,
                $net,
            ];
        });

        return $this->rapport(
            'Listing des salaires versés',
            $filtres,
            [
                ['N°', self::ENTIER], ['Date de paiement', self::TEXTE], ['Matricule', self::TEXTE], ['Agent', self::TEXTE],
                ['Caisse', self::TEXTE], ['Mois de paie', self::TEXTE], ['Devise', self::TEXTE], ['Salaire brut', self::MONTANT],
                ['Retenue (%)', self::MONTANT], ['Retenue', self::MONTANT], ['Net versé', self::MONTANT],
            ],
            $lignes,
            colonneDevise: 6,
            colonnesTotal: [7, 9, 10],
            note: 'Les paiements annulés ne figurent pas dans ce listing.',
        );
    }

    /**
     * Une ligne par agent et par devise : salaire fixe attribué et montants versés sur la période.
     * Un agent sans paiement reste visible (0 paiement), tout comme un agent payé
     * dont le salaire fixe a été supprimé ou changé de devise depuis.
     */
    public function masseSalariale(array $filtres): array
    {
        $agents = [];
        $agent = function (User $user, string $devise) use (&$agents): string {
            $cle = $user->id . '|' . $devise;
            $agents[$cle] ??= ['user' => $user, 'devise' => $devise, 'fixe' => 0.0, 'nombre' => 0, 'brut' => 0.0, 'retenue' => 0.0, 'net' => 0.0];

            return $cle;
        };

        Salary::query()->with('user')
            ->whereHas('user', fn ($u) => $this->rechercher($u, $filtres))
            ->get()
            ->each(function (Salary $s) use (&$agents, $agent) {
                $agents[$agent($s->user, $s->currency)]['fixe'] += (float) $s->amount;
            });

        $this->requete($filtres)->where('status', 'paid')->whereHas('user')->get()
            ->each(function (Payroll $p) use (&$agents, $agent) {
                $cle = $agent($p->user, $p->currency);
                [$brut, $retenue, $net] = $this->montants($p);
                $agents[$cle]['nombre']++;
                $agents[$cle]['brut'] += $brut;
                $agents[$cle]['retenue'] += $retenue;
                $agents[$cle]['net'] += $net;
            });

        $lignes = collect($agents)
            ->sortBy(fn ($a) => $a['devise'] . '|' . mb_strtolower($this->nom($a['user'])))
            ->values()
            ->map(fn ($a, int $i) => [
                $i + 1,
                (string) $a['user']->code,
                $this->nom($a['user']),
                (string) ($a['user']->profession ?: '—'),
                $a['devise'],
                $a['fixe'],
                $a['nombre'],
                $a['brut'],
                $a['retenue'],
                $a['net'],
            ]);

        return $this->rapport(
            'Masse salariale',
            $filtres,
            [
                ['N°', self::ENTIER], ['Matricule', self::TEXTE], ['Agent', self::TEXTE], ['Fonction', self::TEXTE],
                ['Devise', self::TEXTE], ['Salaire fixe', self::MONTANT], ['Paiements', self::ENTIER], ['Brut versé', self::MONTANT],
                ['Retenue', self::MONTANT], ['Net versé', self::MONTANT],
            ],
            $lignes,
            colonneDevise: 4,
            colonnesTotal: [5, 6, 7, 8, 9],
            note: 'Salaire fixe : montant attribué à ce jour. Montants versés : paiements de la période, hors paiements annulés.',
        );
    }

    /** @return array{titre: string, periode: string, recherche: string, colonnes: array, lignes: array, totaux: array, note: string} */
    private function rapport(string $titre, array $filtres, array $colonnes, Collection $lignes, int $colonneDevise, array $colonnesTotal, string $note): array
    {
        // Une ligne de total par devise : on n'additionne jamais des CDF et des USD.
        $totaux = $lignes->groupBy($colonneDevise)->sortKeys()->map(function (Collection $groupe, string $devise) use ($colonnes, $colonneDevise, $colonnesTotal) {
            $total = array_fill(0, count($colonnes), null);
            $total[1] = "TOTAL {$devise} ({$groupe->count()} ligne" . ($groupe->count() > 1 ? 's' : '') . ')';
            $total[$colonneDevise] = $devise;
            foreach ($colonnesTotal as $c) {
                $total[$c] = $colonnes[$c][1] === self::ENTIER ? (int) $groupe->sum($c) : round($groupe->sum($c), 2);
            }

            return $total;
        });

        return [
            'titre' => $titre,
            'periode' => $this->periode($filtres),
            'recherche' => trim((string) ($filtres['recherche'] ?? '')),
            'colonnes' => $colonnes,
            'lignes' => $lignes->all(),
            'totaux' => $totaux->values()->all(),
            'note' => $note,
        ];
    }

    /** Brut, retenue, net : même arrondi que le paiement dans PayrollComponent. */
    private function montants(Payroll $p): array
    {
        $brut = (float) $p->amount;
        $retenue = round($brut * ($this->taux($p) / 100), 2);

        return [$brut, $retenue, round($brut - $retenue, 2)];
    }

    private function taux(Payroll $p): float
    {
        return (float) ($p->retenu_rate ?? 10);
    }

    private function nom(?User $user): string
    {
        return $user ? trim("{$user->name} {$user->postnom}") : '';
    }

    /** @return array{0: Carbon, 1: Carbon}|null null = pas de limite de dates */
    private function bornes(array $filtres): ?array
    {
        return match ($filtres['type'] ?? 'month') {
            'day' => [today(), today()->endOfDay()],
            'week' => [now()->startOfWeek(), now()->endOfWeek()],
            'month' => [now()->startOfMonth(), now()->endOfMonth()],
            default => ! empty($filtres['debut']) && ! empty($filtres['fin'])
                ? [Carbon::parse($filtres['debut'])->startOfDay(), Carbon::parse($filtres['fin'])->endOfDay()]
                : null,
        };
    }

    private function mots(array $filtres): array
    {
        return preg_split('/\s+/u', trim((string) ($filtres['recherche'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
    }

    /** Chaque mot doit se trouver dans le nom, le postnom, le prénom ou le matricule. */
    private function rechercher($query, array $filtres): void
    {
        foreach ($this->mots($filtres) as $mot) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$mot}%")
                ->orWhere('postnom', 'like', "%{$mot}%")
                ->orWhere('prenom', 'like', "%{$mot}%")
                ->orWhere('code', 'like', "%{$mot}%"));
        }
    }
}
