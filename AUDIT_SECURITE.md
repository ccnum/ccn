# Audit de sécurité — plugins maison CCN

**Date** : 2026-12-02 (précédent : 2026-10-05) · **Méthode** : skill `securite-spip` (un chasseur par
plugin, puis un vérificateur indépendant par candidat qui tente de le réfuter) · **Preuve** : lecture
du code, puis chaque correctif vérifié sur ddev (avant/après).

**Périmètre** : `thematique`, `thematique_edifice`, `fictions`, `petitfablab`, `cadavrexquis`, `ccn`,
et pour la première fois les plugins utilitaires `api_vimeo`, `imports_utilisateurs`, `mesfavoris_ccn`,
`reactions` ; configuration Docker (`Dockerfile`, `docker-entrypoint.sh`, `.env.example`). Hors
périmètre : `*_archive` (jamais activés), plugins tiers (`plugins/spip/`, `plugins/auto/`), cœur.

---

## Bilan

15 vulnérabilités confirmées (aucune élevée ; 9 moyennes, 6 faibles), toutes corrigées le 2026-12-02,
un commit par point : détail dans l'historique git (`git log --grep="audit C-"`).

À retenir :
- le défaut dominant était un contrôle d'accès posé dans un seul squelette alors que d'autres routes
  servent le même contenu (popups `ajax-detail`, `type_objet` forcé dans l'URL, squelettes du cœur
  non surchargés, lien caché mais page ouverte). Toute nouvelle route vers un contenu protégé doit
  refaire le contrôle ;
- aucune injection SQL (requêtes via `intval`/`sql_quote`/`sql_in`), aucune XSS exploitable par un
  visiteur ; les listes blanches des `mode` de `page=ajax`/`page=json` et des `page` de
  `layout.html` sont exactes ;
- écarté : forumv2 « poster sur un article sans `autoriser('voir')` » ne franchit aucune frontière,
  `article.html` sert déjà tout article hors poubelle à tout visiteur (choix voulu pour `prop`).

---

## Reste à faire (sans vulnérabilité établie)

### Suite des correctifs du 2026-12-02
- Vérifier dans un navigateur, connecté en prof, que la Salle des profs, les ressources et les
  fiches intervenant s'ouvrent toujours (C-01 à C-03, C-10 : testés en anonyme seulement).
- C-09 : les documents Vimeo saisis à la main en juillet 2026 sont marqués comme envoyés par le
  plugin (migration du schéma 1.3.0), donc encore pilotés côté Vimeo.
- C-15 : aucun `_DOC_MAX_SIZE` défini, en défense en profondeur de la limite de 100 Mo.

### Transverse
- **Logs SSO complets** : le JSON complet des attributs ENT (identité, classes, groupes, élèves
  compris) est écrit dans `tmp/log/cioidc.log` à chaque connexion (`ccn/inc/ccn_cioidc.php`). C'est
  le seul répertoire persistant. Activé par défaut, à couper via `CCN_CIOIDC_LOG_COMPLET=false`.
  Vérifier aussi que les `args` journalisés ne contiennent pas de jeton.
- **`Content-Security-Policy` et HSTS absents** : une CSP stricte suppose de sortir les `<script>`/`onclick`
  inline des squelettes.
- **Cookies applicatifs sans `HttpOnly`** (`controleurs.js` `setCookie()`, `main.js` `visited`) :
  préférences d'affichage, `SameSite=Strict; Secure`. Risque accepté.
- **JavaScript des rédacteurs actif sur le site public** pour thematique et fictions (`filtrer_javascript`
  à 0). Risque accepté le 2026-10-15 (iframes). `-1` pour petitfablab seulement.
- `Dockerfile` : valeurs par défaut `SPIP_ADMIN_PASS=adminadmin` et `SPIP_DB_PASS=spip`, et plafond
  PHP `post_max_size`/`upload_max_filesize` de 5G.
