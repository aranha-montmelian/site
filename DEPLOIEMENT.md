# Déploiement du site Aranha Montmélian

Le site se met en ligne en deux temps, tous deux gratuits :

- **Parcours A, la recette** : tout fonctionne pour de vrai, sur les comptes du développeur, à l'adresse
  `aranha-montmelian-recette.pages.dev`, protégé par mot de passe et invisible des moteurs de recherche. Elle ne demande rien au club.
  Environ 1 h 15.
- **Parcours B, la mise en ligne** : le jour où le club a créé ses comptes, la production passe sur
  `aranha-montmelian.pages.dev`, sur le compte Cloudflare du club, et le club devient propriétaire de tout.
  Environ 1 h.

Les étapes des parcours renvoient à des **fiches** (en fin de document) quand une procédure sert aux
deux. Les libellés des écrans GitHub, Cloudflare et Meta changent de temps en temps : s'ils diffèrent un
peu, cherchez l'intitulé le plus proche.

## Vue d'ensemble

```
                       GitHub : organisation aranha-montmelian, dépôt « site »
                       (code + contenus YAML ; une seule organisation, recette puis production)
                                │ push (publication /admin)        ▲ chaque heure
                                ▼                                   │
  /admin ─ connexion ─► Worker   workflow « Synchroniser et déployer »
                       (Cloudflare)   1. Instagram → data/  2. alerte si panne > 24 h
                                      3. build statique     4. mise en ligne ──► Cloudflare Pages

  Recette    : Cloudflare du développeur  → Worker aranha-cms-recette, aranha-montmelian-recette.pages.dev
  Production : Cloudflare du club         → Worker aranha-cms,         aranha-montmelian.pages.dev
```

L'organisation GitHub est **définitive dès la recette** : elle est créée par le développeur, puis le compte du
club en devient propriétaire à la bascule. Cloudflare, lui, ne sait pas transférer un projet d'un compte à
l'autre : la recette et la production y sont donc deux installations distinctes.

## Paramètres par environnement

Secrets et variables du dépôt : *dépôt → Settings → Secrets and variables → Actions*, onglets
**Secrets** et **Variables**. Aucun secret n'est jamais écrit dans un fichier du dépôt : il est public.

| Nom | Où | Recette | Production | Fiche |
|---|---|---|---|---|
| `CLOUDFLARE_API_TOKEN` | secret du dépôt | jeton `site-pages` de **votre** Cloudflare | jeton `site-pages` du Cloudflare **du club** | F1 |
| `CLOUDFLARE_ACCOUNT_ID` | secret du dépôt | votre Account ID | Account ID du club | F1 |
| `GH_SECRETS_TOKEN` | secret du dépôt | jeton GitHub fin n° 1, **votre** compte | jeton GitHub fin n° 1, compte **du club** | F2 |
| `INSTAGRAM_TOKEN` | secret du dépôt | *(absent : section Instagram masquée)* | clé Instagram du club | F5 |
| `SITE_URL` | variable du dépôt | `https://aranha-montmelian-recette.pages.dev` | `https://aranha-montmelian.pages.dev` | — |
| `PAGES_PROJECT` | variable du dépôt | `aranha-montmelian-recette` | `aranha-montmelian` | F1 |
| `SITE_INDEXABLE` | variable du dépôt | *(absente : site « noindex »)* | `true` | — |
| `RECETTE_PASSWORD` | secret du projet Pages de recette | mot de passe du site de recette (identifiant : `aranha`) | *(absent : pas de mot de passe)* | A2 |
| `CMS_AUTH_URL` | variable du dépôt | `https://aranha-cms-recette.<votre sous-domaine>.workers.dev` | `https://aranha-cms.<sous-domaine du club>.workers.dev` | F3 |
| `ALERT_MENTIONS` | variable du dépôt | `@votre-compte` | `@compte-du-club @votre-compte` | — |
| `CF_ANALYTICS_TOKEN` | variable du dépôt | *(absente)* | facultatif | F6 |
| `GH_DISPATCH_TOKEN` | secret du Worker | jeton GitHub fin n° 2, votre compte | jeton GitHub fin n° 2, compte du club | F2 |
| `GITHUB_CLIENT_ID` | secret du Worker | Client ID de la GitHub App | le même | F4 |
| `GITHUB_CLIENT_SECRET` | secret du Worker | un secret client de la GitHub App | un **autre** secret client de la même App | F4 |
| `GITHUB_REPO`, `WORKFLOW_FILE`, `ALLOWED_DOMAINS` | `worker/wrangler.toml` | section `[env.recette]` | section principale | — |
| `CMS_REPO` | fourni par le workflow | automatique | automatique | — |

