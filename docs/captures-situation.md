# Captures de la situation (28/12/2026)

Page : **Captures de la situation** (menu) → `/captures`. Trois permissions, à cocher dans **Gestion Rôles** (`/roles`) :

| Permission | Donne le droit de |
|---|---|
| `voir-captures` | voir les chiffres de toute l'institution, comparer, télécharger le PDF |
| `capturer-situation` | prendre une capture |
| `saisir-argent-compte` | noter l'argent compté et annuler une saisie |

Sans `voir-captures`, aucun chiffre de la capture n'est accessible, même par l'adresse directe : la personne voit la liste des captures (date, nom, auteur) et seulement ses propres saisies. La migration donne les deux nouvelles permissions à ceux qui avaient déjà `capturer-situation` (Admin, Comptable, SUPER IT) ; le rôle Caissier n'en reçoit aucune.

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

## Lecture de la page et PDF
La page et le PDF (« Télécharger en PDF », `/captures/{id}/pdf`) montrent les mêmes blocs numérotés, préparés par `App\Support\CaptureRapport`. Les chiffres enregistrés ne sont jamais modifiés ; seul l'affichage est calculé.

- **L'essentiel** (`App\Support\CaptureResume`) : six chiffres clés par devise, une phrase à règle fixe et un signal.
- **Seuils des signaux** : à faire relire par le comptable avant tout usage officiel.

| Signal | Vert | Orange | Rouge | Source |
|---|---|---|---|---|
| Crédits en retard de plus de 30 jours | moins de 5 % | 5 à moins de 10 % | 10 % et plus | 5 % : instruction 004 de la BCC (14/04/2012) ; 10 % : réglage de l'application |
| Argent en caisse / dépôts | 20 % et plus | 10 à moins de 20 % | moins de 10 % | 20 % : d'après l'instruction 002 de la BCC, calcul simplifié sans les banques ; 10 % : réglage de l'application |

- **Vraies caisses et comptes internes** : `agent_accounts` contient aussi des comptes de suivi (intérêts, pénalités, commissions, charges, retenues, mutuelle, adhésion). Ils sont affichés à part et exclus de l'argent disponible. Ils sont reconnus par leur identifiant technique ou par un nom commençant par COMPTE, COMMISSION ou RETENU (`CaptureRapport::estCompteInterne`). L'indicateur enregistré `caisses_agents` reste le total des deux. Le tableau de bord décisionnel, lui, additionne encore les deux.
- **Sans agent** : ligne ajoutée au tableau par agent pour que son total soit celui de l'institution.

## Capture automatique de fin de mois
- Le dernier jour du mois, à partir de 22 h (heure de l'application), une capture « Fin de mois » (ou « Fin d'année ») se prend toute seule. Si l'appel du soir a manqué, elle est tentée le 1er, tant qu'aucune opération ni pénalité n'a été enregistrée.
- **Déclenchement en production** : l'adresse `/cron/sauvegarde/<jeton>`, que cron-job.org doit appeler **toutes les heures** (voir `sauvegarde-base.md`). Le planificateur de Laravel n'y tourne pas. Aucune nouvelle adresse à créer.
- À la main : `php artisan captures:fin-de-mois`. Répéter l'appel est sans effet.
- La sauvegarde automatique n'est faite qu'une fois par tranche de 20 h : elle peut dater d'avant la capture. Le 31 décembre, télécharger la sauvegarde à la main après la capture.
- La page des captures affiche une alerte si la dernière fin de mois n'a aucune capture. Un échec est écrit dans le journal de l'application.
- Code : `CaptureFinDeMoisService`, commande `CaptureFinDeMois`, test `CaptureFinDeMoisTest`.

## Le 31 décembre
1. Clôtures des caisses, puis traitement automatique des retards terminé.
2. Prendre la capture, puis noter l'argent compté et les soldes des banques dans « Montants constatés ».
3. Télécharger ensuite la sauvegarde complète : elle contiendra aussi la capture.

## Vérifié
- `tests/Unit/CaptureResumeTest.php` : seuils, signaux et séparation des comptes internes.
- `tests/Feature/CaptureTest.php`, sous SQLite et sous MariaDB 10.11.
- Volume d'essai sous MariaDB : 5 000 crédits, 60 000 échéances, 20 000 comptes et 400 000 opérations capturés en 8 secondes environ, avec 42 Mo de mémoire.

## Déploiement
```bash
php artisan migrate
php artisan optimize:clear
```
La migration ajoute des tables et une permission ; elle ne touche à aucune table existante.
