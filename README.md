# Markdown Git Publisher

Plugin WordPress qui publie des articles écrits en Markdown dans un dépôt
GitHub (public ou privé) et les met à jour automatiquement à chaque commit.

Les rédacteurs et les traducteurs travaillent uniquement dans Git : relecture
par pull request, droits gérés sur le dépôt, aucun compte WordPress à créer.

> Version 0.1.0 : import GitHub, réglages WordPress, import manuel et webhook.

## Fonctionnement prévu

1. Les articles sont des fichiers `.md` dans un dépôt GitHub, avec un en-tête
   (front matter) pour le titre, le statut, la date, les catégories, etc.
2. Un webhook GitHub prévient le site à chaque push.
3. Le plugin récupère les fichiers modifiés et crée ou met à jour les articles.

## Prérequis

- PHP 8.1 ou plus
- WordPress 6.5 ou plus
- Un dépôt GitHub et, s'il est privé, un jeton d'accès fin (*fine-grained
  personal access token*) en lecture seule sur ce dépôt

## Installation

1. Installer et activer le plugin depuis WordPress.
2. Aller dans **Réglages > Markdown Git Publisher**.
3. Renseigner le dépôt au format `propriétaire/dépôt`, la branche (par défaut
   `main`) et le dossier des articles (par défaut `articles/`).
4. Pour un dépôt privé, créer un jeton GitHub fin à accès en lecture seule
   avec le droit `Contents: read`, limité à ce dépôt. Le saisir dans les
   réglages ou le définir dans `wp-config.php` :
   `define( 'MDGITPUB_GITHUB_TOKEN', 'github_pat_...' );`
5. Cliquer sur **Synchroniser maintenant** pour le premier import.

## Jeton GitHub

Le jeton peut être conservé dans un fichier `wp-config.php` ou chiffré dans
WordPress avec sodium. Il n'est jamais affiché en clair ni écrit dans les
journaux. Il est facultatif pour un dépôt public.

## Webhook GitHub

Dans les réglages GitHub du dépôt, ajouter un webhook avec le contenu
suivant :

- URL : adresse affichée dans **Réglages > Markdown Git Publisher** ;
- secret : secret affiché sur la même page ;
- type de contenu : `application/json` ;
- événement : pousser uniquement les événements `push`.

Le webhook vérifie la signature `X-Hub-Signature-256` avant toute opération.
Sur WordPress installé en local, utiliser **Synchroniser maintenant** ou
exposer le site avec un tunnel : GitHub ne peut pas joindre `localhost`.

## Format d'un article

Un fichier `.md` représente un article. Tous les champs du front matter sont
facultatifs :

```markdown
---
title: Bienvenue
status: publish
date: 2026-12-18 09:00
slug: bienvenue
categories: [Actualités]
tags: [git, markdown]
excerpt: Un premier article publié depuis GitHub.
template: template-pleine-largeur.php
author: jdupont
---

Le contenu en **Markdown**.
```

`draft` est le statut par défaut. Une date peut être `AAAA-MM-JJ`,
`AAAA-MM-JJ HH:MM` ou `AAAA-MM-JJ HH:MM:SS`. Les fichiers invalides sont
ignorés avec une erreur visible dans le rapport de synchronisation.

Le dépôt est la source de vérité : une modification faite dans WordPress est
remplacée au prochain import du fichier correspondant. La suppression du
fichier Git déplace l'article WordPress à la corbeille.

## Service externe

Le plugin appelle l'API GitHub REST (`https://api.github.com`) pour lire les
fichiers du dépôt configuré. Il envoie le nom du dépôt, la branche, les SHA
des fichiers à télécharger et, pour un dépôt privé, le jeton d'accès.

## Documentation du projet

- Consignes pour les développeurs et les agents IA : [CLAUDE.md](CLAUDE.md)
- Décisions : [docs/decisions/](docs/decisions/)
- Recherches : [docs/recherches/](docs/recherches/)

## Plugins comparables

Git it Write, Repo Bridge Forge et WordPress GitHub Sync publient aussi du
contenu depuis GitHub. Ce projet s'en distingue par la traduction pilotée par
Git, l'attention portée à l'accessibilité et un cœur indépendant de WordPress.

## Licence

GPLv2 ou ultérieure.
