# Aranha Montmélian — site vitrine

Site du club de jiu-jitsu brésilien Aranha Montmélian : planning, tarifs, inscription, coachs et fil
Instagram synchronisé chaque heure. Site statique gratuit (Cloudflare Pages), contenus modifiables par le
club depuis `/admin` (Sveltia CMS).

- **Mettre en ligne :** [DEPLOIEMENT.md](DEPLOIEMENT.md) (recette sur les comptes du développeur, puis bascule vers
  les comptes du club)
- **Mode d'emploi du club :** [NOTICE-CLUB.md](NOTICE-CLUB.md)

## Développer

```bash
make start   # installe les dépendances si besoin, puis http://localhost:8000
```

`make` seul liste les raccourcis (`install`, `start`, `build`, `preview`, `test`). Commandes détaillées :

| Commande | Rôle |
|---|---|
| `php -S 127.0.0.1:8000 -t public bin/dev-router.php` | démarre le site en développement |
| `php bin/console app:content:check` | valide les fichiers de `content/` |
| `php bin/console app:sync-instagram` | récupère les 9 dernières publications (`INSTAGRAM_TOKEN` requis) |
| `php bin/console app:sync:status instagram` | état de la synchronisation (code 2 : en panne depuis plus de 24 h) |
| `php bin/console app:build` | génère le site statique dans `build/` |
| `php -S 127.0.0.1:8001 -t build bin/serve-build.php` | sert `build/` comme Cloudflare Pages |
| `vendor/bin/phpunit` / `vendor/bin/phpstan` | tests et analyse statique |

Worker Cloudflare (`worker/`), sans Node installé :

```bash
docker run --rm -v "$PWD/worker:/w" -w /w node:22-alpine sh -c "npm ci && npx vitest run && npx tsc --noEmit"
```

## Organisation

| Dossier | Contenu |
|---|---|
| `content/` | contenus éditables (YAML) et `media/` ; schéma dans `src/Content/ContentSchema.php` |
| `admin/` | interface Sveltia CMS ; `config.yml` doit suivre `ContentSchema` (vérifié par un test) |
| `data/` | données synchronisées (Instagram) et état des synchronisations, écrits par le workflow |
| `src/Sync/`, `src/Instagram/` | synchronisation générique et Instagram |
| `worker/` | connexion GitHub de `/admin` et déclenchement horaire du workflow |
| `.github/workflows/` | `deploy.yml` (sync → alerte → build → mise en ligne), `ci.yml` (vérifications) |

## v2 : classements

La page `/competitions` existe mais est masquée (`app.feature.classements: false` dans
`config/services.yaml`). Ajouter une commande `app:sync-classements` sur le modèle de
`app:sync-instagram` (même `SyncStateStore`, même alerte), l'appeler dans `deploy.yml`, puis activer la page.
