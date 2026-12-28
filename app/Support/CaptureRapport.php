<?php

namespace App\Support;

use App\Services\CaptureService;
use Illuminate\Support\Collection;

/**
 * Met une capture en blocs numérotés, identiques à l'écran et dans le PDF.
 * Tout vient des chiffres enregistrés dans la capture.
 */
class CaptureRapport
{
    /** Titulaires d'une « caisse » qui sont en réalité des comptes de suivi (voir docs/captures-situation.md). */
    private const COMPTES_INTERNES = [95, 97, 195, 452, 472, 951];

    private const BLOCS_SITUATION = [
        ['Crédits', 'Ce que les clients doivent encore à l\'institution.', ['encours', 'interets_a_recevoir', 'penalites_a_recevoir', 'credits_en_cours', 'emprunteurs']],
        ['Retards de paiement', 'Quand une échéance est en retard, tout le capital restant du crédit est compté comme à risque.', ['credits_en_retard', 'risque_1', 'part_1', 'risque_30', 'part_30', 'risque_90', 'part_90']],
        ['Épargne des clients', 'L\'argent des clients que l\'institution garde et doit pouvoir rendre.', ['depots_dus', 'epargnants', 'soldes_negatifs']],
        ['Argent en caisse', 'Seules les vraies caisses comptent comme argent disponible. Les comptes internes (intérêts, commissions, charges, retenues…) servent au suivi.', ['caisse_centrale', 'caisses_guichet', 'caisses_total', 'comptes_internes']],
    ];

    /** Lignes calculées à l'affichage, à partir de la capture. */
    private const DERIVEES = [
        'part_1' => ['Part des crédits en retard de plus de 1 jour (PAR 1)', 'pourcentage'],
        'part_30' => ['Part des crédits en retard de plus de 30 jours (PAR 30)', 'pourcentage'],
        'part_90' => ['Part des crédits en retard de plus de 90 jours (PAR 90)', 'pourcentage'],
        'caisses_guichet' => ['Caisses des agents et guichets', 'montant'],
        'caisses_total' => ['Total de l\'argent en caisse', 'montant'],
        'comptes_internes' => ['Comptes internes (à ne pas ajouter aux caisses)', 'montant'],
    ];

    public static function estCompteInterne(?int $userId, string $nom): bool
    {
        return in_array($userId, self::COMPTES_INTERNES, true)
            || preg_match('/^\s*(COMPTE|COMMISSIONS?|RETENUE?S?)\b/iu', $nom) === 1;
    }

    /**
     * Ajoute aux chiffres de l'institution les totaux par nature de caisse et les parts en retard.
     *
     * @param Collection $caisses lignes de capture_caisses
     */
    public static function completer(array $valeurs, Collection $caisses): array
    {
        foreach (CaptureService::DEVISES as $devise) {
            $lignes = $caisses->where('devise', $devise)->where('nature', 'agent');
            [$internes, $guichets] = $lignes->partition(fn ($c) => self::estCompteInterne($c->user_id === null ? null : (int) $c->user_id, $c->nom));
            $centrale = (float) ($valeurs["situation|caisse_centrale|{$devise}"] ?? 0);

            $valeurs["situation|caisses_guichet|{$devise}"] = (float) $guichets->sum('solde');
            $valeurs["situation|comptes_internes|{$devise}"] = (float) $internes->sum('solde');
            $valeurs["situation|caisses_total|{$devise}"] = $centrale + (float) $guichets->sum('solde');
            $valeurs["situation|caisses_negatives|{$devise}"] = $guichets->filter(fn ($c) => $c->solde < 0)->count() + ($centrale < 0 ? 1 : 0);

            $encours = (float) ($valeurs["situation|encours|{$devise}"] ?? 0);
            foreach ([1, 30, 90] as $seuil) {
                $valeurs["situation|part_{$seuil}|{$devise}"] = $encours > 0
                    ? (float) ($valeurs["situation|risque_{$seuil}|{$devise}"] ?? 0) / $encours * 100 : null;
            }
        }

        return $valeurs;
    }

