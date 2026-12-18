# 0001 : Nom du plugin et préfixes

- Date : 2026-12-18
- Statut : Acceptée

## Contexte

Un plugin publié sur wordpress.org a besoin d'un slug unique. Tout ce qu'il
déclare de façon globale (fonctions, classes, options, constantes, hooks)
partage l'espace de noms avec WordPress et les autres plugins. Le guide
wordpress.org (« Common issues », section *Prefixing*) exige des noms uniques
et précise : « Don't try to use two (2) or three (3) letter prefixes anymore ».
Les préfixes `wp_`, `_` et `__` sont réservés à WordPress.

## Décision

- Nom : **Markdown Git Publisher**. Il ne cite pas GitHub, ce qui laisse la
  porte ouverte à d'autres hébergeurs Git.
- Slug, dossier et text domain : `markdown-git-publisher`. Le 2026-12-18,
  l'API wordpress.org répondait « Plugin not found » pour ce slug, qui est donc
  libre.
- Espace de noms PHP : `MarkdownGitPublisher\`.
- Fonctions globales, options, métadonnées d'article, hooks : `mdgitpub_`.
- Constantes : `MDGITPUB_`.

## Options écartées

- `mgp_` : trois lettres, refusé par les règles wordpress.org.
- « Git Press », « Repo to Post » : proposés, non retenus.

## Conséquences

- Le slug sera vérifié de nouveau au moment de soumettre le plugin.
- Une option ou un hook non préfixé est une erreur à corriger en revue.
