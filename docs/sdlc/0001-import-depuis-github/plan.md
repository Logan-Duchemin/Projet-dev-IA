# Plan 0001 : publier des articles Markdown depuis un dépôt GitHub

- Étape : Plan d'implémentation (cycle SDLC 1)
- Statut : Validé le 2026-12-18
- Date : 2026-12-18
- Intention validée : [intent.md](intent.md) (validée le 2026-12-18)
- Décisions liées : 0001 à 0007

## Fichiers prévus

```
projet-dev-IA/                        racine du plugin
├── markdown-git-publisher.php        en-tête du plugin, chargement, démarrage
├── uninstall.php                     supprime les options mdgitpub_*
├── readme.txt                        fiche wordpress.org
├── README.md                         (existe) installation détaillée
├── composer.json  composer.lock
├── phpunit.xml.dist  phpcs.xml.dist  .wp-env.json  .distignore  .gitignore
├── src/
│   ├── Core/                         aucune fonction WordPress
│   │   ├── Article.php               article lu dans un fichier (valeurs propres)
│   │   ├── ArticleParser.php         front matter + Markdown → Article
│   │   ├── InvalidArticle.php        exception : fichier refusé, avec la raison
│   │   ├── MarkdownConverter.php     Markdown → HTML (league/commonmark)
│   │   ├── SyncPlanner.php           compare les SHA → liste d'actions
│   │   ├── SyncAction.php            action : créer, mettre à jour, corbeille
│   │   ├── Synchronizer.php          enchaîne source, plan, parseur, stockage
│   │   ├── SyncReport.php            compteurs et erreurs d'une synchronisation
│   │   ├── ArticleStore.php          interface : ce que le CMS doit savoir faire
│   │   └── WebhookSignature.php      vérification HMAC-SHA256
│   ├── Source/
│   │   ├── RepositorySource.php      interface : lister les fichiers, lire un fichier
│   │   ├── HttpClient.php            interface : requête GET
│   │   ├── GitHubSource.php          API git/trees et git/blobs
│   │   └── SourceException.php
│   └── WordPress/
│       ├── Plugin.php                enregistre les hooks
│       ├── Settings.php              options, page de réglages, bouton
│       ├── TokenVault.php            constante ou chiffrement sodium (0006)
│       ├── WordPressHttpClient.php   HttpClient avec wp_remote_get
│       ├── PostStore.php             ArticleStore : wp_insert_post, termes, auteur
│       ├── SyncLock.php              verrou contre deux synchros simultanées
│       ├── WebhookController.php     route REST du webhook
│       └── EditScreenNotice.php      avertissement « géré par Git » (0005)
├── tests/
│   ├── Unit/                         PHPUnit, sans WordPress
│   └── fixtures/                     fichiers .md de test
├── vendor/  vendor-prefixed/         générés (Composer, Strauss)
└── docs/
    ├── decisions/0008-dependances-php.md
    └── sdlc/0001-import-depuis-github/{intent.md, plan.md}
```

Le `Synchronizer` est dans le cœur : il ne parle qu'à deux interfaces,
`RepositorySource` et `ArticleStore`. On peut donc tester toute la logique de
synchronisation avec des doubles, sans WordPress ni GitHub. `GitHubSource`
reçoit un `HttpClient`, ce qui permet de le tester avec de fausses réponses.

## Dépendances (vérifiées sur Packagist le 2026-12-18)

| Paquet | Version | PHP requis | Licence | Rôle |
|---|---|---|---|---|
| `league/commonmark` | ^2.10 | ^7.4 \|\| ^8.0 | BSD-3 | Markdown → HTML (GFM) |
| `symfony/yaml` | ^6.4 (LTS) | >= 8.1 | MIT | front matter |
| `brianhenryie/strauss` | ^0.32 (dev) | — | MIT | préfixe les dépendances |
| `phpunit/phpunit` | ^10.5 (dev) | >= 8.1 | BSD-3 | tests unitaires |
| `wp-coding-standards/wpcs` | ^3.4 (dev) | >= 7.2 | MIT | standards WordPress |
| `@wordpress/env` (npm) | 12.x (dev) | — | GPL | WordPress local (Docker) |

