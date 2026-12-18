# 0006 : Stockage du jeton GitHub

- Date : 2026-12-18
- Statut : Acceptée (intention SDLC 0001)

## Contexte

Un dépôt privé ne se lit qu'avec un jeton. WordPress range les réglages en
clair dans la table `wp_options` : une sauvegarde de la base qui fuite, ou une
injection SQL dans un autre plugin, livrerait le jeton. Le « Secrets API »
prévu pour WordPress 7.2 a été retiré (décision 0002), on ne peut pas s'y
appuyer.

## Décision

1. Si la constante **`MDGITPUB_GITHUB_TOKEN`** est définie (dans
   `wp-config.php`), elle est utilisée. Le champ des réglages est alors
   désactivé et dit d'où vient le jeton.
2. Sinon, le jeton saisi dans les réglages est **chiffré avec sodium**
   (`sodium_crypto_secretbox`, inclus dans PHP) avant d'être enregistré.
   La clé de 32 octets est dérivée par HKDF-SHA256 (`hash_hkdf`) de
   `wp_salt( 'auth' )`, c'est-à-dire des clés secrètes de `wp-config.php`.
   Un nonce aléatoire est stocké avec le texte chiffré.
3. Le jeton n'est **jamais réaffiché** : le champ reste vide et indique
   seulement « un jeton est enregistré ». Le laisser vide garde le jeton
   actuel ; une case permet de l'effacer. Il n'apparaît dans aucun message
   d'erreur ni journal.
4. Le jeton recommandé est un jeton fin, limité au seul dépôt, avec le droit
   `Contents: read`.

## Options écartées

- Constante obligatoire : la plus sûre, mais l'admin doit modifier
  `wp-config.php`, ce qui exclut les utilisateurs non techniques.
- Stockage en clair : courant dans les plugins, mais rien ne protège le
  jeton si la base fuite.

## Conséquences

- Le chiffrement protège contre une fuite de la **base seule**. Quelqu'un qui
  lit aussi `wp-config.php` peut déchiffrer le jeton : c'est une limite
  assumée, écrite dans la documentation.
- Si les clés secrètes de `wp-config.php` changent, le jeton ne se déchiffre
  plus. Le plugin le signale dans l'admin et demande de le saisir à nouveau.
- Le chiffrement est isolé dans une petite classe. Si WordPress fournit un
  jour une API de secrets, une nouvelle décision pourra la remplacer.
