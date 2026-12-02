# Audit de sécurité — plugins maison CCN

**Date** : 2026-12-02 (précédent : 2026-10-05) · **Méthode** : skill `securite-spip` (un chasseur par
plugin, puis un vérificateur indépendant par candidat qui tente de le réfuter) · **Preuve** : lecture
du code ; une seule requête, sur l'instance ddev locale (C-02).

**Périmètre** : `thematique`, `thematique_edifice`, `fictions`, `petitfablab`, `cadavrexquis`, `ccn`,
et pour la première fois les plugins utilitaires `api_vimeo`, `imports_utilisateurs`, `mesfavoris_ccn`,
`reactions` ; configuration Docker (`Dockerfile`, `docker-entrypoint.sh`, `.env.example`). Hors
périmètre : `*_archive` (jamais activés), plugins tiers (`plugins/spip/`, `plugins/auto/`), cœur.

---

## Bilan

**15 vulnérabilités confirmées, aucune élevée : 9 moyennes, 6 faibles. Toutes corrigées le
2026-12-02, un commit par point** (`git log --grep="audit C-"`). Aucun candidat ne reste en
`needs_validation`.

Chaque correctif a été vérifié sur ddev, avant puis après. Les vérifications en anonyme passent par
une requête HTTP. Les autres passent par un script PHP qui charge SPIP en CLI, avec des données de
test retirées ensuite. Les cas vérifiés en CLI : rédacteur (C-05), animateur (C-08), auteur d'un
commentaire (C-11), connexion SSO (C-12), upload (C-15). Pour C-09, seule la fonction de contrôle a
été testée, aucun appel n'a été fait à l'API Vimeo. Non testé : le rendu pour un prof connecté dans
un navigateur (C-01 à C-03, C-10).

Le défaut dominant est un **contrôle d'accès posé dans un seul squelette, alors que d'autres
routes servent le même contenu**. On le retrouve à plusieurs endroits :
- `layout.html` contrôle l'accès à la Salle des profs, mais la route `ajax-detail` ne le fait pas ;
- `intervenant_detail` contrôle la fiche intervenant, mais un `type_objet` forcé passe à côté ;
- `rubrique-cadavres` masque les chapitres, mais les pages `lecture*`, `edition` et `article` ne le
  font pas ;
- le pied de page ne fait que cacher le lien de la salle des profs de fictions.

Aucune injection SQL : toutes les requêtes relevées passent par `intval`, `sql_quote` ou `sql_in`.
Aucune XSS exploitable par un visiteur. Les listes blanches des `mode` de `page=ajax`, de `page=json`
et des `page` de `layout.html` sont exactes. Les 11 corrections de l'audit du 2026-10-05 tiennent,
de même que les correctifs fictions récents (`1392a8fc`, `ee0310d3`). En revanche, `1392a8fc` ne
couvre pas les autres chemins de lecture du même texte (C-13).

### Vulnérabilités confirmées