symfony/yaml 7.4 et 8.x, ainsi que PHPUnit 11 à 13, exigent PHP 8.2 ou plus.
Ils sont exclus par la décision 0002. Les licences BSD-3 et MIT sont
compatibles avec la GPLv2. Ce choix sera consigné dans la décision **0008**.

## Cœur

### Lecture d'un fichier (`ArticleParser`)

1. Si le fichier commence par une ligne `---`, on découpe le front matter
   jusqu'à la ligne `---` suivante et on le lit avec `Yaml::parse` (option
   `PARSE_DATETIME`). Sans front matter, tout le fichier est du Markdown.
   On n'utilise pas l'extension front matter de commonmark, pour maîtriser la
   lecture des dates.
2. Le front matter doit être un tableau associatif, sinon `InvalidArticle`.
3. Chaque champ est validé (tableau ci-dessous). La première erreur produit
   une `InvalidArticle` qui nomme le fichier et le champ, par exemple
   `articles/a.md : status « publie » inconnu (draft ou publish)`.
4. Le corps est converti par `MarkdownConverter` : CommonMark + extension GFM
   (tableaux, listes de tâches, liens automatiques), `allow_unsafe_links`
   désactivé. Le HTML brut est conservé ici et filtré par `wp_kses_post` dans
   l'adaptateur WordPress.

| Champ | Type accepté | Si absent | Vers WordPress |
|---|---|---|---|
| `title` | texte | nom du fichier sans `.md` | `post_title` |
| `status` | `draft` ou `publish` | `draft` | `post_status` |
| `date` | `AAAA-MM-JJ`, `AAAA-MM-JJ HH:MM`, `AAAA-MM-JJ HH:MM:SS` | date de l'import | `post_date` (fuseau du site) |
| `slug` | texte | calculé par WordPress | `post_name` (`sanitize_title`) |
| `categories` | texte ou liste de textes | catégorie par défaut | créées si absentes |
| `tags` | texte ou liste de textes | aucune | créées si absentes |
| `excerpt` | texte | aucun | `post_excerpt` |
| `template` | texte | modèle par défaut | `_wp_page_template` si le thème le propose, sinon ignoré avec un avertissement |
| `author` | texte (identifiant) | auteur par défaut | utilisateur existant, sinon auteur par défaut + avertissement |

Un champ inconnu est ignoré. Les valeurs lues passent dans le filtre
`mdgitpub_article_data` avant l'enregistrement.

À vérifier par un test au début de l'étape 1 : `symfony/yaml` lit une date sans
heure ou avec secondes comme une date (en UTC). Une date `HH:MM` sans secondes
reste du texte. Les deux formes seront prises comme heure locale du site.

### Plan de synchronisation (`SyncPlanner`, fonction pure)

Entrées : les fichiers distants `chemin → SHA` (seulement les `.md` du
dossier configuré) et les articles connus `chemin → SHA`, avec leur
identifiant WordPress.

| Distant | Connu | Action |
|---|---|---|
| présent | absent | créer |
| présent, SHA différent | présent | mettre à jour |
| présent, même SHA | présent | rien |
| absent | présent | mettre à la corbeille |

### `Synchronizer`

`synchroniser(): SyncReport` lit l'arbre, calcule le plan, puis, pour chaque
action « créer » ou « mettre à jour », lit le fichier, le convertit et
l'enregistre. Une erreur sur un fichier va dans le rapport sans arrêter les
autres. Une erreur de la source (dépôt introuvable, jeton refusé, limite
atteinte) arrête tout : le rapport l'indique et rien n'est mis à la corbeille,
pour qu'une panne de GitHub ne vide pas le site.

Ajout validé le 2026-12-18 (étape 2) : si le dossier ne contient aucun
fichier `.md` alors que des articles en proviennent, la synchronisation
s'arrête avec une erreur et rien n'est modifié. Un dossier ou une branche mal
saisis ne vident donc pas le site.

### `WebhookSignature`

`estValide(corpsBrut, entête, secret): bool`. Refuse un secret vide, un en-tête
absent ou sans `sha256=`. Compare avec `hash_equals`. Testée avec l'exemple
officiel de GitHub (secret `It's a Secret to Everybody`, corps `Hello, World!`).

