# Intention 0001 : publier des articles Markdown depuis un dépôt GitHub

- Étape : Plan (cycle SDLC 1)
- Statut : Validée le 2026-12-18
- Date : 2026-12-18
- Origine : `Projet Dev et IA.pdf`, recherches `docs/recherches/0001`,
  décision 0003 (périmètre)

## Ce que l'on veut

Un plugin WordPress, **Markdown Git Publisher**, qui lit les fichiers `.md`
d'un dossier d'un dépôt GitHub (public ou privé) et en fait des articles
WordPress. Il les met à jour à chaque push grâce à un webhook, et sur demande
depuis l'administration.

## Pourquoi

Rédiger, relire et traduire dans le back-office WordPress freine les
contributeurs. Avec ce plugin, tout passe par Git : relecture par pull request
et droits gérés sur le dépôt. Personne n'a besoin d'un compte WordPress pour
écrire ou traduire.

Le projet est présenté à l'oral ce soir (décision 0003). Ce cycle livre donc
une v1 qui fonctionne de bout en bout et prépare le reste sans le construire.

## Qui intervient

| Personne | Où | Ce qu'elle fait |
|---|---|---|
| Administrateur du site | WordPress | Installe le plugin, règle le dépôt, le jeton et le secret, lance une synchronisation |
| Rédacteur, traducteur | GitHub uniquement | Écrit ou modifie un `.md`, propose une pull request |
| Mainteneur du dépôt | GitHub | Relit et fusionne : la fusion déclenche la publication |
| Visiteur | Site public | Lit les articles |

## Fonctionnement attendu

### Réglages (page d'administration, réservée à `manage_options`)

- Dépôt (`propriétaire/nom`), branche (par défaut `main`), dossier des
  articles (par défaut `articles/`, sous-dossiers compris).
- Jeton GitHub fin (*fine-grained*), en lecture seule sur ce dépôt (droit
  `Contents: read`). Il est lu en priorité dans la constante
  `MDGITPUB_GITHUB_TOKEN` de `wp-config.php`. Sinon, il est saisi dans les
  réglages et stocké **chiffré avec sodium**, avec une clé dérivée des clés de
  `wp-config.php`. Il n'est jamais réaffiché ni écrit dans un journal. Le jeton
  est facultatif pour un dépôt public.
- Secret du webhook. L'adresse à copier dans GitHub est affichée.
- Auteur par défaut des articles (un utilisateur WordPress existant).
- Bouton « Synchroniser maintenant ».
- Rapport de la dernière synchronisation : date, articles créés, mis à jour,
  mis à la corbeille, ignorés, et la raison de chaque erreur.

### Format d'un article

Un fichier `.md` = un article. En tête, un front matter YAML :

```markdown
---
title: Bienvenue
status: publish          # draft (par défaut) ou publish
date: 2026-12-18 09:00
slug: bienvenue
categories: [Actualités]
tags: [git, markdown]
excerpt: Un premier article publié depuis GitHub.
template: template-pleine-largeur.php
author: jdupont         # identifiant d'un utilisateur WordPress existant
---

Le contenu en **Markdown**.
```

Règles :

- Aucun champ n'est obligatoire. Sans `title`, on prend le nom du fichier ;
  sans `status`, l'article est un brouillon ; sans `author`, ou si
  l'utilisateur nommé n'existe pas, on prend l'auteur par défaut. Aucun compte
  n'est jamais créé.
- Les catégories et les étiquettes absentes de WordPress sont créées.
- Un champ inconnu est ignoré. Un filtre `mdgitpub_…` permettra plus tard à
  une extension de le prendre en charge.
- Un front matter illisible ou une valeur invalide (statut inconnu, date
  impossible) : le fichier est ignoré, l'erreur figure dans le rapport, et les
  autres fichiers sont tout de même importés.
- Le Markdown est converti en HTML et placé dans un bloc « classique ». Le
  HTML obtenu est filtré par `wp_kses_post`, car le contenu vient de personnes
  sans compte WordPress.

### Synchronisation

- Chaque article garde en métadonnées le chemin de son fichier source et le
  SHA Git du contenu importé. Un fichier dont le SHA n'a pas changé n'est pas
  réimporté.
- **Webhook** (route REST publique) :
  1. vérifie la signature `X-Hub-Signature-256` sur le corps brut, avec
     `hash_equals`, avant toute autre opération ; en cas d'échec, il répond par
     une erreur et ne fait rien ;
  2. répond « OK » à l'événement `ping` ; ignore les autres événements et les
     push sur une autre branche ;
  3. pour un `push`, importe **tout de suite** les fichiers ajoutés, modifiés
     et supprimés du dossier, puis répond. Pour les trouver, il compare les
     SHA de l'arbre du dépôt à ceux qui sont stockés, sans lire les listes de
     fichiers du payload (précisé par la décision 0007).
