# Captures de la situation (28/12/2026)

Page : **Captures de la situation** (menu) → `/captures`. Permission `capturer-situation`, attribuée par la migration aux rôles Admin, Comptable et SUPER IT.

## À quoi ça sert
Les soldes, l'encours, les retards et l'agent responsable d'un client ne sont gardés dans l'application qu'à leur valeur actuelle. Une capture en garde une photo datée, qui ne change plus. Les futurs rapports annuels liront ces photos au lieu de tout recalculer.

Une capture **ne modifie aucune opération** : elle écrit seulement dans les tables `captures` et `capture_*`. Elle **ne remplace pas** la sauvegarde complète (`/sauvegarde-base`).

## Contenu
| Table | Une ligne par | Contenu |
|---|---|---|
| `captures` | capture | date de la situation, nom, auteur, version des règles, taux USD/CDF enregistré |
| `capture_indicateurs` | chiffre | situation, activité du mois et de l'année, pour l'institution (`agent_id` vide) et par agent |
| `capture_credits` | crédit non soldé | capital, intérêts et pénalités restants, jours de retard, agent |
| `capture_comptes` | compte | solde, statut du compte, agent, catégorie et statut du titulaire |
| `capture_caisses` | caisse | caisse centrale et caisses des agents, écart enregistré |
| `capture_releves` | montant noté à la main | argent compté, banque, mobile money |

## Règles
- Mêmes calculs que le tableau de bord décisionnel ; un test compare les deux. PAR N = capital restant des crédits dont une échéance est impayée depuis **plus de** N jours.
- CDF et USD ne sont jamais additionnés.
- L'activité vient de `ObjectifProgressService`. Limite connue : un remboursement partiel n'y entre qu'une fois daté. Le détail brut étant gardé, la correction prévue à l'étape 1 n'obligera pas à refaire la capture.
- Si une règle change, augmenter `CaptureService::VERSION_REGLES` (version 2 depuis le 28/12/2026, voir `regles-de-calcul.md`).
- Tout est lu dans une seule transaction : en cas d'erreur, rien n'est gardé. Un verrou empêche deux captures en même temps.
- « Hier soir » n'est accepté que si aucune opération ni pénalité n'a encore été enregistrée aujourd'hui.
- Une capture ne se supprime pas depuis l'application. Un relevé erroné est barré, avec le nom de la personne.
- Les lignes copiées n'ont pas de clé étrangère vers les clients ou crédits : supprimer un client ne change pas une capture.
- Les dates sont en `DATETIME`, car `TIMESTAMP` s'arrête en 2038.

## Le 31 décembre
1. Clôtures des caisses, puis traitement automatique des retards terminé.
2. Prendre la capture, puis noter l'argent compté et les soldes des banques dans « Montants constatés ».
3. Télécharger ensuite la sauvegarde complète : elle contiendra aussi la capture.

## Vérifié
- `tests/Feature/CaptureTest.php`, sous SQLite et sous MariaDB 10.11.
- Volume d'essai sous MariaDB : 5 000 crédits, 60 000 échéances, 20 000 comptes et 400 000 opérations capturés en 8 secondes environ, avec 42 Mo de mémoire.

## Déploiement
```bash
php artisan migrate
php artisan optimize:clear
```
La migration ajoute des tables et une permission ; elle ne touche à aucune table existante.
