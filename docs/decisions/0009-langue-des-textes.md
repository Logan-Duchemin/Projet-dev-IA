# 0009 : Langue des textes du plugin et traduction

- Date : 2026-12-18
- Statut : Acceptée (étape 4 du plan 0001)

## Contexte

Le plugin vise wordpress.org. Les pages officielles consultées le 2026-12-18
(*Detailed Plugin Guidelines*, *Common issues*, *How to Internationalize your
Plugin*) n'imposent pas l'anglais. Mais translate.wordpress.org traduit à
partir des textes du code : avec une langue source française, chaque
traducteur, y compris vers l'anglais, partirait du français.

Le cœur (`src/Core/`, `src/Source/`) ne doit pas appeler WordPress (CLAUDE.md),
donc pas `__()`. Ses messages d'erreur apparaissent pourtant dans le rapport
affiché dans l'administration.

## Décision

- **Langue source : l'anglais**, pour tous les textes de l'interface, avec le
  text domain `markdown-git-publisher`.
- **Erreurs du cœur** : chaque problème est un objet `Problem` avec un code
  stable (`status_unknown`, `token_rejected`…), ses valeurs (chemin, valeur
  lue…) et un message anglais complet. L'adaptateur WordPress
  (`src/WordPress/Messages.php`) choisit le texte traduit d'après le code. Un
  code inconnu garde le message anglais.
- **Traduction française livrée avec le plugin** dans `languages/`
  (`.po`, `.mo`, `.l10n.php`), chargée par `load_plugin_textdomain()` sur le
  hook `init`. Une fois le plugin publié, translate.wordpress.org prendra le
  relais et ses traductions seront prioritaires.

## Options écartées

- Interface en anglais, cœur en français non traduit : rapport en deux
  langues.
- Tout en français : le plus rapide, mais peu adapté à wordpress.org.

## Conséquences

- Ajouter un texte : l'écrire en anglais dans `__()`, avec un commentaire
  `translators:` s'il contient des `%s`, puis régénérer le `.pot` et compléter
  le `.po` (commandes dans CLAUDE.md).
- Ajouter un code d'erreur dans le cœur : ajouter sa traduction dans
  `Messages.php`.
- Les messages d'erreur des étapes 1 à 3 ont été réécrits en anglais ; les
  tests vérifient les codes plutôt que les phrases.
- Plugin Check peut signaler `load_plugin_textdomain()` comme inutile pour un
  plugin hébergé sur wordpress.org. On le garde tant que la traduction est
  livrée dans `languages/` ; à revoir à la publication.