`SITE_INDEXABLE` absente, vide ou `0` : le build ajoute `noindex` partout, ne publie pas de plan du site et
protège le site par mot de passe (`worker/recette/_worker.js`). C'est voulu en recette ; **en production,
l'oublier rendrait le site inaccessible** (message « Site de recette fermé »).

Le mot de passe ne protège que le site de recette : le dépôt GitHub est public, le code et les textes y sont
lisibles.

---

## Parcours A — Recette

À faire ensemble. Prérequis sur votre machine : Git, Docker, Chrome ou Edge. Comptes : votre compte
GitHub, et un compte Cloudflare à votre adresse e-mail (https://dash.cloudflare.com/sign-up, sans carte
bancaire).

### A1. Organisation GitHub et dépôt

1. Avec votre compte : *Your organizations → New organization → Free*, nom **`aranha-montmelian`**
   (ce nom était libre le 24/12/2026), e-mail de contact : le vôtre pour l'instant.
2. *Organization settings → Personal access tokens → Settings* : autoriser les **fine-grained personal
   access tokens**, **sans durée maximale** (un jeton qui expire arrêterait le site sans prévenir).
3. *New repository* dans l'organisation : nom **`site`**, **Public**, **sans** README ni licence.
4. Dans le dépôt :
   - *Settings → Actions → General → Workflow permissions* : laisser « Read repository contents » ;
   - variable `ALERT_MENTIONS` = `@votre-compte`.

**Vérification :** https://github.com/aranha-montmelian/site existe et est vide.

### A2. Cloudflare de recette

1. Suivre la **fiche F1** avec le nom de projet **`aranha-montmelian-recette`**.
2. Dans le dépôt : secrets `CLOUDFLARE_API_TOKEN` (jeton `site-pages`) et `CLOUDFLARE_ACCOUNT_ID` ;
   variables `SITE_URL` = `https://aranha-montmelian-recette.pages.dev` et
   `PAGES_PROJECT` = `aranha-montmelian-recette`. **Ne pas créer** `SITE_INDEXABLE`.
3. Dans Cloudflare, projet `aranha-montmelian-recette` → *Settings → Variables and Secrets → Add*,
   environnement **Production**, type **Secret** : `RECETTE_PASSWORD` = un mot de passe long, à donner aux
   personnes qui relisent le site. Un changement ne prend effet qu'au déploiement suivant (*Run workflow*,
   cocher **force**).

**Vérification :** https://aranha-montmelian-recette.pages.dev affiche le fichier envoyé (le mot de passe ne
sera demandé qu'après le premier envoi du code).

### A3. Jetons GitHub d'automatisation

Suivre la **fiche F2** avec **votre** compte. Jeton n° 1 → secret du dépôt `GH_SECRETS_TOKEN` ; garder le
jeton n° 2 pour l'étape suivante.

### A4. Worker de recette

1. Suivre la **fiche F3** avec `--env recette` : le Worker s'appelle `aranha-cms-recette`.
2. Variable du dépôt `CMS_AUTH_URL` = l'adresse affichée, sans barre finale.

**Vérification :** `<adresse du Worker>/autre` répond « Introuvable », et le Worker affiche un déclencheur
Cron `0 * * * *` dans Cloudflare.

