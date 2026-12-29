# Exports de la paie du personnel (29/12/2026)

Sur `/paie-salarie`, le bouton **Exporter** de l'historique télécharge deux documents, chacun en Excel ou en PDF :

- **Masse salariale** : une ligne par agent et par devise (salaire fixe attribué, nombre de paiements, brut, retenue et net versés). Un agent non payé sur la période reste visible avec 0 paiement.
- **Listing des salaires versés** : une ligne par paiement (date, agent, caisse, mois de paie, brut, retenue, net).

## Règles
- Les exports suivent les filtres de l'historique : période et recherche d'agent. La période porte sur la **date de paiement**, pas sur le mois de paie.
- « Intervalle personnalisé » sans les deux dates = toutes les dates, comme à l'écran.
- Les paiements annulés sont exclus des exports (ils restent visibles à l'écran).
- Un total par devise, jamais de mélange CDF et USD.
- Retenue = taux enregistré sur chaque paiement (`payrolls.retenu_rate`).
- Le salaire fixe est celui attribué au moment de l'export (l'application ne garde pas l'historique des salaires fixes).
- Les charges patronales ne sont pas enregistrées dans l'application, elles ne sont donc pas dans la masse salariale.
- Permission : `afficher-paye`. Chaque export est inscrit au journal (`export_paie`).

## Recherche de l'historique
Elle partageait le champ de la recherche « Attribution de Salaire » : écrire dans l'un changeait l'autre. Elle a maintenant son propre champ (`searchHistory`) et cherche aussi dans le postnom, le prénom et le matricule.

## Fichiers
| Rôle | Fichier |
|---|---|
| Filtres et calculs | `app/Services/PayrollReportService.php` |
| Excel | `app/Exports/PayrollExport.php` |
| PDF | `resources/views/pdf/paie-export.blade.php` |
| Écran | `app/Livewire/PayrollComponent.php`, `resources/views/livewire/payroll-component.blade.php` |
| Tests | `tests/Feature/ExportPaieTest.php` |

Aucune migration, aucune donnée modifiée.