## Source GitHub

- Lister : `GET /repos/{owner}/{repo}/git/trees/{branche}?recursive=1`. On
  garde les entrées `blob` dont le chemin est dans le dossier et finit par
  `.md`. Si `truncated` est vrai, on arrête avec une erreur claire, car on ne
  peut pas savoir quels fichiers manquent (dépôt de plus de 100 000 entrées).
- Lire : `GET /repos/{owner}/{repo}/git/blobs/{sha}` avec l'en-tête
  `Accept: application/vnd.github.raw+json`, qui renvoie le contenu brut.
- En-têtes : `Authorization: Bearer <jeton>` s'il existe,
  `X-GitHub-Api-Version`, `User-Agent: markdown-git-publisher`.
- Codes 401/403/404/429 → `SourceException` avec un message utile (« jeton
  refusé », « dépôt introuvable ou non autorisé », « limite d'API atteinte »).
  Le message ne contient jamais le jeton.

À vérifier dans la doc à l'étape 3 : nom de branche accepté à la place d'un
SHA dans `git/trees`, version d'API à envoyer, forme exacte des réponses.

## Adaptateur WordPress

- **Réglages** (une option `mdgitpub_settings` + l'option `mdgitpub_token`
  chiffrée) : dépôt (`propriétaire/nom` validé par expression régulière),
  branche, dossier, auteur par défaut, secret du webhook. Page sous
  « Réglages », réservée à `manage_options`, protégée par nonce, avec des
  libellés `<label>` et des descriptions reliées (`aria-describedby`).
- **Bouton « Synchroniser maintenant »** : formulaire POST vers `admin-post.php`
  (nonce + `manage_options`). Le rapport est stocké dans `mdgitpub_last_report`
  et affiché sur la page.
- **`PostStore`** : retrouve un article par la métadonnée
  `mdgitpub_source_path`, l'enregistre avec `wp_insert_post` /
  `wp_update_post` (contenu passé par `wp_kses_post`), met à jour
  `mdgitpub_source_sha`, et place les catégories et les étiquettes. Pour la
  mise à la corbeille, il utilise `wp_trash_post`.
- **`SyncLock`** : `add_option` comme verrou (l'ajout échoue si l'option
  existe), avec une expiration de 5 minutes en cas de plantage.
- **Webhook** : route `POST /wp-json/mdgitpub/v1/webhook`,
  `permission_callback` qui vérifie la signature sur `get_body()`.

  | Cas | Réponse |
  |---|---|
  | plugin non configuré ou secret vide | 503 |
  | signature absente ou fausse | 401, rien n'est fait |
  | événement `ping` | 200 |
  | autre événement, ou push d'une autre branche | 200 « ignoré » |
  | synchronisation déjà en cours | 409 (visible dans GitHub, à relivrer) |
  | push traité | 200 + résumé du rapport (compteurs) |

- **Avertissement** sur l'écran de modification d'un article qui a
  `mdgitpub_source_path` : notice d'admin, pour Gutenberg comme pour l'éditeur
  classique (méthode à vérifier à l'étape 5).
- **Hooks exposés** : filtres `mdgitpub_article_data`, `mdgitpub_post_data`
  (juste avant `wp_insert_post`), `mdgitpub_source` (remplacer la source, par
  exemple par une GitHub App) ; action `mdgitpub_after_sync` (rapport). Ils
  sont documentés dans `readme.txt`.
- **Préfixage** : Strauss copie commonmark, yaml et leurs dépendances dans
  `vendor-prefixed/` sous `MarkdownGitPublisher\Vendor\`. Le plugin charge cet
  autoloader.

## Tests unitaires (PHPUnit 10.5, sans WordPress)

Lancement prévu : `composer test`.

Lecture (`ArticleParser`) :
1. Fichier complet → tous les champs lus correctement.
2. Fichier sans front matter → titre = nom du fichier, statut `draft`.
3. `categories: Actualités` (texte seul) → liste d'un élément.
4. Statut inconnu → `InvalidArticle` qui nomme le champ.
5. YAML mal formé → `InvalidArticle`.
6. Front matter qui n'est pas un tableau (`--- texte ---`) → `InvalidArticle`.
7. Dates : `2026-12-18`, `2026-12-18 09:00`, `2026-12-18 09:00:00` → même
   heure locale ; `2026-13-45` → refus.
8. Markdown : titre, gras, lien, tableau GFM → HTML attendu ; un lien
   `javascript:` n'est pas rendu cliquable.

Synchronisation :
9. `SyncPlanner` : les quatre lignes du tableau, plus un fichier hors du
   dossier ou non `.md` ignoré.
10. `Synchronizer` avec doubles : un fichier invalide n'empêche pas les
    autres ; une erreur de la source ne met rien à la corbeille.

Webhook et source :
11. `WebhookSignature` : exemple officiel GitHub valide ; corps modifié,
    mauvais secret, en-tête sans `sha256=`, secret vide → refus.
12. `GitHubSource` avec faux `HttpClient` : filtrage de l'arbre,
    `truncated`, codes 401/404/429 → messages attendus, jeton absent des
    messages.

Chiffrement : `TokenVault` touche WordPress (`wp_salt`). Son aller-retour de
chiffrement est testé à part, en isolant le calcul de clé dans une fonction
qui reçoit le sel.

Pas de tests d'intégration automatiques avec WordPress dans ce cycle : leur
mise en place (suite de tests de WordPress avec wp-env) prend trop de temps
pour la journée. Ils sont remplacés par la recette manuelle de l'étape 6.

## Ordre de réalisation

Chaque étape se valide avant la suivante. Je propose un commit par étape, fait
seulement si tu le demandes.

0. **Outillage** : `composer.json` (dépendances, scripts `test`, `lint`,
   `prefix`), Strauss, `phpunit.xml.dist`, `phpcs.xml.dist` (WPCS, préfixes
   `mdgitpub`/`MarkdownGitPublisher`, text domain), `.wp-env.json`,
   `.gitignore`, `.distignore`. Décision 0008. Commandes réelles notées dans
   CLAUDE.md. Contrôle : `composer test` tourne (0 test) et
   `npx wp-env start` ouvre un WordPress.
1. **Cœur, lecture** : `Article`, `ArticleParser`, `MarkdownConverter` +
   tests 1 à 8.
2. **Cœur, synchronisation** : `SyncPlanner`, `Synchronizer`, `SyncReport`,
   `WebhookSignature` + tests 9 à 11.
3. **Source GitHub** : vérification de la doc, `GitHubSource` + test 12.
4. **WordPress, import manuel** : fichier principal, `Settings`,
   `TokenVault`, `PostStore`, `SyncLock`, bouton et rapport. **C'est le
   minimum présentable** (critères 1 à 3 et 6, 7 de l'intention).
5. **Webhook et avertissement** : `WebhookController`, `EditScreenNotice`.
   Essai en local avec une requête signée envoyée par `curl`, puis avec
   GitHub si un tunnel est disponible (critères 4 et 5).
6. **Finitions** : `readme.txt`, README (installation, jeton, webhook, format
   du front matter, service externe), `uninstall.php`, PHPCS sans erreur,
   Plugin Check dans wp-env, zip installable. Recette manuelle des 9 critères
   avec un dépôt de test privé.

Si le temps manque, on s'arrête proprement après l'étape 4, puis 5, et on
documente ce qui reste.

## Risques et limites connus

- **10 secondes** pour répondre à GitHub : un gros push peut être compté en
  échec alors que l'import aboutit (décision 0007). Conseil documenté :
  premier import par le bouton.
- **Site en local** : GitHub ne peut pas joindre `localhost`. Pour la
  démonstration, on utilise le bouton, une requête signée envoyée par `curl`
  ou un tunnel.
- **Clés de `wp-config.php` changées** : le jeton chiffré devient illisible
  et doit être saisi à nouveau (décision 0006).
- **Images** : les images du Markdown restent des liens vers leur adresse
  d'origine. Une image relative au dépôt privé ne s'affichera pas (import des
  images hors périmètre).
- **Strauss** : outil jamais utilisé dans ce cours. S'il bloque, on livre
  `vendor/` sans préfixe et on le note comme dette, par une décision.
