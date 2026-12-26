# Mise à jour des composants (décembre 2026)

## Contenu

- `composer.lock` : dernières versions permises par `composer.json`, qui n'a pas
  changé. Laravel passe de 12.13.0 à 12.78.0. Livewire reste en 3.8.15.
- `public/vendor/flasher/` : fichiers des notifications, republiés avec
  `php artisan flasher:install` pour suivre la version du paquet.

## Version de PHP

Utiliser PHP 8.3 ou 8.4. La bibliothèque des exports Excel
(`phpoffice/phpspreadsheet` 1.30.9) refuse PHP 8.5 : `composer install`
s'arrête avec une erreur sous PHP 8.5.

## Installation

1. Sauvegarder la base et le dossier du site.
2. Choisir PHP 8.3 ou 8.4 (Laragon en local, cPanel en ligne).
3. En local : `composer install`. En ligne : `composer install --no-dev -o`.
4. `php artisan optimize:clear`

Pour revenir en arrière : remettre l'ancien `composer.lock` et l'ancien dossier
`public/vendor/flasher/`, puis relancer `composer install`.

## Vérifications faites (données fictives, PHP 8.3)

- Tests automatiques : 199 réussis, 24 échecs, les mêmes qu'avant la mise à jour.
- 77 pages ouvertes avec l'ancienne et la nouvelle version : mêmes résultats,
  sauf le plan de remboursement à imprimer, qui n'a pas pu être comparé.
- 27 exports, PDF et reçus demandés avec les deux versions : mêmes codes de
  réponse et mêmes types de fichier. Sept d'entre eux échouent dans les deux
  cas (rapports d'agent, deux reçus, deux formulaires de crédit) : la mise à
  jour n'y change rien.
- Notification affichée après un changement de statut.
