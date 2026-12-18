# 0008 : Dépendances PHP et outillage

- Date : 2026-12-18
- Statut : Acceptée (étape 0 du plan 0001)

## Contexte

Le plugin doit lire du YAML (front matter) et convertir du Markdown. Réécrire
ces deux analyseurs serait long et risqué. Les bibliothèques doivent être
compatibles avec PHP 8.1 (décision 0002) et avec la GPLv2, et ne pas entrer en
conflit avec un autre plugin qui embarquerait la même bibliothèque dans une
autre version.

Le PHP installé sur le poste de développement est en 8.5 : sans précaution,
Composer choisirait des versions qui exigent PHP 8.2 ou plus.

## Décision

Dépendances embarquées dans le plugin :

| Paquet | Version installée | Licence |
|---|---|---|
| `league/commonmark` | 2.10.15 | BSD-3-Clause |
| `symfony/yaml` | 6.4.51 (LTS) | MIT |

Outils de développement (non livrés) : `phpunit/phpunit` 10.5,
`wp-coding-standards/wpcs` 3.4 avec `phpcompatibility/phpcompatibility-wp`,
`brianhenryie/strauss` 0.32, `@wordpress/env` 12.4 (npm).

- `composer.json` fixe `config.platform.php` à `8.1.0` : Composer résout les
  versions comme si le serveur était en PHP 8.1, quel que soit le PHP local.
- Strauss copie les dépendances dans `vendor-prefixed/` sous l'espace de noms
  `MarkdownGitPublisher\Vendor\`. Le plugin n'utilise que ces copies
  préfixées. Strauss tourne après chaque `composer install` ou `update`.
- wp-env lance WordPress 7.2 sur PHP 8.1 (la plus basse version visée). Le
  plugin y est monté sous son slug `markdown-git-publisher`.

## Options écartées

- `symfony/yaml` 7.x ou 8.x et PHPUnit 11 à 13 : exigent PHP 8.2 ou plus.
- Analyseur YAML maison ou `spyc` : moins fiable, `spyc` n'est plus maintenu.
- Livrer `vendor/` sans préfixe : risque de conflit si un autre plugin charge
  une autre version de commonmark ou de symfony/yaml.

## Conséquences

- Les licences BSD-3 et MIT sont compatibles avec la GPLv2 ; Strauss recopie
  leurs fichiers de licence dans `vendor-prefixed/`.
- `vendor/` contient encore les copies non préfixées et les outils de
  développement. Le paquet livré (étape 6) devra être construit avec
  `composer install --no-dev` et ne charger que les classes du plugin et
  `vendor-prefixed/autoload.php`. À régler à l'étape 6.
- Les tests unitaires tournent avec le PHP local (8.5) ; la compatibilité 8.1
  est vérifiée par PHPCompatibility et par wp-env.
