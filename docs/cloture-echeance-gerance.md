# Clôture d'une échéance sur décision de la gérance (30/11/2026)

Fiche client → **Situation des crédits** → **Voir remboursements** → colonne **Action**.

## Cas d'usage
Le client devait **300 USD le 28/11** et les a envoyés ce jour-là, mais le dépôt n'a été saisi sur son compte que le **30/11**. Le remboursement automatique s'est alors déroulé ainsi :
1. Entre-temps, une **pénalité de 1,2 USD** a été comptée.
2. Le prélèvement de 300 USD a payé dans l'ordre **pénalité → intérêt → capital**.
3. Résultat : 1,2 de pénalité payée, et **1,2 manquant sur le capital** (ou sur l'intérêt).

Sur ordre de la gérance, l'échéance doit être marquée payée et, si c'est la dernière, le crédit aussi.

## Les deux boutons
| Bouton | Où | Effet |
|---|---|---|
| **Clôturer** | Échéance non payée | Ouvre une fenêtre avec l'aperçu chiffré, la **date réelle du paiement** et le **motif** (obligatoire), puis clôture |
| **Annuler la clôture** | Échéance clôturée par la gérance | Rétablit exactement l'état d'origine (montants, pénalité, comptes internes, crédit) |

Une échéance clôturée affiche « Payé » et le badge « **Clôturée (gérance)** ». Le survol du badge montre la date de clôture et le motif.

## Ce que fait la clôture : la pénalité est annulée
1. **Refus si le client n'a pas payé l'échéance hors pénalité.** Le reste dû en intérêt et en capital doit être couvert par la pénalité qu'il a déjà payée. Sinon le message indique ce qui manque. On n'abandonne jamais une dette réelle.
2. La **pénalité déjà payée est reportée** sur l'intérêt, puis sur le capital restants.
3. La **pénalité est ramenée à zéro**. Plus précisément, elle est ramenée à ce que le client aurait payé en trop au-delà de l'échéance, ce qui donne 0 dans le cas normal.
4. **Les comptes internes sont corrigés**, avec une écriture chacun :
   - compte des pénalités (472) : moins le montant reporté (« Annulation pénalité (décision gérance) ») ;
   - compte des intérêts (95) : plus la part reportée sur l'intérêt, s'il y en a une.
5. L'échéance est **payée à la date réelle** indiquée, par exemple le 28/11.
6. Si c'était la **dernière échéance non payée, le crédit est marqué payé**.
7. La clôture est tracée : date, auteur, motif, montant reporté, pénalité annulée et **valeurs d'origine**, qui servent à l'annulation. Elle est aussi inscrite dans le journal d'activité (`Cloture_echeance_credit`).

**Aucun mouvement sur le compte du client** : il a déjà payé la somme due. Seule la répartition entre pénalité, intérêt et capital change.

Exemple de la gérance :

| | Avant | Après clôture |
|---|---|---|
| Capital payé | 278,80 | **280,00** |
| Intérêt payé | 20,00 | 20,00 |
| Pénalité (payée) | 1,20 (1,20) | **0 (0)** |
| Total dû / payé | 301,20 / 300,00 | **300,00 / 300,00** |
| Statut | En attente | **Payé le 28/11** |
| Compte des pénalités | +1,20 | **−1,20 (écriture d'annulation)** |
| Crédit (dernière échéance) | En cours | **Payé** |

## Annuler la clôture
- Restaure les montants d'origine de l'échéance (pénalité, parts payées, total dû, statut, date de paiement).
- Inverse les écritures sur les comptes des pénalités et des intérêts, avec des écritures « Rétablissement pénalité » et « Intérêt retiré ».
- Remet le crédit en cours **seulement si c'est la clôture qui l'avait soldé**.
- Inscrit l'annulation au journal (`Annulation_cloture_echeance`).

## Accès
Permission **`cloturer-echeance-credit`**, attribuée aux rôles **Admin** et **SUPER IT**. Le bouton « Modifier » existant garde sa permission (`modifier-transaction-compte`).

## Fichiers
| Rôle | Fichier |
|---|---|
| Colonnes de clôture et permission (ajout uniquement) | `database/migrations/2026_11_30_100000_add_closure_to_repayments_table.php` |
| Calcul, clôture, annulation | `app/Services/RepaymentClosureService.php` |
| Boutons et fenêtre | `app/Livewire/Credit/ClientCreditSituation.php`, `resources/views/livewire/credit/client-credit-situation.blade.php` |
| Tests | `tests/Feature/RepaymentClosureTest.php` |

*Correction au passage* : dans la vue, la fenêtre « Modifier le remboursement » n'était pas fermée (une balise `</div>` manquait).

## Déploiement
```bash
php artisan migrate
php artisan optimize:clear
```

## Vérifié
- **Tests** (5 tests, 42 vérifications) :
  - cas de la gérance : 300 USD, pénalité de 1,2, crédit soldé ;
  - report sur l'intérêt puis le capital, avec la correction des deux comptes ;
  - refus si l'échéance n'est pas couverte ;
  - crédit qui reste en cours s'il reste des échéances ;
  - annulation qui rétablit tout ;
  - refus d'annuler une échéance qui n'a pas été clôturée.
- **Essai dans la page** : à faire. Le serveur local (MySQL) était arrêté pendant le développement.
