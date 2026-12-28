<?php

namespace App\Support;

/**
 * Résumé d'une capture en langage simple : six chiffres clés par devise, une phrase et un signal.
 *
 * Les phrases sont construites par des règles fixes à partir des chiffres enregistrés dans la capture ;
 * rien n'est recalculé sur les données actuelles.
 */
class CaptureResume
{
    /** Instruction 004 de la BCC (14/04/2012) : portefeuille à risque inférieur à 5 %. */
    public const PAR_MAX = 5;

    /** Réglage de l'application, déjà utilisé par le tableau de bord décisionnel ; pas une norme de la BCC. */
    public const PAR_CRITIQUE = 10;

    /** Inspiré du minimum de liquidité immédiate de l'instruction 002 de la BCC (14/04/2012). */
    public const LIQUIDITE_MIN = 20;

    /** Réglage de l'application, déjà utilisé par le tableau de bord décisionnel ; pas une norme de la BCC. */
    public const LIQUIDITE_CRITIQUE = 10;

    public const SIGNAUX = [
        'success' => 'Bon',
        'warning' => 'À surveiller',
        'danger' => 'Critique',
        'info' => 'Information',
    ];

    /**
     * @param array<string, float> $valeurs chiffres de l'institution, passés par CaptureRapport::completer() : ["periode|code|devise" => valeur]
     * @param array<string, float> $reference mêmes chiffres dans la capture comparée, ou vide
     * @return array<int, array{titre: string, valeur: string, phrase: string, signal: string, evolution: ?string}> vide si la devise n'est pas utilisée
     */
    public static function pour(string $devise, array $valeurs, array $reference = []): array
    {
        $v = self::chiffres($devise, $valeurs);
        if (! array_filter($v)) {
            return [];
        }
        $r = $reference ? self::chiffres($devise, $reference) : null;

        $montant = fn (float $x) => self::nombre($x, $devise === 'CDF' ? 0 : 2) . ' ' . $devise;
        $pct = fn (float $x) => self::nombre($x, 1) . ' %';
        $evolution = function (string $cle) use ($v, $r, $montant) {
            if ($r === null) {
                return null;
            }
            $ecart = $v[$cle] - $r[$cle];

            return abs($ecart) < 0.005 ? 'Sans changement' : ($ecart > 0 ? 'En hausse de ' : 'En baisse de ') . $montant(abs($ecart));
        };

        return [
            [
                'titre' => 'Argent prêté, pas encore remboursé',
                'valeur' => $montant($v['encours']),
                'phrase' => self::nombre($v['credits'], 0) . ' crédit(s) en cours chez ' . self::nombre($v['emprunteurs'], 0) . ' client(s). Capital seulement, sans les intérêts.',
                'signal' => 'info',
                'evolution' => $evolution('encours'),
            ],
            self::retards($v, $r, $montant, $pct),
            [
                'titre' => 'Argent que les clients nous ont confié',
                'valeur' => $montant($v['depots']),
                'phrase' => 'C\'est une dette envers ' . self::nombre($v['epargnants'], 0) . ' compte(s) client : ils peuvent demander cet argent.',
                'signal' => 'info',
                'evolution' => $evolution('depots'),
            ],
            self::caisse($v, $evolution('caisse'), $montant, $pct),
            [
                'titre' => 'Épargne de l\'année : entrées moins sorties',
                'valeur' => $montant($v['epargne_nette']),
                'phrase' => "Dépôts enregistrés : {$montant($v['collecte'])}. Retraits : {$montant($v['retraits'])}. Depuis le 1er janvier."
                    . ($v['epargne_nette'] < 0 ? ' Il est sorti plus d\'épargne qu\'il n\'en est entré.' : ''),
                'signal' => $v['epargne_nette'] < 0 ? 'warning' : 'info',
                'evolution' => null,
            ],
            [
                'titre' => 'Intérêts et pénalités reçus cette année',
                'valeur' => $montant($v['gains']),
                'phrase' => "Dont {$montant($v['interets'])} d'intérêts et {$montant($v['penalites'])} de pénalités de retard. Ce n'est pas le bénéfice : les charges ne sont pas déduites.",
                'signal' => 'info',
                'evolution' => null,
            ],
        ];
    }