- `config/mes_options.php`, versionné, contient un e-mail personnel (`_TEST_EMAIL_DEST`). Il est
  régénéré dans l'image, donc sans effet en production. Le retirer du dépôt.
- `docker-entrypoint.sh` interpole des secrets dans des chaînes PHP sans échappement : un `'` dans
  un secret casserait `mes_options.php`. Aucune frontière franchie, seul l'opérateur contrôle ces
  valeurs.

### thematique
- `json/articles.html` liste aussi les articles `prepa`/`refuse` (`{statut!=poubelle}{tout}`) aux
  profs. À vérifier si c'est voulu.
- `action/thematique_statut_article.php` : un auteur peut remettre en `publie`/`prop` un article mis
  à la poubelle par un admin. Seul l'argument signé l'en empêche. Refuser ce passage dans l'action.
- `ajax.html` : `#CACHE{10*24*3600}` avec `{env}`, et `annee_scolaire`/`role` absents de la clé de
  cache. Aucun appelant trouvé, route probablement morte : la supprimer ou passer à `#CACHE{0}`.
- `json/projet.html` : `date_debut` construit avec `#ENV{annee_scolaire}` non échappé en JSON quand
  l'endpoint est appelé directement. Ajouter `|intval`.
- Avatar ENT (`spip_auteurs.avatar`) non échappé dans `forum_card.html` (`src`) et `consigne.js`
  (`data.image`). Utiliser `|attribut_url` et `escHtml`.
- `onglet_description_commun.html` : `url_site` en `href`/`iframe src` sans contrôle de schéma
  (`javascript:`). Pouvoir déjà détenu par le rédacteur.
- `forumv2` : `_FORUM_LONGUEUR_MAXI` non appliqué sur `texte`. `unserialize` d'un fichier serveur
  (jeton hexadécimal strict) : préférer `json_decode`.
- RNE webmestre fixe `00000CCN` : tout enseignant qui a cet UAI devient webmestre. Confirmer côté ENT
  que cet UAI ne peut pas être attribué à un tiers.
- `autoriser_article_supprimer` laisse passer tout `0minirezo`, même restreint. `article_instituer`
  freine ensuite.

### fictions
- `autoriser_article_modifier` ne contrôle pas `id_parent` : un participant peut déplacer son chapitre
  vers une autre rubrique par `editer_article`.
- `footer.html:60` : `href` du lien « espace doc » via `attribut_url`, donc le schéma `javascript:`
  passe. La source est admin. Valider http(s) en PHP.
- `liste-cadavres-infobulle.html:14` expose les 380 derniers caractères des chapitres `publie`/`prop`
  sur `sommaire&mode=1`. À aligner sur `fictions_texte_chapitre_lisible()`.

### petitfablab
- Les autres squelettes du cœur restent servis faute de surcharge, notamment `squelettes-dist/rubrique.html`
  et `backend.html` (RSS). Ils exposent le texte des chapitres publiés, au moins en introduction, malgré
  le masquage de la page `lecture`, sans l'e-mail. Les surcharger comme `article.html` si le masquage
  doit tenir partout.
- L'e-mail du participant reste stocké dans `soustitre`, un champ public de l'article. À déplacer
  vers un champ privé, ou à vider après l'envoi du mail de `valider_chapitre()`.
- Le champ « Email » n'est pas lié au compte : un connecté peut faire envoyer le mail fixe de
  publication à un tiers (relais limité). Ce champ n'est pas non plus nettoyé avant stockage.
- `editer_article` `traiter()` accepte `date`, `chapo` (`=URL`), `url_site`, `descriptif` en POST.
  Limiter à une liste blanche.
- `lecture.html:78` : `compteur` en JS, passer `|intval`. Ids de rubriques et d'auteurs en dur dans
  plusieurs squelettes.

