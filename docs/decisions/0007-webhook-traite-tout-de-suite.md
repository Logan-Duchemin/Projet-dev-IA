# 0007 : Webhook traité tout de suite, par comparaison des SHA

- Date : 2026-12-18
- Statut : Acceptée (intention SDLC 0001)

## Contexte

À chaque push, GitHub envoie une requête au site. Faits vérifiés dans la
documentation GitHub le 2026-12-18 :

- le serveur doit répondre par un code 2XX **en moins de 10 secondes**, sinon
  la livraison est comptée en échec ;
- GitHub conseille de traiter le contenu en différé pour les traitements
  longs ;
- la documentation ne dit pas que GitHub renvoie seul une livraison échouée ;
- le payload `push` contient `ref`, `before`, `after` et au plus 2048 commits ;
  la page de référence ne détaille pas les listes de fichiers par commit ;
- l'API `git/trees` avec `recursive` renvoie tout l'arbre (100 000 entrées,
  7 Mo au plus), avec le SHA de chaque fichier.

## Décision

- Le webhook est traité **tout de suite**, dans la requête, sans WP-Cron.
- Après la vérification de la signature, il ne lit dans le payload que `ref`,
  pour savoir si le push concerne la branche configurée. Il ne se fie pas aux
  listes de fichiers des commits.
- Il lance la **même synchronisation** que le bouton « Synchroniser
  maintenant » : lire l'arbre du dépôt, comparer chaque SHA à celui qui est
  stocké, ne télécharger que les fichiers changés, mettre à la corbeille les
  articles dont le fichier a disparu.
- Un verrou empêche deux synchronisations simultanées. Si une
  synchronisation tourne déjà, le webhook répond sans rien faire et l'indique.

## Options écartées

- Import différé par WP-Cron : recommandé par GitHub pour les traitements
  longs, mais WP-Cron ne se déclenche qu'avec des visites du site et il est
  plus difficile à tester et à montrer.
- Lire les fichiers ajoutés, modifiés et supprimés dans le payload : format
  non confirmé par la documentation de référence, liste tronquée au-delà de
  2048 commits, et un deuxième chemin de code à tester.

## Conséquences

- Un seul chemin de synchronisation à écrire et à tester.
- Chaque push coûte un appel « tree », plus un appel par fichier changé :
  bien en dessous de la limite de 5 000 requêtes par heure d'un jeton.
- Un push qui change beaucoup de fichiers peut dépasser 10 secondes. GitHub
  marque alors la livraison en échec, même si l'import se termine. Pour le
  premier import d'un gros dépôt, la documentation conseille le bouton
  « Synchroniser maintenant ».
- Une livraison perdue n'est pas rejouée : la synchronisation manuelle sert
  de rattrapage. Un passage au différé se fera par une nouvelle décision.
