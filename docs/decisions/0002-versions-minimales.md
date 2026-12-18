# 0002 : Versions minimales de PHP et de WordPress

- Date : 2026-12-18
- Statut : Acceptée

## Contexte

En décembre 2026, WordPress 7.2 est la dernière version. WordPress lui-même
accepte encore PHP 7.4, mais recommande 8.3 ou plus. PHP 7.4 n'est plus
maintenu depuis fin 2022. Choisir un minimum élevé simplifie le code ; choisir
un minimum bas élargit le public.

## Décision

- **PHP 8.1** minimum : types d'union, `readonly`, énumérations, `match`. Ils
  rendent le cœur plus lisible et plus sûr.
- **WordPress 6.5** minimum, pour couvrir les sites restés en 6.x.
- Testé jusqu'à **WordPress 7.2** (`Tested up to` dans `readme.txt`).

## Options écartées

- PHP 7.4 / WordPress 6.x : public plus large, code plus ancien et plus
  verbeux, version de PHP qui ne reçoit plus de correctifs de sécurité.
- PHP 8.3 / WordPress 7.x : code le plus simple, mais trop de sites exclus.

## Conséquences

- Ne pas s'appuyer sur une API apparue après WordPress 6.5 sans la tester avec
  `function_exists` ou sans nouvelle décision. Le « Secrets API » prévu pour
  7.2 a été retiré avant la sortie et ne doit pas être utilisé.
- La CI, si elle est mise en place, teste au moins PHP 8.1 avec WP 6.5 et la
  dernière version de PHP avec WP 7.2.
