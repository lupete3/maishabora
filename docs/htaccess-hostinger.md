# `.htaccess` à la racine (Hostinger)

Chez Hostinger, la racine web (`public_html`) est la racine du projet. Le fichier `.htaccess` de la
racine envoie toutes les demandes vers `public/`. Sans lui :

- le site répond 403 ;
- `.env` et les autres fichiers de la racine peuvent être ouverts depuis un navigateur.

Un redéploiement Git chez Hostinger supprime les fichiers absents du dépôt
(https://www.hostinger.com/support/1583302-how-to-deploy-a-git-repository-in-hostinger/). Ce fichier
doit donc **rester dans le dépôt** : ne pas l'ajouter à `.gitignore`, et le modifier ici plutôt que sur
le serveur.

Il est sans effet quand la racine web est `public/` (site Laragon en `.test`, par exemple).
`public/.htaccess` est un autre fichier, celui de Laravel, et reste lui aussi versionné.
