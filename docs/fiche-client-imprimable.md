# Fiche client imprimable (12/12/2026)

La fiche client générée par l'application reprend le **formulaire papier** que les clients complètent (« FICHE CLIENT - MAISHA BORA ») et s'imprime sur **une seule page A4**.

## Deux fiches, un seul modèle
- **Fiche remplie** : `/membre/{id}/fiche-client` (bouton « Imprimer Fiche Client » sur la page du membre, ouverte dans un nouvel onglet).
- **Fiche vierge** : `/fiche-client-vierge` (bouton « Fiche client vierge » sur la page Gestion des clients, et dans la barre de la fiche).
- Les deux utilisent `resources/views/fiche-client/fiche.blade.php` : page autonome (sans menu), format A4 (`@page`), bouton « Imprimer » masqué sur le papier.
- Les données sont préparées par `App\Services\FicheClientService::donnees($membre)` ; `null` donne la fiche vierge.

## Rubriques
1. Infos de base · 2. Identité et état civil · 3. Infos économiques · 4. Références · 5. Localisation · 6. Infos institutionnelles · 7. Type de souscription et type d'adhésion · 8. Zone à remplir par l'agent · En cas de décès : héritier(e) · Signatures.

## Règles de remplissage
- **Cases à cocher** déduites du texte saisi (sans tenir compte des accents ni des majuscules) :
  - sexe ; type de pièce (électeur, permis, passeport) ; état civil (marié, célibataire, veuf, divorcé — case « Divorcé(e) » ajoutée) ;
  - profession (commerce/commerçant, agent de l'État/fonctionnaire, étudiant) ; nationalité (congolaise) ;
  - niveau d'étude (primaire, secondaire, université/licence/graduat/master/doctorat).
  - Une valeur qui ne correspond à aucune case coche « Autre » et s'écrit à côté. Un champ vide ne coche rien.
- **Souscription**, par devise : Épargne = carnet d'épargne actif ; Courant = compte avec un solde positif ; Bloqué = dépôt à terme en cours.
- **Type d'adhésion** : « Personne individuelle » (l'application n'enregistre pas les groupes solidaires).
- **En-tête** : logo MAISHA BORA à gauche ; sur la fiche remplie, **photo du membre à droite** (cadre format identité). Sans photo, ou si le fichier n'existe plus, le cadre reste vide (marqué « Photo ») pour en coller une. La fiche vierge n'a pas de cadre photo.
- **Agent chargé du dossier** : l'agent rattaché au client. **Date** : date d'impression.
- **Héritier** : la personne de **référence** (nom et téléphone), sur décision de la gérance.
- **Laissés vides, à remplir à la main** : pièce d'identité de l'héritier, témoin, avis de l'agent, bureau du groupe solidaire, signatures.

## Accès
Les deux adresses exigent la permission `afficher-client` (celle de la gestion des membres). Avant, la fiche remplie était accessible à tout utilisateur connecté.

## Vérifications
- Tests `FicheClientTest` : photo affichée, cadre vide sans photo ou fichier disparu, cases cochées, « Autre » avec texte, champ vide, souscriptions par devise, héritier = référence, fiche vierge sans donnée ni coche.
- Impression PDF (Edge) : fiche remplie avec des données longues et fiche vierge, **1 page chacune**.
- L'ancienne vue `livewire/members/fiche-member.blade.php`, devenue inutile, est supprimée.
- Aucune migration, aucune donnée modifiée.
