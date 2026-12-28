# Règles de calcul communes (28/12/2026)

Étape 1 du plan d'archivage et de rapports financiers. Un même chiffre doit être identique sur tous les écrans qui le montrent. CDF et USD ne sont jamais additionnés, sauf dans l'option « toutes devises » de la page Provisions, qui existait déjà et reste à corriger avec les filtres.

## Remboursements : le jour où l'argent est reçu
Avant, un remboursement n'était compté qu'une fois l'échéance entièrement payée. Un paiement partiel n'apparaissait dans aucune période, puis tout était compté le jour du dernier versement.

La table `remboursements_recus` garde chaque montant reçu, à sa date, réparti en capital, intérêt et pénalité.

- **Écriture** : automatique, à chaque enregistrement d'une échéance (`Repayment::booted`, `RemboursementsRecusService::noter`). Les écrans de paiement n'ont pas changé.
- **Clôture d'une échéance par la gérance** : la pénalité reportée donne une ligne négative en pénalité, positive en intérêt ou en capital, au jour de la clôture (comme sur les comptes 95 et 472).
- **Historique** : la migration le reconstitue à partir des écritures de caisse. Capital = débit du client moins intérêt (compte 95) moins pénalité (compte 472). Chaque crédit est ensuite aligné sur les cumuls de ses échéances, qui font foi. Un écart éventuel est inscrit au dernier jour de paiement connu : le total est juste, mais sa date peut être approximative.
- **Refaire la table** : `php artisan remboursements:reconstruire`. Sans risque, relançable, ne touche à aucune opération. La commande indique combien de crédits ont dû être ajustés.
- Tout code qui modifierait `paid_principal`, `paid_interest` ou `paid_penalty` sans passer par le modèle `Repayment` doit être suivi de cette commande.

Utilisée par : rapport hebdomadaire, tableau de bord décisionnel, objectifs, captures, encours à une date passée.

## Portefeuille à risque (PAR)
PAR N = capital restant dû de **tous les crédits ayant une échéance impayée depuis plus de N jours**, divisé par l'encours total. Référence : `DecisionDashboardService::par()` et `encoursAu()`.

Changements : la page Provisions ne comptait que les échéances en retard, dès le premier jour pour le PAR 30 ; la page Ratios utilisait le montant accordé au lieu du capital restant. Les provisions restent ventilées par échéance, avec le capital réellement restant.

## Produits
Une seule liste, dans `ProduitsService` : intérêts, pénalités, frais de crédit, mutuelle, retenues sur mises (compte 195), commissions d'adhésion (compte 951), ventes de carnets.

- Les pénalités (compte 472) ont leur propre ligne et entrent dans le total du rapport hebdomadaire.
- Le tableau de bord décisionnel ajoute la mutuelle, les retenues et les adhésions. Pour un agent, retenues et adhésions sont exclues : leurs écritures ne disent pas de quel agent elles viennent.
- Intérêts et pénalités viennent de `remboursements_recus` : un virement sorti du compte 95 n'est plus compté comme un produit.
- La mutuelle est comptée en produit comme avant ; à confirmer avec le comptable avant de figer 2026.

## Autres corrections
- `/rapport-transactions` : le filtre « mois » mélangeait le même mois de toutes les années ; le filtre personnalisé oubliait le dernier jour.
- Rapport hebdomadaire, section 5 : « compte 734 » devient « compte 951 ». Le nombre de remboursements est le nombre de paiements reçus.
- Captures : `VERSION_REGLES` passe à 2 et trois produits s'ajoutent. Une capture en version 1 garde ses chiffres ; pour les remboursements, intérêts et pénalités, ne pas la comparer à une capture en version 2.

## Pas encore changé
`/rapport-remboursements` et le graphique mensuel du tableau de bord des crédits listent toujours les échéances entièrement payées, à leur date de paiement.

## Mise en ligne
`php artisan migrate`, puis `php artisan optimize:clear`. Entre la mise en ligne du code et la migration, les paiements fonctionnent mais les rapports qui lisent la nouvelle table affichent une erreur : lancer la migration aussitôt.

Tests : `tests/Feature/ReglesDeCalculTest.php`.