- **Synchronisation manuelle** : parcourt tout le dossier (API « git trees »),
  importe ce qui a changé et met à la corbeille les articles dont le fichier
  a disparu. Elle sert de rattrapage si un webhook a été manqué, et de
  démonstration en local, où GitHub ne peut pas joindre le site.
- **Fichier supprimé du dépôt** : l'article part à la **corbeille** (il reste
  restaurable).
- **Git est la source de vérité** : une modification faite dans WordPress est
  écrasée au prochain import. L'écran de modification d'un article importé
  affiche un avertissement qui le dit.
- Un fichier renommé ou déplacé est vu comme supprimé puis ajouté : l'ancien
  article part à la corbeille, un nouveau est créé. Limite connue de la v1.

### Désinstallation

`uninstall.php` supprime les réglages du plugin. Les articles importés sont
conservés : ce sont des contenus du site.

## Architecture (rappel de CLAUDE.md)

- `src/Core/` : lecture du front matter, conversion Markdown, décision
  « créer / mettre à jour / mettre à la corbeille / ignorer ». Aucune fonction
  WordPress, testé seul avec PHPUnit.
- `src/Source/` : accès à GitHub derrière une interface, pour pouvoir ajouter
  une GitHub App plus tard.
- `src/WordPress/` : réglages, route REST, création des articles, hooks
  `mdgitpub_…`.

## Ce que l'on ne sait pas encore (à vérifier dans la documentation, pas à deviner)

- Contenu exact du payload `push` (listes `added` / `modified` / `removed` par
  commit, présence de `ref`) et délai de réponse attendu par GitHub.
- Limites de l'API GitHub avec un jeton fin, et forme exacte des réponses
  `git/trees` et `contents` ou `git/blobs`.
- Bibliothèques : extension front matter de `league/commonmark` ou
  `symfony/yaml` ; compatibilité avec PHP 8.1 et la licence GPL ; mise en place
  de Strauss.
- Comportement de `_wp_page_template` sur un article (type `post`) et
  vérification qu'un modèle existe dans le thème.
- Commandes exactes de `wp-env`, de PHPUnit, de PHPCS/WPCS et de Plugin Check
  dans cet environnement.

## Critères de réussite

1. Le plugin s'active sur WordPress 6.5 et 7.2 (PHP 8.1 et plus) sans erreur
   ni avertissement.
2. Avec un dépôt de test **privé** et un jeton fin, « Synchroniser
   maintenant » crée les articles avec le bon titre, statut, date, slug,
   catégories, étiquettes, extrait et auteur.
3. Une deuxième synchronisation sans changement ne modifie aucun article
   (SHA identiques).
4. Un push qui modifie un fichier met à jour l'article ; un push qui le
   supprime met l'article à la corbeille.
5. Un webhook dont la signature est fausse ou absente est refusé et ne modifie
   rien.
6. Un fichier au front matter invalide apparaît en erreur dans le rapport sans
   bloquer les autres.
7. Le jeton n'apparaît en clair ni dans l'admin, ni en base, ni dans les
   journaux.
8. Les tests unitaires du cœur passent. PHPCS (WordPress Coding Standards) et
   Plugin Check ne signalent pas d'erreur bloquante.
9. `readme.txt` et `README.md` expliquent l'installation, la création du jeton
   et du webhook, le format du front matter et l'appel à l'API GitHub.

## Hors périmètre de ce cycle

Rendu possible par l'architecture, mais pas construit aujourd'hui :
authentification par GitHub App, traductions liées entre elles (Polylang ou
mode simple), import des images dans la médiathèque et image à la une,
conversion en blocs Gutenberg, plusieurs dépôts par site, pages et types de
contenu personnalisés, synchronisation de WordPress vers Git, autres CMS,
version payante, import en différé (WP-Cron).

## Suites de la validation (2026-12-18)

- Décision 0003 passée au statut « Acceptée », avec ce périmètre.
- Nouveaux registres : 0005 (fichier supprimé → corbeille ; Git source de
  vérité), 0006 (stockage du jeton : constante, sinon chiffré avec sodium),
  0007 (webhook traité tout de suite, sans différé).
- Étape suivante : le plan ([plan.md](plan.md)), découpé en étapes validées
  une à une.