### A5. GitHub App de connexion à `/admin`

1. Suivre la **fiche F4** : l'App appartient à l'organisation, avec la Callback URL
   `https://aranha-cms-recette.<votre sous-domaine>.workers.dev/callback`.
2. Enregistrer `GITHUB_CLIENT_ID` et `GITHUB_CLIENT_SECRET` dans le Worker de recette (fiche F3,
   `--env recette`).

### A6. Premier envoi du code

Le dépôt local n'a encore aucun commit. Le jour venu, et sur demande explicite :

```bash
cd /home/kanthor/Projects/aranha-montmelian
git add -A
git status          # relire : aucun fichier secret (.env.local, .dev.vars…), docs/plan-and-build absent
git commit -m "Site vitrine Aranha Montmélian"
git remote add origin git@github.com:aranha-montmelian/site.git
git push -u origin main
```

Le push lance deux workflows (onglet **Actions**) : « Vérifications » et « Synchroniser et déployer ».
L'étape Instagram est sautée (pas de clé) : c'est normal en recette.

### A7. Vérifications de la recette

- [ ] les deux workflows sont verts ;
- [ ] https://aranha-montmelian-recette.pages.dev demande un identifiant (`aranha`) et le mot de passe
      `RECETTE_PASSWORD`, et refuse un mauvais mot de passe ;
- [ ] une fois connecté, le site affiche l'accueil, puis `/planning`, `/tarifs`, `/club`,
      `/mentions-legales` ; une adresse inventée affiche « Page introuvable » ;
- [ ] la recette est bien invisible des moteurs de recherche :
      `curl -sI https://aranha-montmelian-recette.pages.dev | grep -i x-robots-tag` affiche
      `noindex, nofollow` ;
- [ ] en bas de page, **Espace club** mène à `/admin` ; *Se connecter avec GitHub* ouvre une fenêtre,
      puis les rubriques s'affichent ;
- [ ] dans `/admin`, activer l'annonce avec un texte de test et publier : le bandeau apparaît en 1 à
      2 minutes ; le désactiver ensuite ;
- [ ] à l'heure suivante, une exécution *workflow_dispatch* apparaît dans Actions (déclenchée par le
      Worker) ; elle ne redéploie que si quelque chose a changé ;
- [ ] la langue de l'interface `/admin` (si elle est en anglais, le noter pour le club).

L'adresse de recette, l'identifiant et le mot de passe peuvent être donnés au club pour validation.

---

## Parcours B — Mise en ligne et bascule vers le club

### Avant de commencer : à obtenir du club

- [ ] Accès à la boîte **aranhamontmelian@gmail.com** pendant la bascule : les comptes sont créés avec, et
      les codes de vérification y arrivent.
- [ ] Un **téléphone** du bureau pour la double authentification GitHub du compte du club (application
      d'authentification ou SMS : GitHub n'accepte pas l'e-mail pour cela), et un endroit sûr pour les
      codes de secours.
- [ ] Le compte Instagram `@aranha.montmelian` **passé en compte professionnel ou créateur**
      (*Paramètres → Type de compte et outils*), et une personne qui peut s'y connecter (étape B6).
- [ ] Un compte **Facebook** personnel d'un responsable : Meta l'exige pour créer l'application Instagram.
- [ ] L'accord de Samuel Richard pour ses coordonnées, et celui des coachs pour leurs photos.
- [ ] Pour les mentions légales : nom officiel de l'association, adresse du siège, numéro RNA (ou SIRET),
      directeur ou directrice de la publication (saisis ensuite dans `/admin`).
- [ ] Le titre du formulaire Google d'inscription, qui affiche encore « Saison 2025-26 ».
- [ ] Facultatif : le fichier source du logo, une photo du club en haute résolution.
- [ ] La façon dont les bénévoles se connecteront à `/admin` : un compte GitHub par personne (recommandé),
      ou le compte du club partagé.

### B1. Le club devient propriétaire de l'organisation GitHub

1. Sur https://github.com/signup, créer le compte du club avec **aranhamontmelian@gmail.com** (par exemple
   `aranha-montmelian-club`) et activer la double authentification (*Settings → Password and
   authentication*).
