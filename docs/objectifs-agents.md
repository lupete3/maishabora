# Module Objectifs & Performances

Ce module permet de fixer des objectifs sur une période, **propres à chaque agent collecteur** ou **globaux pour l'entreprise**. Il suit ensuite leur progression à partir des données déjà présentes dans l'application, sans aucune saisie en double.

Il a sa propre interface, séparée du tableau de bord des caisses agents (`/tableau-de-bord-agent`).

## Accès

| Page | URL | Permission |
|---|---|---|
| Suivi des objectifs | `/objectifs` | `afficher-objectifs` |
| Configuration (fixer les objectifs, répartition, indicateurs) | `/objectifs/configuration` | `gerer-objectifs` |

Les deux permissions sont créées par migration et données aux rôles **Admin** et **SUPER IT**. Pour d'autres rôles (superviseur, comptable…), il suffit de les attribuer depuis la gestion des rôles.

Dans le menu, l'entrée s'appelle **Objectifs & Performances**.

## Agents suivis

Seuls les comptes qui remplissent toutes ces conditions sont considérés comme des agents collecteurs :
- compte actif, et non membre ;
- caisse visible au tableau de bord ;
- rôle **Recouvreur, Réceptionniste, Caissier ou Comptable**.

Les comptes techniques (commissions, charges, intérêts, retenues, IT…) n'ont pas ces rôles et sont donc exclus. Pour modifier la liste des rôles, voir `config/objectifs.php` › `roles_agents`.

## Fonctionnement

### 1. Fixer les objectifs (Configuration › Saisie)
1. Choisir le type de période (semaine, mois, trimestre, semestre, année) et la période voulue.
2. Choisir **Entreprise** (objectifs globaux) ou **un agent**.
3. Remplir les objectifs voulus. Une case vide signifie « pas d'objectif » ; vider une case supprime l'objectif existant.
4. La colonne **Réalisé (période précédente)** sert de repère pour fixer un objectif réaliste.

Les montants se fixent **séparément en CDF et en USD**.

### 2. Outils (Configuration › Répartition & reprise)
- **Attribuer un objectif à plusieurs agents**, selon trois modes :
  - *Même objectif pour chaque agent* ;
  - *Répartir un total selon le nombre de clients* : chaque agent reçoit une part proportionnelle à son portefeuille. Cela tient compte du fait que les agents n'ont pas tous le même volume de clients ;
  - *Répartir un total selon le réalisé de la période précédente*.

  Pour les indicateurs en nombre, les parts sont arrondies de façon à ce que leur somme corresponde exactement au total saisi. En mode répartition, un agent dont la part est nulle (aucun client, aucun historique) ne reçoit pas d'objectif.
- **Reprendre la période précédente** : recopie tous les objectifs (entreprise et agents), avec une évolution en % si besoin (ex. +10 %). Par défaut, les objectifs déjà fixés ne sont pas remplacés.

### 3. Paramétrer les indicateurs (Configuration › Indicateurs)
Chaque indicateur peut être activé ou désactivé, et son ordre d'affichage modifié, sans toucher au code.

### 4. Suivre (Suivi)
- Onglet **Entreprise** : progression de chaque objectif global, regroupée par thème, avec un score global.
- Onglet **Agents collecteurs** : classement des agents par score, puis détail de chaque agent.
- Chaque barre affiche le réalisé, l'objectif, le taux, ce qui reste à faire et un **repère noir** qui indique où l'on devrait être à la date du jour.

## Statuts

| Statut | Signification |
|---|---|
| Atteint | réalisé ≥ objectif |
| Dans les temps | réalisé ≥ attendu à date |
| Vigilance | réalisé ≥ 80 % de l'attendu à date |
| En retard | en dessous |
| Sous le plafond / Proche du plafond / Plafond dépassé | indicateurs de type « plafond » (retraits, PAR 30, crédits en retard) |
| À venir | période pas encore commencée |

**Attendu à date** : pour un indicateur cumulé sur la période, c'est l'objectif × la part du temps écoulé. Par exemple, au 15 d'un mois de 30 jours, on attend 50 % de l'objectif. Pour un indicateur « à date » (encours, taux, PAR…), l'attendu est l'objectif lui-même.

**Score** : moyenne des objectifs, chacun plafonné à 100 %.

Les seuils (80 % pour la vigilance, 20 % de tolérance sur les plafonds) se règlent dans `config/objectifs.php` › `seuils`.

## Catalogue des indicateurs

