# Le site du club : mode d'emploi

Le site **https://aranha-montmelian.pages.dev** fonctionne tout seul : il est gratuit, toujours en ligne,
et il affiche automatiquement les dernières publications Instagram du club (mises à jour chaque heure).

Vous n'avez besoin de ce guide que pour **modifier un texte**, ou si vous recevez **un e-mail d'alerte**.

## Ce qui appartient au club

Tout est au nom de l'adresse **aranhamontmelian@gmail.com** :

- **GitHub** (organisation `aranha-montmelian`) : c'est là que le site est rangé, comme dans un classeur
  qui garde l'historique de chaque modification ;
- **Cloudflare** : l'hébergeur qui affiche le site sur internet ;
- **Meta (Facebook)** : l'application qui autorise le site à lire les publications Instagram.

Gardez précieusement les mots de passe de ces comptes, et veillez à ce qu'au moins deux personnes du
bureau y aient accès.

## Modifier le site

1. Aller sur **https://aranha-montmelian.pages.dev/admin**, ou cliquer sur **Espace club** tout en bas
   de n'importe quelle page du site.
2. Cliquer sur **Se connecter avec GitHub** et se connecter avec son compte GitHub. Il faut être membre de
   l'organisation `aranha-montmelian` : un responsable peut vous y inviter.
3. Choisir la rubrique à modifier :

   | Rubrique | Sert à |
   |---|---|
   | **Annonce** | afficher un bandeau jaune en haut du site : fermeture, stage, événement. Cocher « Afficher l'annonce » pour l'activer, décocher pour la retirer. |
   | **Planning** | changer la saison, ajouter, modifier ou supprimer un créneau. |
   | **Lieux** | changer le nom ou l'adresse d'une salle. |
   | **Tarifs** | changer un prix ou une catégorie. |
   | **Inscription** | changer le lien du formulaire d'inscription ou le contact pour les enfants. |
   | **Coachs** | ajouter ou retirer un coach, changer sa photo ou sa présentation. |
   | **Page d'accueil** | changer la photo de fond, le slogan, la présentation, et la phrase « pour qui » de l'encadré « Rejoindre le club » (âges et niveaux accueillis). |
   | **Le club** | modifier l'histoire du club. |
   | **Contacts** | changer l'e-mail ou les liens Instagram et Facebook du pied de page. |
   | **Mentions légales** | informations officielles de l'association. |

4. Cliquer sur **Enregistrer** ou **Publier**. Le site est à jour **1 à 2 minutes** plus tard.

Quelques règles :

- **Photos** : utilisez seulement des photos du club, ou des photos libres de droits (par exemple sur
  unsplash.com). Jamais une image trouvée sur Google. Pour la photo d'un coach, demandez-lui son accord.
  Formats acceptés : JPEG, PNG ou WebP (les photos d'un téléphone conviennent).
- **Liens** : toujours l'adresse complète, qui commence par `https://`.
- **Heures** : au format `18:30`.
- **Lieux** : ne changez pas l'« identifiant » d'un lieu déjà utilisé dans le planning.

Si vous faites une erreur (un champ obligatoire vide, une heure mal écrite…), le site **n'est pas abîmé** :
l'ancienne version reste en ligne. Corrigez simplement la rubrique dans `/admin`.

## Si vous recevez un e-mail d'alerte

GitHub peut vous envoyer un e-mail intitulé **« La synchronisation Instagram ne fonctionne plus »**.
Cela veut dire que depuis plus de 24 heures, le site n'arrive plus à lire Instagram. **Le site reste en
ligne** et montre les dernières publications récupérées. L'e-mail donne la cause et la marche à suivre ;
le ticket se ferme tout seul quand tout refonctionne.

### Instagram ne se met plus à jour

Cause la plus fréquente : le mot de passe Instagram a changé, ou l'autorisation a été retirée. Pour la
refaire (2 minutes, sur ordinateur) :

1. Se connecter sur https://developers.facebook.com avec le compte Facebook qui gère l'application du site.
2. Ouvrir l'application du site, puis la partie **Instagram → Configuration de l'API** → **Générer des
   tokens d'accès** à côté de `aranha.montmelian`, et se connecter à Instagram si c'est demandé.
3. Copier le long code affiché (le « token »).
4. Sur GitHub : dépôt **aranha-montmelian/site → Settings → Secrets and variables → Actions** →
   `INSTAGRAM_TOKEN` → **Update** → coller le code → enregistrer.
5. Toujours sur GitHub : onglet **Actions → Synchroniser et déployer → Run workflow** (cocher **force**)
   → **Run workflow**. Quelques minutes plus tard, les publications sont à jour et le ticket se ferme.

## Brancher un nom de domaine (facultatif)

Le site peut avoir une adresse comme `aranha-montmelian.fr` (environ 7 à 12 € par an, **à renouveler
chaque année** : un oubli rend le site injoignable et le nom peut être racheté par quelqu'un d'autre).

1. Acheter le nom chez un fournisseur (OVH, Gandi, Cloudflare…).
2. Dans Cloudflare : **Workers & Pages → aranha-montmelian → Custom domains → Set up a custom domain** et
   suivre les instructions.
3. Sur GitHub, dans **Settings → Secrets and variables → Actions → Variables**, changer `SITE_URL` pour la
   nouvelle adresse (avec `https://`).
4. Dans Cloudflare, Worker **aranha-cms** → **Settings → Variables**, ajouter le nouveau nom à
   `ALLOWED_DOMAINS` (séparé par une virgule), sinon la connexion à `/admin` sera refusée sur la nouvelle
   adresse.

En cas de doute, une personne à l'aise avec l'informatique peut s'appuyer sur le fichier `DEPLOIEMENT.md`
du dépôt.