2. Depuis votre compte : *Organization → People → Invite member* → le compte du club, rôle **Owner**.
   L'accepter depuis le compte du club.
3. *Organization settings → General* : e-mail de contact et de facturation = aranhamontmelian@gmail.com.

### B2. Jetons GitHub du club

1. Suivre la **fiche F2** avec le **compte du club**. Jeton n° 1 → remplace le secret `GH_SECRETS_TOKEN` ;
   garder le jeton n° 2 pour B4.
2. Avec votre compte : *Settings → Developer settings → Fine-grained tokens* → **supprimer** vos deux
   jetons de recette.

### B3. Cloudflare du club

Créer le compte Cloudflare du club avec l'e-mail du club, puis suivre la **fiche F1** avec le nom de projet
**`aranha-montmelian`**.

### B4. Worker de production et GitHub App

1. GitHub App (*Organization settings → Developer settings → GitHub Apps → Aranha site admin*) :
   - **Generate a new client secret** et le copier ;
   - dans **Callback URL**, *Add Callback URL* :
     `https://aranha-cms.<sous-domaine du club>.workers.dev/callback` (garder celle de recette pour l'instant) ;
   - Homepage URL : `https://aranha-montmelian.pages.dev`.
2. Suivre la **fiche F3 sans** `--env` (Worker `aranha-cms`, compte du club), avec `GH_DISPATCH_TOKEN` =
   jeton n° 2 du club, `GITHUB_CLIENT_ID` = le Client ID de l'App, `GITHUB_CLIENT_SECRET` = le nouveau
   secret client.

### B5. Basculer le dépôt vers la production

Dans l'ordre, sans pause entre les deux points :

1. **Supprimer le Worker de recette** dans votre Cloudflare (*Workers & Pages → aranha-cms-recette →
   Settings → Delete*). Sinon il déclencherait lui aussi le workflow chaque heure.
2. Dans le dépôt, remplacer :
   - secrets `CLOUDFLARE_API_TOKEN` et `CLOUDFLARE_ACCOUNT_ID` par ceux du club ;
   - variables `SITE_URL` = `https://aranha-montmelian.pages.dev`, `PAGES_PROJECT` = `aranha-montmelian`,
     `CMS_AUTH_URL` = adresse du Worker `aranha-cms` du club, `ALERT_MENTIONS` =
     `@compte-du-club @votre-compte` ;
   - **créer** la variable `SITE_INDEXABLE` = `true`.

### B6. Instagram

Suivre la **fiche F5** avec le compte Facebook du responsable et le compte Instagram du club, puis créer le
secret `INSTAGRAM_TOKEN`.

### B7. Statistiques de visite (facultatif)

Fiche F6, sur le projet `aranha-montmelian` du club.

### B8. Premier déploiement de production

*Actions → Synchroniser et déployer → Run workflow*, cocher **force** → **Run workflow**.

- [ ] le workflow est vert, et un commit « données : synchronisation automatique » apparaît (Instagram) ;
- [ ] https://aranha-montmelian.pages.dev affiche toutes les pages et la grille Instagram ;
- [ ] le site est **indexable** : `curl -sI https://aranha-montmelian.pages.dev | grep -i x-robots-tag`
      n'affiche **rien**, et https://aranha-montmelian.pages.dev/sitemap.xml existe ;
- [ ] **Espace club** → `/admin` : la connexion fonctionne avec le compte du club ; tester une annonce ;
- [ ] à l'heure suivante, une exécution *workflow_dispatch* apparaît (Worker du club) ;
- [ ] relire les mentions légales et les compléter dans `/admin`.

### B9. Nettoyage et passation

1. GitHub App : retirer la Callback URL de recette ; *Revoke* l'ancien secret client de recette.
2. Votre Cloudflare : supprimer le projet Pages `aranha-montmelian-recette` et vos jetons API
   (`site-pages`, `wrangler-local`).
3. Facultatif : retirer la section `[env.recette]` de `worker/wrangler.toml`.
4. Inviter les bénévoles qui modifieront le site (*Organization → People → Invite member*, rôle *Member*,
   avec le droit **Write** sur `site`), ou leur confier le compte du club selon le choix fait.
5. Remettre au club `NOTICE-CLUB.md`. Vérifier qu'au moins **deux** personnes du bureau ont accès au compte
   GitHub du club (ou sont Owner de l'organisation) et au compte Cloudflare du club.
6. Quelques semaines plus tard, quand tout fonctionne : quitter l'organisation et retirer votre compte de
   `ALERT_MENTIONS`. Rien ne dépend plus de votre compte personnel.

---

## Fiches

### F1. Cloudflare : projet Pages et jetons API

Sur le compte Cloudflare concerné (le vôtre en recette, celui du club en production) :

1. Relever l'**Account ID** (*Workers & Pages*, colonne de droite, ou dans l'adresse du tableau de bord).
2. *Workers & Pages → Create → Pages → Upload assets* (envoi direct, **pas** de connexion Git), avec le nom
   de projet indiqué par le parcours. Envoyer n'importe quel fichier pour terminer : le workflow le
   remplacera. Si le nom est pris, Cloudflare propose une variante : la reporter dans `SITE_URL`,
   `PAGES_PROJECT` et `ALLOWED_DOMAINS` (`worker/wrangler.toml`).
3. Choisir un sous-domaine Workers si Cloudflare le demande (*Workers & Pages → Overview*) : il donne les
   adresses `*.<sous-domaine>.workers.dev`.
4. Deux jetons API (*My Profile → API Tokens → Create Token*), chacun limité à son usage :
   - **`site-pages`**, pour GitHub Actions : *Custom token*, permission **Account → Cloudflare Pages →
     Edit**, ressource : ce compte, sans expiration. Il devient le secret `CLOUDFLARE_API_TOKEN`.
   - **`wrangler-local`**, pour déployer le Worker depuis votre machine (fiche F3) : modèle **Edit
     Cloudflare Workers**, ressource : ce compte. Il ne va **nulle part** dans GitHub ; vous pouvez le
     supprimer après usage.

### F2. Jetons GitHub d'automatisation

Deux jetons, chacun limité à un seul droit : si l'un fuit, il ne donne pas accès à l'autre.

- **n° 1, `site-secrets`** : le workflow s'en sert pour enregistrer la clé Instagram renouvelée ;
- **n° 2, `site-dispatch`** : le Worker s'en sert pour lancer le workflow chaque heure.

Pour chacun, connecté avec le compte indiqué par le parcours : *Settings → Developer settings → Personal
access tokens → Fine-grained tokens → Generate new token* :

- **Resource owner** : `aranha-montmelian` ;
- **Expiration** : *No expiration* (choix assumé : le club ne doit rien avoir à renouveler ; la portée
  réduite à un dépôt et à un droit limite le risque) ;
- **Repository access** : *Only select repositories* → `site` ;
- **Repository permissions** (*Metadata → Read-only* est ajouté d'office) :
  - n° 1 : **Secrets → Read and write**, rien d'autre ;
  - n° 2 : **Actions → Read and write**, rien d'autre.

Si l'organisation demande une approbation : *Organization settings → Personal access tokens → Pending
requests*.

### F3. Déployer le Worker et régler ses secrets

Depuis la racine du projet, sans installer Node, avec le jeton `wrangler-local` et l'Account ID du compte
Cloudflare concerné. En recette, ajouter `--env recette` **à chaque commande wrangler** ; en production, ne
rien ajouter.

```bash
docker run --rm -it -v "$PWD/worker:/w" -w /w \
  -e CLOUDFLARE_API_TOKEN=<jeton wrangler-local> -e CLOUDFLARE_ACCOUNT_ID=<account id> \
  node:22-alpine sh -c "npm ci && npx wrangler deploy --env recette \
    && npx wrangler secret put GH_DISPATCH_TOKEN --env recette"
```

Wrangler affiche l'adresse du Worker, puis demande la valeur du secret (le jeton GitHub n° 2). Les secrets
de la GitHub App se règlent de la même façon, une fois l'App créée (fiche F4) :

```bash
docker run --rm -it -v "$PWD/worker:/w" -w /w \
  -e CLOUDFLARE_API_TOKEN=<jeton wrangler-local> -e CLOUDFLARE_ACCOUNT_ID=<account id> \
  node:22-alpine sh -c "npm ci && npx wrangler secret put GITHUB_CLIENT_ID --env recette \
    && npx wrangler secret put GITHUB_CLIENT_SECRET --env recette"
```

Les valeurs `GITHUB_REPO`, `WORKFLOW_FILE` et `ALLOWED_DOMAINS` viennent de `worker/wrangler.toml` et
remplacent, à chaque `wrangler deploy`, celles modifiées dans le tableau de bord Cloudflare : après un
changement de domaine (voir `NOTICE-CLUB.md`), le reporter dans `wrangler.toml` avant de redéployer.

### F4. GitHub App de connexion à `/admin`

Créée **une seule fois**, en recette ; elle sert ensuite à la production.

1. *Organization settings (aranha-montmelian) → Developer settings → GitHub Apps → New GitHub App* :
   - nom : `Aranha site admin` ; Homepage URL : l'adresse du site ;
   - **Callback URL** : `<adresse du Worker>/callback` ;
   - décocher **Webhook → Active** ;
   - **Repository permissions** : *Contents → Read and write*, *Pull requests → Read and write*,
     *Metadata → Read-only* ;
   - *Where can this GitHub App be installed?* : **Only on this account**.
2. Créer l'App, relever le **Client ID**, puis *Generate a new client secret* et le copier.
3. *Install App* → `aranha-montmelian`, **Only select repositories** → `site`.

Pour modifier le site, il faut le droit d'écriture sur le dépôt : Owner de l'organisation, ou membre avec
le droit *Write* sur `site`.

### F5. Instagram (application Meta)

1. Avec le compte Facebook du responsable : https://developers.facebook.com → *Mes apps → Créer une app*.
   Cas d'usage : **gérer les messages et le contenu sur Instagram** (API Instagram avec connexion
   Instagram). Type : Business ou « Autre », selon ce qui est proposé.
2. Dans l'app : *Instagram → Configuration de l'API avec la connexion professionnelle Instagram* →
   **Générer des tokens d'accès** → *Ajouter un compte* → se connecter avec `@aranha.montmelian` et accepter.
   L'autorisation demandée est `instagram_business_basic` (lecture du profil et des publications).
3. Copier le **token d'accès** (valable 60 jours) dans le secret du dépôt **`INSTAGRAM_TOKEN`**. Le workflow
   le renouvelle ensuite chaque semaine et met ce secret à jour seul.
4. L'app peut rester en **mode développement** : elle ne lit que le compte du club, qui en est
   administrateur. Aucune validation par Meta n'est nécessaire.

### F6. Statistiques de visite (sans cookie)

Le plus simple : *Workers & Pages → <projet> → Metrics → Web Analytics → Enable*. Cloudflare ajoute la mesure
tout seul ; laissez `CF_ANALYTICS_TOKEN` vide.

Autre possibilité : *Analytics & Logs → Web Analytics → Add a site* (installation manuelle), puis copier le
`token` de l'extrait JavaScript dans la variable **`CF_ANALYTICS_TOKEN`**. N'activez pas les deux.

---

## En cas de problème

| Symptôme | Cause probable | Correction |
|---|---|---|
| « Mettre en ligne sur Cloudflare Pages » échoue en 403 / authentication | `CLOUDFLARE_API_TOKEN` sans *Cloudflare Pages: Edit*, ou mauvais `CLOUDFLARE_ACCOUNT_ID` | F1 |
| `wrangler deploy` refuse l'authentification | jeton `wrangler-local` d'un autre compte, ou créé sans le modèle *Edit Cloudflare Workers* | F1 |
| « Construire le site » échoue sur `SITE_URL` | variable `SITE_URL` absente ou sans `https://` | paramètres |
| « Site de recette fermé » sur la recette | secret `RECETTE_PASSWORD` absent, ou ajouté après le dernier déploiement | A2, puis *Run workflow* avec **force** |
| « Site de recette fermé » ou mot de passe demandé en production | `SITE_INDEXABLE` absente ou différente de `true` | B5 |
| Le site de production n'apparaît pas sur Google | `SITE_INDEXABLE` absente ou différente de `true` | B5 |
| `/admin` n'existe pas, pas de lien « Espace club » | `CMS_AUTH_URL` vide ou sans `https://` (le build l'écrit en avertissement) | A4 / B5 |
| `/admin` : « Connexion refusée : ce site n'est pas autorisé » | `ALLOWED_DOMAINS` ne contient pas l'adresse du site | `worker/wrangler.toml`, puis F3 |
| `/admin` : la fenêtre de connexion reste blanche | Callback URL de la GitHub App différente de `<Worker>/callback` | F4 |
| `/admin` reste blanc, la console du navigateur parle d'*integrity* | le fichier Sveltia CMS servi ne correspond plus à l'empreinte | « Mettre à jour Sveltia CMS » |
| Aucune exécution horaire dans Actions | `GH_DISPATCH_TOKEN` du Worker invalide ou sans *Actions: write* ; voir les journaux du Worker | F2, puis F3 |
| Deux exécutions horaires au lieu d'une | le Worker de recette n'a pas été supprimé | B5 |
| Ticket « La synchronisation Instagram ne fonctionne plus » | clé Instagram révoquée ou expirée | F5 (2 minutes), voir aussi `NOTICE-CLUB.md` |
| « Enregistrer la clé Instagram renouvelée » échoue | `GH_SECRETS_TOKEN` sans *Secrets: write* | F2 |
| Le build échoue sur « Contenus invalides » | un champ saisi dans `/admin` est incorrect : le message cite le fichier et le champ | corriger dans `/admin` |

