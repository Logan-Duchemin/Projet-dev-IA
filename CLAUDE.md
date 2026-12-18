# Consignes pour les agents de programmation

## Projet

**Markdown Git Publisher** : plugin WordPress public (destiné à wordpress.org)
qui publie des articles écrits en Markdown dans un dépôt GitHub, public ou
privé. Il se met à jour par webhook à chaque push. Les traducteurs travaillent
uniquement dans Git, sans compte WordPress.

- Consigne d'origine : [Projet Dev et IA.pdf](Projet%20Dev%20et%20IA.pdf).
- Recherches préalables : [docs/recherches/0001-recherches-initiales.md](docs/recherches/0001-recherches-initiales.md).
- Décisions : `docs/decisions/` (lire avant de modifier un choix existant).
- Cycles SDLC (intention, plan) : `docs/sdlc/`.

Gardez ce fichier court et concret. Le raisonnement derrière un choix va dans
un registre de décision, pas ici.

## Processus

- N'écrivez aucun code sans validation explicite de l'étape en cours
  (intention, puis plan, puis chaque étape d'implémentation).
- Une décision qui change ne se réécrit pas : ajoutez un nouveau registre qui
  remplace l'ancien et indiquez-le dans les deux.
- Quand une information n'est pas vérifiée (API GitHub, fonction WordPress),
  vérifiez-la dans la documentation officielle plutôt que de la deviner.
- Faites des commits petits et ciblés, et seulement à la demande.

## Identité et préfixes (voir décision 0001)

| Élément | Valeur |
|---|---|
| Slug wordpress.org, dossier, text domain | `markdown-git-publisher` |
| Espace de noms PHP | `MarkdownGitPublisher\` |
| Fonctions globales, options, métadonnées, hooks | `mdgitpub_` |
| Constantes | `MDGITPUB_` |

Tout ce qui est global doit être préfixé. N'utilisez jamais de préfixe de 2 ou
3 lettres, ni `wp_`, `_` ou `__`.

## Versions (voir décision 0002)

- PHP 8.1 minimum ; WordPress 6.5 minimum ; testé jusqu'à WordPress 7.2.
- N'utilisez pas d'API WordPress plus récente que 6.5 sans vérifier qu'elle
  existe (`function_exists`) ou sans nouvelle décision.

## Architecture

- **Cœur** (`src/Core/`) : indépendant de WordPress. Il lit le front matter,
  convertit le Markdown et décide quoi créer, mettre à jour ou supprimer.
  Aucune fonction WordPress ici, pour qu'il soit testable sans WordPress et
  réutilisable avec un autre CMS.
- **Adaptateurs** : WordPress (articles, réglages, route REST du webhook) et
  source Git (GitHub par jeton fin en v1, prévu pour accepter une GitHub App
  plus tard via une interface commune).
- **Extensibilité** : exposer des actions et filtres `mdgitpub_…` documentés,
  pour qu'une future version payante s'y branche sans modifier ce code.
- **Git est la source de vérité** : un article modifié dans WordPress sera
  écrasé au prochain import.

## Règles WordPress et wordpress.org

- Licence GPLv2 ou ultérieure, y compris pour les bibliothèques embarquées.
- Code lisible, jamais minifié sans sa source.
- Pas de « trialware » : rien de bridé dans la version gratuite.
- Tout appel à un service externe (API GitHub) est documenté dans `readme.txt`.
- Sécurité : valider et assainir chaque entrée (`sanitize_*`), échapper chaque
  sortie (`esc_html`, `esc_attr`, `wp_kses_post`…), vérifier droits
  (`current_user_can`) et nonces dans l'admin.
- Webhook : vérifier la signature `X-Hub-Signature-256` (HMAC-SHA256 du corps
  brut) avec `hash_equals` avant tout traitement.
- Jeton GitHub : lu en priorité depuis la constante `MDGITPUB_GITHUB_TOKEN`
  (`wp-config.php`). Il n'est jamais réaffiché en clair ni écrit dans un journal.
- Textes de l'interface en anglais et traduisibles (`__()`, `esc_html__()`)
  avec le text domain `markdown-git-publisher`. Le cœur ne traduit pas : ses
  erreurs sont des `Problem` (code + valeurs), traduits par
  `src/WordPress/Messages.php` (voir décision 0009).
- Interface d'administration accessible (libellés, contrastes, navigation au
  clavier).
- Les dépendances Composer embarquées sont préfixées (Strauss) pour éviter
  les conflits avec d'autres plugins.

## Structure prévue

Ce dossier est la racine du plugin. `readme.txt`, `uninstall.php` et
`tests/Integration/` arrivent aux étapes suivantes :

```
markdown-git-publisher.php   fichier principal (en-tête du plugin)
readme.txt                   fiche wordpress.org
uninstall.php                nettoyage à la désinstallation
src/Core/                    cœur sans WordPress
src/WordPress/               adaptateur WordPress
src/Source/                  accès au dépôt Git (GitHub)
languages/                   traductions (.pot, fr_FR .po/.mo/.l10n.php)
tests/Unit/                  tests du cœur (PHPUnit, sans WordPress)
tests/Integration/           tests avec WordPress (wp-env)
composer.json  package.json  .wp-env.json  phpunit.xml.dist  phpcs.xml.dist
.distignore (exclut tests et docs du paquet)
```

## Développement et vérifications

Prérequis : PHP 8.1+ et Composer, Node 22+ et Docker (voir décision 0008).

```
composer install        dépendances + préfixage Strauss (vendor-prefixed/)
composer test           tests unitaires (PHPUnit 10.5, sans WordPress)
composer lint           PHPCS + WPCS + PHPCompatibility (phpcs.xml.dist)
composer lint:fix       corrections automatiques de PHPCS
npm install             installe wp-env
npx wp-env start        WordPress 7.2 / PHP 8.1 sur http://localhost:8888
                        (admin / password)
npx wp-env run cli wp … WP-CLI dans le site local
npx wp-env stop         arrête le site
```

Traductions (dans le conteneur, depuis la racine du plugin) :

```
npx wp-env run cli --env-cwd=wp-content/plugins/markdown-git-publisher \
  wp i18n make-pot . languages/markdown-git-publisher.pot \
  --exclude=vendor,vendor-prefixed,node_modules,tests,docs
# compléter languages/markdown-git-publisher-fr_FR.po, puis :
npx wp-env run cli --env-cwd=wp-content/plugins/markdown-git-publisher wp i18n make-mo languages
npx wp-env run cli --env-cwd=wp-content/plugins/markdown-git-publisher wp i18n make-php languages
```

- Le code du plugin n'utilise que les dépendances préfixées
  `MarkdownGitPublisher\Vendor\…`, jamais `League\…` ou `Symfony\…`.
- `composer.json` fixe `config.platform.php` à 8.1 : ne pas l'enlever.
- Plugin Check : à installer dans wp-env à l'étape 6.
