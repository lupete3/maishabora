<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Données de la fiche client imprimable (format du formulaire papier MAISHA BORA).
 *
 * Une seule structure sert à la fiche remplie et à la fiche vierge ($member = null) :
 *  - « valeurs » : textes à écrire sur les lignes (vides pour la fiche vierge) ;
 *  - « cases »   : cases à cocher, déduites des données saisies en texte libre.
 *
 * Règles :
 *  - Héritier : la personne de référence (nom et téléphone), selon la décision de la gérance.
 *  - Souscription : Épargne = carnet d'épargne actif ; Courant = compte avec un solde positif ;
 *    Bloqué = dépôt à terme en cours. Chaque fois par devise (USD, CDF).
 *  - Une valeur qui ne correspond à aucune case est cochée « Autre » et écrite à côté.
 */
class FicheClientService
{
    public function donnees(?User $member): array
    {
        if (! $member) {
            return ['vierge' => true, 'valeurs' => [], 'cases' => [], 'autres' => []];
        }

        $member->loadMissing('agent');

        $cases = [];
        $autres = [];

        $cases['sexe'] = match (true) {
            Str::startsWith($this->normaliser($member->sexe), 'm') => 'masculin',
            Str::startsWith($this->normaliser($member->sexe), 'f') => 'feminin',
            default => null,
        };

        [$cases['piece'], $autres['piece']] = $this->classer($member->type_piece, [
            'electeur' => 'electeur', 'permis' => 'permis', 'passeport' => 'passeport',
        ]);

        [$cases['etat_civil'], $autres['etat_civil']] = $this->classer($member->etat_civil, [
            'mari' => 'marie', 'celibataire' => 'celibataire', 'veu' => 'veuf', 'divorc' => 'divorce',
        ]);

        [$cases['profession'], $autres['profession']] = $this->classer($member->profession, [
            'commer' => 'commerce', 'etat' => 'agent_etat', 'fonctionnaire' => 'agent_etat', 'etudiant' => 'etudiant',
        ]);

        [$cases['nationalite'], $autres['nationalite']] = $this->classer($member->nationalite, ['congolais' => 'congolaise']);

        [$cases['etude'], $autres['etude']] = $this->classer($member->niveau_etude, [
            'primaire' => 'primaire', 'secondaire' => 'secondaire', 'universit' => 'universite',
            'licenci' => 'universite', 'gradu' => 'universite', 'master' => 'universite', 'doctorat' => 'universite',
        ]);

        $cases['souscription'] = $this->souscriptions($member->id);
        $cases['adhesion'] = 'individuelle'; // l'application n'enregistre pas encore les groupes solidaires

        $agent = $member->agent;

        return [
            'vierge' => false,
            'valeurs' => [
                'date' => now()->format('d/m/Y'),
                'photo' => $this->photo($member->photo_profil),
                'nom' => trim(implode(' ', array_filter([$member->name, $member->postnom, $member->prenom]))),
                'code' => $member->code,
                'naissance' => $member->date_naissance ? \Carbon\Carbon::parse($member->date_naissance)->format('d/m/Y') : null,
                'lieu_naissance' => $member->lieu_naissance,
                'telephone' => $member->telephone,
                'email' => $member->email,
                'numero_piece' => $member->numero_piece,
                'dependants' => $member->nombre_dependants,
                'revenu' => $member->revenu_mensuel !== null ? number_format((float) $member->revenu_mensuel, 2, ',', ' ') : null,
                'source_revenu' => $member->source_revenu,
                'employeur' => $member->nom_employeur,
                'conjoint' => $member->nom_conjoint,
                'telephone_conjoint' => $member->telephone_conjoint,
                'reference' => $member->nom_reference,
                'telephone_reference' => $member->telephone_reference,
                'lien_reference' => $member->lien_reference,
                'adresse' => $member->adresse_physique,
                'province' => $member->province,
                'ville' => $member->ville,
                'commune' => $member->commune,
                'quartier' => $member->quartier,
                'adhesion' => $member->date_adhesion ? \Carbon\Carbon::parse($member->date_adhesion)->format('d/m/Y') : null,
                'agent' => $agent ? trim(implode(' ', array_filter([$agent->name, $agent->postnom, $agent->prenom]))) : null,
                'heritier' => $member->nom_reference,
                'telephone_heritier' => $member->telephone_reference,
            ],
            'cases' => $cases,
            'autres' => array_filter($autres),
        ];
    }

    /** Adresse publique de la photo du membre, seulement si le fichier existe encore. */
    private function photo(?string $chemin): ?string
    {
        if (! $chemin) {
            return null;
        }

        return \Illuminate\Support\Facades\Storage::disk('public')->exists($chemin)
            ? \Illuminate\Support\Facades\Storage::url($chemin)
            : null;
    }

    /**
     * Range un texte libre dans une case : [case, texte « Autre »].
     * Rien de saisi → [null, null] ; aucune correspondance → ['autre', texte saisi].
     */
    private function classer(?string $valeur, array $motsCles): array
    {
        $texte = $this->normaliser($valeur);
        if ($texte === '') {
            return [null, null];
        }

        foreach ($motsCles as $mot => $case) {
            if (str_contains($texte, $mot)) {
                return [$case, null];
            }
        }

        return ['autre', trim((string) $valeur)];
    }

    private function normaliser(?string $valeur): string
    {
        return Str::lower(Str::ascii(trim((string) $valeur)));
    }

    /** Cases de souscription cochées, sous la forme « epargne_USD », « courant_CDF », « bloque_USD »… */
    private function souscriptions(int $memberId): array
    {
        $cases = [];

        if (Schema::hasTable('membership_cards')) {
            DB::table('membership_cards')->where('member_id', $memberId)->where('card_type', 'epargne')
                ->where('is_active', true)->whereNull('cancelled_at')
                ->distinct()->pluck('currency')
                ->each(function ($devise) use (&$cases) { $cases[] = 'epargne_' . strtoupper($devise); });
        }

        if (Schema::hasTable('accounts')) {
            DB::table('accounts')->where('user_id', $memberId)->where('balance', '>', 0)
                ->distinct()->pluck('currency')
                ->each(function ($devise) use (&$cases) { $cases[] = 'courant_' . strtoupper($devise); });
        }

        if (Schema::hasTable('term_deposits')) {
            DB::table('term_deposits')->where('user_id', $memberId)->where('status', 'active')
                ->distinct()->pluck('currency')
                ->each(function ($devise) use (&$cases) { $cases[] = 'bloque_' . strtoupper($devise); });
        }

        return array_values(array_unique($cases));
    }
}
