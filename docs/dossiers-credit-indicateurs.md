# Dossiers de crédit : erreur « housing_value » et indicateurs (14/12/2026)

## Erreur à l'enregistrement de la fiche d'analyse terrain
Message en production :
`SQLSTATE[22007] ... Incorrect decimal value: '' for column loan_field_visits.housing_value`

**Quand elle survient** : au montage ou à la modification d'un dossier (fiche d'analyse terrain), quand un champ **nombre** est laissé vide ou vidé, par exemple « Valeur du logement » pour un client en location. Le navigateur envoie alors une chaîne vide `''`. MySQL en mode strict (production) refuse `''` dans une colonne décimale ou date, et tout l'enregistrement échoue.

**Correction** (`LoanFieldAnalysisForm::moneyData()`) : un champ vide devient `NULL`. Pour le bilan et la trésorerie, dont les montants ne peuvent pas être vides en base, il devient `0` (sauf les champs texte : commentaires, source et périodicité du revenu).

## Indicateurs de /credit/applications
Quatre cartes ajoutées sous les cartes existantes :
- **Dossiers clôturés** : dossiers décidés par le comité, approuvés + rejetés, avec le détail ;
- **Taux d'approbation** : approuvés ÷ clôturés ;
- **Dossiers rejetés** : nombre et taux de rejet (rejetés ÷ clôturés) ;
- **Montant réellement accordé** : somme du montant proposé dans la fiche d'analyse (le « montant accordé ») des dossiers approuvés, en USD et en CDF, et sa part du montant que ces dossiers demandaient.

Code : `LoanApplicationsList::indicateursDecisions()`. Aucune migration.

Tests : `LoanFieldAnalysisEmptyValuesTest`.
