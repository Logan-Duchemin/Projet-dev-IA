# 0003 : Périmètre de la première version (une journée)

- Date : 2026-12-18
- Statut : Acceptée le 2026-12-18 avec l'intention SDLC 0001
  ([intent.md](../sdlc/0001-import-depuis-github/intent.md)), qui la complète

## Contexte

Le projet doit être présenté à l'oral en fin de journée, ce qui laisse une
journée de travail. La consigne demande beaucoup : front matter riche, dépôts
privés, webhooks, traducteurs sans compte, durabilité, version payante
possible. Tout ne tiendra pas dans la journée. Il faut livrer une v1 qui
fonctionne et préparer le reste sans le construire.

## Décision

Dans la v1 :

- dépôt GitHub public ou privé, avec un jeton fin en lecture seule ;
- page de réglages : dépôt, branche, dossier des articles, jeton, secret du
  webhook ;
- webhook signé (`push`) et bouton « synchroniser maintenant » ;
- front matter de base : titre, statut (brouillon/publié), date, slug,
  catégories, étiquettes, extrait ;
- conversion du Markdown en HTML (bloc classique) ;
- SHA Git mémorisé pour ne pas réimporter un fichier inchangé ;
- tests unitaires du cœur et documentation d'installation.

Reporté, mais rendu possible par l'architecture :

- authentification par GitHub App ;
- traductions liées entre elles (Polylang ou mode simple) ;
- import des images dans la médiathèque ;
- conversion en blocs Gutenberg ;
- plusieurs dépôts par site, autres CMS, version payante.

## Conséquences

- Les traducteurs peuvent déjà publier en v1 en passant par Git (un article
  par fichier). Seul le lien entre les versions d'un même article est reporté.
- L'intention SDLC reprendra cette liste, la complétera (fichier supprimé du
  dépôt, auteur des articles) et la fera valider.

## Complément (validation de l'intention, 2026-12-18)

L'intention 0001 a fixé les points laissés ouverts :

- fichier supprimé du dépôt : article mis à la corbeille (décision 0005) ;
- auteur : un auteur par défaut choisi dans les réglages, que le champ
  `author` du front matter peut remplacer par un utilisateur existant ; aucun
  compte n'est créé ;
- champ `template` (modèle de page) ajouté au front matter de base ;
- stockage du jeton : décision 0006 ; traitement du webhook : décision 0007.