Pour forcer une reconstruction sans rien modifier : *Actions → Synchroniser et déployer → Run workflow*,
cocher **force**.

## Mettre à jour Sveltia CMS

`admin/index.html` charge une version **figée** de Sveltia CMS, vérifiée par une empreinte (`integrity`) :
un paquet npm compromis ne peut pas s'exécuter dans `/admin`. Elle ne se met donc jamais à jour seule, ce
qui est voulu. Pour passer à une nouvelle version (facultatif, par exemple une fois par an) :

```bash
v=$(curl -s https://registry.npmjs.org/@sveltia/cms/latest | python3 -c 'import json,sys;print(json.load(sys.stdin)["version"])')
curl -sL "https://unpkg.com/@sveltia/cms@$v/dist/sveltia-cms.js" | openssl dgst -sha384 -binary | base64 -w0
```

Reporter `$v` dans l'adresse du script et `sha384-<empreinte affichée>` dans `integrity`, pousser, puis
vérifier que la connexion à `/admin` et l'enregistrement d'une modification fonctionnent.

## Mettre à jour les actions GitHub

Les actions des workflows sont épinglées par empreinte de commit (SHA), pour qu'un tag déplacé ne puisse
pas exécuter un autre code avec les secrets. Dependabot (`.github/dependabot.yml`) propose chaque mois une
demande de fusion pour les mettre à jour : la relire et la fusionner suffit.