### Plugins utilitaires
- `imports_utilisateurs` et `reactions` (`configurer_reactions`) : aucun `autoriser()` dans
  `verifier`/`traiter`, seule la page privée est protégée. Doubler le contrôle. Échapper `$login` dans
  le message d'erreur de l'import et supprimer le fichier temporaire.
- `mesfavoris_ccn` (`toggle_favori_ccn`) et `reactions` (`poser_reaction`) : pas de contrôle de
  visibilité de l'objet. Un connecté peut poser un favori ou une réaction sur un article non publié et
  lire les compteurs.
- `api_vimeo` : pas de `CURLOPT_TIMEOUT` sur les appels API. Mot de passe Vimeo stocké en clair dans
  `spip_documents.vimeo_password`.
- `reactions/formulaires/reaction.php` : `isset($types_actifs[$type])` sur une liste, donc le CVT
  échoue toujours (défaut fonctionnel).

---

## Couverture

- **ccn** : PHP, formulaires, `inc/*`, notifications, `js/ccn_joindre.js`, tout lu en entier.
  **thematique_edifice** : tout lu. **cadavrexquis** : tout lu (aucun PHP). **Racine** :
  `docker-entrypoint.sh`, `.env.example`, `config/mes_options.php`, sections en-têtes/PHP/Apache/ENV
  du `Dockerfile`. Non lus : reste du `Dockerfile`, `htaccess.txt` (hors `Header`),
  `config/ecran_securite.php`, `helm/`, `kubeconf/`, `docker-compose.yml`, fin de `docker/ccn_cles.php`.
- **thematique (PHP)** :
  - lus en entier : `action/*`, `thematique_autoriser.php`, `thematique_options.php`, formulaires
    (`forumv2`, `public_publier_article`, `titrer_document`, `modifier_video_password`,
    `choisir_classes_ent`, `joindre_video`, `editer_profil`), `genie/thematique_rentree_poubelle.php` ;
  - lus en partie : `thematique_pipelines.php` (lignes 95-115 et 225-614), `inc/thematique_cioidc.php`
    (jusqu'à ~330, le reste par recherche) ;
  - par recherche (`sql_*`, `_request`, `unserialize`, `curl`, `include`) : `thematique_fonctions.php`,
    `administrations`, `inc/thematique_migration_archives.php`, `inc/thematique_classes_vides.php`,
    autres `genie/*`, `base/*`.
- **thematique (squelettes)** :
  - lus en entier : `ajax.html`, `json.html`, `json/*.html`, `article.html`, `layout.html`,
    `rubrique.html`, `publier.html`, `noisettes/article.html`, `classes_detail`, `BlogOuEvenement`,
    `page_participant/*`, `ressource_detail2`, `favicon.ico.html`, deux modèles ;
  - par recherche (`#ENV*`, `#EVAL`, `<?php`, `#CACHE`, `{tout}`) : le reste des 102 squelettes ;
  - JS : recherche des sinks DOM, extraits lus. Non relus en détail : `forum.js`, `intervenant.js`,
    `ressources.js`, `publier_article.js`, `reponse*.js`, `consigne_pour_*`/`reponse_pour_*`.
- **fictions** :
  - lus en entier : tout le PHP, et les squelettes `chapitre-*`, `lecture-*`, `rubrique*`,
    `liste-cadavres-*`, `forum*`, `footer`, `sommaire`, `page`, `textetravail`, notifications ;
  - lu en partie : `inc/fictions_plan.php` (à partir de la ligne 180) ;
  - par recherche : rentrée, genie, `administrations`, `inc/fictions_cioidc.php`, JS.
- **petitfablab** : tous les fichiers en entier, sauf `css/` et les bibliothèques jQuery.
- **Plugins utilitaires** : `api_vimeo`, `imports_utilisateurs`, `mesfavoris_ccn` et `reactions` en
  entier, sauf `reactions/base`, `administrations`, `lang`, CSS et le JS annexe de `reactions`.
- Aucun site en ligne interrogé.