    private static function retards(array $v, ?array $r, callable $montant, callable $pct): array
    {
        $taux = $v['encours'] > 0 ? $v['risque_30'] / $v['encours'] * 100 : null;
        $avant = $r && $r['encours'] > 0 ? $r['risque_30'] / $r['encours'] * 100 : null;
        $titre = 'Crédits en retard de plus de 30 jours';

        if ($taux === null) {
            return ['titre' => $titre, 'valeur' => '—', 'phrase' => 'Aucun crédit en cours dans cette devise.', 'signal' => 'info', 'evolution' => null];
        }

        // Le signal suit la valeur affichée (une décimale), pour que les deux ne se contredisent jamais
        $affiche = round($taux, 1);
        $signal = $affiche < self::PAR_MAX ? 'success' : ($affiche < self::PAR_CRITIQUE ? 'warning' : 'danger');
        $lecture = [
            'success' => 'C\'est sous le maximum de ' . self::PAR_MAX . ' %.',
            'warning' => 'C\'est au-dessus du maximum de ' . self::PAR_MAX . ' % : relancer ces clients.',
            'danger' => 'C\'est au moins le double du maximum de ' . self::PAR_MAX . ' % : le recouvrement est la priorité.',
        ][$signal];

        return [
            'titre' => $titre,
            'valeur' => $pct($taux),
            'phrase' => "Sur 100 prêtés et non remboursés, " . self::nombre($taux, 1) . " sont chez des clients en retard, soit {$montant($v['risque_30'])}. {$lecture}",
            'signal' => $signal,
            'evolution' => $avant === null ? null : (abs($taux - $avant) < 0.05 ? 'Sans changement'
                : ($taux > $avant ? 'En hausse' : 'En baisse') . ', ' . $pct($avant) . ' dans la capture comparée'),
        ];
    }

    private static function caisse(array $v, ?string $evolution, callable $montant, callable $pct): array
    {
        $carte = ['titre' => 'Argent disponible en caisse', 'valeur' => $montant($v['caisse']), 'evolution' => $evolution];

        if ($v['negatives'] > 0) {
            return $carte + ['phrase' => 'Au moins une caisse est négative, ce qui est impossible en réalité : contrôler les dernières opérations.', 'signal' => 'danger'];
        }
        if ($v['depots'] <= 0) {
            return $carte + ['phrase' => 'Caisse centrale et caisses des agents. Aucun dépôt client à couvrir dans cette devise.', 'signal' => 'info'];
        }

        $couverture = round($v['caisse'] / $v['depots'] * 100, 1);
        $signal = $couverture >= self::LIQUIDITE_MIN ? 'success' : ($couverture >= self::LIQUIDITE_CRITIQUE ? 'warning' : 'danger');
        $lecture = [
            'success' => 'C\'est au-dessus du repère de ' . self::LIQUIDITE_MIN . ' %.',
            'warning' => 'C\'est sous le repère de ' . self::LIQUIDITE_MIN . ' % : limiter les grosses sorties.',
            'danger' => 'C\'est moins de la moitié du repère de ' . self::LIQUIDITE_MIN . ' % : risque de ne pas pouvoir payer les retraits.',
        ][$signal];

        return $carte + [
            'phrase' => "De quoi rendre tout de suite {$pct($couverture)} de l'argent des clients. {$lecture} L'argent en banque et les comptes internes ne sont pas comptés ici.",
            'signal' => $signal,
        ];
    }

    /** @return array<string, float> */
    private static function chiffres(string $devise, array $valeurs): array
    {
        $lire = fn (string $periode, string $code) => (float) ($valeurs["{$periode}|{$code}|{$devise}"] ?? 0);
        $c = [
            'encours' => $lire('situation', 'encours'),
            'risque_30' => $lire('situation', 'risque_30'),
            'credits' => $lire('situation', 'credits_en_cours'),
            'emprunteurs' => $lire('situation', 'emprunteurs'),
            'depots' => $lire('situation', 'depots_dus'),
            'epargnants' => $lire('situation', 'epargnants'),
            'caisse' => $lire('situation', 'caisses_total'),
            'internes' => $lire('situation', 'comptes_internes'),
            'negatives' => $lire('situation', 'caisses_negatives'),
            'collecte' => $lire('annee', 'collecte_totale'),
            'retraits' => $lire('annee', 'retraits_montant'),
            'interets' => $lire('annee', 'interets_encaisses'),
            'penalites' => $lire('annee', 'penalites_encaissees'),
        ];

        return $c + [
            'epargne_nette' => $c['collecte'] - $c['retraits'],
            'gains' => $c['interets'] + $c['penalites'],
        ];
    }

    private static function nombre(float $x, int $decimales): string
    {
        return number_format($x, $decimales, ',', ' ');
    }
}