| Groupe | Indicateur | Unité | Portée | Type |
|---|---|---|---|---|
| Activité | Nombre d'opérations | nombre | agent / entreprise | cumul |
| Collecte | Mises quotidiennes (nombre, montant) | nombre / montant | agent / entreprise | cumul |
| Collecte | Dépôts (nombre, montant) | nombre / montant | agent / entreprise | cumul |
| Collecte | Collecte totale (mises + dépôts) | montant | agent / entreprise | cumul |
| Collecte | Retraits | montant | agent / entreprise | cumul, **plafond** |
| Collecte | Épargne nette (collecte − retraits) | montant | agent / entreprise | cumul |
| Collecte | Encours d'épargne | montant | agent / entreprise | à date |
| Clientèle | Clients sensibilisés (nouveaux membres) | nombre | agent / entreprise | cumul |
| Clientèle | Clients actifs | nombre | agent / entreprise | à date |
| Clientèle | Taux d'activité du portefeuille | % | agent / entreprise | à date |
| Clientèle | Taille du portefeuille | nombre | agent / entreprise | à date |
| Carnets | Carnets vendus | nombre | agent / entreprise | cumul |
| Carnets | Ventes de carnets | montant | agent / entreprise | cumul |
| Crédit | Crédits octroyés (nombre, montant) | nombre / montant | entreprise (ou agent) | cumul |
| Crédit | Bénéficiaires / Nouveaux bénéficiaires | nombre | entreprise (ou agent) | cumul |
| Crédit | Remboursements (capital) | montant | entreprise (ou agent) | cumul |
| Crédit | Intérêts encaissés | montant | entreprise (ou agent) | cumul |
| Crédit | Pénalités encaissées | montant | entreprise (ou agent) | cumul |
| Crédit | Frais de dossier | montant | entreprise (ou agent) | cumul |
| Crédit | Encours de crédit | montant | entreprise (ou agent) | à date |
| Qualité | Taux de remboursement | % | entreprise (ou agent) | à date |
| Qualité | PAR 30 | % | entreprise (ou agent) | à date, **plafond** |
| Qualité | Crédits en retard | nombre | entreprise (ou agent) | à date, **plafond** |

Les objectifs de crédit sont prévus au niveau de l'entreprise. Ils peuvent aussi être fixés par agent, puisque chaque crédit a un agent gestionnaire (`credits.agent_id`).

## Règles de calcul (d'où viennent les chiffres)

- **Opérations d'un agent** : transactions dont `user_id` est l'agent, c'est-à-dire l'écriture côté caisse agent. Types comptés :
  - mises : `mise_quotidienne` et `encaissement_mise` ;
  - dépôts : `depot` et `dépôt` ;
  - retraits : `retrait` et `retrait_carte_adhesion` ;
  - carnets : `vente_carte_adhesion`.