| ID | Titre | Gravité | Sink | Correctif |
| --- | --- | --- | --- | --- |
| C-01 | thematique — Salle des profs (`evenements`) lisible par un anonyme ou un élève via `?page=article&mode=ajax-detail&id_article=N` : texte, documents, commentaires, statut non filtré (`{tout}`). Le refus n'existe que dans `layout.html` | moyenne | `thematique/squelettes/noisettes/sidebar/BlogOuEvenement.html:25` | En tête de `noisettes/article.html` : type recalculé côté serveur (`thematique_type_objet_article`) et refus si statut de session ∉ `0minirezo`/`1comite` ; idéalement une fonction PHP commune avec `layout.html` et `json/articles.html` |
| C-02 | thematique — `?page=json&mode=articles&type=Evenements` liste la Salle des profs à un anonyme : test `=={evenements}` sensible à la casse, `titre_mot=` non (collation `_ci`). Fuite des id, titres et dates, `prepa`/`refuse` compris. **Reproduit en local** | moyenne | `thematique/squelettes/json/articles.html:10` | Liste blanche stricte de `type` (`blogs` public), sinon session `0minirezo`/`1comite` ; réutiliser la valeur normalisée dans `titre_mot=` |
| C-03 | thematique — n'importe quel article (`poubelle`, `refuse`, `prepa`) lisible par un anonyme via `?page=rubrique&mode=ajax-detail&type_objet=ressource_detail&id_article=N` | moyenne | `thematique/squelettes/noisettes/sidebar/ressource/ressource_detail2.html:14` | `{statut IN publie,prop}` à la place de `{tout}`, repli sur `article_introuvable` comme dans `article.html` ; même durcissement pour les autres `ARTICLES{id_article}{tout}` des noisettes |
| C-04 | fictions — Salle des profs (forum `footer-forum`/`agora`), réservée aux rédacteurs et admins, lisible sans connexion via `?page=forum&id_article=N` : messages, auteurs, documents | moyenne | `fictions/squelettes/forum.html:20` | Test de statut de session (`0minirezo`/`1comite`) ou autorisation dédiée dans `forum.html`, `forum_reponse.html`, `lecture-forum.html` |
| C-05 | fictions — la cascade `prop → publie` de `post_edition` s'applique à tout article `prop` avec descriptif, pas seulement aux chapitres, sous `autoriser_exception('publierdans')` : un rédacteur (profs SSO) publie lui-même n'importe quel article par `/ecrire` | moyenne | `fictions/fictions_pipelines.php:65` | Sortir de la cascade si l'article n'est ni un chapitre ni le blog auteur (`!$suivi`) |
| C-06 | petitfablab — `?page=edition&id_rubrique=N` affiche à un anonyme titre, pseudo, texte et indices de tous les articles de la rubrique, tous statuts (`{tout}`), sans masquage | moyenne | `petitfablab/squelettes/edition.html:31` | Réserver la page aux admins (`#SESSION{statut}` / `#AUTORISER`) et retirer `{tout}` |
| C-07 | petitfablab — pas de `article.html` dans le plugin : `squelettes-dist/article.html` affiche à un anonyme l'**e-mail du participant** (stocké dans `soustitre`) et le texte complet de tout chapitre publié (`?page=article&id_article=N`, `/articleN`) | moyenne | `squelettes-dist/article.html:27` | `petitfablab/squelettes/article.html` qui redirige vers `lecture` ou renvoie 404 ; à terme, ne plus stocker l'e-mail dans `soustitre` |
| C-08 | petitfablab — `rub_jeu` pris dans l'URL : un animateur (admin restreint) ou un `1comite` crée **et publie** (`valider_chapitre`, `autoriser_exception`) un chapitre dans n'importe quelle rubrique de moins de 5 articles, hors de son atelier. Les comptes SSO (`6forum`) ne sont pas concernés | moyenne | `petitfablab/squelettes/formulaires/editer_article.php:62` | Exiger `autoriser('modifier','rubrique',$id_rubrique)` (ou une rubrique d'atelier de l'animateur) dans `verifier()` et dans `valider_chapitre()` |
| C-09 | api_vimeo — un rédacteur qui rattache un document distant `https://vimeo.com/<id>` puis le supprime, ou change son mot de passe, déclenche un `DELETE`/`PATCH` sur la vidéo `<id>` du compte Vimeo commun. Cette vidéo peut appartenir à un autre document ou à un autre site. Les id sont publics dans les iframes, et la regex n'est pas ancrée | moyenne | `api_vimeo/inc/api_vimeo.php:341` | N'appeler l'API que pour une vidéo créée par le plugin pour ce document (id Vimeo enregistré à l'upload, ou `vimeo_statut` non vide), aussi dans `modifier_video_password` ; regex ancrée |
| C-10 | thematique — fiche intervenant `prop`/`prepa` (réservée admin/intervenant par `thematique_id_fiche_intervenant`) lisible par tous en forçant `type_objet=blogs` (ou `consignes`) dans l'URL de `page=article` | faible | `thematique/squelettes/article.html:5` | Ignorer `#ENV{type_objet}` pour une fiche intervenant (forcer `intervenant`), ou faire appliquer le filtre de statut par la route |
| C-11 | thematique — `charger()` de forumv2 recopie dans le `<textarea>` le texte de tout commentaire de l'article désigné par `?id_forum=N`, y compris supprimé (`poubelle`) ou d'un autre auteur | faible | `thematique/formulaires/forumv2.php:295` | Ne précharger que si `statut='publie'` et `id_auteur` = session, sinon `commentaire_introuvable` |
| C-12 | thematique — le repli SSO par e-mail modifie un compte historique (statut, nom, `webmestre`, liens de rubriques), mais la session s'ouvre sur un **autre** compte, créé par cioidc avec `login=uid`. Le rattachement ne sert donc à rien, laisse un doublon, et permet de rétrograder un compte tiers qui a le même e-mail | faible | `thematique/inc/thematique_cioidc.php:34` | Supprimer le repli, ou, s'il est voulu, passer `login=uid` sur le compte retrouvé pour que la session s'ouvre dessus |
| C-13 | fictions — `?page=lecture|lecture-texte|textetravail|lecture-script` affichent à un anonyme le texte complet des chapitres publiés d'une histoire **en cours**, contrairement au masquage documenté (« plus anciens : masqués jusqu'à la fin ») | faible | `fictions/squelettes/lecture-texte-visible.html:4` | Ne rendre `descriptif`/`texte` que si l'histoire est terminée (année sans `année_en_ecriture`), sinon `LECTURE_DROITS{montre}` / `masquerTexteChapitre` |
| C-14 | petitfablab — `#VISIBLE`, balise inexistante, retombe sur le paramètre d'URL : `?page=lecture&id_rubrique=N&visible=visible` lève le masquage du texte pour un anonyme | faible | `petitfablab/squelettes/lecture.html:16` | Supprimer la ligne ou la remplacer par une source serveur |
| C-15 | ccn — le champ POST `joindre_mediatheque`, fourni par le client, court-circuite `ccn_verifier_uploads()` : la limite de 100 Mo ne s'applique plus à `ccn_joindre_document`. Il reste le plafond PHP de 5G et aucun `_DOC_MAX_SIZE`. Les extensions restent filtrées | faible | `ccn/ccn_pipelines.php:67` | N'exempter que le formulaire `joindre_document` du cœur (`$flux['args']['form']`) ; définir `_DOC_MAX_SIZE` dans l'entrypoint |

