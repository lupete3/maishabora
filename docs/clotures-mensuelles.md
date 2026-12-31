# Totaux par jour et clôture des mois (28/12/2026)

Page : **Clôture des mois** (menu) → `/clotures-mensuelles`. À ne pas confondre avec la clôture des caisses (`/cloture-caisse`).

## À quoi ça sert
- **Totaux par jour** : une ligne par jour, indicateur et devise, pour l'institution et par agent. Un rapport sur plusieurs années additionne ces lignes au lieu de relire toutes les opérations.
- **Clôture** : fige les totaux d'un mois terminé, pour qu'un rapport déjà présenté ne change plus.

Aucune opération existante n'est modifiée.

## États d'un mois
| État | Sens |
|---|---|
| En cours | le mois n'est pas terminé |
| Provisoire | terminé, pas encore clos ; les 7 derniers jours sont recalculés chaque jour |
| Clos | chiffres figés |

Un exercice est clos quand ses 12 mois le sont.

## Règles
- Clore recalcule chaque jour du mois, puis vérifie que la somme des jours est égale au total calculé directement. Sinon, rien n'est enregistré.
- La clôture est reliée à la capture du dernier jour du mois. Sans capture, seule l'activité est figée : l'encours, les retards et les soldes de ce jour ne sont pas connus.
- **La clôture ne bloque pas les écrans de saisie.** Une opération du mois ajoutée, modifiée ou supprimée ensuite n'entre pas dans les chiffres clos ; la page du mois affiche l'écart en rouge.
- Rouvrir demande un motif. L'ancienne clôture et ses chiffres restent dans `clotures_mois`.
- Chaque clôture garde la version des règles de calcul (`CaptureService::VERSION_REGLES`). Quand elle augmente, les jours des mois non clos sont recalculés, jamais ceux des mois clos.
- « Membres actifs » n'est pas dans les totaux par jour : une même personne compte une fois par mois, pas une fois par jour. Ce chiffre est dans la capture.
- La mutuelle est gardée à part : sa nature (revenu ou fonds des membres) reste à confirmer par le comptable.

## Permissions
| Permission | Droit | Rôles à l'installation |
|---|---|---|
| `voir-captures` | consulter la page | déjà attribuée |
| `cloturer-periode` | consulter et clore | Admin, Comptable |
| `rouvrir-periode` | consulter et rouvrir | Admin |

## Calcul automatique
- L'adresse `/cron/sauvegarde/<jeton>`, appelée toutes les heures par cron-job.org, lance `totaux:jour` après sa réponse. Chaque appel calcule 60 jours au plus, du plus récent au plus ancien : l'historique se remplit seul en quelques appels.
- Pour tout remplir en une fois : `php artisan totaux:jour --max=5000`.
- En cas d'échec : journal de l'application, et une notification par jour aux comptes SUPER IT. Le prochain appel reprend les jours manquants.
- Une correction faite plus de 7 jours après l'opération n'est reprise dans les totaux provisoires qu'à la clôture, qui recalcule tout le mois.

## Code
| Élément | Fichier |
|---|---|
| Calcul de l'activité, commun aux captures et aux totaux | `FluxService` |
| Totaux par jour | `TotauxJourService`, commande `CalculerTotauxJour`, tables `totaux_jour` et `jours_calcules` |
| Clôture | `ClotureMoisService`, `ClotureMoisController`, table `clotures_mois` |
| Tests | `ClotureMoisTest` |

## Vérifié
Sous SQLite et MariaDB 10.11. Sur 400 000 opérations et 5 000 crédits : 60 jours en 8 secondes environ, clôture d'un mois en 4 secondes, somme de 100 ans d'indicateurs en 1,2 seconde.

## Déploiement
```bash
php artisan migrate
php artisan optimize:clear
```
