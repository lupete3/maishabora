# Rapport hebdomadaire : comparer deux périodes (28/12/2026)

## Ce que fait la page
`/rapport-hebdomadaire` compare deux périodes au choix, à l'écran et dans le PDF :

| Comparer par | Choix |
|---|---|
| Semaine | du samedi au vendredi, comme avant |
| Mois, trimestre, année | listes tirées de la première transaction enregistrée |
| Personnalisé | deux fois une date de début et une date de fin |

Sans choix, la page montre la dernière semaine terminée, comparée à la précédente (comme avant). Les anciens liens avec `start_date` et `end_date` fonctionnent toujours.

Chaque tableau donne la valeur de la période comparée, celle de la période analysée et l'évolution en %. Vert : favorable. Rouge : défavorable (pour les charges, les retraits et les retards, c'est la hausse qui est en rouge). `N/A` : la période comparée est à zéro.

Un message prévient quand la comparaison peut tromper : période pas encore terminée, durées différentes, jours en commun, deux périodes identiques.

## Règles de calcul
- **Dates libres sans période de comparaison** (anciens liens) : on recule d'un nombre entier de semaines, assez pour ne pas chevaucher la période. L'ancien recul fixe de 7 jours comptait deux fois une partie des jours dès que la période dépassait une semaine.
- **Crédits en retard** : situation à la fin de chaque période (ou aujourd'hui si elle n'est pas terminée). Une échéance payée depuis compte comme en retard à cette date. Avant, seules les échéances encore impayées aujourd'hui étaient comptées : les périodes anciennes semblaient avoir moins de retards qu'en réalité. Même règle que le cockpit (`DecisionDashboardService::encoursAu`).
- **Mutuelle et frais de dossiers** (section 6) : ils affichaient l'évolution des crédits octroyés, ils affichent maintenant la leur.

## Fichiers
| Rôle | Fichier |
|---|---|
| Choix des périodes | `app/Services/ReportPeriodService.php` |
| Calculs | `app/Services/WeeklyManagementReportService.php` |
| Page et PDF | `app/Http/Controllers/WeeklyManagementReportController.php`, `resources/views/reports/weekly-management.blade.php`, `resources/views/pdf/weekly-management-report.blade.php` |
| Tests | `tests/Feature/RapportPeriodesTest.php`, `tests/Unit/WeeklyManagementReportServiceTest.php` |

Aucune migration, aucune donnée modifiée.
