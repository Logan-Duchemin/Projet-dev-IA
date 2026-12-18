# 0004 : Consignes des agents dans CLAUDE.md seul

- Date : 2026-12-18
- Statut : Acceptée

## Contexte

La consigne prévoit que d'autres développeurs, probablement assistés par IA,
reprendront le projet. Les outils lisent des fichiers de consignes différents :
`CLAUDE.md` pour Claude Code, `AGENTS.md` pour plusieurs autres outils. Les
projets précédents du cours (fizzlang, bulletin-de-paie) utilisaient
`AGENTS.md`.

## Décision

Les consignes pour les agents sont dans **`CLAUDE.md`** uniquement, à la
racine du projet.

## Options écartées

- `AGENTS.md` + `CLAUDE.md` qui y renvoie : plus large, mais deux fichiers à
  maintenir.
- `AGENTS.md` seul : non lu automatiquement par Claude Code.

## Conséquences

- Un développeur qui utilise un autre outil devra lui indiquer `CLAUDE.md`.
  Si cela gêne, une nouvelle décision pourra ajouter un `AGENTS.md`.