### Commits de correction

| ID | Commit | Remarque |
| --- | --- | --- |
| C-01 | `5657025d` | `thematique_article_reserve_adultes()`. Le type réel d'un article de la Salle des profs prime sur `type_objet` |
| C-02 | `f067e1bb` | Liste blanche de `type`. Reproduit, puis corrigé, en local |
| C-03 | `f25eb7b3` | Ferme aussi l'accès à la Salle des profs par cette popup (C-01) |
| C-04 | `89a34277` | `fictions_forum_reserve()`. Couvre aussi l'`id_forum` d'un message de la salle passé à `forum_reponse` |
| C-05 | `5ad8f628` | Baseline du lint de langue recalée dans `a30e4fa8` |
| C-06 | `7c6e33f6` | |
| C-07 | `40c155e0` | `petitfablab/squelettes/article.html` renvoie une 404. L'e-mail reste stocké dans `soustitre` |
| C-08 | `979ce882` | |
| C-09 | `efc65bdb` | Schéma `api_vimeo` 1.3.0 : les envois de juillet 2026, antérieurs à `vimeo_statut`, sont marqués `disponible` |
| C-10 | `ef59e0e6` | Exclut aussi les fiches intervenant de la popup des ressources (C-03 laissait passer `prop`) |
| C-11 | `46bc5486` | |
| C-12 | `990fdd1c` | Repli par e-mail **supprimé** : il n'a jamais rattaché de compte |
| C-13 | `b26d1b55` | `fictions_texte_chapitre_lisible()`. `lecture-script` laissé public : le script est volontairement lisible sous un chapitre verrouillé |
| C-14 | `5e07eb41` | Ferme aussi `rub_jeu=<atelier visible>`, même effet que `visible=visible` |
| C-15 | `b0fdf902` | `_DOC_MAX_SIZE` non défini |

### Écarté (contredit une idée reçue)
- forumv2 « poster sur un article sans `autoriser('voir')` » : pas de frontière franchie. `article.html`
  sert déjà le contenu de tout article hors poubelle à tout visiteur (choix voulu pour `prop`). Seule
  la fuite de `charger()` est retenue (C-11).

---

## Reste à faire (sans vulnérabilité établie)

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
  sur `sommaire&mode=1`. À aligner sur le correctif de C-13.

### petitfablab
- Les autres squelettes du cœur restent servis faute de surcharge, notamment `squelettes-dist/rubrique.html`
  et `backend.html` (RSS). Ils exposent le texte des chapitres publiés, au moins en introduction, ce
  qui est le secret de jeu de C-14, sans l'e-mail. Les surcharger comme `article.html` si le masquage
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
- Aucun site en ligne interrogé. Une seule requête locale, sur `ccn-theatre.ddev.site`, pour
  reproduire C-02. Les autres constats viennent du code seul : à valider sur ddev au moment de la
  correction.
