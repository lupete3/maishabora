# Livewire bloqué sous PHP 8.5 (pagination, filtres, boutons)

## Symptôme

Avec PHP 8.5, les pages s'affichent mais plus rien ne réagit : pagination,
recherche, boutons, passage au tableau de bord après la connexion. Des lignes
« Deprecated: Constant PDO::MYSQL_ATTR_SSL_CA… » apparaissent en haut des pages
et la console du navigateur indique
`Unexpected token '<', "<br /><b>"... is not valid JSON`.

## Cause

- PHP 8.5 déclare dépassée la constante `PDO::MYSQL_ATTR_SSL_CA`, utilisée dans
  `config/database.php` et dans le fichier de configuration interne de
  Laravel 12.13 (`vendor/laravel/framework/config/database.php`).
- La configuration est lue avant que Laravel ne prenne en main les erreurs. Si
  `display_errors` est activé, PHP écrit donc l'avertissement dans la réponse.
- Livewire attend du JSON pur : l'avertissement placé devant le rend illisible.

La version de Livewire n'est pas en cause : la 3.6.3 lit les réponses de la même
façon, et la pagination de la 3.8.15 fonctionne sous PHP 8.3 sans correctif.

## Correctif

- `config/database.php` : utilise `Pdo\Mysql::ATTR_SSL_CA` à partir de PHP 8.5,
  l'ancienne constante avant.
- `public/index.php` : n'affiche aucune erreur PHP et ignore les avertissements
  de dépréciation jusqu'au démarrage de Laravel, qui applique ensuite sa propre
  gestion des erreurs (journal, page d'erreur). C'est nécessaire tant que
  Laravel 12.13 contient l'ancienne constante.

Les commandes `php artisan` peuvent encore afficher ces avertissements sous
PHP 8.5 : ils sont sans effet.

## Vérifier

1. Ouvrir une page avec pagination, par exemple `/membres/non-collectes`.
2. Cliquer sur la page 2 : la liste change et l'adresse se termine par `?page=2`.
3. Aucune ligne « Deprecated » en haut de la page.
