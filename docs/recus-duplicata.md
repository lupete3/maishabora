# Reçus de transaction : original + duplicata en une impression (12/12/2026)

Sur la page d'un membre (`/membre/{id}`), les boutons **PC** et **POS** (historique et fenêtre après un dépôt ou un retrait) impriment désormais **deux tickets en un seul envoi** :

1. **ORIGINAL - Exemplaire agence**
2. **DUPLICATA - Exemplaire client**

Le contenu est identique (client, montant, date, référence, agent, QR code) ; seule la mention en tête change.

## Fonctionnement
- **PC** (`/receipt/transaction/{id}`, page web 58 mm) : les deux tickets à la suite, séparés par une ligne « ✂ - - - » et un saut de page.
- **POS** (`/receipt/transactionpos/{id}`, PDF) : chaque ticket commence sur une nouvelle page du PDF ; la coupe se fait au changement de page.
- **Un seul exemplaire** (réimpression, bourrage) : ajouter `?exemplaires=1` à l'adresse. Le ticket sort alors sans mention, exactement comme avant.
- Le contenu d'un ticket est dans `resources/views/receipts/partials/ticket.blade.php` (PC) et `ticket_pos.blade.php` (POS), affiché une fois par exemplaire : une correction s'applique toujours aux deux.
- Le choix des exemplaires est fait par `ReceiptController::exemplaires()`.

## Ajustements de mise en page (POS)
Pour que la mention ne fasse pas déborder le ticket, quelques marges du ticket POS ont été réduites (lignes pointillées, titre, bloc des signatures). Le texte n'a pas changé.

## À savoir
- Avec une imprimante à coupe automatique, le saut de page déclenche en général une coupe entre les deux tickets ; sinon, l'agent déchire à la ligne de coupe (PC) ou au changement de page (POS). À vérifier sur l'imprimante après déploiement.
- Constat antérieur, non modifié : sur le POS, avec un nom de client long, le bloc des signatures passe sur une 2e page A4 (déjà le cas avant).
- Non concernés : reçus de décaissement, de crédit et de virement vers la caisse centrale.

## Tests
`ReceiptDuplicataTest` : original puis duplicata (PC), deux tickets complets avec la même référence et le même montant, une seule séparation ; POS = exactement deux fois les pages d'un ticket ; `?exemplaires=1` = un ticket sans mention, en PC comme en POS.

## Marge gauche du reçu PC (12/12/2026)
Le reçu PC était coupé à gauche : la page n'avait aucune marge. Un premier correctif (4 mm, dans le bloc `@media print`) n'avait aucun effet, car la règle `body` placée plus bas dans la feuille de style l'écrasait (`padding: 1px`) : mesuré à 0,2 mm.
Correction : marges et largeur sont fixées dans la règle `body` principale (`width: 47mm; padding: 0 2mm 0 7mm`). Mesure sur l'impression PDF : le texte va de 6,8 mm à 53,8 mm sur 58 mm. Pour ajuster, modifier `7mm` (et réduire `width` d'autant pour rester sous 58 mm) dans `resources/views/receipts/receipt.blade.php`.
