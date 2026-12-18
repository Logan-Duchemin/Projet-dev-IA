# Recherches initiales : plugin WordPress « articles depuis GitHub »

- Date : 2026-12-18
- Statut : Recherches faites, aucune décision validée
- Source de la consigne : `Projet Dev et IA.pdf`

Ce document rassemble les informations utiles avant d'écrire l'intention SDLC.
Ce ne sont pas des décisions : chaque choix sera validé puis consigné dans un
registre sous `docs/decisions/`.

## 1. Résumé de la consigne (PDF)

Plugin WordPress public, destiné à être publié sur wordpress.org (code lisible
par tous sur plugins.trac.wordpress.org).

Problème : mettre à jour, relire et traduire des articles demande de passer par
le back-office WordPress et l'éditeur Gutenberg, ce qui freine les
contributeurs.

Principe : les articles sont écrits en Markdown dans un dépôt GitHub (public ou
privé), rangés selon une arborescence prédéfinie ou configurable. Le plugin
récupère le contenu et le publie.

Fonctionnalités demandées :

1. Un en-tête en haut du Markdown (front matter) : modèle de page, brouillon…
   « la plupart des fonctionnalités des articles WordPress ».
2. Support des dépôts **privés** (important).
3. Mise à jour automatique via les **webhooks GitHub** à chaque commit.
4. Traducteurs : les droits se gèrent dans le dépôt Git, **aucun compte
   WordPress créé** par personne.

Contraintes à anticiper :

- peut-être d'autres CMS plus tard ;
- rendu le plus agréable et accessible possible ;
- doit durer : suivre les mises à jour de WordPress, PHP et SQL ;
- une version payante pourra exister sans refaire le plugin ;
- d'autres développeurs (probablement assistés par IA) reprendront le projet ;
- penser organisation du projet, du code, autorisations, et personnes qui
  interagissent avec WordPress et avec GitHub.

Notation : fonctionnalités présentes, documentation d'installation, projet
soutenable dans la durée, éléments attestant viabilité et qualité (tests,
contrôles), bonnes pratiques (qualité du code, commentaires). Travail
individuel, oral **en fin de journée**, dépôt du code sur Yparéo. Malus pour
plagiat ou retard.

## 2. WordPress et les plugins, en bref

- WordPress est écrit en **PHP** avec une base **MySQL/MariaDB**. Un plugin est
  un dossier placé dans `wp-content/plugins/`, avec un fichier PHP principal
  dont l'en-tête (commentaire) déclare nom, version, licence, etc.
- Un plugin agit par **hooks** : des *actions* (« quand X arrive, exécute ma
  fonction ») et des *filtres* (« modifie cette valeur avant usage »). C'est
  aussi le mécanisme qui permettra une future version payante sans réécriture.
- Briques WordPress utiles ici :
  - `wp_insert_post()` / `wp_update_post()` : créer ou mettre à jour un article ;
  - métadonnées d'article (`post_meta`) : retenir le chemin du fichier source et
    le SHA Git du dernier contenu importé ;
  - **API REST** (`register_rest_route`) : l'adresse que GitHub appellera
    (webhook) ;
  - **Settings API** : page de réglages dans l'admin (dépôt, branche, dossier,
    jeton) ;
  - `wp_remote_get()` (HTTP API) : appeler l'API GitHub sans dépendance ;
  - WP-Cron : synchronisation de secours planifiée ;
  - i18n (`__()`, fichiers de traduction) : l'interface du plugin elle-même.
- Contenu Gutenberg : un article est stocké en HTML entouré de commentaires de
  blocs (`<!-- wp:paragraph -->`). On peut convertir le Markdown en HTML simple
  ou en blocs (`serialize_blocks()`, ou la bibliothèque
  `wp-php-toolkit/markdown` basée sur `league/commonmark`).

