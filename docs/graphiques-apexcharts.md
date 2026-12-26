# Graphiques (ApexCharts)

## Règle

Les graphiques utilisent la version d'ApexCharts incluse dans `resources/js/app.js` (compilée dans
`public/build`). Ne pas charger en plus l'ancien fichier du thème,
`public/assets/vendor/libs/apex-charts/apexcharts.js` (3.28.3) : les deux versions entrent en conflit,
la console affiche `t.put is not a function` et aucun graphique n'apparaît.

## Visible en ligne mais pas en local

`npm run dev` crée le fichier `public/hot`. S'il reste après l'arrêt du serveur Vite, Laravel ignore
`public/build` et `app.js` n'est pas chargé : le conflit était donc invisible en local. Avant de tester
comme en ligne, arrêter Vite, supprimer `public/hot`, puis lancer `npm run build`.

## Après une mise en ligne

Si l'ancienne page reste affichée : `php artisan view:clear`.

## Pages à contrôler

`/rapport-client`, `/tableau-de-bord-decisionnel`, `/membres/vendre-carnet`.
