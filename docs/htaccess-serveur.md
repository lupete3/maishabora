# Fichiers `.htaccess`

`/.htaccess` et `/public/.htaccess` sont propres à chaque serveur : Git les ignore, une mise à jour ne
les remplace donc plus. Le modèle Laravel est `public/.htaccess.example`.

## Première mise à jour (une seule fois par serveur ou PC)

`public/.htaccess` était suivi par Git. Le premier `git pull` qui contient ce changement **le supprime**.
Sans lui, seule la page d'accueil répond. À lancer dans le dossier du projet :

```bash
cp public/.htaccess ~/htaccess-public.bak
if [ -f .htaccess ]; then cp .htaccess ~/htaccess-racine.bak; fi
git checkout -- public/.htaccess
git pull
cp ~/htaccess-public.bak public/.htaccess
```

`git checkout` évite que `git pull` refuse la mise à jour si le fichier a été modifié sur le serveur ;
la copie faite juste avant remet ensuite cette version. Si `.htaccess` manque à la racine après la mise
à jour : `cp ~/htaccess-racine.bak .htaccess`.

Passer d'une ancienne branche (fichier suivi) à une nouvelle supprime aussi le fichier : le recopier.

## Nouvelle installation

`cp public/.htaccess.example public/.htaccess`
