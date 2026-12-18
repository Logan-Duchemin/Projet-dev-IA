# 0005 : Git est la source de vérité ; fichier supprimé → corbeille

- Date : 2026-12-18
- Statut : Acceptée (intention SDLC 0001)

## Contexte

Un article existe à deux endroits : son fichier `.md` dans le dépôt et sa
copie dans WordPress. Les deux peuvent diverger, soit parce qu'on modifie
l'article dans WordPress, soit parce qu'on supprime le fichier du dépôt. Il
faut dire lequel l'emporte.

## Décision

- **Le dépôt l'emporte toujours.** Chaque import réécrit l'article avec le
  contenu du fichier. Une modification faite dans WordPress est perdue au
  prochain import qui touche ce fichier.
- L'écran de modification d'un article importé affiche un avertissement qui
  le dit et indique le chemin du fichier source.
- **Un fichier supprimé du dépôt** (ou sorti du dossier configuré) : l'article
  correspondant est mis à la **corbeille** WordPress. Il reste restaurable
  tant que la corbeille n'est pas vidée (30 jours par défaut).
- Un article est relié à son fichier par la métadonnée `mdgitpub_source_path`.
  Un fichier renommé ou déplacé est donc vu comme un fichier supprimé suivi
  d'un fichier ajouté.

## Options écartées

- Repasser l'article en brouillon : plus prudent, mais le site garde un
  contenu que le dépôt n'a plus.
- Ne rien faire : le site et le dépôt divergent sans que personne le voie.
- Suppression définitive : irréversible en cas d'erreur de manipulation dans
  le dépôt.
- Bloquer la modification dans WordPress : plus sûr, mais plus de code ;
  l'avertissement suffit pour la v1.

## Conséquences

- Restaurer un article mis à la corbeille ne suffit pas : si son fichier
  n'est pas remis dans le dépôt, il repartira à la corbeille à la prochaine
  synchronisation complète.
- Renommer un fichier change l'identifiant de l'article et perd ses
  commentaires. Un identifiant stable dans le front matter pourra corriger
  cela plus tard (nouvelle décision).