    /** @return array<int, array{titre: string, aide: string, lignes: array, nombres: array}> */
    public static function blocs(\DateTimeInterface $date, array $valeurs, ?array $reference): array
    {
        $jour = $date->format('d/m/Y');
        $definitions = CaptureService::SITUATION + self::DERIVEES;
        $blocs = [];
        foreach (self::BLOCS_SITUATION as [$titre, $aide, $codes]) {
            $blocs[] = self::bloc("{$titre} au {$jour}", $aide, 'situation', array_replace(array_flip($codes), array_intersect_key($definitions, array_flip($codes))), $valeurs, $reference);
        }
        $blocs[] = self::bloc("Membres au {$jour}", 'Les vrais clients, sans les comptes internes ni les comptes de test.', 'situation',
            array_filter(CaptureService::SITUATION, fn ($d) => $d[1] === 'nombre'), $valeurs, $reference);
        $blocs[] = self::bloc('Activité du mois, du ' . $date->format('01/m/Y') . " au {$jour}", 'Ce qui s\'est passé depuis le début du mois.', 'mois', CaptureService::ACTIVITE, $valeurs, $reference);
        $blocs[] = self::bloc('Activité de l\'année, du ' . $date->format('01/01/Y') . " au {$jour}", 'Ce qui s\'est passé depuis le 1er janvier.', 'annee', CaptureService::ACTIVITE, $valeurs, $reference);

        return $blocs;
    }

    /**
     * Chiffres par agent, plus une ligne pour ce qui n'est rattaché à personne :
     * le total du tableau est ainsi celui de l'institution.
     *
     * @return array<int, array{nom: string, valeurs: array<string, float>}>
     */
    public static function agents(Collection $agents, Collection $noms, array $valeurs): array
    {
        $lignes = [];
        $sommes = [];
        foreach ($agents as $id => $chiffres) {
            $lignes[] = ['nom' => $noms[$id] ?? "Agent n° {$id}", 'valeurs' => $chiffres->all()];
            foreach ($chiffres as $cle => $v) {
                $sommes[$cle] = ($sommes[$cle] ?? 0) + $v;
            }
        }
        $reste = [];
        foreach (['encours' => 'situation', 'risque_30' => 'situation', 'depots_dus' => 'situation', 'collecte_totale' => 'annee'] as $code => $periode) {
            foreach (CaptureService::DEVISES as $devise) {
                $ecart = (float) ($valeurs["{$periode}|{$code}|{$devise}"] ?? 0) - ($sommes["{$code}|{$devise}"] ?? 0);
                $reste["{$code}|{$devise}"] = abs($ecart) < 0.01 ? 0.0 : $ecart;
            }
        }
        if (array_filter($reste)) {
            $lignes[] = ['nom' => 'Sans agent', 'valeurs' => $reste];
        }

        return $lignes;
    }

    public static function nombre(?float $v, int $decimales = 2): string
    {
        return $v === null ? '—' : number_format($v, $decimales, ',', ' ');
    }

    private static function bloc(string $titre, string $aide, string $periode, array $definitions, array $valeurs, ?array $reference): array
    {
        $lignes = $nombres = [];
        foreach ($definitions as $code => [$nom, $unite]) {
            $cellule = fn (string $devise) => self::cellule($unite, $valeurs["{$periode}|{$code}|{$devise}"] ?? null, $reference, "{$periode}|{$code}|{$devise}");
            if ($unite === 'nombre') {
                $nombres[] = ['nom' => $nom] + $cellule('');
            } else {
                $lignes[] = ['nom' => $nom, 'cellules' => array_map($cellule, CaptureService::DEVISES)];
            }
        }

        return compact('titre', 'aide', 'lignes', 'nombres');
    }

    /** @return array{valeur: string, evolution: ?string} */
    private static function cellule(string $unite, ?float $v, ?array $reference, string $cle): array
    {
        $decimales = in_array($unite, ['montant', 'pourcentage'], true) ? 2 : 0;
        $valeur = self::nombre($v, $decimales) . ($unite === 'pourcentage' && $v !== null ? ' %' : '');
        if ($reference === null) {
            return ['valeur' => $valeur, 'evolution' => null];
        }
        $avant = $reference[$cle] ?? null;
        if ($v === null || $avant === null) {
            return ['valeur' => $valeur, 'evolution' => '—'];
        }
        $ecart = $v - $avant;
        $signe = $ecart > 0 ? '+' : '';
        $evolution = $signe . self::nombre($ecart, $decimales);
        if ($unite === 'pourcentage') {
            $evolution .= ' point(s)';
        } elseif ((float) $avant !== 0.0) {
            $evolution .= " ({$signe}" . self::nombre($ecart / abs($avant) * 100, 1) . ' %)';
        }

        return ['valeur' => $valeur, 'evolution' => $evolution];
    }
}