**Conséquence sur le langage** : un plugin WordPress s'écrit en PHP. Le seul
choix ouvert est un peu de JavaScript pour l'interface d'administration,
probablement inutile pour une première version.

## 3. Versions à cibler (décembre 2026)

- WordPress **7.2** est sorti le 8 décembre 2026.
- PHP minimum de WordPress : **7.4** ; recommandé : 8.3 ou plus.
- MySQL 5.5.5 / MariaDB 5.5.5 minimum.
- Le « Secrets API » (stockage chiffré des clés) a été **retiré** de 7.2 avant
  la sortie : on ne peut pas s'appuyer dessus.
- À décider : la version minimale de PHP et de WordPress du plugin (choisir PHP
  8.x simplifie le code, PHP 7.4 élargit le public).

Sources à revérifier au moment de la décision : page des prérequis de
wordpress.org, billet « PHP support clarification 2026 ».

## 4. Publier sur wordpress.org

- Règles : les « Detailed Plugin Guidelines » (18 règles). Les plus importantes
  pour nous :
  - code, données et images sous **GPL** ou licence compatible (y compris les
    bibliothèques embarquées) ;
  - code lisible par un humain (pas de code minifié/obscurci sans source) ;
  - pas de « trialware » : la version gratuite ne doit pas être bridée ou
    limitée dans le temps ; une version payante passe par un module séparé ;
  - pas d'appel à un service externe sans que l'utilisateur le sache
    (documenter l'appel à l'API GitHub dans le `readme.txt`) ;
  - préfixer tout ce qui est global (fonctions, options, classes).
- Fichier `readme.txt` au format wordpress.org : `Requires at least`,
  `Tested up to`, `Requires PHP`, `Stable tag`, `License`.
- Dépôt de publication en **SVN** (`trunk/`, `tags/`, `assets/`) ; GitHub sert
  au développement, SVN seulement aux versions publiées.
- Revue humaine par l'équipe Plugins ; on vérifie avant avec le plugin
  **Plugin Check (PCP)** (`wp plugin check mon-plugin`).

## 5. Côté GitHub

### Lire le dépôt

