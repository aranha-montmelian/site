# Aranha Montmélian — consignes pour Claude

Site vitrine statique d'un club de jiu-jitsu brésilien. Symfony 7.4 LTS sert uniquement à **générer** le site
(`app:build`) : il n'y a aucun serveur PHP en production. Hébergement Cloudflare Pages, contenus en YAML,
administration Sveltia CMS, synchronisation Instagram horaire par GitHub Actions déclenchée par un Worker.

## Règles

- Le site doit rester **gratuit** et **sans maintenance** pour le club : pas de base de données, pas de
  service payant, pas de dépendance qui exige des mises à jour régulières.
- Tout champ de contenu est décrit deux fois, dans `src/Content/ContentSchema.php` et `admin/config.yml` :
  modifier les deux ensemble (`ContentAdminConfigTest` échoue sinon).
- Une synchronisation ne touche jamais aux données existantes si elle échoue, et n'écrit l'état de panne
  (`data/sync/*.json`) qu'aux changements d'état, pour ne pas créer un commit par heure.
- Aucun secret dans le dépôt (il est public) : secrets GitHub Actions et secrets du Worker, listés dans
  `DEPLOIEMENT.md`. Tout nouveau secret ou variable y est ajouté.
- Pas de script en ligne dans les pages : la CSP de `templates/base.html.twig` l'interdit.
- Les tests lisent `tests/fixtures/content`, copié dans `var/test/` (`CONTENT_DIR` et `DATA_DIR` de
  `.env.test`) : ils ne touchent jamais à `content/` ni à `data/`. Un nouveau contenu s'ajoute aux deux.
- Images téléversées : JPEG, PNG ou WebP uniquement, jamais de SVG (exécutable s'il est ouvert seul).
- Actions GitHub épinglées par SHA, Sveltia CMS par version et empreinte `integrity` : ne pas revenir à un
  tag flottant.
- Textes visibles par le club ou les visiteurs : en français, sans jargon.

## Vérifier

```bash
vendor/bin/phpunit && vendor/bin/phpstan && php bin/console app:build
```
