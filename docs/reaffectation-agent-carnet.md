# Réaffectation de l'agent collecteur d'un carnet (12/12/2026)

Page `/membres/vendre-carnet` (composant `App\Livewire\PurchaseMembershipCard`).

## Avant
Un carnet ne pouvait plus être modifié dès qu'une mise avait été payée (« Modification impossible : une mise a déjà été effectuée sur ce carnet »), ni s'il avait été vendu depuis le stock. Impossible donc de confier à un nouvel agent les carnets d'un agent parti.

## Maintenant
- **Carnet sans mise payée et hors stock** : modification complète, comme avant (code, devise, prix, mise, agent).
- **Carnet avec mises payées, ou vendu depuis le stock** : la fenêtre s'ouvre en mode **« changer l'agent seulement »**.
  - Le code, la devise, le prix et la mise quotidienne sont affichés en lecture seule.
  - Le serveur ne modifie **que** `membership_cards.user_id`, même si d'autres valeurs sont envoyées (`agentSeulModifiable()` est recalculé à l'enregistrement, jamais lu depuis le navigateur).
  - Le nouvel agent est obligatoire.
  - Pour les carnets vendus depuis le stock, un bouton **« Agent »** apparaît à côté de « Traçabilité ».
- **Trace** : chaque réaffectation est inscrite dans le journal (`reaffectation_agent_carnet`) avec l'ancien et le nouvel agent, par exemple « Carnet #5 (K-5) du membre … : agent Ancien Agent (#2) → Nouveau Agent (#3) ».

## Ce qui ne change pas
- Les mises et transactions déjà enregistrées gardent l'agent qui les a réellement collectées.
- La liste des agents proposés reste celle de la page : utilisateurs actifs de rôle recouvreur ou admin.
- Le carnet suit désormais le nouvel agent dans les écrans qui utilisent l'agent du carnet (objectifs « carnets », carnets non renouvelés, stock).

## Permission
Inchangée : `modifier-carnet`.

## Tests
`ReaffectationAgentCarnetTest` : carnet avec mises (seul l'agent change, code/mise/mises intacts, journal), carnet du stock, nouvel agent obligatoire.
