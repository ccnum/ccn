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
  visiteur ; les listes blanches des `mode` de `page=json` et des `page` de `layout.html` sont
  exactes ; `page=ajax` (cache de 10 jours avec `{env}`, aucun appelant) a été supprimée ;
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
- `docker-entrypoint.sh` interpole des secrets dans des chaînes PHP sans échappement : un `'` dans
  un secret casserait `mes_options.php`. Aucune frontière franchie, seul l'opérateur contrôle ces
  valeurs.

### thematique
- RNE webmestre fixe `00000CCN` : tout enseignant qui a cet UAI devient webmestre. Confirmer côté ENT
  que cet UAI ne peut pas être attribué à un tiers.

### petitfablab
- Champ « Email » non lié au compte : l'animateur connecté peut faire envoyer les mails de
  participation à un tiers (texte fixe, en copie cachée, un mail par chapitre publié). Ne se
  corrige pas en liant l'adresse au compte : les participants n'en ont pas et écrivent sur le
  poste de l'animateur. **En attente de décision** (2026-12-02) :
  - supprimer le champ et les mails aux participants (plus de relais ni d'adresse stockée), le
    lien de la page de lecture étant donné en fin d'atelier (papier, QR code) ;
  - ou garder le mail de remerciement en limitant les envois (par animateur et par jour, une
    adresse une fois par histoire), ce qui réduit le relais sans le supprimer.

  Dans les deux cas, le mail de fin d'histoire est à revoir : il invite à « discuter avec vos
  co-auteurs par retour de mail », impossible avec les participants en copie cachée.

### Plugins utilitaires
- `api_vimeo` : mot de passe Vimeo stocké en clair dans `spip_documents.vimeo_password` — risque
  accepté (2026-12-02) : c'est le mot de passe de visionnage, donné aux élèves, pas un secret de
  compte ; l'envoi en tâche de fond en a besoin en clair pour le poser sur Vimeo une fois l'upload
  terminé, et il n'est jamais renvoyé au navigateur.

---

## Couverture

- **ccn** : PHP, formulaires, `inc/*`, notifications, `js/ccn_joindre.js`, tout lu en entier.
  **thematique_edifice** : tout lu. **cadavrexquis** : tout lu (aucun PHP). **Racine** :
  `docker-entrypoint.sh`, `.env.example`, `config/mes_options.php` (local, non versionné), sections en-têtes/PHP/Apache/ENV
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
  - lus en entier : `ajax.html` (supprimé depuis), `json.html`, `json/*.html`, `article.html`, `layout.html`,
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