- API REST « contents » (un fichier) et « git trees » avec `recursive=1` (toute
  l'arborescence en un appel, limite 100 000 entrées / 7 Mo).
- Chaque fichier a un **SHA** : comparer au SHA stocké évite de réimporter un
  article inchangé.
- Limite d'API authentifiée : de l'ordre de 5 000 requêtes/heure (à vérifier).

### Dépôts privés : deux façons de s'authentifier

| | Jeton fin (fine-grained PAT) | GitHub App |
|---|---|---|
| Mise en place | Simple : l'admin colle un jeton | Plus lourde (clé privée, installation) |
| Droits | `Contents: read` sur un seul dépôt | Mêmes droits, choisis à l'installation |
| Lié à | Une personne (casse si elle part) | L'organisation, pas une personne |
| Durée | Expire, à renouveler | Jetons courts renouvelés automatiquement |

Piste : jeton fin pour la première version, code organisé pour accepter une
GitHub App plus tard (une interface « fournisseur d'accès » interchangeable).

### Webhooks

- GitHub envoie un `POST` à chaque `push`, avec la liste des fichiers ajoutés,
  modifiés, supprimés par commit (à vérifier dans la doc du payload `push`).
- Sécurité : un **secret** partagé ; GitHub signe le corps brut en HMAC-SHA256
  dans l'en-tête `X-Hub-Signature-256` (`sha256=…`). Le plugin recalcule la
  signature sur le corps brut et compare en temps constant (`hash_equals`).
- Le site doit être joignable depuis Internet. En local il faut un tunnel
  (smee.io, ngrok…) ou un bouton « synchroniser maintenant ».
- Répondre vite à GitHub (délai court) : faire le gros du travail après, ou
  de façon asynchrone.

## 6. Traducteurs sans compte WordPress

L'idée de la consigne : **GitHub est la seule porte d'entrée**. Les
traducteurs ont des droits sur le dépôt (collaborateurs, branches, pull
requests relues). Quand la traduction est fusionnée, le webhook la publie. Le
plugin publie sous un auteur unique configuré, ou associe un auteur via le
front matter, sans créer de compte.

À trancher : comment WordPress affiche plusieurs langues.

- WordPress ne gère pas nativement plusieurs langues par article. Les
  solutions courantes sont **Polylang** (gratuit ; fonctions
  `pll_set_post_language()` et `pll_save_post_translations()`) ou WPML
  (payant).
- Options : s'intégrer à Polylang s'il est installé, ou un mode simple sans
  plugin multilingue (un article par langue, lié par une métadonnée).
- Arborescence possible : `articles/<slug>/fr.md`, `articles/<slug>/en.md`, ou
  un champ `lang` / `translation_of` dans le front matter.

## 7. Dépendances PHP

- Markdown : `league/commonmark` (référence, extensible, GFM) ; YAML du front
  matter : `symfony/yaml` ou l'extension front matter de commonmark.
- Problème connu : deux plugins qui embarquent la même bibliothèque en versions
  différentes se cassent mutuellement. Solution : **préfixer les espaces de
  noms** avec **Strauss** (ou PHP-Scoper) au moment du build.
- Le dossier `vendor/` préfixé est livré dans le plugin (pas de Composer chez
  l'utilisateur).

## 8. Stocker le jeton GitHub

- WordPress stocke les options en clair dans `wp_options`.
- Bonne pratique : permettre de définir le jeton dans `wp-config.php` (constante)
  ou une variable d'environnement ; sinon, le chiffrer avec **sodium**
  (inclus dans PHP) avec une clé dérivée des clés de `wp-config.php`, et ne
  jamais le réafficher en clair dans l'admin.

## 9. Qualité et durabilité (ce qui « atteste de la qualité »)

- **WordPress Coding Standards** (PHPCS + WPCS) ;
- **PHPUnit** : tests unitaires (code sans WordPress) + tests d'intégration
  (avec WordPress, via `wp-env`) ;
- **Plugin Check** ;
- éventuellement analyse statique (PHPStan) et CI GitHub Actions sur plusieurs
  versions de PHP et de WordPress ;
- `readme.txt`, `README.md` (installation), `CHANGELOG`, registres de décision,
  cycles SDLC ;
- `CLAUDE.md` / `AGENTS.md` pour les futurs développeurs assistés par IA. Il
  existe des « agent skills » officielles WordPress
  (`github.com/WordPress/agent-skills`, ex. `wp-plugin-development`).

## 10. Environnement local (macOS)

Outils présents sur la machine (vérifiés le 2026-12-18) : PHP 8.5.2,
Composer 2.9.5, Node 25.2.1, npm 11.13.0, Docker 29.0.1, Git 2.52. `gh` absent.

- **wp-env** (`@wordpress/env`, officiel) : WordPress dans Docker, configuré par
  `.wp-env.json` versionné ; fournit un site de test et les outils PHPUnit.
  Reproductible : adapté au projet et à la CI.
- **WordPress Studio** : application de bureau, sans Docker, la plus simple
  pour « voir » le site.
- **Playground** : WordPress dans le navigateur, pour essais rapides.

## 11. Architecture pour durer (pistes, non décidées)

- **Cœur indépendant de WordPress** : lire le front matter, convertir le
  Markdown, décider quoi créer/mettre à jour/supprimer. Testable sans
  WordPress, réutilisable pour un autre CMS.
- **Adaptateurs** : WordPress (création d'articles, réglages, REST), source
  GitHub (jeton ou App), multilingue (Polylang ou mode simple).
- **Extensibilité** : hooks et filtres propres au plugin (`monplugin_…`) pour
  qu'un module payant s'y branche sans toucher au code gratuit.
- Git est la **source de vérité** : une modification faite dans WordPress sera
  écrasée au prochain import. Il faudra la signaler ou l'empêcher.

## 12. Plugins existants (à connaître, ne pas copier : malus plagiat)

- **Git it Write** : publie des Markdown d'un dépôt GitHub, sens unique,
  webhook, propriétés d'article dans le fichier.
- **Repo Bridge Forge** : lecture seule, Markdown + YAML front matter,
  synchronisation manuelle ou planifiée, journal.
- **WordPress GitHub Sync** (Ben Balter) : bidirectionnel, stocke du HTML.

Notre différence possible : traduction pilotée par Git, accessibilité,
architecture multi-CMS. À citer comme existant dans la documentation.

## 13. Questions ouvertes pour l'intention

1. Durée réelle du projet : une journée (oral « en fin de journée ») ou plus ?
   Le périmètre en dépend fortement.
2. Nom et préfixe du plugin (unique sur wordpress.org).
3. Versions minimales : PHP 7.4 ou 8.x ? WordPress 6.x ou 7.x ?
4. Authentification : jeton fin seul en v1, ou GitHub App dès le départ ?
5. Traduction : intégration Polylang, mode simple, ou les deux ?
6. Conversion : Markdown → HTML (bloc « classique ») ou Markdown → blocs
   Gutenberg ?
7. Champs du front matter supportés en v1 (titre, statut, date, modèle,
   catégories, étiquettes, extrait, image à la une, langue, auteur…).
8. Gestion des images référencées dans le Markdown (import dans la
   médiathèque ?).
9. Que faire quand un fichier est supprimé du dépôt (corbeille, brouillon,
   rien) ?
10. Un ou plusieurs dépôts par site ?
11. `CLAUDE.md`, `AGENTS.md`, ou les deux (l'un pointant vers l'autre) ?

## Sources

- Consignes wordpress.org : https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/
- Readme : https://developer.wordpress.org/plugins/wordpress-org/how-your-readme-txt-works/
- SVN : https://developer.wordpress.org/plugins/wordpress-org/how-to-use-subversion/
- Plugin Check : https://wordpress.org/plugins/plugin-check/
- Support PHP 2026 : https://make.wordpress.org/core/2026/05/22/php-support-clarification-2026/
- WordPress 7.2 (Secrets API retiré) : https://magicwp.io/blog/wordpress-7-2
- wp-env : https://developer.wordpress.org/block-editor/reference-guides/packages/packages-env/
- Tests de plugin : https://make.wordpress.org/cli/handbook/how-to/plugin-unit-tests/
- Agent skills WordPress : https://github.com/WordPress/agent-skills
- Webhooks GitHub (signature) : https://docs.github.com/en/webhooks/using-webhooks/validating-webhook-deliveries
- Jetons fins : https://docs.github.com/en/authentication/keeping-your-account-and-data-secure/managing-your-personal-access-tokens
- GitHub App : https://docs.github.com/en/apps/creating-github-apps/about-creating-github-apps/deciding-when-to-build-a-github-app
- Git trees : https://docs.github.com/en/rest/git/trees
- Préfixage des dépendances : https://developer.yoast.com/blog/safely-using-php-dependencies-in-the-wordpress-ecosystem/ ; https://packagist.org/packages/brianhenryie/strauss
- Markdown → blocs : https://packagist.org/packages/wp-php-toolkit/markdown ; https://developer.wordpress.org/reference/functions/serialize_block/
- Polylang : https://polylang.pro/ (doc développeurs : fonctions `pll_*`)
- Existant : https://wordpress.org/plugins/git-it-write ; https://ja.wordpress.org/plugins/repobridgeforge/ ; https://github.com/nrkurata/wordpress-github-sync
- Stockage de secrets : https://make.wordpress.org/core/2026/08/25/proposal-a-secrets-api-for-wordpress-7-2/