- **Opérations globales** : écritures côté compte membre (`account_id` renseigné). Les comptes techniques (frais d'adhésion, retenues…) ne sont donc pas comptés.
- **Clientèle** : membres (`role = membre`) rattachés à l'agent par `users.agent_id`.
  - Clients actifs : membres ayant fait au moins une mise ou un dépôt sur la période.
- **Carnets** : `membership_cards.user_id` (agent responsable), hors carnets annulés.
  - Le prix d'un carnet est encaissé **en CDF pour un carnet épargne** et **en USD pour un carnet simple**, quelle que soit la devise de l'épargne (`membership_cards.currency`). Le montant des ventes est donc ventilé selon cette règle (`ObjectifProgressService::CARNET_PRICE_CURRENCY_SQL`).
  - Le **rapport hebdomadaire** (`/rapport-hebdomadaire`) utilise la même règle depuis le 06/11/2026. Avant, il lisait les écritures du compte 97 et ne déduisait pas les ventes annulées, car l'écriture d'annulation est enregistrée au nom de la personne qui annule. Exemple pour octobre 2026 : il affichait 12 carnets et 9 000 CDF, au lieu de 10 carnets et 7 000 CDF.
- **Crédits** : date d'octroi = `credits.created_at`. Les remboursements se basent sur `repayments.paid_date` (capital, intérêts et pénalités séparés).
- **Encours de crédit** : capital restant dû des crédits non soldés.
- **PAR 30** : encours des crédits ayant une échéance impayée depuis plus de 30 jours, divisé par l'encours total.
- **Taux de remboursement** : montant payé divisé par le montant dû, pour les échéances tombées dans la période (jusqu'à aujourd'hui au plus tard).

### Limites à connaître
- Les indicateurs **« à date »** (encours, PAR, crédits en retard, encours d'épargne) reflètent la **situation actuelle**, même quand on consulte une période passée : l'historique des soldes n'est pas conservé.
- Les indicateurs **clientèle par agent** dépendent du rattachement des membres à un agent (`users.agent_id`). Un membre sans agent n'est compté que dans le global. Sur la base locale de test, seuls 9 membres sur 701 étaient rattachés : il faut compléter ce rattachement pour que ces indicateurs soient justes.
- L'écran existant « Performance des agents » (modal du tableau de bord caisse) ne compte pas le type `encaissement_mise` utilisé par l'écran *Mise quotidienne* ; le module Objectifs, lui, le compte.

## Fichiers du module

| Rôle | Fichier |
|---|---|
| Catalogue, périodes, seuils | `config/objectifs.php` |
| Migrations (additives) | `database/migrations/2026_11_06_100000_create_objectifs_tables.php`, `..._100001_add_objectifs_permissions.php`, `..._100002_add_reporting_index_to_transactions_table.php` (index `type` + `created_at` qui accélère les calculs) |
| Modèles | `app/Models/Objectif.php`, `app/Models/ObjectifIndicateur.php` |
| Calculs | `app/Services/ObjectifProgressService.php` |
| Contrôleur | `app/Http/Controllers/ObjectifController.php` |
| Composants Livewire | `app/Livewire/Objectifs/ObjectifsSuivi.php`, `ObjectifsConfiguration.php` |
| Vues | `resources/views/objectifs/*`, `resources/views/livewire/objectifs/*` |
| Routes | `routes/web.php` (bloc « Module Objectifs ») |
| Menu | `resources/views/layouts/partials/aside.blade.php` |

### Ajouter un indicateur
1. Le déclarer dans `config/objectifs.php` › `indicateurs` (clé en snake_case).
2. Ajouter dans `ObjectifProgressService` une méthode `protected` portant le même nom en camelCase. Elle doit renvoyer un total global (`float`) ou un tableau `[agentId => valeur]`, en s'appuyant sur `agreger()`.

## Déploiement en production

```bash
php artisan migrate
```

Ces migrations ne font qu'ajouter des éléments (2 nouvelles tables, 2 permissions et un index sur `transactions`) : aucune donnée existante n'est modifiée. Sur une grosse table, la création de l'index peut prendre quelques secondes. Mieux vaut la lancer en dehors des heures de forte activité. **Ne jamais utiliser** `migrate:fresh`, `migrate:refresh` ni `db:seed`.

Ensuite, vider les caches :

```bash
php artisan optimize:clear
```

## Vue personnelle des agents (12/12/2026)

Les agents (rôles **Receptionniste** et **Recouvreur**) voient **leurs propres** objectifs sur `/objectifs`.

- **Permission** : `voir-mes-objectifs`, ajoutée par la migration additive `2026_12_12_100000_add_agent_own_view_permissions.php`. `afficher-objectifs` garde son sens « voir tout » ; la fixation des objectifs reste réservée à `gerer-objectifs`.
- **Agent imposé côté serveur** (`ObjectifsSuivi::imposerAgent()`), au chargement, à chaque rendu et dans `voirAgent()` : changer `?agentId=` ou `?vue=` dans l'adresse, ou appeler une action Livewire, ne montre jamais un collègue.
- **Ce que voit l'agent** :
  - ses objectifs de la période, mêmes cartes et couleurs que la gérance ;
  - son **rang** (« 2e sur 8 »), calculé sur le score moyen, **sans le nom des collègues** ;
  - **« À quoi me concentrer »** : jusqu'à 3 objectifs à atteindre en retard ou en vigilance (les plafonds sont exclus), du plus en retard au moins en retard, avec le reste à faire et, pour un indicateur de flux, le rythme par jour sur les jours restants (aujourd'hui compris) ;
  - un message si aucun objectif ne lui est assigné.
- **Non envoyé à la vue** en vue personnelle : le classement des agents et les objectifs de l'entreprise.
- **Menu** : « Mes objectifs » pour l'agent, « Objectifs & Performances » pour la gérance.
- **Tests** (`ObjectifsVuePersonnelleTest`) : adresse et action modifiées ignorées, rang et priorités (26 000 restants sur 17 jours = 1 529,41 par jour), agent sans objectif, gérance inchangée, refus sans permission.
