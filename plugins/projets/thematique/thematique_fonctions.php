<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}
/**
 * FONCTIONS
 **/

/**
 * Filtre |nb2col : dernier chiffre d'un nombre (ex: numéro de couleur d'une
 * classe, de 0 à 9).
 *
 * @param int|string $nb
 * @return string
 */
function filtre_nb2col($nb) {
	return substr($nb, spip_strlen((int) $nb) - 1, 1);
}

/**
 * Année scolaire courante (cookie/GET, cf plugins/projets/ccn/ccn_options.php).
 *
 * Doit rester dans ce fichier _fonctions.php (auto-inclus à chaque appel),
 * pas dans _pipelines.php : le pipeline pre_boucle interpole l'appel à cette
 * fonction en dur dans le squelette compilé (pour qu'elle soit réévaluée à
 * chaque requête), et ce squelette compilé s'exécute sans que _pipelines.php
 * soit forcément rechargé.
 */
function thematique_annee_scolaire() {
	static $annee_scolaire = null;
	if ($annee_scolaire === null) {
		// Repli calendaire si _ANNEE_SCOLAIRE (définie dans
		// ccn_options.php, requête SQL incluse) n'est pas encore disponible à
		// ce point du bootstrap - ex. preparer_fichier_session déclenché avant
		// que les options du plugin ccn n'aient fini de se charger pour cette
		// requête. Sans ce repli, constant() lève une erreur fatale qui casse
		// la création de session pour tout visiteur.
		if (defined('_ANNEE_SCOLAIRE')) {
			$annee_scolaire = intval(constant('_ANNEE_SCOLAIRE'));
		} else {
			$annee_scolaire = intval(date('m')) >= 9 ? intval(date('Y')) : intval(date('Y')) - 1;
		}
	}
	return $annee_scolaire;
}

/**
 * Année scolaire réelle d'une rubrique, déduite du titre de sa rubrique
 * racine (les racines sont nommées par année, cf thematique_assurer_structure_annee()
 * et thematique_id_rubrique_annee_active()) — indépendante du cookie/GET de
 * sélection (contrairement à thematique_annee_scolaire()).
 *
 * Sert à rouvrir correctement un lien direct vers une mission/réponse
 * d'une année différente de celle active par défaut : sans ça, un
 * id_article valide dans l'URL ne suffit pas à retrouver son contenu, qui
 * n'est chargé côté client (JSON) que pour l'année active (cf
 * thematique_pre_boucle(), noisettes/timeline.html).
 *
 * @param int $id_rubrique
 * @return int Année scolaire (ex: 2025), 0 si indéterminable
 */
function thematique_annee_rubrique($id_rubrique) {
	static $cache = [];
	$id_rubrique = intval($id_rubrique);
	if (isset($cache[$id_rubrique])) {
		return $cache[$id_rubrique];
	}

	include_spip('base/abstract_sql');
	$ascendants = thematique_ascendants_rubrique($id_rubrique);
	$id_racine = $ascendants ? end($ascendants) : 0;
	$titre_racine = $id_racine ? sql_getfetsel('titre', 'spip_rubriques', 'id_rubrique=' . $id_racine) : '';

	$annee = 0;
	if ($titre_racine && preg_match('/(\d{4})/', $titre_racine, $m)) {
		$annee = intval($m[1]);
	}

	return $cache[$id_rubrique] = $annee;
}

/**
 * Année scolaire réelle d'un article, cf thematique_annee_rubrique().
 *
 * @param int $id_article
 * @return int Année scolaire (ex: 2025), 0 si indéterminable
 */
function thematique_annee_article($id_article) {
	$id_article = intval($id_article);
	if (!$id_article) {
		return 0;
	}

	return thematique_annee_rubrique(thematique_id_rubrique_article($id_article));
}

/**
 * Année scolaire réelle (calendaire), indépendante du cookie/GET de
 * sélection d'année (cf plugins/projets/ccn/ccn_options.php). Sert à distinguer
 * l'année scolaire réellement en cours d'une année archivée consultée
 * via le sélecteur du menu haut.
 */
function thematique_annee_scolaire_reelle() {
	if (intval(date('m')) >= 9) {
		return intval(date('Y'));
	}
	return intval(date('Y')) - 1;
}

/**
 * Balise #ANNEE_SCOLAIRE_REELLE : année scolaire calendaire en cours,
 * indépendante de l'année sélectionnée (cf thematique_annee_scolaire_reelle()).
 *
 * @param \Spip\Compilateur\Noeud\Champ $p Pile de la balise
 * @return \Spip\Compilateur\Noeud\Champ
 */
function balise_ANNEE_SCOLAIRE_REELLE_dist($p) {
	$p->code = 'thematique_annee_scolaire_reelle()';
	return $p;
}

/**
 * Une année scolaire est-elle une année passée (archivée) ? Dès que la structure de la nouvelle année existe
 * (thematique_rentree_annee(), déclenché en août), toute année strictement
 * antérieure à thematique_annee_scolaire_reelle() devient non éditable —
 * y compris pour un admin, y compris si l'année sélectionnée via le cookie/
 * GET (thematique_annee_scolaire()) est justement cette année archivée.
 *
 * @param int $annee Année scolaire (ex: 2024), 0 si indéterminable
 * @return bool
 */
function thematique_annee_est_passee($annee) {
	$annee = intval($annee);
	return $annee > 0 && $annee < thematique_annee_scolaire_reelle();
}

/**
 * Cherche une rubrique par titre sous un parent, sans jamais la créer.
 * Par défaut, tout titre qui contient $nom convient ; $exact exige le titre
 * exact (ex: rubrique école, dont le nom est contenu dans celui de chacune de
 * ses classes).
 *
 * @param string $nom
 * @param int $id_parent
 * @param bool $exact
 * @return int|null
 */
function thematique_trouver_rubrique($nom, $id_parent, $exact = false) {
	if (!$id_parent || empty($nom)) {
		return null;
	}
	$id_rubrique = sql_getfetsel(
		'id_rubrique',
		'spip_rubriques',
		'titre ' . ($exact ? '= ' . sql_quote($nom) : 'LIKE ' . sql_quote('%' . $nom . '%'))
			. ' AND id_parent=' . intval($id_parent)
	);
	spip_log(
		'userinfo recherche rubrique name=' . $nom . ' id_parent=' . $id_parent . ' => id_rubrique=' . $id_rubrique,
		'cioidc'
	);
	return $id_rubrique ?: null;
}

/**
 * Cherche une rubrique par titre sous un parent, la crée (publiée) si absente.
 *
 * @param string $nom
 * @param int $id_parent
 * @param bool $exact Titre exact, cf thematique_trouver_rubrique()
 * @return int|null
 */
function thematique_trouver_ou_creer_rubrique($nom, $id_parent, $exact = false) {
	if (!$id_parent || empty($nom)) {
		return null;
	}
	$id_rubrique = thematique_trouver_rubrique($nom, $id_parent, $exact);
	if (!$id_rubrique) {
		include_spip('inc/rubriques');
		$id_rubrique = creer_rubrique_nommee($nom, $id_parent);
		if ($id_rubrique) {
			sql_updateq('spip_rubriques', ['statut' => 'publie'], 'id_rubrique=' . intval($id_rubrique));
			spip_log(
				'userinfo rubrique créée name=' . $nom . ' id_parent=' . $id_parent . ' => id_rubrique=' . $id_rubrique,
				'cioidc'
			);
		}
	}
	return $id_rubrique ?: null;
}

/**
 * Indique si la requête HTTP courante est un appel Ajax (XMLHttpRequest),
 * par opposition à une vraie navigation du navigateur.
 */
function thematique_est_requete_ajax() {
	return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
}

/**
 * Balise #EST_MODE_NOISETTE
 *
 * Retourne 'oui' quand la page ne doit afficher que le fragment
 * (noisette) sans le layout complet (donc sans les scripts du <head>) :
 * - mode=ajax (toujours un fragment)
 * - mode=ajax-detail chargé en Ajax (XHR) : un fragment dans une page déjà initialisée
 *
 * Retourne 'non' pour une vraie navigation (lien direct, rafraîchissement)
 * même en mode=ajax-detail, afin que le layout complet (et donc les scripts,
 * ex. controleurs.js) soit chargé.
 *
 * @param \Spip\Compilateur\Noeud\Champ $p Pile de la balise
 * @return \Spip\Compilateur\Noeud\Champ
 */
function balise_EST_MODE_NOISETTE_dist($p) {
	$p->code = "(_request('mode') === 'ajax' || (_request('mode') === 'ajax-detail' && thematique_est_requete_ajax()) ? 'oui' : 'non')";
	return $p;
}

/**
 * Retourne le profil de navigation de la sidebar
 *
 * @return array
 */
function sidebar_profil() {

	// Pas connecté
	if (!session_get('id_auteur')) {
		return [
			'role' => 'intervenant',
			'restreint' => null,
		];
	}

	$id_auteur = intval(session_get('id_auteur'));
	$statut = session_get('statut');

	// Administrateur complet
	if ($statut === '0minirezo') {
		return [
			'role' => 'admin',
			'restreint' => null,
		];
	}

	// Recherche des rubriques administrées
	$rubriques = sql_allfetsel(
		'id_objet',
		'spip_auteurs_liens',
		['id_auteur=' . $id_auteur, 'objet=' . sql_quote('rubrique')]
	);

	// Aucune rubrique administrée
	if (!$rubriques) {
		return [
			'role' => 'intervenant',
			'restreint' => null,
		];
	}

	// Une seule rubrique → admin restreint
	if (count($rubriques) === 1) {

		return [
			'role' => 'admin_restreint',
			'restreint' => intval($rubriques[0]['id_objet']),
		];
	}

	// Plusieurs rubriques → à adapter selon ta règle métier
	return [
		'role' => 'admin_restreint',
		'restreint' => intval($rubriques[0]['id_objet']),
	];
}

function filtre_sidebar_profil_dist() {
	return sidebar_profil();
}

/**
 * Rôle d'un auteur sur le site, mis en cache mémoire par requête. Exposé
 * en session via #SESSION{role} (cf thematique_preparer_fichier_session()).
 *
 * @param int|string $id_auteur Auteur concerné (0 = visiteur non connecté)
 * @return string|null prof, intervenant, admin, eleve, visiteur ; null si aucun rôle
 */
function thematique_donner_role($id_auteur) {
	if (!$id_auteur) {
		return 'visiteur';
	}

	// cache mémoire (une requête par hit, pas par appel)
	static $cache = [];
	if (isset($cache[$id_auteur])) {
		return $cache[$id_auteur];
	}

	include_spip('base/abstract_sql');
	include_spip('inc/session'); // pour session_get/session_set si besoin

	$auteur = sql_fetsel('statut, webmestre, ent_statut', 'spip_auteurs', 'id_auteur=' . intval($id_auteur));
	$statut = $auteur['statut'] ?? null;

	// ELEVE : statut 6forum, vérifié avant les mots-clés de hiérarchie —
	// thematique_cioidc_associer_rubriques() rattache l'élève à la MÊME
	// rubrique de classe que son prof (hiérarchie "travail_en_cours"), donc
	// le test de hiérarchie ci-dessous serait vrai pour lui aussi et le
	// classerait à tort comme "prof" si on ne l'excluait pas ici.
	if ($statut === '6forum') {
		$cache[$id_auteur] = 'eleve';
		return 'eleve';
	}

	// ADMIN selon statut, avant les hiérarchies : un webmestre rattaché à une
	// classe ou à "consignes" reste admin. Un admin restreint (lié à des
	// rubriques, hors webmestre) n'est pas "admin" : ce rôle ouvre la publication
	// dans toute rubrique et la suppression de tout commentaire (audit 2026-10).
	// Il garde ses droits SPIP natifs dans /ecrire, et son rôle public dépend de
	// ses rubriques ci-dessous.
	if ($statut === '0minirezo') {
		$restreint = ($auteur['webmestre'] ?? '') !== 'oui'
			&& sql_countsel('spip_auteurs_liens', ['id_auteur=' . intval($id_auteur), "objet='rubrique'"]);
		if (!$restreint) {
			return $cache[$id_auteur] = 'admin';
		}
	}

	// Seuls les liens de l'année scolaire active comptent : la connexion SSO ne
	// retire jamais les rubriques des années passées, et une ancienne classe
	// ferait d'un intervenant de cette année un "prof".
	$id_secteur = thematique_id_rubrique_annee_active();

	// PROF : rattaché à une hiérarchie "travail_en_cours" de l'année, ou classes
	// ENT encore à cocher dans la pop-up (cf formulaires/choisir_classes_ent.php) :
	// sans ça, un prof de retour d'une année sur l'autre, lié à son seul projet
	// sous "consignes" tant qu'il n'a pas validé, passerait "intervenant".
	if (
		thematique_auteur_a_mot_dans_hierarchie($id_auteur, 'travail_en_cours', $id_secteur)
		|| thematique_classes_ent_a_choisir($id_auteur)
	) {
		return $cache[$id_auteur] = 'prof';
	}

	// INTERVENANT : idem avec le mot "consignes" (un prof y est aussi lié, à son
	// projet : d'où le test prof d'abord). Un enseignant sans classe dans l'ENT,
	// hors du groupe des intervenants CCN (ent_statut 'enseignant', mémorisé à la
	// connexion SSO, cf thematique_cioidc_profil_ent()), reste prof. Les comptes
	// hors ENT ou pas reconnectés depuis (ent_statut vide ou ancienne valeur)
	// gardent la règle d'origine.
	if (thematique_auteur_a_mot_dans_hierarchie($id_auteur, 'consignes', $id_secteur)) {
		return $cache[$id_auteur] = ($auteur['ent_statut'] ?? '') === 'enseignant' ? 'prof' : 'intervenant';
	}

	$cache[$id_auteur] = null;
	return null;
}

/**
 * Est-ce que le rôle donné voit les contenus réservés aux adultes
 * (blog pédagogique / "salle des profs") : prof, intervenant, admin.
 *
 * @param string|null $role Rôle (prof, intervenant, admin, eleve, visiteur ou null)
 * @return bool
 */
function thematique_role_voit_salle_profs($role) {
	return in_array($role, ['prof', 'intervenant', 'admin']);
}

/**
 * Est-ce que le rôle donné peut publier (menu "Publier" du header : mission,
 * ressource, évènement) : prof, intervenant, admin. Un élève n'a accès qu'au
 * forum, pas à ce menu.
 *
 * @param string|null $role Rôle (prof, intervenant, admin, eleve, visiteur ou null)
 * @return bool
 */
function thematique_role_publie($role) {
	return in_array($role, ['prof', 'intervenant', 'admin']);
}

/**
 * Le rôle peut-il créer une ressource (page « Ressources », menu Publier) ?
 * Même règle que thematique_role_publie(), sauf pour un prof sur un site qui
 * déclare _THEMATIQUE_RESSOURCE_SANS_PROF (cf thematique_edifice_options.php).
 *
 * @param string|null $role Rôle de session (prof, intervenant, admin, eleve…)
 * @return bool
 */
function thematique_peut_publier_ressource($role) {
	if ($role === 'prof' && defined('_THEMATIQUE_RESSOURCE_SANS_PROF') && _THEMATIQUE_RESSOURCE_SANS_PROF) {
		return false;
	}
	return thematique_role_publie($role);
}

/**
 * Fond sidebar à inclure pour une consigne (mission), selon le rôle de session.
 * Par défaut (visiteur non connecté, admin, eleve) : vue "autre",
 * pas de différence apparente entre "autre" et "eleve".
 *
 * @param string|null $role Rôle (prof, intervenant, admin, eleve, visiteur ou null)
 * @return string Nom du fond (consigne_pour_classe, _intervenant ou _autre)
 */
function fond_consigne_pour_role($role) {
	if ($role === 'prof') {
		return 'consigne_pour_classe';
	}
	if ($role === 'intervenant' || $role === 'admin') {
		return 'consigne_pour_intervenant';
	}
	return 'consigne_pour_autre';
}

/**
 * Fond sidebar à inclure pour une réponse à une consigne, selon le rôle de session.
 * Par défaut (visiteur non connecté, prof, eleve) : vue classe.
 *
 * @param string|null $role Rôle (prof, intervenant, admin, eleve, visiteur ou null)
 * @return string Nom du fond (reponse_pour_intervenant ou _classe)
 */
function fond_reponse_pour_role($role) {
	if ($role === 'intervenant' || $role === 'admin') {
		return 'reponse_pour_intervenant';
	}
	return 'reponse_pour_classe';
}

/**
 * L'auteur est-il lié à une rubrique dont la hiérarchie porte ce mot-clé ?
 *
 * @param int|string $id_auteur Auteur concerné
 * @param string $titre_mot Titre du mot-clé
 * @param int $id_secteur Si non nul, seules les rubriques liées de ce secteur comptent
 * @return bool
 */
function thematique_auteur_a_mot_dans_hierarchie($id_auteur, $titre_mot, $id_secteur = 0) {
	// Alias obligatoires dans le WHERE, cf thematique_classes_rangs()
	$where = ['L.id_auteur=' . intval($id_auteur), "L.objet='rubrique'"];
	if ($id_secteur) {
		$where[] = 'R.id_secteur=' . intval($id_secteur);
	}
	$rubriques = sql_allfetsel(
		'L.id_objet',
		'spip_auteurs_liens AS L JOIN spip_rubriques AS R ON R.id_rubrique=L.id_objet',
		$where
	);
	foreach ($rubriques as $r) {
		// équivalent de ta BOUCLE_hie_rub{tout} + BOUCLE_mot_rub
		if (thematique_hierarchie_a_mot($r['id_objet'], $titre_mot)) {
			return true;
		}
	}
	return false;
}

/**
 * L'auteur est-il lié (spip_auteurs_liens) à $id_rubrique ou à l'une de ses
 * sous-rubriques ? Ex : intervenant lié à son projet, sous « Consignes ».
 *
 * @param int|string $id_auteur Auteur concerné
 * @param int|string $id_rubrique Rubrique
 * @return bool
 */
function thematique_auteur_lie_sous_rubrique($id_auteur, $id_rubrique) {
	$id_rubrique = intval($id_rubrique);
	if (!$id_auteur || !$id_rubrique) {
		return false;
	}
	foreach (sql_allfetsel(
		'id_objet',
		'spip_auteurs_liens',
		'id_auteur=' . intval($id_auteur) . " AND objet='rubrique'"
	) as $r) {
		$id_lie = intval($r['id_objet']);
		if ($id_lie === $id_rubrique || in_array(
			$id_rubrique,
			array_map('intval', thematique_ascendants_rubrique($id_lie)),
			true
		)) {
			return true;
		}
	}
	return false;
}

/**
 * Rubrique et ses ascendants, du plus proche à la racine, mis en cache
 * mémoire par requête.
 *
 * @param int|string $id_rubrique Rubrique de départ
 * @return int[] La rubrique puis ses parents jusqu'à la racine (vide si 0)
 */
function thematique_ascendants_rubrique($id_rubrique) {
	static $cache = [];
	$id_rubrique = intval($id_rubrique);

	if (isset($cache[$id_rubrique])) {
		return $cache[$id_rubrique];
	}

	$ids = [];
	$courant = $id_rubrique;
	$securite = 0; // garde-fou anti boucle infinie si arbre corrompu

	while ($courant && $securite < 30) {
		$ids[] = $courant;
		$parent = sql_getfetsel('id_parent', 'spip_rubriques', 'id_rubrique=' . $courant);
		$courant = intval($parent);
		$securite++;
	}

	$cache[$id_rubrique] = $ids;
	return $ids;
}

/**
 * Id du mot-clé (spip_mots) portant un titre donné, mis en cache mémoire
 * par requête — une seule résolution par titre distinct, quel que soit le
 * nombre d'appels (id_rubrique_a_mot, hierarchie_a_mot, classes_rangs, ...).
 *
 * @param string $titre_mot
 * @return int 0 si non trouvé
 */
function thematique_id_mot($titre_mot) {
	static $cache = [];
	if (!array_key_exists($titre_mot, $cache)) {
		$cache[$titre_mot] = (int) sql_getfetsel('id_mot', 'spip_mots', 'titre=' . sql_quote($titre_mot));
	}
	return $cache[$titre_mot];
}

/**
 * Crée un article lié à un mot-clé dans une rubrique s'il n'existe pas déjà.
 * Si l'article existe et qu'un auteur est fourni, complète aussi son lien.
 *
 * @param int $id_rubrique
 * @param string $titre_mot
 * @param array $infos titre, texte et date de l'article
 * @param int $id_auteur
 * @return bool
 */
function thematique_creer_article_mot_cle_si_absent($id_rubrique, $titre_mot, $infos, $id_auteur = 0) {
	$id_rubrique = intval($id_rubrique);
	$id_mot = thematique_id_mot($titre_mot);
	if (!$id_rubrique || !$id_mot) {
		spip_log(
			"thematique_creer_article_mot_cle_si_absent : rubrique ou mot-clé '$titre_mot' manquant",
			'thematique' . _LOG_ERREUR
		);
		return false;
	}

	$id_article = (int) sql_getfetsel(
		'a.id_article',
		['spip_articles AS a', 'spip_mots_liens AS ml'],
		[
			'ml.id_objet=a.id_article',
			'ml.objet=' . sql_quote('article'),
			'ml.id_mot=' . intval($id_mot),
			'a.id_rubrique=' . $id_rubrique,
		],
		'',
		'a.id_article',
		'0,1'
	);
	if ($id_article) {
		if ($id_auteur && !sql_countsel(
			'spip_auteurs_liens',
			"objet='article' AND id_objet=$id_article AND id_auteur=" . intval($id_auteur)
		)) {
			objet_associer(['auteurs' => intval($id_auteur)], ['articles' => $id_article]);
		}
		return true;
	}

	// article_inserer() lie _request('id_auteur') s'il est défini, sinon
	// l'auteur en session : lancé depuis la migration, la fiche était
	// attribuée au webmestre qui passait sur /ecrire. On force donc l'auteur
	// voulu (0 = aucun), puis on restaure la valeur de la requête.
	$id_auteur_request = _request('id_auteur');
	set_request('id_auteur', intval($id_auteur));
	$id_article = article_inserer($id_rubrique, [
		'titre' => $infos['titre'],
		'texte' => $infos['texte'],
		'date' => $infos['date'],
		'statut' => 'prop',
	]);
	set_request('id_auteur', $id_auteur_request);
	if (!$id_article) {
		return false;
	}

	objet_associer(['mots' => intval($id_mot)], ['articles' => $id_article]);
	return true;
}

/**
 * La rubrique ou l'un de ses ascendants porte-t-il ce mot-clé ?
 *
 * @param int|string $id_rubrique Rubrique de départ
 * @param string $titre_mot Titre du mot-clé
 * @return bool
 */
function thematique_hierarchie_a_mot($id_rubrique, $titre_mot) {
	static $cache = [];
	$cle = intval($id_rubrique) . '|' . $titre_mot;
	if (array_key_exists($cle, $cache)) {
		return $cache[$cle];
	}

	$ascendants = thematique_ascendants_rubrique($id_rubrique);
	if (!$ascendants) {
		return $cache[$cle] = false;
	}

	$id_mot = thematique_id_mot($titre_mot);
	if (!$id_mot) {
		return $cache[$cle] = false; // le mot-clé n'existe même pas
	}

	$id_objet = sql_getfetsel(
		'id_objet',
		'spip_mots_liens',
		'id_mot=' . intval($id_mot)
			. " AND objet='rubrique'"
			. ' AND id_objet IN (' . implode(',', $ascendants) . ')'
	);

	return $cache[$cle] = !empty($id_objet);
}

/**
 * Type de contenu (blogs, evenements, consignes, travail_en_cours,
 * ressources, agora) porté par une rubrique ou l'une de ses ascendantes :
 * le mot-clé le plus proche l'emporte (rubrique elle-même incluse, puis
 * parent, grand-parent, ... jusqu'à la racine).
 *
 * Remplace l'ancien noisettes/fonction/type_objet.html (BOUCLE HIERARCHIE
 * + BOUCLE MOTS imbriquées, non cachées, à chaque inclusion) : même
 * logique de "plus proche l'emporte", mais en une requête par niveau de
 * hiérarchie au lieu de charger toute la table MOTS pour chaque rubrique.
 *
 * @param int $id_rubrique
 * @return string|null
 */
function thematique_type_objet_rubrique($id_rubrique) {
	static $types = ['blogs', 'evenements', 'consignes', 'travail_en_cours', 'ressources', 'agora'];
	static $cache = [];

	$id_rubrique = intval($id_rubrique);
	if (!$id_rubrique) {
		return null;
	}
	if (array_key_exists($id_rubrique, $cache)) {
		return $cache[$id_rubrique];
	}

	foreach (thematique_ascendants_rubrique($id_rubrique) as $id_asc) {
		$titre = sql_getfetsel(
			'mots.titre',
			'spip_mots_liens AS liens INNER JOIN spip_mots AS mots ON liens.id_mot=mots.id_mot',
			'liens.objet=' . sql_quote('rubrique')
				. ' AND liens.id_objet=' . intval($id_asc)
				. ' AND ' . sql_in('mots.titre', $types)
		);
		if ($titre) {
			return $cache[$id_rubrique] = $titre;
		}
	}

	return $cache[$id_rubrique] = null;
}

/**
 * Libellé affichable d'un type de contenu.
 *
 * @param string $type_article Type de contenu (consignes, travail_en_cours, cap-sur-l-annee…)
 * @return string|null Libellé traduit, null si type inconnu
 */
function thematique_rendre_type_article_affichable($type_article) {
	if ($type_article == 'consignes') {
		return _T('thematique:consigne');
	}
	if ($type_article == 'travail_en_cours') {
		return _T('thematique:reponse_minuscule');
	}
	if ($type_article == 'cap-sur-l-annee') {
		return _T('thematique:cap_sur_annee');
	}
	if ($type_article == 'la-rencontre') {
		return _T('thematique:la_rencontre');
	}

	// autres types portés par la rubrique (cf thematique_type_objet_rubrique) :
	// utilisés notamment dans les mails de notification.
	$autres = [
		'blogs' => 'agenda',
		'evenements' => 'salle_des_profs',
		'ressources' => 'ressources',
		'agora' => 'agora',
	];
	if (isset($autres[$type_article])) {
		return _T('thematique:' . $autres[$type_article]);
	}
}

/**
 * Textes du popup de publication (titre de section, phrase d'intro, libellé
 * du champ texte, libellé du bouton), propres aux types de contenu
 * publiables ou éditables via ce popup (cf commentaire en tête de
 * squelettes/publier.html) — remplace le texte générique unique utilisé
 * auparavant (maquettes de 09/2026).
 *
 * Appelée comme filtre : `#ENV{type_article}|thematique_texte_publication{titre}`
 *
 * @param string $type_article
 *   consignes, travail_en_cours, ressources, blogs, evenements ou intervenant
 * @param string $partie
 *   bandeau, titre, intro, champ_texte ou bouton
 * @return string
 *   Vide si aucun texte défini pour cette partie (ex: pas d'intro pour une mission).
 */
function thematique_texte_publication($type_article, $partie) {
	static $slugs = [
		'consignes' => 'mission',
		'travail_en_cours' => 'reponse_mission',
		'ressources' => 'ressource',
		'blogs' => 'evenement',
		'evenements' => 'information',
		'cap_sur_l_annee' => 'cap_sur_l_annee',
		'la_rencontre' => 'la_rencontre',
		'intervenant' => 'fiche_intervenant',
	];

	if (isset($slugs[$type_article])) {
		$cle = 'thematique:publier_' . $partie . '_' . $slugs[$type_article];
		// force=>false : une clé absente du fichier de lang renvoie une chaîne
		// vide plutôt que le "service minimum" de _T() (la clé humanisée) —
		// utile ici car certaines parties n'ont pas de texte pour tous les
		// types (ex: pas d'intro pour une mission).
		return _T($cle, [], ['force' => false]);
	}
}

/**
 * id_objet à utiliser pour joindre un document (#FORMULAIRE_JOINDRE_DOCUMENT)
 * à un article qui n'existe pas encore en base — cas du formulaire public de
 * publication (sidebar-etape-2-container), où l'upload de document doit être
 * possible avant l'enregistrement de l'article.
 *
 * Reprend le hack natif du plugin medias (cf medias_affiche_gauche() /
 * medias_post_insertion() dans plugins-dist/medias/medias_pipelines.php) :
 * un article inexistant est représenté par l'id_objet négatif -id_auteur.
 * Les documents joints à ce pseudo-id sont automatiquement réassociés au
 * véritable id_article par le pipeline post_insertion dès que l'article est
 * créé (au submit du formulaire) — aucun code de liaison à écrire côté
 * thematique.
 *
 * @param int|string $id_article
 *   id_article réel si connu (0 ou vide sinon, ex. nouvel article)
 * @return int
 */
function thematique_id_objet_document_temp($id_article) {
	$id_article = intval($id_article);
	if ($id_article) {
		return $id_article;
	}

	return 0 - intval($GLOBALS['visiteur_session']['id_auteur'] ?? 0);
}

/**
 * Type de contenu d'un article : "travail_en_cours" s'il répond à une
 * consigne (id_consigne renseigné), sinon celui porté par sa rubrique
 * (cf thematique_type_objet_rubrique).
 *
 * @param int $id_article
 * @return string|null
 */
function thematique_type_objet_article($id_article) {
	static $cache = [];
	$id_article = intval($id_article);
	if (!$id_article) {
		return null;
	}

	$article = sql_fetsel('id_rubrique, id_consigne', 'spip_articles', 'id_article=' . $id_article);
	if (!$article) {
		return null;
	}
	if (!empty($article['id_consigne'])) {
		return 'travail_en_cours';
	}
	$mot = sql_getfetsel(
		'mots.titre',
		'spip_mots_liens AS liens INNER JOIN spip_mots AS mots ON liens.id_mot=mots.id_mot',
		'liens.objet=' . sql_quote('article')
			. ' AND liens.id_objet=' . intval($id_article)
	);
	if ($mot) {
		return $cache[$id_article] = $mot;
	}

	return thematique_type_objet_rubrique($article['id_rubrique']);
}

/**
 * Article que le visiteur ne peut pas voir parce qu'il est réservé aux
 * adultes : article de la Salle des profs (type evenements), pour un visiteur
 * qui n'est ni admin ni rédacteur (même règle que layout.html et
 * json/articles.html). Appliqué par article.html à toutes ses routes, popups
 * ajax comprises, à partir du type réel de l'article et non du type_objet
 * passé dans l'URL.
 *
 * @param int $id_article
 * @return bool
 */
function thematique_article_reserve_adultes($id_article) {
	if (thematique_type_objet_article($id_article) !== 'evenements') {
		return false;
	}
	include_spip('inc/session');
	return !in_array(session_get('statut'), ['0minirezo', '1comite'], true);
}

/**
 * Type de contenu porté par la rubrique d'un article syndiqué
 * (cf thematique_type_objet_rubrique).
 *
 * @param int $id_syndic_article
 * @return string|null
 */
function thematique_type_objet_syndic_article($id_syndic_article) {
	$id_syndic_article = intval($id_syndic_article);
	if (!$id_syndic_article) {
		return null;
	}

	$id_rubrique = sql_getfetsel('id_rubrique', 'spip_syndic_articles', 'id_syndic_article=' . $id_syndic_article);
	if (!$id_rubrique) {
		return null;
	}

	return thematique_type_objet_rubrique($id_rubrique);
}

/**
 * Type de contenu (blogs, evenements, consignes, travail_en_cours,
 * ressources, agora) porté par l'une des rubriques auxquelles l'auteur est
 * rattaché (spip_auteurs_liens), au sens de thematique_type_objet_rubrique
 * (mot-clé le plus proche l'emporte).
 *
 * Remplace l'ancien squelettes/modeles/type_objet.html (branche id_auteur :
 * BOUCLE auteurs_liens + BOUCLE HIERARCHIE + BOUCLE MOTS imbriquées,
 * #CACHE{0} donc relancées à chaque #MODELE{type_objet}{id_auteur} —
 * un appel par réponse dans un fil de forum).
 *
 * @param int $id_auteur
 * @return string|null
 */
function thematique_type_objet_auteur($id_auteur) {
	static $cache = [];

	$id_auteur = intval($id_auteur);
	if (!$id_auteur) {
		return null;
	}
	if (array_key_exists($id_auteur, $cache)) {
		return $cache[$id_auteur];
	}

	include_spip('base/abstract_sql');

	$rubriques = sql_allfetsel('id_objet', 'spip_auteurs_liens', 'id_auteur=' . $id_auteur . " AND objet='rubrique'");
	foreach ($rubriques as $r) {
		$type = thematique_type_objet_rubrique($r['id_objet']);
		if ($type) {
			return $cache[$id_auteur] = $type;
		}
	}

	return $cache[$id_auteur] = null;
}

/**
 * Type d'"espace" d'un auteur (travail_en_cours, ressources ou consignes)
 * porté par l'une des rubriques auxquelles il est rattaché, au sens le plus
 * proche dans la hiérarchie (rubrique elle-même incluse, puis parent, ...).
 *
 * Remplace l'ancien squelettes/modeles/type_auteur.html (BOUCLE RUBRIQUES
 * auteurs_liens + BOUCLE HIERARCHIE + BOUCLE MOTS imbriquées, #CACHE{0},
 * relancées à chaque #MODELE{type_auteur} — donc à chaque page vue, depuis
 * layout.html).
 *
 * @param int $id_auteur
 * @return string|null
 */
function thematique_type_auteur($id_auteur) {
	static $cache = [];
	static $types = ['travail_en_cours', 'ressources', 'consignes'];

	$id_auteur = intval($id_auteur);
	if (!$id_auteur) {
		return null;
	}
	if (array_key_exists($id_auteur, $cache)) {
		return $cache[$id_auteur];
	}

	include_spip('base/abstract_sql');

	$rubriques = sql_allfetsel('id_objet', 'spip_auteurs_liens', 'id_auteur=' . $id_auteur . " AND objet='rubrique'");
	foreach ($rubriques as $r) {
		foreach (thematique_ascendants_rubrique($r['id_objet']) as $id_asc) {
			$titre = sql_getfetsel(
				'mots.titre',
				'spip_mots_liens AS liens INNER JOIN spip_mots AS mots ON liens.id_mot=mots.id_mot',
				'liens.objet=' . sql_quote('rubrique')
					. ' AND liens.id_objet=' . intval($id_asc)
					. ' AND ' . sql_in('mots.titre', $types)
			);
			if ($titre) {
				return $cache[$id_auteur] = $titre;
			}
		}
	}

	return $cache[$id_auteur] = null;
}

/**
 * Périmètre admin de l'auteur en session : niveau d'administration et
 * rubrique restreinte sélectionnée. Persiste le résultat en session
 * (#SESSION{admin}, #SESSION{restreint}) pour les fonds qui les lisent.
 *
 * admin : 0 = admin total, N>0 = nb de rubriques restreintes administrées,
 * -1 = pas admin, -2 = pas connecté.
 *
 * Remplace l'ancien noisettes/fonction/admin.html (BOUCLE RUBRIQUES
 * auteurs + INCLURE type_objet imbriqué, non cachée, à chaque inclusion).
 *
 * @param int|string|null $id_rubrique_choisie rubrique explicitement
 *   sélectionnée par l'utilisateur (#ENV{rub}), mémorisée en session
 * @return array{admin:int, restreint:int|null}
 */
function thematique_admin_scope($id_rubrique_choisie = null) {
	include_spip('inc/session');

	if ($id_rubrique_choisie) {
		session_set('cookie_rubrique', intval($id_rubrique_choisie));
	}

	$id_auteur = intval(session_get('id_auteur'));
	$statut = session_get('statut');

	$admin = 0;
	$restreint1 = null;
	$nb_rubriques_annee = 0;

	// La connexion SSO ajoute les liens de l'année sans retirer
	// ceux des années passées — un intervenant lié à "2018/Travail des
	// classes" et à son projet 2026 publiait ses missions en 2018. Seules les
	// rubriques liées de l'année active peuvent servir de rubrique restreinte ;
	// $admin compte toujours toutes les rubriques liées.
	$id_annee_active = thematique_id_rubrique_annee_active();
	$rubriques = sql_allfetsel(
		'objets.id_rubrique, objets.id_secteur',
		'spip_auteurs_liens AS liens INNER JOIN spip_rubriques AS objets ON liens.id_objet=objets.id_rubrique',
		'liens.id_auteur=' . $id_auteur
			. ' AND liens.objet=' . sql_quote('rubrique')
			. ' AND objets.id_parent>0',
		'',
		'',
		'50'
	);
	foreach ($rubriques as $rubrique) {
		$id_rub = intval($rubrique['id_rubrique']);
		if ($id_annee_active && intval($rubrique['id_secteur']) === $id_annee_active) {
			if (thematique_type_objet_rubrique($id_rub) !== 'evenements') {
				$restreint1 = $id_rub;
			}
			$nb_rubriques_annee++;
		}
		$admin++;
	}

	if (!in_array($statut, ['0minirezo', '1comite'], true)) {
		$admin = -1;
	}
	if (!$statut) {
		$admin = -2;
	}

	$restreint = ($admin > 0 && ($nb_rubriques_annee === 1 || $nb_rubriques_annee === 2)) ? $restreint1 : null;

	// La rubrique choisie n'est retenue que si elle existe dans l'année active :
	// les liens des mails de notification passaient rub=<titre du secteur>
	// (rub=2026), lu ici comme un id_rubrique — un admin sans rubrique liée
	// (intervenant d'une CCN sans SSO) publiait ensuite ses missions dans la
	// rubrique #2026, quelle qu'elle soit (souvent d'une année passée). On
	// purge aussi une valeur invalide déjà mémorisée en session.
	$cookie_rubrique = session_get('cookie_rubrique');
	if (is_numeric($cookie_rubrique) && ($admin > 1 || $admin === 0)) {
		$id_secteur = (int) sql_getfetsel('id_secteur', 'spip_rubriques', 'id_rubrique=' . intval($cookie_rubrique));
		if ($id_annee_active && $id_secteur === $id_annee_active) {
			$restreint = intval($cookie_rubrique);
		} else {
			session_set('cookie_rubrique', null);
		}
	}

	session_set('restreint', $restreint);
	session_set('admin', $admin);

	return ['admin' => $admin, 'restreint' => $restreint];
}

/**
 * Rang (0, 1, 2, ...) de chaque classe dans l'ordre d'affichage du sommaire,
 * calculé directement en base (même logique que les boucles RUBRIQUES de
 * sommaire.html : rubriques de l'année en cours taguées "travail_en_cours",
 * sinon repli sur toutes les rubriques taguées "travail_en_cours").
 *
 * Volontairement stateless (pas de session) : mis en cache pour la durée de
 * la requête seulement, recalculé identiquement depuis n'importe quelle
 * page, dans n'importe quel ordre de navigation.
 *
 * @return array<int,int> id_rubrique => rang
 */
function thematique_classes_rangs() {
	static $rangs = null;
	if ($rangs !== null) {
		return $rangs;
	}
	$rangs = [];

	$id_mot = thematique_id_mot('travail_en_cours');
	if (!$id_mot) {
		return $rangs;
	}

	$annee_scolaire = thematique_annee_scolaire();
	$id_annee = sql_getfetsel(
		'id_rubrique',
		'spip_rubriques',
		'titre LIKE ' . sql_quote('%' . $annee_scolaire . '%') . ' AND id_parent=0'
	);

	// Alias (r/ml) obligatoires : le préfixage des tables SPIP (spip_ → préfixe
	// réel du site) ne s'applique qu'à la clause SELECT...FROM, jamais à la
	// clause WHERE (cf ecrire/req/mysql.php:_mysql_traite_query) — un
	// spip_mots_liens.xxx dans le WHERE resterait donc littéralement
	// "spip_mots_liens", introuvable une fois le FROM préfixé (erreur SQL
	// "Unknown column").
	$from = ['spip_rubriques AS r', 'spip_mots_liens AS ml'];
	$where = ['ml.id_objet=r.id_rubrique', 'ml.objet=' . sql_quote('rubrique'), 'ml.id_mot=' . intval($id_mot)];
	if ($id_annee) {
		$where[] = 'r.id_parent=' . intval($id_annee);
	}
	$conteneurs = sql_allfetsel('r.id_rubrique', $from, $where);
	$ids_conteneurs = array_column($conteneurs, 'id_rubrique');
	if (!$ids_conteneurs) {
		return $rangs;
	}

	$classes = sql_allfetsel('id_rubrique', 'spip_rubriques', sql_in('id_parent', $ids_conteneurs), '', 'id_rubrique');
	foreach ($classes as $rang => $ligne) {
		$rangs[$ligne['id_rubrique']] = $rang;
	}

	return $rangs;
}

/**
 * Indique si des classes existent pour l'année scolaire active — sans le
 * repli sur une année antérieure que fait thematique_classes_rangs() (repli
 * légitime pour la stabilité des icônes/rangs, mais qui masquerait ici le
 * vrai problème : tant que la rubrique de l'année active n'existe pas, on
 * veut détecter "pas encore de participants pour cette année", pas
 * retomber silencieusement sur ceux de l'année précédente).
 *
 * Sert de garde pour masquer le bloc "Les participants" du menu bas tant
 * que l'année scolaire n'a pas été créée (cf menu_classes.html).
 *
 * @return bool
 */
function thematique_a_classes_annee() {
	static $a_classes = null;
	if ($a_classes !== null) {
		return $a_classes;
	}

	// Il faut au moins une rubrique de classe sous "Travail des classes" :
	// la seule présence de ce conteneur (créé vide à chaque rentrée, ou vidé
	// par le nettoyage des classes vides) affichait le bloc sans participant.
	$id_travail = thematique_id_rubrique_enfant_a_mot(thematique_id_rubrique_annee_active(), 'travail_en_cours');

	return $a_classes = $id_travail
		&& sql_getfetsel('id_rubrique', 'spip_rubriques', 'id_parent=' . intval($id_travail));
}

/**
 * Numéro de couleur (0-9) d'une classe : son rang d'affichage (cf
 * thematique_classes_rangs()) modulo le nombre de couleurs/icônes
 * disponibles (cf classe_icone()).
 *
 * @param int $id_rubrique
 * @return string
 */
function classe_numero($id_rubrique) {
	$rang = thematique_classes_rangs()[$id_rubrique] ?? null;
	if ($rang === null) {
		// rubrique inconnue du sommaire (pas une "classe") : repli sur l'id
		return filtre_nb2col($id_rubrique);
	}

	return (string) ($rang % 10);
}

/**
 * Icône (emoji) d'une classe, dérivée de son id_rubrique via classe_numero()
 * (liste commune aux CCN : ccn_animal()).
 *
 * @param int $id_rubrique
 * @return string
 */
function classe_icone($id_rubrique) {
	include_spip('inc/ccn_animaux');
	return ccn_animal(classe_numero($id_rubrique));
}

/**
 * Classes (rubriques) auxquelles un auteur est rattaché, par id croissant,
 * mises en cache mémoire par requête.
 *
 * Un prof est lié (spip_auteurs_liens) non seulement à sa/ses classe(s),
 * mais aussi au blog pédagogique et à ses projets (voir
 * thematique_cioidc_associer_rubriques) : on ne retient donc que les liens
 * qui sont effectivement des classes (présentes dans
 * thematique_classes_rangs()). Un élève n'est en pratique lié qu'à sa
 * seule classe ; un prof peut en avoir plusieurs (cf
 * thematique_id_rubrique_classe() pour le choix de la classe active).
 *
 * @param int $id_auteur
 * @return int[]
 */
function thematique_classes_auteur($id_auteur) {
	static $cache = [];
	$id_auteur = intval($id_auteur);
	if (isset($cache[$id_auteur])) {
		return $cache[$id_auteur];
	}

	include_spip('base/abstract_sql');
	$rangs = thematique_classes_rangs();
	$rubriques = $id_auteur ? sql_allfetsel(
		'id_objet',
		'spip_auteurs_liens',
		'id_auteur=' . $id_auteur . " AND objet='rubrique'",
		'',
		'id_objet'
	) : [];

	$classes = [];
	foreach ($rubriques as $r) {
		if (isset($rangs[$r['id_objet']])) {
			$classes[] = intval($r['id_objet']);
		}
	}

	return $cache[$id_auteur] = $classes;
}

/**
 * Classes ENT mémorisées à la connexion SSO d'un prof pour l'année scolaire en
 * cours (thematique_cioidc_memoriser_classes_ent()), et si son choix pour
 * cette année est déjà validé (champ classes_ent_choisies). Mis en cache
 * mémoire par requête.
 *
 * @param int $id_auteur
 * @return array ['classes' => liste de ['group_name', 'group_structure_id',
 *   'titre'], 'choisies' => bool] ; classes vide si aucune pour l'année
 */
function thematique_classes_ent_auteur($id_auteur) {
	static $cache = [];
	$id_auteur = intval($id_auteur);
	if (!$id_auteur) {
		return ['classes' => [], 'choisies' => false];
	}
	if (isset($cache[$id_auteur])) {
		return $cache[$id_auteur];
	}

	include_spip('base/abstract_sql');
	$auteur = sql_fetsel('classes_ent, classes_ent_choisies', 'spip_auteurs', 'id_auteur=' . $id_auteur);
	$annee = (string) thematique_annee_scolaire();
	$classes_ent = json_decode((string) ($auteur['classes_ent'] ?? ''), true);
	if (!is_array($classes_ent) || (string) ($classes_ent['annee'] ?? '') !== $annee) {
		return $cache[$id_auteur] = ['classes' => [], 'choisies' => false];
	}

	return $cache[$id_auteur] = [
		'classes' => array_values(array_filter(
			(array) ($classes_ent['classes'] ?? []),
			fn ($classe) => is_array($classe) && !empty($classe['group_name']) && !empty($classe['titre'])
		)),
		'choisies' => (string) ($auteur['classes_ent_choisies'] ?? '') === $annee,
	];
}

/**
 * Classes ENT qu'un prof doit encore cocher dans la pop-up de choix (cf
 * formulaires/choisir_classes_ent.php), tant qu'il n'a pas validé son choix
 * pour cette année (cf thematique_classes_ent_auteur()).
 *
 * @param int $id_auteur
 * @return array liste de ['group_name', 'group_structure_id', 'titre'], vide
 *   si rien à choisir
 */
function thematique_classes_ent_a_choisir($id_auteur) {
	$classes_ent = thematique_classes_ent_auteur($id_auteur);
	return $classes_ent['choisies'] ? [] : $classes_ent['classes'];
}

/**
 * Le prof peut-il rouvrir la pop-up de choix de ses classes (lien « Modifier
 * mes classes » du menu haut, action thematique_modifier_classes_ent) : choix
 * déjà validé pour l'année en cours, parmi des classes ENT mémorisées.
 *
 * @param int $id_auteur
 * @return bool
 */
function thematique_classes_ent_modifiables($id_auteur) {
	$classes_ent = thematique_classes_ent_auteur($id_auteur);
	return $classes_ent['choisies'] && $classes_ent['classes'];
}

/**
 * Prof connecté par l'ENT, inscrit au projet, mais rattaché à aucune classe
 * dans laclasse.com (ENTClassesGroupes vide) : rien à cocher dans la pop-up de
 * choix des classes, il doit voir avec son directeur pour être associé à sa
 * classe dans l'ENT (panneau noisettes/inc/prof_sans_classe.html). Limité aux
 * comptes ENT (ent_statut 'enseignant') : hors ENT, c'est l'admin qui lie la
 * classe.
 * En attendant, la connexion SSO le lie à la rubrique de son école (cf
 * thematique_cioidc_resoudre_liens_rubriques()) : le panneau est alors
 * fermable. Il reste bloquant s'il n'est lié à aucune classe (école non
 * résolue), puisqu'il ne peut pas répondre aux missions.
 *
 * @param int $id_auteur
 * @return string 'fermable', 'bloquant', '' si le panneau n'a pas lieu d'être
 */
function thematique_prof_sans_classe($id_auteur) {
	$id_auteur = intval($id_auteur);
	if (!$id_auteur || thematique_donner_role($id_auteur) !== 'prof') {
		return '';
	}
	include_spip('base/abstract_sql');
	if (
		sql_getfetsel('ent_statut', 'spip_auteurs', 'id_auteur=' . $id_auteur) !== 'enseignant'
		|| thematique_classes_ent_auteur($id_auteur)['classes']
	) {
		return '';
	}
	return thematique_classes_auteur($id_auteur) ? 'fermable' : 'bloquant';
}

/**
 * Id de la rubrique-classe d'un auteur (prof ou élève) : celle dont dérive
 * son emoji d'avatar, et celle dans laquelle un prof rédige (réponse à une
 * mission, cf filtre_auteur_vers_classe()).
 *
 * Un prof rattaché à plusieurs classes (celles retenues dans la pop-up
 * « Modifier mes classes » pour un compte ENT, cf
 * thematique_cioidc_valider_classes_ent()) choisit sa classe active dans le
 * menu haut (action thematique_choisir_classe, mémorisée en
 * #SESSION{classe_active}) ; sans choix valide, la première classe (par id)
 * fait foi. Le choix en session ne s'applique qu'à l'auteur connecté : pour
 * un autre auteur (carte de commentaire, mail de notification), c'est
 * toujours sa première classe.
 *
 * @param int $id_auteur
 * @param int|null $classe_active classe souhaitée ; null = lue dans la
 *   session si $id_auteur est l'auteur connecté (paramètre explicite pour
 *   thematique_preparer_fichier_session(), qui travaille sur la session en
 *   cours d'écriture)
 * @return int id_rubrique de la classe, 0 si aucune classe trouvée
 */
function thematique_id_rubrique_classe($id_auteur, $classe_active = null) {
	$classes = thematique_classes_auteur($id_auteur);
	if (!$classes) {
		return 0;
	}

	if ($classe_active === null) {
		$classe_active = intval(session_get('id_auteur')) === intval($id_auteur)
			? session_get('classe_active')
			: 0;
	}
	$classe_active = intval($classe_active);

	return in_array($classe_active, $classes, true) ? $classe_active : $classes[0];
}

/**
 * Classes entre lesquelles l'auteur connecté peut choisir pour répondre à une
 * mission (menu de la fenêtre de publication, cf
 * formulaires/public_publier_article.php), vide s'il n'a pas de choix à faire.
 *
 * @return array id_rubrique => titre, par id croissant
 */
function thematique_classes_choix_reponse() {
	include_spip('inc/session');
	$id_auteur = intval(session_get('id_auteur'));
	if (!$id_auteur || thematique_donner_role($id_auteur) !== 'prof') {
		return [];
	}
	$classes = thematique_classes_auteur($id_auteur);
	if (count($classes) < 2) {
		return [];
	}
	include_spip('base/abstract_sql');
	include_spip('inc/filtres');
	$choix = [];
	foreach (sql_allfetsel('id_rubrique, titre', 'spip_rubriques', sql_in('id_rubrique', $classes), '', 'id_rubrique') as $rubrique) {
		$choix[intval($rubrique['id_rubrique'])] = supprimer_numero($rubrique['titre']);
	}
	return $choix;
}

/**
 * Animal (emoji) de la classe d'un auteur (prof ou élève, cf
 * thematique_preparer_fichier_session), pour son avatar dans le menu haut.
 *
 * @param int $id_auteur
 * @param int|null $classe_active cf thematique_id_rubrique_classe()
 * @return string emoji de la classe, ou '' si aucune classe trouvée
 */
function thematique_avatar_animal($id_auteur, $classe_active = null) {
	$id_rubrique = thematique_id_rubrique_classe($id_auteur, $classe_active);
	return $id_rubrique ? classe_icone($id_rubrique) : '';
}

/**
 * Avatar du menu haut de l'auteur connecté, calculé à l'affichage : même
 * priorité que #SESSION{avatar} (cf thematique_preparer_fichier_session()),
 * émoji de la classe pour un prof/élève, sinon photo ENT, sinon ''.
 *
 * #SESSION{avatar} n'est recalculé qu'à l'écriture du fichier de
 * session, sans mise à jour de la session déjà chargée pour la requête en
 * cours — au changement d'année, le menu affichait l'animal de l'année
 * précédente à côté de la couleur (calculée à l'affichage) de la nouvelle,
 * jusqu'au rechargement suivant. Ici, animal et couleur dérivent de la même
 * classe, pour la même année.
 *
 * @param int $id_auteur
 * @return string émoji, URL de photo, ou ''
 */
function thematique_avatar_menu($id_auteur) {
	$id_auteur = intval($id_auteur);
	if (!$id_auteur) {
		return '';
	}
	include_spip('inc/session');
	if (!in_array(thematique_donner_role($id_auteur), ['prof', 'eleve'])) {
		// Le pipeline ne met jamais d'animal en session pour ces rôles : la
		// valeur en session est la photo ENT, à jour.
		return (string) session_get('avatar');
	}
	$animal = thematique_avatar_animal($id_auteur);
	if ($animal) {
		return $animal;
	}
	// Prof/élève sans classe dans l'année affichée : la session peut encore
	// contenir l'animal d'une autre année, on relit la photo ENT en base.
	return thematique_photo_auteur($id_auteur)['avatar'];
}

/**
 * Couleur de fond (pastel, hex) associée au numéro de classe d'une
 * rubrique — même palette que --color-classe-light-N dans
 * css/tokens.css.html, dupliquée ici car les mails de notification
 * sont rendus hors contexte CSS du site (pas de variables
 * disponibles pour un client mail).
 *
 * @param int $id_rubrique
 * @return string Couleur hex, '#DEE0FF' (repli neutre) si numéro inconnu
 */
function thematique_couleur_classe($id_rubrique) {
	$couleurs = [
		'#FFF8D6', '#D6F5EE', '#E8E4F8', '#FFE8D6', '#D6EEFF',
		'#F0D6F0', '#E8E8E8', '#FFF0D6', '#D6E4FF', '#FFE8E0',
	];
	return $couleurs[classe_numero($id_rubrique)] ?? '#DEE0FF';
}

/**
 * Id de rubrique d'un article, mis en cache mémoire par requête.
 *
 * Remplace la branche id_article de l'ancien squelettes/modeles/nb2col.html
 * (BOUCLE ARTICLES non cachée, relancée à chaque #MODELE{nb2col}{id_article}),
 * pour un usage avec classe_numero()/classe_icone() quand seul l'id_article
 * est disponible dans le contexte (ex: noisettes/call_sidebar.html).
 *
 * @param int $id_article
 * @return int 0 si non trouvée
 */
function thematique_id_rubrique_article($id_article) {
	static $cache = [];

	$id_article = intval($id_article);
	if (!$id_article) {
		return 0;
	}
	if (array_key_exists($id_article, $cache)) {
		return $cache[$id_article];
	}

	include_spip('base/abstract_sql');
	return $cache[$id_article] = (int) sql_getfetsel('id_rubrique', 'spip_articles', 'id_article=' . $id_article);
}

/**
 * Id de la rubrique de classe d'un auteur (élève ou prof), déduite de la
 * rubrique de classe à laquelle il est lié (cf thematique_cioidc_userinfo,
 * qui rattache l'auteur à sa rubrique de classe via objet_associer).
 * À utiliser avec les filtres classe_icone()/classe_numero() habituels.
 *
 * Alias de thematique_id_rubrique_classe() (classe active du prof
 * connecté, sinon première classe), qui renvoie null plutôt que 0.
 *
 * @param int $id_auteur
 * @return int|null
 */
function classe_id_rubrique_auteur($id_auteur) {
	return thematique_id_rubrique_classe($id_auteur) ?: null;
}

/**
 * Id de la rubrique de classe à utiliser pour une carte de commentaire forum
 * (avec classe_icone()/classe_numero()).
 *
 * Priorité à la classe mémorisée dans le commentaire (spip_forum.id_classe,
 * classe active de l'auteur à l'écriture), puis à la classe actuelle de
 * l'auteur (cf classe_id_rubrique_auteur) ;
 * repli sur la rubrique de l'article commenté pour les commentaires
 * d'élèves dont le compte n'a jamais été rattaché à une classe (créé
 * avant l'ajout de ce rattachement dans thematique_cioidc_userinfo, et
 * pas reconnecté depuis) — ne s'applique que si l'article commenté est
 * lui-même un article de réponse vivant dans la rubrique d'une classe
 * (donc id_rubrique == la classe) : sur le forum d'une consigne
 * (mission), id_rubrique est celle de l'intervenant, pas d'une classe,
 * et ne doit pas servir de repli (sinon icône/couleur arbitraire, sans
 * rapport avec l'auteur du commentaire ni avec la classe qui répond).
 *
 * @param array $forum Ligne spip_forum (cf filtre_afficher_forum_arbre())
 * @return int|null
 */
function classe_id_rubrique_forum($forum) {
	// Classe mémorisée à l'écriture du commentaire (forumv2, cf
	// formulaires/forumv2.php) : prime sur la classe actuelle de l'auteur.
	if ($id_classe = intval($forum['id_classe'] ?? 0)) {
		return $id_classe;
	}
	$id_rubrique = classe_id_rubrique_auteur($forum['id_auteur'] ?? 0);
	if ($id_rubrique) {
		return $id_rubrique;
	}
	if (($forum['objet'] ?? '') === 'article' && !empty($forum['id_objet'])) {
		$id_rubrique = (int) sql_getfetsel('id_rubrique', 'spip_articles', 'id_article=' . intval($forum['id_objet']));
		if ($id_rubrique && isset(thematique_classes_rangs()[$id_rubrique])) {
			return $id_rubrique;
		}
	}
	return null;
}

/**
 * Id de la rubrique racine de l'année scolaire active (cf choix_rubrique_admin2.html).
 *
 * @return int 0 si non trouvée
 */
function thematique_id_rubrique_annee_active() {
	return (int) sql_getfetsel(
		'id_rubrique',
		'spip_rubriques',
		'titre LIKE ' . sql_quote('%' . thematique_annee_scolaire() . '%') . ' AND id_parent=0'
	);
}

/**
 * Crée (si absente) la structure minimale de l'année scolaire active :
 * rubrique racine + deux sous-rubriques "Travail des classes" (mot-clé
 * travail_en_cours) et "Consignes" (mot-clé consignes) — titres exacts
 * requis par la synchro ENT (cf thematique_pipelines.php, recherche par
 * LIKE sur ces titres).
 *
 * Ne crée jamais "Ressources"/"Agora" : rubriques globales, réutilisées
 * d'année en année (cf xml/projet.html, résolues sans filtre d'année).
 *
 * @return int id de la rubrique "Consignes" (0 si échec) — c'est sous
 *   cette rubrique (type_objet consignes) que doivent vivre les articles
 *   jalons créés par genie/thematique_rentree_annee.php : c'est elle qui
 *   route vers noisettes/sidebar/consigne_pour_*.html (où vit le
 *   traitement spécifique est_jalon), pas "Travail des classes"
 *   (type_objet travail_en_cours).
 */
function thematique_assurer_structure_annee() {
	$annee = thematique_annee_scolaire();
	$id_racine = thematique_id_rubrique_annee_active();

	if (!$id_racine) {
		include_spip('inc/rubriques');
		// Format simple ("2026"), pas "2026-2027" : cohérent avec toutes les
		// rubriques années existantes sur les sites CCN (2018, 2019, ..., 2025).
		$titre_racine = (string) $annee;
		$id_racine = creer_rubrique_nommee($titre_racine, 0);
		if (!$id_racine) {
			spip_log(
				"thematique_assurer_structure_annee : échec de création de la rubrique racine '$titre_racine'",
				'thematique' . _LOG_ERREUR
			);
			return 0;
		}
		sql_updateq('spip_rubriques', ['statut' => 'publie'], 'id_rubrique=' . intval($id_racine));
		spip_log("thematique_assurer_structure_annee : rubrique racine '$titre_racine' créée (#$id_racine)", 'thematique');
	}

	$id_travail_classes = thematique_trouver_ou_creer_rubrique('Travail des classes', $id_racine);
	$id_consignes = thematique_trouver_ou_creer_rubrique('Consignes', $id_racine);

	include_spip('action/editer_liens');
	foreach (['travail_en_cours' => $id_travail_classes, 'consignes' => $id_consignes] as $titre_mot => $id_rub) {
		if (!$id_rub) {
			continue;
		}
		$id_mot = thematique_id_mot($titre_mot);
		if ($id_mot) {
			objet_associer(['mots' => intval($id_mot)], ['rubriques' => intval($id_rub)]);
		}
	}

	return $id_consignes ?: 0;
}

/**
 * Premier intervenant (au sens thematique_donner_role) trouvé sur la
 * branche "consignes" du projet dont fait partie $id_rubrique.
 *
 * Les profs sont eux aussi liés à leur projet sous « Consignes » : un compte
 * que l'ENT a identifié comme enseignant (spip_auteurs.ent_statut, cf
 * thematique_cioidc_profil_ent()) est écarté, sinon il recevait les jalons et
 * la fiche de l'intervenant.
 *
 * @param int $id_rubrique
 * @return int 0 si aucun intervenant trouvé
 */
function thematique_premier_intervenant($id_rubrique) {
	$id_mot_consignes = thematique_id_mot('consignes');
	if (!$id_mot_consignes) {
		return 0;
	}

	$ascendants = thematique_ascendants_rubrique($id_rubrique);
	$id_racine = $ascendants ? end($ascendants) : 0;
	if (!$id_racine) {
		return 0;
	}
	return intval(sql_getfetsel(
		'lien.id_auteur',
		[
			'spip_auteurs_liens AS lien',
			'spip_auteurs AS aut',
			'spip_rubriques AS rub',
			'spip_rubriques AS consignes',
			'spip_mots_liens AS ml',
		],
		[
			'aut.id_auteur=lien.id_auteur',
			'aut.ent_statut<>' . sql_quote('enseignant'),
			'lien.id_objet=rub.id_rubrique',
			"lien.objet='rubrique'",
			'consignes.id_rubrique=rub.id_parent',
			'consignes.id_parent=' . intval($id_racine),
			'ml.id_objet=consignes.id_rubrique',
			"ml.objet='rubrique'",
			'ml.id_mot=' . intval($id_mot_consignes),
		],
		'',
		'',
		'1'
	));
}

/**
 * Rubrique racine « Intervenants » : une fiche (article au mot-clé
 * intervenant) par intervenant, réutilisée d'une année sur l'autre — son
 * surtitre liste les années scolaires où il intervient (cf
 * thematique_annees_surtitre()). Hors des rubriques années : sa fiche n'est
 * ni réécrite à chaque rentrée, ni figée une fois l'année passée (cf
 * thematique_annee_article(), 0 pour cette rubrique).
 *
 * Retrouvée par son id mémorisé en meta, sinon par son titre à la racine.
 *
 * @param bool $creer la créer (publiée) si absente
 * @return int 0 si absente et non créée
 */
function thematique_id_rubrique_intervenants($creer = false) {
	static $id_rubrique = 0;
	if ($id_rubrique) {
		return $id_rubrique;
	}

	include_spip('inc/meta');
	$id = intval($GLOBALS['meta']['thematique_id_rubrique_intervenants'] ?? 0);
	if ($id && !sql_countsel('spip_rubriques', 'id_parent=0 AND id_rubrique=' . $id)) {
		$id = 0;
	}

	$titre = _T('thematique:rubrique_intervenants_titre');
	if (!$id) {
		$id = (int) sql_getfetsel(
			'id_rubrique',
			'spip_rubriques',
			'id_parent=0 AND titre=' . sql_quote($titre),
			'',
			'id_rubrique',
			'0,1'
		);
	}
	if (!$id && $creer) {
		include_spip('action/editer_rubrique');
		$id = (int) rubrique_inserer(0);
		if ($id) {
			rubrique_modifier($id, ['titre' => $titre]);
			sql_updateq('spip_rubriques', ['statut' => 'publie'], 'id_rubrique=' . $id);
			spip_log("thematique_id_rubrique_intervenants : rubrique racine créée (#$id)", 'thematique');
		}
	}
	if ($id && intval($GLOBALS['meta']['thematique_id_rubrique_intervenants'] ?? 0) !== $id) {
		ecrire_meta('thematique_id_rubrique_intervenants', $id);
	}

	return $id_rubrique = $id;
}

/**
 * Années scolaires listées dans le surtitre d'une fiche intervenant :
 * « 2024, 2026 », séparateur libre. Une année écrite « 2024-2025 » ou
 * « 2024/2025 » compte pour 2024 seulement (année de rentrée, comme les
 * rubriques années).
 *
 * @param string $surtitre
 * @return int[]
 */
function thematique_annees_surtitre($surtitre) {
	preg_match_all('/(\d{4})(?:\s*[-\/]\s*\d{4})?/', (string) $surtitre, $m);
	return array_values(array_unique(array_map('intval', $m[1])));
}

/**
 * Fiches intervenant de la rubrique « Intervenants », les plus récentes
 * d'abord.
 *
 * @param string[] $statuts
 * @param int $id_auteur restreindre aux fiches de cet auteur (0 = toutes)
 * @return array lignes id_article, surtitre, texte
 */
function thematique_fiches_intervenant($statuts = ['publie', 'prop', 'prepa'], $id_auteur = 0) {
	$id_rubrique = thematique_id_rubrique_intervenants();
	$id_mot = thematique_id_mot('intervenant');
	if (!$id_rubrique || !$id_mot) {
		return [];
	}

	$from = ['spip_articles AS a', 'spip_mots_liens AS ml'];
	$where = [
		'ml.id_objet=a.id_article',
		'ml.objet=' . sql_quote('article'),
		'ml.id_mot=' . intval($id_mot),
		'a.id_rubrique=' . intval($id_rubrique),
		sql_in('a.statut', $statuts),
	];
	if ($id_auteur) {
		$from[] = 'spip_auteurs_liens AS al';
		$where[] = 'al.id_objet=a.id_article';
		$where[] = 'al.objet=' . sql_quote('article');
		$where[] = 'al.id_auteur=' . intval($id_auteur);
	}

	return sql_allfetsel('a.id_article, a.surtitre, a.texte', $from, $where, '', 'a.id_article DESC');
}

/**
 * Fiche intervenant d'une année scolaire : celle dont le surtitre contient
 * cette année (la plus récente si plusieurs).
 *
 * @param int $annee
 * @param string[] $statuts
 * @return int 0 si aucune
 */
function thematique_id_fiche_intervenant_annee($annee, $statuts = ['publie', 'prop', 'prepa']) {
	foreach (thematique_fiches_intervenant($statuts) as $fiche) {
		if (in_array(intval($annee), thematique_annees_surtitre($fiche['surtitre']), true)) {
			return intval($fiche['id_article']);
		}
	}
	return 0;
}

/**
 * Ajoute une année au surtitre d'une fiche intervenant (sans doublon).
 *
 * @param int $id_article
 * @param int $annee
 */
function thematique_fiche_intervenant_ajouter_annee($id_article, $annee) {
	$surtitre = (string) sql_getfetsel('surtitre', 'spip_articles', 'id_article=' . intval($id_article));
	$annees = thematique_annees_surtitre($surtitre);
	if (in_array(intval($annee), $annees, true)) {
		return;
	}
	$annees[] = intval($annee);
	sort($annees);
	sql_updateq('spip_articles', ['surtitre' => implode(', ', $annees)], 'id_article=' . intval($id_article));
}

/**
 * Crée ou réutilise la fiche de l'intervenant de l'année scolaire active
 * dans la rubrique « Intervenants » (cf thematique_id_rubrique_intervenants()).
 * Appelée par le cron de rentrée (genie/thematique_rentree_annee.php), à la
 * connexion SSO d'un intervenant et par les migrations.
 *
 * - une fiche porte déjà l'année dans son surtitre : rien à faire, sauf la
 *   lier à l'intervenant si elle est sans auteur — ou, si elle est encore
 *   vierge et que l'intervenant a déjà une fiche d'une autre année, la mettre
 *   à la poubelle au profit de la sienne ;
 * - l'intervenant de l'année a déjà une fiche : on y ajoute l'année ;
 * - sinon on crée une fiche vierge pour l'année, sans auteur si aucun
 *   intervenant n'est encore lié au projet (le premier qui la complète en
 *   devient l'auteur, cf formulaires/public_publier_article.php).
 *
 * @return bool true si la fiche existe à la fin
 */
function thematique_creer_fiche_intervenant() {
	include_spip('action/editer_article');
	include_spip('action/editer_liens');

	$id_consignes = thematique_assurer_structure_annee();
	$id_rubrique = thematique_id_rubrique_intervenants(true);
	$id_mot = thematique_id_mot('intervenant');
	if (!$id_rubrique || !$id_mot) {
		spip_log(
			'thematique_creer_fiche_intervenant : rubrique Intervenants ou mot-clé intervenant manquant',
			'thematique' . _LOG_ERREUR
		);
		return false;
	}

	$annee = thematique_annee_scolaire();
	$id_auteur = $id_consignes ? (int) thematique_premier_intervenant($id_consignes) : 0;
	$fiches_auteur = $id_auteur ? thematique_fiches_intervenant(['publie', 'prop', 'prepa'], $id_auteur) : [];

	$id_fiche = thematique_id_fiche_intervenant_annee($annee);
	if ($id_fiche) {
		if (!$id_auteur || sql_countsel('spip_auteurs_liens', "objet='article' AND id_objet=$id_fiche")) {
			return true;
		}
		$fiche_vierge = trim((string) sql_getfetsel('texte', 'spip_articles', 'id_article=' . $id_fiche))
			=== _T('thematique:fiche_intervenant_texte_a_completer');
		if (!$fiches_auteur || !$fiche_vierge) {
			objet_associer(['auteurs' => $id_auteur], ['articles' => $id_fiche]);
			return true;
		}
		// Fiche vierge créée avant que l'intervenant ne soit lié au projet :
		// il réutilise la sienne.
		sql_updateq('spip_articles', ['statut' => 'poubelle'], 'id_article=' . $id_fiche);
		spip_log(
			"thematique_creer_fiche_intervenant : fiche vierge #$id_fiche remplacée par celle de l'auteur #$id_auteur",
			'thematique'
		);
	}

	if ($fiches_auteur) {
		thematique_fiche_intervenant_ajouter_annee(intval($fiches_auteur[0]['id_article']), $annee);
		return true;
	}

	// article_inserer() lie _request('id_auteur') s'il est défini, sinon
	// l'auteur en session (cf thematique_creer_article_mot_cle_si_absent()).
	$id_auteur_request = _request('id_auteur');
	set_request('id_auteur', $id_auteur);
	$id_article = article_inserer($id_rubrique, [
		'titre' => _T('thematique:fiche_intervenant_titre'),
		'surtitre' => (string) $annee,
		'texte' => _T('thematique:fiche_intervenant_texte_a_completer'),
		'date' => $annee . '-09-01 00:00:00',
		'statut' => 'prop',
	]);
	set_request('id_auteur', $id_auteur_request);
	if (!$id_article) {
		return false;
	}

	objet_associer(['mots' => intval($id_mot)], ['articles' => $id_article]);
	return true;
}

/**
 * Crée les articles jalons "Cap sur l'année" et "La Rencontre" s'ils sont
 * absents, assignés au premier intervenant du projet (lien complété s'ils
 * existent déjà sans lui). Appelée par le cron de rentrée
 * (genie/thematique_rentree_annee.php) et à la connexion SSO d'un
 * intervenant.
 *
 * @param int $id_rubrique Rubrique « Consignes » de l'année
 * @param int $annee       Année de la rentrée
 * @return bool true si tous les jalons existent à la fin
 */
function thematique_creer_jalons(int $id_rubrique, int $annee): bool {
	$id_intervenant = thematique_premier_intervenant($id_rubrique);

	$jalons = [
		'cap-sur-l-annee' => [
			'titre' => _T('thematique:cap_sur_annee'),
			'texte' => '',
			'date' => $annee . '-09-15 00:00:00',
		],
		'la-rencontre' => [
			'titre' => _T('thematique:la_rencontre'),
			'texte' => '',
			'date' => ($annee + 1) . '-06-15 00:00:00',
		],
	];

	$ok = true;
	foreach ($jalons as $mot => $infos) {
		if (!thematique_creer_article_mot_cle_si_absent($id_rubrique, $mot, $infos, $id_intervenant)) {
			$ok = false;
		}
	}

	return $ok;
}

/**
 * Migration 3.4.9 : les jalons étaient créés avec un texte par défaut, ils le
 * sont désormais vides (message de repli affiché par
 * noisettes/sidebar/onglet_description_jalon.html). On vide ceux encore
 * porteurs de l'ancien texte, sinon il resterait affiché à la place du
 * message de repli et le bouton Publier apparaîtrait sur un jalon vide.
 */
function thematique_vider_texte_jalons_par_defaut() {
	sql_updateq(
		'spip_articles',
		['texte' => ''],
		'texte=' . sql_quote(_T('thematique:jalon_texte_a_completer_ancien'))
	);
}

/**
 * Migration 3.4.8 : les fiches intervenant (une par année, dans la rubrique
 * projet de chaque année) passent dans la rubrique « Intervenants », une par
 * intervenant, avec ses années en surtitre. Pour un intervenant qui en a
 * plusieurs, on garde la plus récente (les autres vont à la poubelle) ; les
 * fiches sans auteur sont déplacées telles quelles.
 */
function thematique_migrer_fiches_intervenant() {
	include_spip('action/editer_liens');

	$id_rubrique = thematique_id_rubrique_intervenants(true);
	$id_mot = thematique_id_mot('intervenant');
	if (!$id_rubrique || !$id_mot) {
		return;
	}

	$fiches = sql_allfetsel(
		'a.id_article, a.id_rubrique',
		['spip_articles AS a', 'spip_mots_liens AS ml'],
		[
			'ml.id_objet=a.id_article',
			'ml.objet=' . sql_quote('article'),
			'ml.id_mot=' . intval($id_mot),
			'a.id_rubrique!=' . intval($id_rubrique),
			sql_in('a.statut', ['publie', 'prop', 'prepa']),
		]
	);

	// Regroupement par auteur, fiche de l'année la plus récente en tête
	$par_auteur = [];
	foreach ($fiches as $fiche) {
		$annee = thematique_annee_rubrique(intval($fiche['id_rubrique']));
		$id_auteur = (int) sql_getfetsel(
			'id_auteur',
			'spip_auteurs_liens',
			"objet='article' AND id_objet=" . intval($fiche['id_article'])
		);
		$cle = $id_auteur ?: 'sans_auteur_' . $fiche['id_article'];
		$par_auteur[$cle][$annee] = intval($fiche['id_article']);
	}

	foreach ($par_auteur as $annees) {
		krsort($annees);
		$id_garde = reset($annees);
		$liste = array_filter(array_keys($annees));
		sort($liste);
		sql_updateq(
			'spip_articles',
			['id_rubrique' => $id_rubrique, 'surtitre' => implode(', ', $liste)],
			'id_article=' . $id_garde
		);
		foreach ($annees as $id_article) {
			if ($id_article !== $id_garde) {
				sql_updateq('spip_articles', ['statut' => 'poubelle'], 'id_article=' . $id_article);
			}
		}
	}

	include_spip('inc/rubriques');
	calculer_rubriques();
}

/**
 * Rubrique du projet de l'année active (unique sous-rubrique de « Consignes »,
 * celle de l'intervenant de l'année), sans dépendre de l'auteur connecté
 * contrairement à thematique_id_rubrique_mission().
 *
 * Appelée comme filtre : `#VAL|thematique_id_rubrique_projet`
 *
 * @param mixed $_ Valeur ignorée (permet l'appel comme filtre)
 * @return int 0 si absente
 */
function thematique_id_rubrique_projet($_ = null) {
	static $id_projet = null;
	if ($id_projet === null) {
		$id_consignes = thematique_id_rubrique_enfant_a_mot(thematique_id_rubrique_annee_active(), 'consignes');
		$id_projet = $id_consignes
			? (int) sql_getfetsel(
				'id_rubrique',
				'spip_rubriques',
				'id_parent=' . intval($id_consignes),
				'',
				'id_rubrique',
				'0,1'
			)
			: 0;
	}
	return $id_projet;
}

/**
 * URL d'une popup chargée en ajax (mode=ajax-detail), encodée en JSON pour
 * json/projet.html — remplace la répétition de
 * `#URL_PAGE{page, ...}|html_entity_decode|json_encode` pour chaque popup.
 *
 * Appelée comme filtre :
 * `[(#VAL{rubrique}|thematique_url_popup{ressources, #GET{id_rubrique}})]`
 *
 * @param string $page squelette de la popup (article, rubrique, publier)
 * @param string $type_objet type_objet passé à la popup ('' = aucun)
 * @param int|string|null $id_rubrique rubrique ciblée (null = aucune)
 * @return string URL relative, encodée en JSON
 */
function thematique_url_popup($page, $type_objet = '', $id_rubrique = null) {
	$args = [];
	if ($id_rubrique !== null) {
		$args['id_rubrique'] = intval($id_rubrique);
	}
	$args['mode'] = 'ajax-detail';
	if ($type_objet !== '') {
		$args['type_objet'] = $type_objet;
	}

	return json_encode(generer_url_public($page, $args, true));
}

/**
 * Fiche intervenant ouverte en popup (page=article, type_objet=intervenant),
 * si le visiteur peut la voir : publiée, ou non publiée pour un admin ou un
 * intervenant (même règle que les badges des jalons, cf
 * main.js:updateBadgeJalon).
 *
 * Appelée comme filtre : `#ENV{id_article}|thematique_id_fiche_intervenant`
 *
 * @param int $id_article
 * @return int 0 si l'article n'est pas une fiche intervenant ou n'est pas visible
 */
function thematique_id_fiche_intervenant($id_article) {
	$id_article = intval($id_article);
	if (!$id_article || !thematique_article_est_fiche_intervenant($id_article)) {
		return 0;
	}

	include_spip('inc/session');
	$statuts = in_array(session_get('role'), ['admin', 'intervenant'], true)
		? ['publie', 'prop', 'prepa']
		: ['publie'];

	return sql_countsel('spip_articles', 'id_article=' . $id_article . ' AND ' . sql_in('statut', $statuts))
		? $id_article
		: 0;
}

/**
 * Fiche intervenant (tous statuts) de l'année scolaire active, cible de
 * l'icône de l'intervenant dans le pied de page (noisettes/menu_classes.html).
 *
 * @param mixed $_ Valeur ignorée (permet l'appel comme filtre)
 * @return int 0 si aucune
 */
function thematique_id_fiche_intervenant_annee_active($_ = null) {
	return thematique_id_fiche_intervenant_annee(thematique_annee_scolaire());
}

/**
 * Un article est-il une fiche intervenant (mot-clé intervenant) ? Mis en
 * cache mémoire par requête.
 *
 * @param int $id_article
 * @return bool
 */
function thematique_article_est_fiche_intervenant($id_article) {
	static $cache = [];
	$id_article = intval($id_article);
	if (!isset($cache[$id_article])) {
		$id_mot = thematique_id_mot('intervenant');
		$cache[$id_article] = $id_article && $id_mot && sql_countsel(
			'spip_mots_liens',
			'objet=' . sql_quote('article') . ' AND id_objet=' . $id_article . ' AND id_mot=' . intval($id_mot)
		);
	}
	return $cache[$id_article];
}

/**
 * Intervenant "de l'année" : auteur de la fiche intervenant dont le surtitre
 * contient l'année scolaire active (cf thematique_id_fiche_intervenant_annee()).
 * À défaut, premier intervenant trouvé (au sens
 * thematique_premier_intervenant) sur la rubrique racine nommée par
 * l'année scolaire active. Repli sur la première rubrique taguée
 * travail_en_cours si aucune rubrique racine n'est nommée par l'année
 * (mêmes rubriques que celles utilisées par noisettes/menu_classes.html
 * pour lister les classes). Mis en cache mémoire par requête.
 *
 * @param mixed $_ Valeur ignorée (permet l'appel comme filtre)
 * @return int 0 si aucun intervenant trouvé
 */
function thematique_intervenant_annee($_ = null) {
	static $cache = null;
	if ($cache !== null) {
		return $cache;
	}

	$id_fiche = thematique_id_fiche_intervenant_annee(thematique_annee_scolaire());
	$id_auteur_fiche = $id_fiche
		? (int) sql_getfetsel(
			'id_auteur',
			'spip_auteurs_liens',
			"objet='article' AND id_objet=" . $id_fiche,
			'',
			'id_auteur',
			'0,1'
		)
		: 0;
	if ($id_auteur_fiche) {
		return $cache = $id_auteur_fiche;
	}

	$id_rubrique_annee = sql_getfetsel(
		'id_rubrique',
		'spip_rubriques',
		'id_parent=0 AND titre LIKE ' . sql_quote('%' . thematique_annee_scolaire() . '%')
	);

	if ($id_rubrique_annee) {
		return $cache = (int) thematique_premier_intervenant((int) $id_rubrique_annee);
	}

	$id_rubrique_travail = (int) thematique_id_rubrique_a_mot('travail_en_cours');

	return $cache = $id_rubrique_travail
		? (int) thematique_premier_intervenant($id_rubrique_travail)
		: 0;
}

/**
 * Première rubrique enfant de $id_parent taguée du mot-clé $titre_mot.
 *
 * @param int $id_parent
 * @param string $titre_mot
 * @param string $orderby
 * @return int 0 si non trouvée
 */
function thematique_id_rubrique_enfant_a_mot($id_parent, $titre_mot, $orderby = '') {
	if (!$id_parent) {
		return 0;
	}
	$id_mot = thematique_id_mot($titre_mot);
	if (!$id_mot) {
		return 0;
	}

	// Alias (r/ml) obligatoires, cf thematique_classes_rangs().
	return (int) sql_getfetsel(
		'r.id_rubrique',
		['spip_rubriques AS r', 'spip_mots_liens AS ml'],
		[
			'ml.id_objet=r.id_rubrique',
			'ml.objet=' . sql_quote('rubrique'),
			'ml.id_mot=' . intval($id_mot),
			'r.id_parent=' . intval($id_parent),
		],
		'',
		$orderby,
		'0,1'
	);
}

/**
 * Première rubrique (au sens id_rubrique croissant, toutes profondeurs)
 * portant un mot-clé donné, mise en cache mémoire par requête.
 *
 * Remplace squelettes/modeles/rub_mot_clef.html (BOUCLE RUBRIQUES non
 * cachée, relancée à chaque #MODELE{rub_mot_clef}{titre_mot}) : même
 * requête (pas de restriction id_parent=0).
 *
 * @param string $titre_mot
 * @return int 0 si non trouvée
 */
function thematique_id_rubrique_a_mot($titre_mot) {
	static $cache = [];

	if (array_key_exists($titre_mot, $cache)) {
		return $cache[$titre_mot];
	}

	include_spip('base/abstract_sql');
	$id_mot = thematique_id_mot($titre_mot);
	if (!$id_mot) {
		return $cache[$titre_mot] = 0;
	}

	return $cache[$titre_mot] = (int) sql_getfetsel(
		'r.id_rubrique',
		['spip_rubriques AS r', 'spip_mots_liens AS ml'],
		['ml.id_objet=r.id_rubrique', 'ml.objet=' . sql_quote('rubrique'), 'ml.id_mot=' . intval($id_mot)],
		'',
		'r.id_rubrique',
		'0,1'
	);
}

/**
 * Nom affiché pour l'auteur d'un commentaire (forumv2) : prénom+nom réel de
 * la personne (spip_auteurs.nom_complet, cf thematique_cioidc_nom_complet)
 * suivi du rôle/classe/collège (spip_auteurs.nom, cf
 * thematique_cioidc_nom_affiche) — pour identifier l'individu qui commente,
 * contrairement aux missions/publications qui n'affichent que classe et
 * collège (#NOM seul, sans nom_complet) (spec finale : "on
 * commente en tant qu'individu, on publie en tant que classe").
 *
 * nom_complet est vide pour un compte non passé par le SSO CIOIDC (ex.
 * webmestre créé manuellement) : repli sur nom seul dans ce cas.
 *
 * @param int $id_auteur
 * @return string
 */
function thematique_nom_auteur_commentaire($id_auteur) {
	static $cache = [];

	$id_auteur = intval($id_auteur);
	if (!$id_auteur) {
		return '';
	}
	if (array_key_exists($id_auteur, $cache)) {
		return $cache[$id_auteur];
	}

	$auteur = sql_fetsel('nom, nom_complet', 'spip_auteurs', 'id_auteur=' . $id_auteur);
	if (!$auteur) {
		return $cache[$id_auteur] = '';
	}

	return $cache[$id_auteur] = thematique_formater_nom_commentaire($auteur['nom'] ?? '', $auteur['nom_complet'] ?? '');
}

/**
 * Format du nom d'auteur d'un commentaire (sans le rôle Enseignant/Élève) à partir des champs nom et
 * nom_complet de spip_auteurs — partagé par
 * thematique_nom_auteur_commentaire() et l'arbre des commentaires forumv2
 * (une seule requête jointe, sans passer par la fonction ci-dessus).
 *
 * @param string $nom
 * @param string $nom_complet
 * @return string
 */
function thematique_formater_nom_commentaire($nom, $nom_complet) {
	$nom = trim((string) $nom);
	$nom_complet = trim((string) $nom_complet);
	// Rôle Enseignant/Élève (cf thematique_cioidc_role_affiche) non affiché
	// dans un commentaire : seuls la classe et le collège suivent le nom.
	foreach (['Enseignant', _T('thematique:cioidc_role_eleve'), 'Eleve'] as $role) {
		if ($nom === $role) {
			$nom = '';
			break;
		}
		if (str_starts_with($nom, $role . ' - ')) {
			$nom = substr($nom, strlen($role . ' - '));
			break;
		}
	}
	if ($nom_complet === '') {
		return $nom;
	}
	if ($nom === '') {
		return $nom_complet;
	}
	// Un intervenant a déjà son prénom+nom en tête de nom (cf
	// thematique_cioidc_nom_affiche) : prénom+nom seul, sans le suffixe
	// " - Intervenant".
	if (str_starts_with($nom, $nom_complet)) {
		return $nom_complet;
	}

	return $nom_complet . ' - ' . $nom;
}

/**
 * Nom public d'un auteur (front et mails) : spip_auteurs.nom, sauf pour un
 * intervenant, dont on n'affiche que "Prénom NOM" (nom_complet) — que son nom
 * vaille "Prénom NOM - Intervenant" (cf thematique_cioidc_nom_affiche) ou
 * encore l'ancien "Intervenant" seul, d'avant l'ajout du prénom+nom. Le champ
 * nom n'est pas modifié : il est réécrit à chaque connexion SSO et sert à
 * distinguer les comptes dans le back-office.
 * Les profs gardent "rôle - classe - collège".
 *
 * @param int $id_auteur
 * @return string
 */
function thematique_nom_public_auteur($id_auteur) {
	static $cache = [];

	$id_auteur = intval($id_auteur);
	if (!$id_auteur) {
		return '';
	}
	if (array_key_exists($id_auteur, $cache)) {
		return $cache[$id_auteur];
	}

	$auteur = sql_fetsel('nom, nom_complet', 'spip_auteurs', 'id_auteur=' . $id_auteur);
	if (!$auteur) {
		return $cache[$id_auteur] = '';
	}

	$nom = trim($auteur['nom'] ?? '');
	$nom_complet = trim($auteur['nom_complet'] ?? '');
	if ($nom_complet !== '' && (str_starts_with($nom, $nom_complet) || thematique_donner_role(
		$id_auteur
	) === 'intervenant')) {
		return $cache[$id_auteur] = $nom_complet;
	}

	return $cache[$id_auteur] = $nom;
}

/**
 * Prénom NOM d'un auteur, tel que saisi dans sa fiche (spip_auteurs.nom_complet,
 * renseigné à la connexion SSO, cf thematique_cioidc_nom_complet) — pour
 * « Publié par » des ressources. Repli sur le nom public (cf
 * thematique_nom_public_auteur) si nom_complet est vide (compte créé à la
 * main, sans SSO). Mis en cache mémoire par requête.
 *
 * @param int $id_auteur
 * @return string
 */
function thematique_prenom_nom_auteur($id_auteur) {
	static $cache = [];

	$id_auteur = intval($id_auteur);
	if (!$id_auteur) {
		return '';
	}
	if (!array_key_exists($id_auteur, $cache)) {
		$nom_complet = trim((string) sql_getfetsel('nom_complet', 'spip_auteurs', 'id_auteur=' . $id_auteur));
		$cache[$id_auteur] = $nom_complet !== '' ? $nom_complet : thematique_nom_public_auteur($id_auteur);
	}
	return $cache[$id_auteur];
}

/**
 * Noms publics (cf thematique_nom_public_auteur) des auteurs d'un article,
 * séparés par une virgule — remplace #LESAUTEURS|textebrut dans les mails
 * de notification.
 *
 * @param int $id_article
 * @return string
 */
function thematique_noms_publics_auteurs_article($id_article) {
	$id_article = intval($id_article);
	if (!$id_article) {
		return '';
	}

	$ids = sql_allfetsel(
		'id_auteur',
		'spip_auteurs_liens',
		'objet=' . sql_quote('article') . ' AND id_objet=' . $id_article
	);
	$noms = array_filter(array_map(fn ($ligne) => thematique_nom_public_auteur($ligne['id_auteur']), $ids));

	return implode(', ', $noms);
}

/**
 * Un article est-il un jalon du projet (cap-sur-l-annee / la-rencontre,
 * cf genie/thematique_rentree_annee.php) — mêmes mots-clés que
 * header_sidebar.html (BOUCLE_test_jalon_header), mis en cache mémoire par
 * requête. Sert notamment à ouvrir l'édition des jalons à tout intervenant, pas seulement à l'unique auteur assigné à la création par
 * le cron ou aux admins.
 *
 * @param int $id_article
 * @return bool
 */
function thematique_article_est_jalon($id_article) {
	static $cache = [];
	$id_article = intval($id_article);
	if (!$id_article) {
		return false;
	}
	if (isset($cache[$id_article])) {
		return $cache[$id_article];
	}

	$mot = sql_getfetsel(
		'mots.titre',
		'spip_mots_liens AS liens INNER JOIN spip_mots AS mots ON liens.id_mot=mots.id_mot',
		'liens.objet=' . sql_quote('article')
			. ' AND liens.id_objet=' . $id_article
			. ' AND mots.titre IN (' . sql_quote('cap-sur-l-annee') . ',' . sql_quote('la-rencontre') . ')'
	);

	return $cache[$id_article] = (bool) $mot;
}

/**
 * Article jalon (cap-sur-l-annee / la-rencontre) de l'année scolaire active
 * portant un mot-clé donné, sous la forme "id|statut" (ou "0|" si absent) —
 * mis en cache mémoire par requête.
 *
 * Scopé au sous-arbre de la rubrique racine de l'année active (via
 * id_secteur, champ SPIP natif qui vaut l'id de la rubrique de tête de
 * branche pour toute rubrique/article qu'elle contient, quelle que soit sa
 * profondeur) : genie/thematique_rentree_annee.php crée l'article jalon
 * sous "Consignes", mais celui-ci est ensuite assigné à un intervenant
 * ("C'est ensuite à lui de les compléter et de les publier", cf ce
 * fichier) qui peut le déplacer dans sa propre rubrique de travail — un
 * scope limité à "Consignes" en id_rubrique direct le perdrait dès qu'il
 * est déplacé. id_secteur reste correct dans tous les cas puisqu'il ne
 * change pas tant que l'article demeure dans le sous-arbre de l'année.
 * Plusieurs années peuvent avoir chacune leur propre "Cap sur l'année" en
 * base simultanément. Avant ce scope, la requête ne filtrait que par
 * mot-clé et prenait le plus petit id_article toutes années confondues :
 * le badge restait figé sur l'article jalon de la toute première année
 * traitée par le cron, quelle que soit l'année sélectionnée par le visiteur
 * (cookie/GET, cf thematique_annee_scolaire()).
 *
 * Remplace à l'origine squelettes/modeles/art_mot_clef.html (BOUCLE
 * ARTICLES non cachée, relancée à chaque #MODELE{art_mot_clef}{titre_mot}),
 * qui avait le même défaut de scope. Même format de sortie (cf
 * squelettes/js/main.js, qui fait un split('|') dessus).
 *
 * @param string $titre_mot
 * @return string
 */
function thematique_article_a_mot($titre_mot) {
	static $cache = [];

	if (array_key_exists($titre_mot, $cache)) {
		return $cache[$titre_mot];
	}

	include_spip('base/abstract_sql');
	$id_mot = thematique_id_mot($titre_mot);
	if (!$id_mot) {
		return $cache[$titre_mot] = '0|';
	}

	$id_rubrique_annee = thematique_id_rubrique_annee_active();
	if (!$id_rubrique_annee) {
		return $cache[$titre_mot] = '0|';
	}

	$article = sql_fetsel(
		'a.id_article, a.statut',
		['spip_articles AS a', 'spip_mots_liens AS ml'],
		[
			'ml.id_objet=a.id_article',
			'ml.objet=' . sql_quote('article'),
			'ml.id_mot=' . intval($id_mot),
			'a.id_secteur=' . intval($id_rubrique_annee),
		],
		'',
		'a.id_article',
		'0,1'
	);

	return $cache[$titre_mot] = $article ? ($article['id_article'] . '|' . $article['statut']) : '0|';
}

/**
 * Rubrique "classe en cours de travail" par défaut pour l'année active :
 * repli pour idRubriqueUser quand l'utilisateur n'a pas de rubrique
 * sélectionnée (cf choix_rubrique_admin2.html, ex BOUCLE_filtreTravailEnCours).
 *
 * @return int 0 si non trouvée
 */
function thematique_id_rubrique_travail_en_cours() {
	return thematique_id_rubrique_enfant_a_mot(thematique_id_rubrique_annee_active(), 'travail_en_cours', 'r.date');
}

/**
 * Mémorise en session la rubrique "courante" de l'utilisateur (utilisée pour
 * surligner la classe active dans le menu, cf rubrique.html) : la rubrique
 * explicitement sélectionnée ($restreint), sinon la classe en cours de
 * travail par défaut de l'année active.
 *
 * @param int|string $restreint
 * @return int la valeur mémorisée
 */
function thematique_set_id_rubrique_user($restreint) {
	include_spip('inc/session');
	$id_rubrique_user = $restreint ? intval($restreint) : thematique_id_rubrique_travail_en_cours();
	session_set('idRubriqueUser', $id_rubrique_user);
	return $id_rubrique_user;
}

/**
 * Rubrique de l'intervenant sous "Consignes", pour l'année active. Sert de
 * repli pour créer une mission quand l'utilisateur (ex: webmaster) n'a pas
 * de rubrique restreinte (cf choix_rubrique_admin2.html).
 *
 * @return int 0 si non trouvée
 */
function thematique_id_rubrique_mission() {
	static $id_rubrique_mission = null;
	if ($id_rubrique_mission !== null) {
		return $id_rubrique_mission;
	}

	$id_consignes = thematique_id_rubrique_enfant_a_mot(thematique_id_rubrique_annee_active(), 'consignes');
	if (!$id_consignes) {
		return $id_rubrique_mission = 0;
	}

	// D'abord le projet de l'auteur connecté (rubrique sous « Consignes » à laquelle le
	// SSO le lie) : sans rubrique restreinte (CCN.idRestreint vaut 0 dès qu'il est lié
	// à plus de deux rubriques de l'année), un intervenant se voyait proposer le
	// premier projet venu, celui d'un autre, et la publication était refusée (« Accès
	// interdit », cf thematique_auteur_peut_creer_dans_rubrique).
	include_spip('inc/session');
	$id_auteur = intval(session_get('id_auteur'));
	$id_projet = $id_auteur ? (int) sql_getfetsel(
		'r.id_rubrique',
		'spip_rubriques AS r JOIN spip_auteurs_liens AS l ON l.id_objet=r.id_rubrique AND l.objet=' . sql_quote('rubrique'),
		['r.id_parent=' . intval($id_consignes), 'l.id_auteur=' . $id_auteur],
		'',
		'r.id_rubrique',
		'1'
	) : 0;

	// Sinon (admin, webmestre : pas de projet à eux) la première sous-rubrique.
	$id_rubrique_mission = $id_projet
		?: (int) sql_getfetsel('id_rubrique', 'spip_rubriques', 'id_parent=' . intval($id_consignes), '', 'id_rubrique', '1');

	return $id_rubrique_mission;
}

/**
 * Crée le projet d'un intervenant lié directement à la rubrique « Consignes » de
 * l'année, sans projet en dessous : cas d'un compte hors SSO, rattaché à la main
 * dans /ecrire. Le SSO crée ce projet à la connexion (cf
 * thematique_cioidc_resoudre_liens_rubriques) ; sans lui, ses missions
 * partaient dans le projet d'un autre intervenant (cf thematique_id_rubrique_mission).
 * Sous-rubrique au nom de l'auteur, publiée, et lien de l'auteur vers elle.
 *
 * @param int $id_auteur
 * @return int id du projet créé ou retrouvé, 0 si rien à faire
 */
function thematique_assurer_projet_intervenant($id_auteur) {
	$id_auteur = intval($id_auteur);
	$id_consignes = thematique_id_rubrique_enfant_a_mot(thematique_id_rubrique_annee_active(), 'consignes');
	if (!$id_auteur || !$id_consignes) {
		return 0;
	}
	$liens = array_map('intval', array_column(sql_allfetsel(
		'id_objet',
		'spip_auteurs_liens',
		['id_auteur=' . $id_auteur, "objet='rubrique'"]
	), 'id_objet'));
	if (!in_array($id_consignes, $liens, true)
		|| ($liens && sql_countsel('spip_rubriques', ['id_parent=' . $id_consignes, sql_in('id_rubrique', $liens)]))
	) {
		return 0;
	}

	// « / » retiré : creer_rubrique_nommee() y voit une arborescence.
	$nom = trim(str_replace('/', ' ', (string) sql_getfetsel('nom', 'spip_auteurs', 'id_auteur=' . $id_auteur)));
	if ($nom === '') {
		return 0;
	}
	include_spip('inc/rubriques');
	include_spip('action/editer_liens');
	$id_projet = intval(creer_rubrique_nommee($nom, $id_consignes));
	if ($id_projet) {
		sql_updateq('spip_rubriques', ['statut' => 'publie'], 'id_rubrique=' . $id_projet);
		objet_associer(['id_auteur' => $id_auteur], ['rubrique' => $id_projet]);
		spip_log(
			"projet intervenant auteur #$id_auteur : rubrique #$id_projet « $nom » sous Consignes #$id_consignes",
			'thematique'
		);
	}
	return $id_projet;
}

/**
 * Une nouvelle mission ne peut être créée que sous la rubrique "Consignes"
 * de l'année active (une rubrique restreinte d'une année
 * passée, ex. "2018/Travail des classes", faisait publier les missions
 * d'un intervenant en 2018).
 *
 * @param int|string $id_rubrique
 * @return bool
 */
function thematique_rubrique_mission_valide($id_rubrique) {
	$id_rubrique = intval($id_rubrique);
	$id_annee_active = thematique_id_rubrique_annee_active();
	if (!$id_rubrique || !$id_annee_active) {
		return false;
	}
	$id_secteur = (int) sql_getfetsel('id_secteur', 'spip_rubriques', 'id_rubrique=' . $id_rubrique);
	return $id_secteur === $id_annee_active && thematique_hierarchie_a_mot($id_rubrique, 'consignes');
}

/**
 * Rubrique cible du bouton "Une nouvelle mission" : la rubrique restreinte
 * si une mission peut y être créée, sinon le projet de l'auteur sous
 * "Consignes" (thematique_id_rubrique_mission()). La rubrique restreinte
 * d'un admin est la dernière choisie via ?rub= (cf thematique_admin_scope) :
 * souvent une classe, refusée à l'envoi par thematique_rubrique_mission_valide()
 * avec un message d'année trompeur.
 *
 * @param int|string|null $id_restreint
 * @return int
 */
function thematique_rubrique_mission_cible($id_restreint) {
	return thematique_rubrique_mission_valide($id_restreint)
		? intval($id_restreint)
		: thematique_id_rubrique_mission();
}

/**
 * Indique si au moins une mission (article) existe dans la rubrique
 * "Consignes" de l'année active (cf thematique_id_rubrique_mission()).
 * Aucun repli sur une année antérieure — même principe que
 * thematique_a_classes_annee() : sert à masquer le bloc "Missions" du menu
 * bas (menu_consignes.html) tant que l'année scolaire n'a pas de mission,
 * plutôt que d'afficher un titre vide.
 *
 * @return bool
 */
function thematique_a_missions_annee() {
	static $a_missions = null;
	if ($a_missions !== null) {
		return $a_missions;
	}

	$id_rubrique = thematique_id_rubrique_mission();
	if (!$id_rubrique) {
		return $a_missions = false;
	}

	// Ne compter que les missions publiées, cohérent avec le
	// {statut=publie} de la BOUCLE_consignes de menu_consignes.html — sinon
	// le bloc "Missions" pouvait s'afficher (titre + 0 icône) pour une
	// rubrique ne contenant que des articles en poubelle/prop.
	return $a_missions = (bool) sql_getfetsel(
		'id_article',
		'spip_articles',
		'id_rubrique=' . intval($id_rubrique) . " AND statut='publie'"
	);
}

/**
 * Est-ce que le menu "Publier > Une nouvelle mission" doit être proposé à
 * l'utilisateur connecté : admin, ou intervenant (dépendre en
 * plus de #SESSION{admin}>0, càd d'une rubrique en admin restreint dans
 * spip_auteurs_liens, privait de ce bouton les intervenants sans un tel
 * lien, alors que le rôle seul suffit à déterminer la rubrique cible : cf
 * le repli sur thematique_id_rubrique_mission() dans
 * choix_rubrique_admin2.html quand CCN.idRestreint est vide).
 *
 * @return string 'oui'|'non'
 */
function thematique_voir_mission() {
	include_spip('inc/session');
	$role = session_get('role');
	$statut = session_get('statut');

	if (in_array($role, ['admin', 'intervenant'], true)) {
		return 'oui';
	}
	// Mais pas pour un prof : hors SSO, un compte prof créé à la main est
	// typiquement admin restreint de sa rubrique de classe (0minirezo) et
	// voyait "Une nouvelle mission" alors que son rôle est "prof". Seul un
	// vrai webmestre rattaché à une classe garde le bouton.
	if ($statut === '0minirezo' && ($role !== 'prof' || session_get('webmestre') === 'oui')) {
		return 'oui';
	}
	return 'non';
}

/**
 * Rendu HTML d'un texte de commentaire forumv2.
 *
 * Les commentaires sont lus en SQL brut (filtre_afficher_forum_arbre()) et non
 * via une boucle FORUMS : le safehtml() que le plugin forum applique d'office
 * à #TEXTE ne joue donc pas. Il doit être appelé ici, en PHP, sur la sortie de
 * propre() : un |safehtml posé dans le squelette ne verrait pas les <script>,
 * que propre() met de côté et ne rétablit qu'en fin de chaîne de filtres.
 *
 * @param string|null $texte Texte brut du commentaire
 * @return string HTML sécurisé
 */
function thematique_texte_forum($texte) {
	include_spip('inc/texte');
	return safehtml(propre((string) $texte));
}

/**
 * Filtre |afficher_forum_arbre : commentaires (forumv2) d'un article en arbre
 * parent/réponses, avec nom formaté de leur auteur.
 *
 * @param int|string $id_article Article dont on affiche les commentaires
 * @return string HTML de l'arbre des commentaires publiés
 */
function filtre_afficher_forum_arbre($id_article) {
	include_spip('inc/session');
	$forums = sql_allfetsel(
		'f.*, a.nom AS auteur_nom, a.nom_complet AS auteur_nom_complet',
		'spip_forum AS f
			LEFT JOIN spip_auteurs AS a
			ON f.id_auteur = a.id_auteur',
		"f.objet='article'
			AND f.id_objet=" . intval($id_article) . '
			AND f.statut=' . sql_quote('publie'),
		'',
		'f.date_heure DESC'
	);
	if (!$forums) {
		return _T('thematique:aucun_commentaire');
	}
	$id_forum_recent = null;
	if ($val = session_get('forum_commentaire_succes')) {
		$id_forum_recent = intval($val);
		session_set('forum_commentaire_succes', ''); // on "consomme" le flag
	}
	// Index des commentaires par parent
	$parents = [];
	foreach ($forums as $forum) {
		// Même format que thematique_nom_auteur_commentaire().
		// id_auteur=0 (ou auteur SPIP supprimé depuis) : la jointure ne
		// renvoie rien, on garde le nom saisi à la publication (f.auteur,
		// déjà présent via 'f.*') plutôt que de l'écraser par une chaîne vide.
		$nom_formate = thematique_formater_nom_commentaire($forum['auteur_nom'] ?? '', $forum['auteur_nom_complet'] ?? '');
		if ($nom_formate !== '') {
			$forum['auteur'] = $nom_formate;
		}

		$parents[$forum['id_parent']][] = $forum;
	}
	// Construction récursive de l'arbre à partir de la racine
	$arbre = forum_construire_arbre(0, $parents, $id_forum_recent);
	return forum_rendre_branche($arbre);
}

/**
 * Compte les messages de forum publiés pour un ensemble d'articles, en une
 * seule requête groupée plutôt qu'une par article (évite le N+1 de
 * <BOUCLE_forum(FORUMS){id_article}> répétée à chaque ligne d'une liste).
 *
 * Ne compte que les messages de premier niveau (id_parent=0), comme le fait
 * implicitement le critère {id_article} sur une BOUCLE(FORUMS) : les
 * réponses imbriquées à un message ne sont pas comptées séparément.
 *
 * @return array [id_article => nombre de messages publiés]
 */
function thematique_comptes_forums(array $ids_articles) {
	$ids_articles = array_filter(array_map('intval', $ids_articles));
	if (!$ids_articles) {
		return [];
	}
	$rows = sql_allfetsel(
		'id_objet, COUNT(*) AS n',
		'spip_forum',
		["objet='article'", sql_in('id_objet', $ids_articles), 'statut=' . sql_quote('publie'), 'id_parent=0'],
		'id_objet'
	);
	$comptes = [];
	foreach ($rows as $row) {
		$comptes[(int) $row['id_objet']] = (int) $row['n'];
	}
	return $comptes;
}

/**
 * Nombre de messages de forum publiés (premier niveau) pour un seul
 * article. COUNT(*) direct plutôt qu'une BOUCLE(FORUMS) complète : utilisé
 * dans les onglets "Commentaires" des sidebars (une seule mission/réponse
 * par affichage, donc pas de N+1 à éviter ici, juste le coût d'une boucle
 * SPIP pour ce qui est une simple requête de comptage).
 *
 * @param int $id_article
 * @return int
 */
function thematique_nombre_commentaires($id_article) {
	return (int) sql_countsel('spip_forum', [
		"objet='article'",
		'id_objet=' . intval($id_article),
		'statut=' . sql_quote('publie'),
		'id_parent=0',
	]);
}

/**
 * Chemin (relatif au site) + timestamp d'un logo, à partir du tableau
 * renvoyé par quete_logo_objet() — petit utilitaire partagé par les
 * fonctions ci-dessous pour éviter de répéter la concaténation.
 *
 * @param array|false $infos Retour de quete_logo_objet()
 * @return string '' si $infos est vide/false
 */
function thematique_chemin_logo($infos) {
	if (!$infos) {
		return '';
	}
	return $infos['chemin'] . ($infos['timestamp'] ? '?' . $infos['timestamp'] : '');
}

// Lien du logo CCN du menu haut (noisettes/menu_haut.html). Défini ici et non
// dans thematique_options.php : les options de thematique_edifice, qui le
// surchargent, se chargent après celles de thematique (plugin dont il dépend).
if (!defined('_THEMATIQUE_URL_LOGO_CCN')) {
	define('_THEMATIQUE_URL_LOGO_CCN', 'https://erasme.org/projets/classes_culturelles_numeriques_ccn');
}

/**
 * Avatar générique (pictogramme blanc plein, sans fond) utilisé quand un
 * auteur existe mais n'a ni logo SPIP ni avatar ENT — cf
 * thematique_logo_carre() et thematique_image_auteur_ou_classe(). Doit
 * toujours être posé sur un fond de couleur (classe CSS
 * .icon-avatar-masculin) pour rester visible, jamais affiché tel quel en
 * `<img>` nu sur un fond clair.
 */
define('_THEMATIQUE_AVATAR_GENERIQUE_MASCULIN', 'https://www.laclasse.com/avatar/avatar_masculin.svg');

/**
 * Photo d'un auteur : son logo SPIP uploadé, ou son avatar ENT
 * laclasse.com en repli (colonne extra spip_auteurs.avatar, alimentée par
 * le SSO — cf thematique_cioidc_userinfo()), mis en cache mémoire par
 * requête.
 *
 * Point d'entrée commun pour toute UI affichant "la photo d'un auteur" —
 * cf thematique_image_auteur_ou_classe() (photo de consigne) et
 * thematique_logo_carre() (avatar de forum, sidebar...).
 *
 * @param int $id_auteur 0 si pas d'auteur
 * @return array{logo:string,avatar:string,a_un_auteur:bool}
 *   'logo' : chemin du logo SPIP uploadé, '' si absent
 *   'avatar' : URL de l'avatar ENT (seulement si pas de logo), '' sinon
 *   'a_un_auteur' : true si $id_auteur correspond à un auteur existant
 */
function thematique_photo_auteur($id_auteur) {
	static $cache = [];
	$id_auteur = intval($id_auteur);
	if (isset($cache[$id_auteur])) {
		return $cache[$id_auteur];
	}

	$res = ['logo' => '', 'avatar' => '', 'a_un_auteur' => false];
	if ($id_auteur) {
		include_spip('base/abstract_sql');
		// Existence de l'auteur vérifiée sur 'nom' (toujours présent), pas sur
		// la colonne extra 'avatar' : sur un environnement où la migration
		// 3.0.9 n'a pas tourné (cf thematique_upgrade()), cette colonne peut
		// ne pas exister, et on ne veut pas perdre le vrai logo SPIP de
		// l'auteur pour autant.
		if (sql_fetsel('nom', 'spip_auteurs', 'id_auteur=' . $id_auteur)) {
			$res['a_un_auteur'] = true;
			include_spip('public/quete');
			$infos = quete_logo_objet($id_auteur, 'auteur', 'on');
			if ($infos) {
				$res['logo'] = thematique_chemin_logo($infos);
			} else {
				$avatar = sql_getfetsel('avatar', 'spip_auteurs', 'id_auteur=' . $id_auteur);
				$res['avatar'] = $avatar ?: '';
			}
		}
	}

	$cache[$id_auteur] = $res;
	return $res;
}

/**
 * Avatar "photo ou icône de classe" de l'auteur d'un article, pour la carte
 * du mail de notification — reprend la même information que
 * #SESSION{avatar} affichée dans le menu haut (cf
 * thematique_preparer_fichier_session() et noisettes/inc/authentification.html),
 * mais généralisée à l'auteur de n'importe quel article plutôt qu'au seul
 * visiteur en session (un envoi de mail n'a pas de session visiteur), et
 * complétée par le logo SPIP éventuellement uploadé par l'auteur (que la
 * session, elle, ignore).
 *
 * Priorité : emoji de la classe pour un prof (thematique_avatar_animal(),
 * prioritaire même sur une photo — même règle que le menu haut), sinon la
 * photo de l'auteur (thematique_photo_auteur() : logo SPIP uploadé, puis
 * avatar ENT laclasse.com), sinon aucun avatar connu (repli générique géré
 * côté squelette).
 *
 * Appelée comme filtre : `#ID_ARTICLE|thematique_avatar_notification_article`,
 * puis chaque champ récupéré via `#GET{avatar}|table_valeur{type}` etc.
 *
 * @param int $id_article
 * @return array{type:string,valeur:string,couleur_fond:string}
 *   'type' : 'emoji', 'logo' (chemin local, à passer dans |url_absolue),
 *     'ent' (URL externe déjà absolue) ou '' (aucun avatar connu)
 *   'valeur' : l'emoji, le chemin ou l'URL selon le type, '' sinon
 *   'couleur_fond' : couleur de fond (hex) pour le type 'emoji', '' sinon
 */
function thematique_avatar_notification_article($id_article) {
	static $cache = [];
	$id_article = intval($id_article);
	if (isset($cache[$id_article])) {
		return $cache[$id_article];
	}

	include_spip('base/abstract_sql');
	$id_auteur = intval(sql_getfetsel(
		'id_auteur',
		'spip_auteurs_liens',
		"objet='article' AND id_objet=" . $id_article,
		'',
		'id_auteur'
	));

	return $cache[$id_article] = thematique_avatar_notification_auteur($id_auteur);
}

/**
 * Avatar "photo ou icône de classe" d'un auteur quelconque, pour la carte
 * du mail de notification — cœur de
 * thematique_avatar_notification_article(), extrait pour être réutilisable
 * quand on part directement d'un id_auteur plutôt que d'un article (ex:
 * auteur d'un commentaire forumv2, cf notifications/forum_poste.html).
 *
 * Même règle de priorité : emoji de la classe pour un prof, sinon photo de
 * l'auteur, sinon aucun avatar connu (repli générique géré côté squelette).
 *
 * @param int $id_auteur
 * @return array{type:string,valeur:string,couleur_fond:string}
 */
function thematique_avatar_notification_auteur($id_auteur) {
	static $cache = [];
	$id_auteur = intval($id_auteur);
	if (isset($cache[$id_auteur])) {
		return $cache[$id_auteur];
	}

	$res = ['type' => '', 'valeur' => '', 'couleur_fond' => ''];

	if ($id_auteur) {
		if (thematique_donner_role($id_auteur) === 'prof') {
			$id_rubrique = thematique_id_rubrique_classe($id_auteur);
			if ($id_rubrique) {
				$res = [
					'type' => 'emoji',
					'valeur' => classe_icone($id_rubrique),
					'couleur_fond' => thematique_couleur_classe($id_rubrique),
				];
			}
		}

		if (!$res['type']) {
			$photo = thematique_photo_auteur($id_auteur);
			if ($photo['logo']) {
				$res = ['type' => 'logo', 'valeur' => $photo['logo'], 'couleur_fond' => ''];
			} elseif ($photo['avatar']) {
				$res = ['type' => 'ent', 'valeur' => $photo['avatar'], 'couleur_fond' => ''];
			}
		}
	}

	return $cache[$id_auteur] = $res;
}

/**
 * Numéro d'affichage (1-based) d'une mission (consigne) : son rang parmi
 * les consignes publiées de sa rubrique triées par date, jalons exclus —
 * même règle que json/consignes.html, d'où vient le #ENV{rang} de
 * header_sidebar.html.
 * Utilisé pour la carte du mail de notification de commentaire forumv2
 * (cf notifications/forum_poste.html) et l'onglet Publications de la fiche
 * participant (cf noisettes/sidebar/page_participant/onglet_publications.html).
 *
 * Ne dépend pas de l'année scolaire active en session (contrairement à
 * thematique_id_rubrique_mission()) : un mail de notification n'a pas de
 * visiteur en session, et doit rester correct même pour une mission d'une
 * année passée. La rubrique de référence est donc celle de l'article
 * lui-même, jamais celle de "l'année active".
 *
 * @param int $id_article Une consigne, ou une réponse (id_consigne>0) —
 *   dans ce cas on résout automatiquement vers sa consigne parente.
 * @return int Numéro 1-based, ou 0 si l'article n'est rattaché à aucune
 *   mission retrouvable (rubrique absente, etc.).
 */
function thematique_numero_mission($id_article) {
	static $cache = [];
	$id_article = intval($id_article);
	if (isset($cache[$id_article])) {
		return $cache[$id_article];
	}

	include_spip('base/abstract_sql');
	$article = sql_fetsel('id_article, id_consigne, id_rubrique', 'spip_articles', 'id_article=' . $id_article);
	if (!$article) {
		return $cache[$id_article] = 0;
	}

	$id_consigne = intval($article['id_consigne']) ?: $id_article;
	$consigne = ($id_consigne === $id_article)
		? $article
		: sql_fetsel('id_article, id_rubrique', 'spip_articles', 'id_article=' . $id_consigne);

	// Un article hors "Consignes" (salle des profs, agenda, ressources…) a lui
	// aussi id_consigne=0 : sans ce test, il était classé parmi les articles de
	// sa propre rubrique et le mail de commentaire annonçait une "Mission n°X".
	$rang = 0;
	if ($consigne && thematique_type_objet_article($id_consigne) === 'consignes') {
		// Seules les missions publiées comptent (la consigne
		// elle-même est gardée quel que soit son statut, la notification
		// pouvant partir avant que le statut soit relu), et les jalons
		// (cap-sur-l-annee/la-rencontre) et la fiche intervenant sont exclus
		// comme dans json/consignes.html — sinon un "Cap sur l'année" publié dans la
		// rubrique décalait toutes les missions d'un cran dans les mails.
		$missions = sql_allfetsel(
			'id_article',
			'spip_articles',
			'id_rubrique=' . intval($consigne['id_rubrique'])
				. ' AND id_consigne=0'
				. ' AND (statut=' . sql_quote('publie') . ' OR id_article=' . $id_consigne . ')',
			'',
			'date'
		);
		$numero = 0;
		foreach ($missions as $mission) {
			$id_mission = intval($mission['id_article']);
			if ($id_mission !== $id_consigne
				&& (thematique_article_est_jalon($id_mission) || thematique_article_est_fiche_intervenant($id_mission))
			) {
				continue;
			}
			$numero++;
			if ($id_mission === $id_consigne) {
				$rang = $numero;
				break;
			}
		}
	}

	return $cache[$id_article] = $rang;
}

/**
 * Email de l'auteur d'un commentaire (spip_forum), pour savoir à qui un
 * commentaire répond — utilisé pour notifier l'auteur d'un commentaire
 * parent quand quelqu'un lui répond (cf
 * thematique_notifications_destinataires() et
 * notifications/forum_poste_article.html).
 *
 * Priorité : email de son compte SPIP (spip_auteurs.email) si le
 * commentaire est d'un auteur identifié, sinon la colonne email_auteur du
 * commentaire lui-même (renseignée pour un commentaire anonyme).
 *
 * @param int $id_forum
 * @return string '' si introuvable ou sans email connu
 */
function thematique_email_auteur_forum($id_forum) {
	static $cache = [];
	$id_forum = intval($id_forum);
	if (!$id_forum) {
		return '';
	}
	if (isset($cache[$id_forum])) {
		return $cache[$id_forum];
	}

	include_spip('base/abstract_sql');
	$forum = sql_fetsel('id_auteur, email_auteur', 'spip_forum', 'id_forum=' . $id_forum);
	if (!$forum) {
		return $cache[$id_forum] = '';
	}

	$email = '';
	if ($forum['id_auteur']) {
		$email = (string) sql_getfetsel('email', 'spip_auteurs', 'id_auteur=' . intval($forum['id_auteur']));
	}

	return $cache[$id_forum] = ($email ?: $forum['email_auteur']);
}

/**
 * Id de l'auteur d'un commentaire, 0 si introuvable ou si l'auteur n'est pas
 * un compte SPIP connu (commentateur anonyme, seul email_auteur renseigné).
 * Mis en cache mémoire par requête.
 *
 * Sert à thematique_notifications_destinataires() pour ne pas notifier un
 * élève qu'on a répondu à son propre commentaire.
 *
 * @param int $id_forum
 * @return int
 */
function thematique_id_auteur_forum($id_forum) {
	static $cache = [];
	$id_forum = intval($id_forum);
	if (!$id_forum) {
		return 0;
	}
	if (isset($cache[$id_forum])) {
		return $cache[$id_forum];
	}

	include_spip('base/abstract_sql');
	return $cache[$id_forum] = intval(sql_getfetsel('id_auteur', 'spip_forum', 'id_forum=' . $id_forum));
}

/**
 * Retire d'une liste d'emails ceux qui appartiennent à un compte auteur
 * passé à la poubelle (statut 5poubelle) — ex : reset de rentrée scolaire,
 * cf genie_thematique_rentree_poubelle_dist(), qui bascule chaque
 * septembre tous les comptes non-webmestre en poubelle sans jamais
 * nettoyer spip_auteurs_liens.
 *
 * Volontairement centralisé en fin de thematique_notifications_destinataires()
 * (dernier hook de la pipeline notifications_destinataires, thematique
 * nécessitant le plugin notifications) plutôt que corrigé requête par
 * requête dans ce dernier : ça filtre aussi bien nos propres ajouts que
 * ceux du plugin notifications (admin restreint, auteurs de l'article,
 * participants au thread), sans toucher à ce plugin ni aux liens en base
 * (conservés pour l'historique du site — cf issue Lorène Dimino, sept.
 * 2026).
 *
 * @param array $emails
 * @return array Liste réindexée, sans les emails de comptes poubelle
 */
function thematique_filtrer_emails_poubelle($emails) {
	$emails = array_filter(array_unique((array) $emails));
	if (!$emails) {
		return $emails;
	}

	include_spip('base/abstract_sql');
	$emails_poubelle = sql_allfetsel('email', 'spip_auteurs', [sql_in('email', $emails), "statut='5poubelle'"]);
	$emails_poubelle = array_column($emails_poubelle, 'email');
	if (!$emails_poubelle) {
		return array_values($emails);
	}

	return array_values(array_diff($emails, $emails_poubelle));
}

/**
 * Tronque un extrait de texte pour une carte de mail de notification, avec le suffixe "[…]" utilisé dans les maquettes.
 *
 * Existe uniquement pour éviter d'écrire `couper{220,'[…]'}` dans un
 * squelette : le compilateur de crochets conditionnels de SPIP casse dès
 * qu'un argument de filtre contient littéralement `[` ou `]`, même hors de
 * tout bloc `[(...)]` — toute la suite de la chaîne de filtres ressort
 * alors en texte brut non interprété. Cf le même problème contourné pour
 * notifications/forum_poste.html.
 *
 * @param string $texte
 * @param int $taille
 * @return string
 */
function thematique_couper_extrait($texte, $taille = 220) {
	include_spip('inc/texte');
	return couper($texte, $taille, '&nbsp;[…]');
}

/**
 * Titre de la cellule "titre" d'une carte de mail de notification : le titre de l'article, suivi d'un sous-titre optionnel en
 * italique ("Titre - Type").
 *
 * Existe uniquement pour éviter d'écrire `#SET{x, #GET{y}|filtre{z}}` (un
 * #GET en argument d'un filtre, dans la valeur d'un #SET) dans un
 * squelette : cette double imbrication d'accolades corrompt la
 * compilation de tout le reste du fond — pas seulement de cette ligne, cf
 * le même genre de piège contourné pour thematique_couper_extrait().
 *
 * @param string $titre
 * @param string $sous_titre Vide pour ne pas afficher de sous-titre
 * @return string
 */
function thematique_carte_titre_notification($titre, $sous_titre = '') {
	$titre = trim((string) $titre);
	$sous_titre = trim((string) $sous_titre);
	if ($sous_titre === '') {
		return $titre;
	}

	return $titre . ' - <em>' . $sous_titre . '</em>';
}

/**
 * Indique si $email est celle de l'auteur du commentaire parent $id_parent
 * — pour choisir, dans la carte du mail de notification, entre le libellé
 * "On vient de répondre à votre message !" (le destinataire courant est
 * l'auteur du commentaire auquel on répond) et le libellé générique de la
 * mission (cf notifications/forum_poste_article.html).
 *
 * @param int $id_parent 0 si le commentaire notifié n'est pas une réponse
 * @param string $email Email du destinataire courant du mail (#ENV{notification_email})
 * @return bool
 */
function thematique_est_reponse_a_email($id_parent, $email) {
	$email = trim((string) $email);
	if (!$id_parent or !$email) {
		return false;
	}

	return strtolower(thematique_email_auteur_forum($id_parent)) === strtolower($email);
}

/**
 * Image d'une consigne : émoji animal de la classe pour un prof/élève, sinon
 * avatar de l'auteur de l'article, sinon logo de sa rubrique (classe/
 * intervenant) en repli, mis en cache mémoire par requête.
 *
 * Priorité : émoji animal (prof/élève, même repli que #SESSION{avatar},
 * cf thematique_preparer_fichier_session()), puis logo SPIP uploadé par
 * l'auteur, puis son avatar ENT, puis le logo de la rubrique — jamais le
 * logo de l'article lui-même. Repli final identique à
 * thematique_logo_carre() : _THEMATIQUE_AVATAR_GENERIQUE_MASCULIN si
 * l'auteur existe, sinon picto du site.
 *
 * Le résultat n'est PAS toujours une URL (cas de l'émoji) : les appelants
 * (squelettes/json/consignes.html + squelettes/js/consigne.js,
 * noisettes/inc/forumv2/forum_card.html) doivent tester
 * thematique_image_est_url() avant d'injecter en `src` d'un `<img>`, sous
 * peine d'un `<img src="🐝">` cassé. Un '' produirait pareillement un
 * `<img src="">` sans avatar, et l'avatar générique (picto blanc plein sans
 * fond) serait invisible sans le fond de couleur que fournit la classe CSS
 * .icon-avatar-masculin — voir thematique_image_est_avatar_generique(), à
 * appeler côté squelette pour savoir s'il faut ce wrapper (utile aussi pour
 * l'émoji, qui a besoin du même fond).
 *
 * @param int $id_auteur 0 si l'article n'a pas d'auteur identifié
 * @param int $id_rubrique Rubrique de repli (classe/intervenant)
 * @return string Émoji, ou URL (relative au site ou externe), jamais ''
 */
function thematique_image_auteur_ou_classe($id_auteur, $id_rubrique) {
	static $cache = [];
	$id_auteur = intval($id_auteur);
	$id_rubrique = intval($id_rubrique);
	$cle = $id_auteur . ':' . $id_rubrique;
	if (isset($cache[$cle])) {
		return $cache[$cle];
	}

	// Pour un prof/élève, l'émoji animal de sa classe prime sur sa
	// photo ENT éventuelle - même priorité que #SESSION{avatar} (cf
	// thematique_preparer_fichier_session()). Seul cas où cette fonction
	// renvoie autre chose qu'une URL : les deux appelants (consigne.js via
	// json/consignes.html, et forum_card.html) doivent tester
	// thematique_image_est_url() pour savoir s'ils affichent un <img> ou
	// l'émoji brut.
	// Si $id_rubrique est une classe (ex: classe mémorisée d'un commentaire
	// forumv2, cf classe_id_rubrique_forum()), c'est son émoji qui compte,
	// pas celui de la classe actuelle de l'auteur : un prof à plusieurs
	// classes garde sur chaque commentaire l'animal de la classe au nom de
	// laquelle il l'a écrit, cohérent avec la couleur de fond de la carte.
	$role = thematique_donner_role($id_auteur);
	if (in_array($role, ['prof', 'eleve'])) {
		$animal = isset(thematique_classes_rangs()[$id_rubrique])
			? classe_icone($id_rubrique)
			: thematique_avatar_animal($id_auteur);
		if ($animal) {
			$cache[$cle] = $animal;
			return $animal;
		}
	}

	$photo = thematique_photo_auteur($id_auteur);
	$image = $photo['logo'] ?: $photo['avatar'];

	if (!$image && $id_rubrique) {
		include_spip('public/quete');
		$image = thematique_chemin_logo(quete_logo_objet($id_rubrique, 'rubrique', 'on'));
	}

	if (!$image) {
		$image = $photo['a_un_auteur']
			? _THEMATIQUE_AVATAR_GENERIQUE_MASCULIN
			: thematique_picto_site();
	}

	$cache[$cle] = $image;
	return $image;
}

/**
 * Indique si une image renvoyée par thematique_image_auteur_ou_classe()
 * est l'avatar générique (picto blanc plein sans fond) plutôt qu'une vraie
 * photo/logo : dans ce cas, l'`<img>` doit être enveloppé dans
 * `<span class="icon-avatar-masculin">` pour rester visible (même besoin
 * que thematique_logo_carre(), qui construit ce wrapper lui-même — ici la
 * construction du HTML final reste côté squelette/JS, cf
 * squelettes/json/consignes.html et squelettes/js/consigne.js).
 *
 * Comparaison sur le nom de fichier (avatar_masculin.svg / avatar_feminin.svg
 * / avatar_neutre.svg — même repli que dans le menu haut, cf
 * authentification.html), pas sur l'URL exacte de
 * _THEMATIQUE_AVATAR_GENERIQUE_MASCULIN : l'ENT lui-même renvoie souvent ce
 * même type de pictogramme générique comme "avatar" d'un compte sans photo
 * (colonne spip_auteurs.avatar, dont "neutre"), donc $image peut
 * arriver ici par ce chemin-là plutôt que par notre repli interne — dans
 * tous les cas c'est le même picto blanc sans fond, à envelopper pareil.
 *
 * @param string $image Retour de thematique_image_auteur_ou_classe()
 * @return bool
 */
function thematique_image_est_avatar_generique($image) {
	return (bool) preg_match('#/avatar_(masculin|feminin|neutre)\.svg(?:\?|$)#', (string) $image);
}

/**
 * Indique si une valeur renvoyée par thematique_image_auteur_ou_classe()
 * est une URL/chemin (à afficher en `<img src>`) plutôt qu'un émoji animal
 * de classe (à afficher tel quel, texte brut dans un `<span>`).
 *
 * Test sur la présence d'un "/" plutôt qu'un préfixe http(s):// : les
 * chemins renvoyés par thematique_chemin_logo()/thematique_picto_site()
 * (find_in_path()) sont relatifs au site, sans schéma ni slash de tête -
 * mais toujours avec au moins un "/" interne, contrairement à un émoji
 * (classe_icone(), un seul caractère, jamais de "/").
 *
 * @param string $image Retour de thematique_image_auteur_ou_classe()
 * @return bool
 */
function thematique_image_est_url($image) {
	return str_contains((string) $image, '/');
}

/**
 * Rubrique de classe liée à un auteur (prof/intervenant), mise en cache
 * mémoire par requête.
 *
 * Traduction SQL de l'ancien repli de squelettes/modeles/logo_carre.html
 * (BOUCLE(auteurs_liens) + BOUCLE(RUBRIQUES) + BOUCLE(RUBRIQUES){id_enfant})
 * : parmi les rubriques liées à l'auteur, on écarte celles taguées
 * evenements/blogs/ressources (ce sont des sous-espaces, pas des classes)
 * ainsi que celles dont un enfant direct porte un de ces mots (rubriques
 * "conteneur" d'un de ces sous-espaces) ; s'il reste plusieurs candidates,
 * la dernière par id_rubrique croissant l'emporte (même ordre que l'ancien
 * modèle, qui ne s'arrêtait pas à la première trouvée).
 *
 * @param int $id_auteur
 * @return int 0 si aucune rubrique de classe trouvée
 */
function thematique_id_rubrique_classe_auteur($id_auteur) {
	static $cache = [];
	$id_auteur = intval($id_auteur);
	if (isset($cache[$id_auteur])) {
		return $cache[$id_auteur];
	}

	include_spip('base/abstract_sql');

	$mots_exclus = sql_in('m.titre', ['evenements', 'blogs', 'ressources']);

	$candidats = $id_auteur ? sql_allfetsel(
		'al.id_objet AS id_rubrique',
		'spip_auteurs_liens AS al',
		[
			'al.id_auteur=' . $id_auteur,
			"al.objet='rubrique'",
			'NOT EXISTS (SELECT 1 FROM spip_mots_liens AS ml
				INNER JOIN spip_mots AS m ON m.id_mot=ml.id_mot
				WHERE ml.id_objet=al.id_objet AND ml.objet=' . sql_quote('rubrique') . "
				AND $mots_exclus)",
		],
		'',
		'al.id_objet'
	) : [];

	$id_rubrique = 0;
	foreach ($candidats as $candidat) {
		$id_candidat = intval($candidat['id_rubrique']);
		$a_un_enfant_exclu = sql_countsel(
			'spip_rubriques AS r
				INNER JOIN spip_mots_liens AS ml ON ml.id_objet=r.id_rubrique AND ml.objet=' . sql_quote('rubrique') . '
				INNER JOIN spip_mots AS m ON m.id_mot=ml.id_mot',
			['r.id_parent=' . $id_candidat, $mots_exclus]
		);
		if (!$a_un_enfant_exclu) {
			$id_rubrique = $id_candidat;
		}
	}

	$cache[$id_auteur] = $id_rubrique;
	return $id_rubrique;
}

/**
 * "Logo carré" prêt à afficher pour un article/auteur/rubrique/mot : avatar
 * de l'auteur (logo SPIP puis avatar ENT), sinon logo de la rubrique/du
 * mot, sinon picto du site — mis en cache mémoire par requête. Remplace
 * squelettes/modeles/logo_carre.html (jusqu'à 7 boucles SPIP non cachées
 * relancées à chaque affichage : timeline, sidebar, forum...).
 *
 * Appelée comme filtre, avec le type d'objet en 2ᵉ paramètre (uniforme quel
 * que soit l'objet, plutôt qu'une position dédiée par type) :
 * `#ID_RUBRIQUE|thematique_logo_carre` (objet par défaut : rubrique),
 * `#ID_ARTICLE|thematique_logo_carre{article}`,
 * `#ID_AUTEUR|thematique_logo_carre{auteur}`,
 * `#ID_RUBRIQUE|thematique_logo_carre{rubrique,40}` (taille explicite).
 *
 * Résolution de la rubrique de repli (même logique que l'ancien modèle) :
 * - $objet='article' : sa propre rubrique. L'auteur essayé en priorité
 *   (cf docstring ci-dessus) est le premier auteur lié à l'article — absent
 *   jusqu'ici, ce qui cassait la priorité "avatar de l'auteur d'abord"
 *   pourtant documentée, en particulier pour les articles jalons
 *   ("Cap sur l'année"/"La Rencontre") : rattachés à
 *   "Consignes", une rubrique sans logo propre, ils retombaient
 *   directement sur le picto générique du site sans jamais essayer la
 *   photo de leur auteur (intervenant/admin) pourtant déjà affichée en
 *   toutes lettres juste à côté (cf noisettes/sidebar/inc/header_gauche_photo_auteur.html).
 * - $objet='auteur' : rubrique de classe liée à l'auteur (cf
 *   thematique_id_rubrique_classe_auteur()).
 * - $objet='rubrique' (par défaut) ou 'mot' : $id_objet tel quel.
 *
 * @param int $id_objet
 * @param string $objet 'rubrique' (défaut), 'auteur', 'article' ou 'mot'
 * @param int $taille Largeur maxi en pixels (image_reduire), 50 par défaut
 * @return string Code HTML (balise <img> ou <span>)
 */
function thematique_logo_carre($id_objet = 0, $objet = 'rubrique', $taille = 50) {
	static $cache = [];
	$id_objet = intval($id_objet);
	$objet = in_array($objet, ['rubrique', 'auteur', 'article', 'mot'], true) ? $objet : 'rubrique';
	$taille = intval($taille) ?: 50;
	$cle = "$objet:$id_objet:$taille";
	if (isset($cache[$cle])) {
		return $cache[$cle];
	}

	include_spip('base/abstract_sql');
	include_spip('public/quete');
	include_spip('inc/filtres_images_mini');
	include_spip('inc/filtres');

	$id_rubrique = $objet === 'rubrique' ? $id_objet : 0;
	$id_auteur = $objet === 'auteur' ? $id_objet : 0;
	$id_mot = $objet === 'mot' ? $id_objet : 0;

	if ($objet === 'article') {
		$id_rubrique = intval(sql_getfetsel('id_rubrique', 'spip_articles', 'id_article=' . $id_objet));
		// Auteurs à la poubelle écartés, comme dans les boucles AUTEURS qui
		// affichent le nom à côté (header_gauche_photo_auteur.html) et la photo
		// de la carte de la frise (json/consignes.html) : sinon la photo d'un
		// auteur supprimé s'affichait à côté du nom d'un autre.
		$id_auteur = intval(sql_getfetsel(
			'L.id_auteur',
			'spip_auteurs_liens AS L JOIN spip_auteurs AS A ON A.id_auteur=L.id_auteur',
			["L.objet='article'", 'L.id_objet=' . $id_objet, "A.statut<>'5poubelle'"],
			'',
			'L.id_auteur'
		));
	} elseif ($objet === 'auteur') {
		$id_rubrique = thematique_id_rubrique_classe_auteur($id_auteur);
	}

	$logo_repli = $id_rubrique ? thematique_chemin_logo(quete_logo_objet($id_rubrique, 'rubrique', 'on')) : '';
	if (!$logo_repli && $id_mot) {
		$logo_repli = thematique_chemin_logo(quete_logo_objet($id_mot, 'mot', 'on'));
	}

	$html = '';
	$a_un_auteur = false;
	if ($id_auteur) {
		$photo = thematique_photo_auteur($id_auteur);
		$a_un_auteur = $photo['a_un_auteur'];
		if ($photo['logo']) {
			$html = image_reduire($photo['logo'], $taille, 0);
		} elseif ($photo['avatar'] && thematique_image_est_avatar_generique($photo['avatar'])) {
			// Avatar ENT générique (picto blanc sans fond) : invisible inliné
			// tel quel sur la bulle blanche, même habillage que le repli
			// générique ci-dessous.
			$html = '<span class="icon-avatar-masculin"><img src="' . attribut_url($photo['avatar']) . '" alt=""></span>';
		} elseif ($photo['avatar']) {
			// balise_img_svg : URL externe mais pas un .svg, donc route en
			// interne vers balise_img (construction de balise, pas de fetch
			// réseau) — safe.
			$html = filtrer('balise_img_svg', $photo['avatar'], '', 'avatar-photo');
		}
	}

	if (!$html && $logo_repli) {
		$html = image_reduire($logo_repli, $taille, 0);
	}

	if (!$html) {
		if ($a_un_auteur) {
			// avatar_masculin.svg est une URL externe (laclasse.com) : on la
			// laisse en <img> brut plutôt que |balise_img_svg, qui pour un
			// .svg distant déclencherait un copie_locale() (fetch + cache
			// serveur) à chaque premier rendu.
			$html = '<span class="icon-avatar-masculin"><img src="' . _THEMATIQUE_AVATAR_GENERIQUE_MASCULIN . '" alt=""></span>';
		} else {
			// Ici en revanche thematique_picto_site() est un fichier SVG
			// local : balise_img_svg l'inline en <svg> (pas de fetch, permet
			// le theming CSS), sans jamais toucher au réseau.
			$html = filtrer('balise_img_svg', thematique_picto_site(), '');
		}
	}

	$cache[$cle] = $html;
	return $html;
}

/**
 * Chemin du picto SVG du site courant (squelettes/img/pictos_sites/), avec
 * repli sur selfdata.svg si le site n'a pas le sien, mis en cache mémoire
 * par requête.
 *
 * Centralise une résolution jusqu'ici copiée-collée à 4 endroits :
 * favicon.ico.html, noisettes/inc-head.html (icônes de favicon),
 * noisettes/sommaire.html (badge de la timeline) et le repli "aucun logo"
 * de modeles/logo_carre.html.
 *
 * Appelée comme filtre : `#VAL{1}|thematique_picto_site` (le premier
 * paramètre n'est qu'un porteur, SPIP exige toujours une valeur pipée).
 *
 * @param mixed $valeur_ignoree Non utilisé, cf. remarque d'appel ci-dessus
 * @param string $avec_timestamp `non` pour omettre le `?timestamp`
 *     (cache-busting, comme le filtre `|timestamp`) — utile pour un appel
 *     qui recalcule déjà lui-même sur le fichier (ex: favicon.ico.html et
 *     son filesize()). Toute autre valeur (par défaut) l'ajoute.
 * @return string Chemin relatif au site (comme #CHEMIN{}), '' si introuvable
 */
function thematique_picto_site($valeur_ignoree = null, $avec_timestamp = 'oui') {
	static $cache = [];
	$avec_timestamp = ($avec_timestamp !== 'non');
	$cle = $avec_timestamp ? 1 : 0;
	if (isset($cache[$cle])) {
		return $cache[$cle];
	}

	$nom_site = strtolower(str_replace(' ', '', $GLOBALS['meta']['nom_site'] ?? ''));
	$chemin = (find_in_path('img/pictos_sites/' . $nom_site . '.svg') ?: find_in_path('img/pictos_sites/selfdata.svg'))
		?: '';

	if ($chemin && $avec_timestamp) {
		include_spip('inc/filtres');
		$chemin = timestamp($chemin);
	}

	$cache[$cle] = $chemin;
	return $chemin;
}

/**
 * Construit récursivement l'arbre des messages sous un parent.
 *
 * @param int|string $id_parent Message parent (0 = racine)
 * @param array $parents Messages indexés par id_parent
 * @param int|null $id_forum_recent Message à marquer comme récent
 * @return array Messages de ce niveau, avec leurs réponses (clé reponses)
 */
function forum_construire_arbre($id_parent, &$parents, $id_forum_recent = null) {
	if (!isset($parents[$id_parent])) {
		return [];
	}
	$res = [];
	foreach ($parents[$id_parent] as $forum) {

		$forum['est_recent'] = ($id_forum_recent !== null && intval($forum['id_forum']) === $id_forum_recent);
		$forum['reponses'] = forum_construire_arbre($forum['id_forum'], $parents, $id_forum_recent);
		$res[] = $forum;
	}
	return $res;
}

/**
 * HTML d'un niveau de l'arbre des commentaires (chaque message et ses réponses).
 *
 * @param array $forums Messages d'un niveau de l'arbre
 * @return string HTML
 */
function forum_rendre_branche($forums) {
	$html = '';
	foreach ($forums as $forum) {
		$html .= recuperer_fond('noisettes/inc/forumv2/forum_commentaire_et_ses_reponses', [
			'forum' => $forum,
		]);
	}
	return $html;
}

/**
 * Missions (articles consigne) publiées qui ont au moins une réponse, avec
 * leur titre, mises en cache mémoire par requête : une seule requête pour
 * toutes les cartes de l'onglet Publications de la fiche participant.
 *
 * @return array [id_article => titre]
 */
function thematique_missions_avec_reponses() {
	static $missions = null;
	if ($missions !== null) {
		return $missions;
	}

	$rows = sql_allfetsel(
		'id_article, titre',
		'spip_articles',
		'id_consigne = 0 AND statut = ' . sql_quote('publie')
			. ' AND id_article IN (SELECT DISTINCT id_consigne FROM spip_articles WHERE id_consigne > 0)'
	);
	$missions = array_column($rows, 'titre', 'id_article');

	return $missions;
}

/**
 * Filtre |titre_consigne : titre d'une mission publiée. Une réponse dont la
 * mission a été supprimée ou dépubliée n'est plus sur la timeline
 * (json/consignes.html ne parcourt que les missions publiées) : le titre vide
 * permet de la masquer aussi dans l'onglet Publications.
 *
 * @param int|string $id_consigne Mission (article consigne)
 * @return string Titre, '' si la mission n'est pas publiée
 */
function filtre_titre_consigne($id_consigne) {
	return thematique_missions_avec_reponses()[intval($id_consigne)] ?? '';
}

/**
 * Transforme un id_auteur de prof ou élève en id_rubrique de classe.
 *
 * @param int|string $id_auteur Prof ou élève
 * @return string Rubrique de la classe, '' si aucune
 */
function filtre_auteur_vers_classe($id_auteur) {
	if (!$id_auteur) {
		return '';
	}

	return (string) thematique_id_rubrique_classe($id_auteur);
}

/**
 * Réponse d'une classe à une mission, la publiée d'abord s'il y en a plusieurs.
 *
 * Réponses à la poubelle ignorées : la timeline ne les montre pas et propose
 * de répondre, le formulaire s'ouvrait alors sur l'article supprimé, que
 * l'enregistrement ne republie pas.
 *
 * @param int|string $id_consigne Mission
 * @param int|string $id_rubrique_classe Rubrique de la classe
 * @return array|false Article réponse, false si aucun
 */
function thematique_trouver_reponse_a_une_consigne($id_consigne, $id_rubrique_classe) {
	if (!$id_consigne || !$id_rubrique_classe) {
		return false;
	}
	$article = sql_fetsel(
		'*',
		'spip_articles',
		[
			'id_consigne = ' . intval($id_consigne),
			'id_rubrique = ' . intval($id_rubrique_classe),
			'statut <> ' . sql_quote('poubelle'),
		],
		'',
		"statut = 'publie' DESC, id_article",
		'0,1'
	);
	return $article;
}

/**
 * Rubrique racine "Ressources", commune à toutes les années (0 si absente).
 *
 * @return int
 */
function thematique_id_rubrique_ressources() {
	static $id_ressources = null;
	if ($id_ressources === null) {
		$id_ressources = (int) sql_getfetsel('id_rubrique', 'spip_rubriques', 'titre=' . sql_quote('Ressources'));
	}
	return $id_ressources;
}

/**
 * Sous-rubriques directes de "Ressources" (les onglets de la page
 * Ressources), publiées ou non, dans l'ordre du back-office.
 *
 * @return array id_rubrique => titre (sans numéro)
 */
function thematique_sous_rubriques_ressources() {
	static $sous_rubriques = null;
	if ($sous_rubriques !== null) {
		return $sous_rubriques;
	}

	$sous_rubriques = [];
	$id_ressources = thematique_id_rubrique_ressources();
	if (!$id_ressources) {
		return $sous_rubriques;
	}

	include_spip('inc/filtres');
	$rubriques = sql_allfetsel(
		'id_rubrique, titre, 0+titre AS num',
		'spip_rubriques',
		'id_parent=' . intval($id_ressources),
		'',
		'num, titre'
	);
	foreach ($rubriques as $rubrique) {
		$sous_rubriques[(int) $rubrique['id_rubrique']] = supprimer_numero($rubrique['titre']);
	}
	return $sous_rubriques;
}

/**
 * Onglets de la page Ressources : sous-rubriques de "Ressources" contenant
 * au moins une ressource publiée (toutes années), vide s'il y en a moins de
 * deux — un seul onglet listerait la même chose que "Voir tout".
 *
 * @return array id_rubrique => titre (sans numéro)
 */
function thematique_onglets_ressources() {
	static $onglets = null;
	if ($onglets !== null) {
		return $onglets;
	}

	$sous_rubriques = thematique_sous_rubriques_ressources();
	$avec_contenu = [];
	if ($sous_rubriques) {
		$avec_contenu = array_column(sql_allfetsel(
			'DISTINCT id_rubrique',
			'spip_articles',
			[sql_in('id_rubrique', array_keys($sous_rubriques)), 'statut=' . sql_quote('publie')]
		), 'id_rubrique');
	}
	$onglets = array_intersect_key($sous_rubriques, array_flip(array_map('intval', $avec_contenu)));
	if (count($onglets) < 2) {
		$onglets = [];
	}
	return $onglets;
}

/**
 * L'auteur $id_auteur a-t-il le droit de créer un article dans la rubrique
 * $id_rubrique ?
 *
 * Un admin a accès à tout. Sinon, la rubrique globale "Ressources" et ses
 * sous-rubriques sont ouvertes à tout rédacteur (cf
 * public_publier_article.php, qui n'accepte pour une ressource que l'une de
 * ces rubriques, indépendamment de la valeur postée).
 * Pour toute autre rubrique, l'auteur doit y être effectivement lié
 * (spip_auteurs_liens) : sa/ses classe(s), son(ses) projet(s)
 * d'intervenant, le blog pédagogique — même mécanisme que
 * thematique_id_rubrique_classe/_auteur.
 *
 * Appelée à la fois par autoriser_rubrique_creerarticledans()
 * (thematique_autoriser.php) ET directement par
 * formulaires/public_publier_article.php : le hook `autoriser()` est
 * shadowé sur les sites où l'option "Auteur modifie article" du plugin
 * contrib `autorite` est active (déclare sa propre
 * autoriser_rubrique_creerarticledans(), très permissive — cf le
 * commentaire dans thematique_autoriser.php), ce qui rendrait la
 * restriction inopérante si on ne comptait que sur `autoriser()`.
 *
 * @param int $id_auteur
 * @param int $id_rubrique
 * @return bool
 */
function thematique_auteur_peut_creer_dans_rubrique($id_auteur, $id_rubrique) {
	$id_auteur = intval($id_auteur);
	$id_rubrique = intval($id_rubrique);
	if (!$id_auteur || !$id_rubrique) {
		return false;
	}

	if (thematique_donner_role($id_auteur) === 'admin') {
		return true;
	}

	// cf thematique_hierarchie_a_mot : même logique de remontée des
	// ascendants (thematique_ascendants_rubrique inclut $id_rubrique
	// lui-même), pour couvrir le cas d'un auteur lié à une rubrique parente
	// (ex. la classe) plutôt qu'à la sous-rubrique précise visée (ex. une
	// mission) - un lien direct exact sur $id_rubrique ne suffit pas.
	$ascendants = thematique_ascendants_rubrique($id_rubrique);
	if (!$ascendants) {
		return false;
	}

	$id_ressources = thematique_id_rubrique_ressources();
	if ($id_ressources && in_array($id_ressources, $ascendants)) {
		return true;
	}

	// Intervenant lié à une hiérarchie "consignes" : autorisé à créer dans
	// les hiérarchies "travail_en_cours" (rubriques de classe où les réponses
	// sont déposées). C'est le parcours attendu pour un intervenant qui répond
	// à une mission : il est lié à ses projets/consignes (SSO) mais PAS aux
	// rubriques de classe cibles, donc le check d'ancêtre ci-dessous
	// échouerait systématiquement.
	if (thematique_auteur_a_mot_dans_hierarchie($id_auteur, 'consignes')) {
		foreach ($ascendants as $asc) {
			if (thematique_hierarchie_a_mot($asc, 'travail_en_cours')) {
				return true;
			}
		}
	}

	return (bool) sql_countsel(
		'spip_auteurs_liens',
		'id_auteur=' . $id_auteur . " AND objet='rubrique' AND id_objet IN (" . implode(',', $ascendants) . ')'
	);
}

/**
 * L'auteur peut-il publier dans la rubrique portant ce mot-clé (agenda
 * "blogs", salle des profs "evenements") ? Même règle qu'à l'envoi du
 * formulaire (thematique_auteur_peut_creer_dans_rubrique()), pour n'afficher
 * dans le menu "Publier" que ce qui aboutira : un prof hors SSO, sans lien
 * vers l'agenda, y voyait l'entrée puis obtenait "Accès interdit".
 *
 * @param int $id_auteur
 * @param string $titre_mot
 * @return bool
 */
function thematique_peut_publier_dans_mot($id_auteur, $titre_mot) {
	$id_rubrique = thematique_id_rubrique_a_mot($titre_mot);
	$peut = thematique_auteur_peut_creer_dans_rubrique($id_auteur, $id_rubrique);

	// TEMP : diagnostic de l'entrée agenda absente du menu Publier
	$liens = $id_auteur ? array_column(sql_allfetsel(
		'id_objet',
		'spip_auteurs_liens',
		'id_auteur=' . intval($id_auteur) . " AND objet='rubrique'"
	), 'id_objet') : [];
	spip_log(
		"peut_publier_dans_mot auteur #$id_auteur mot=$titre_mot id_mot=" . thematique_id_mot($titre_mot)
			. " id_rubrique=$id_rubrique rôle=" . (thematique_donner_role($id_auteur) ?? 'aucun')
			. ' liens=' . implode(',', $liens) . ' => ' . ($peut ? 'oui' : 'non'),
		'cioidc'
	);

	return $peut;
}

/**
 * Un `id_consigne` référence-t-il bien une mission ("consigne") réelle et
 * publiée ? `id_consigne` est un champ extra bigint posté tel
 * quel par le formulaire public de publication
 * (formulaires/public_publier_article.php) : sans ce contrôle, un
 * id_consigne arbitraire (pointant vers n'importe quel autre article, publié
 * ou non, mission ou pas) était accepté sans vérification et écrit sur
 * l'article créé/modifié.
 *
 * Une "consigne" est un article dont le type porté par sa rubrique
 * (cf thematique_type_objet_rubrique) est 'consignes' — et non lui-même une
 * réponse (thematique_type_objet_article() renverrait alors
 * 'travail_en_cours', jamais 'consignes').
 *
 * @param int $id_consigne
 * @return bool
 */
function thematique_consigne_valide($id_consigne) {
	$id_consigne = intval($id_consigne);
	if (!$id_consigne) {
		return false;
	}

	$statut = sql_getfetsel('statut', 'spip_articles', 'id_article=' . $id_consigne);
	if ($statut !== 'publie') {
		return false;
	}

	return thematique_type_objet_article($id_consigne) === 'consignes';
}

/**
 * Extensions de fichier acceptées pour un document joint à une mission,
 * passées au formulaire commun du plugin ccn
 * (#FORMULAIRE_CCN_JOINDRE_DOCUMENT{id, article, #CONST{_THEMATIQUE_EXTENSIONS_DOCUMENT_MISSION}, label},
 * cf formulaires/public_publier_article.html et
 * noisettes/sidebar/bloc_ajout_document_onglets.html), qui en déduit
 * l'attribut accept et refuse les autres formats côté serveur. Définie ici
 * (thematique_fonctions.php, chargé pour toute compilation de squelette du
 * plugin) pour être disponible partout.
 */
define('_THEMATIQUE_EXTENSIONS_DOCUMENT_MISSION', ['gif', 'jpg', 'jpeg', 'png', 'mp3', 'mp4', 'pdf']);

/**
 * Liste lisible des extensions acceptées pour un document de mission
 * ("gif, jpg, jpeg, png, mp3, mp4, pdf"), pour le texte d'aide affiché sous la
 * zone de dépôt (cf lang:formats_autorises_document,
 * noisettes/sidebar-etape-2-container dans formulaires/public_publier_article.html).
 *
 * Appelée comme filtre (#VAL{1}|thematique_extensions_document_mission_liste) :
 * SPIP exige toujours un premier paramètre pipé même si la valeur n'est pas
 * utilisée.
 *
 * @param mixed $valeur_ignoree Non utilisé, cf. remarque d'appel ci-dessus
 * @return string
 */
function thematique_extensions_document_mission_liste($valeur_ignoree = null) {
	static $liste = null;
	if ($liste === null) {
		$liste = implode(', ', _THEMATIQUE_EXTENSIONS_DOCUMENT_MISSION);
	}

	return $liste;
}

/**
 * Classes de l'année avec leur contenu, pour la page de nettoyage des classes
 * vides (prive/squelettes/contenu/thematique_classes_vides.html).
 *
 * @param string $annee
 * @return array
 */
function thematique_classes_nettoyage($annee) {
	include_spip('inc/thematique_classes_vides');
	return thematique_classes_annee_avec_contenu($annee);
}

/**
 * Referme les balises HTML mal équilibrées d'un texte saisi par un
 * utilisateur, avant de l'afficher dans une structure qui en dépend.
 *
 * SPIP (propre) laisse passer tel quel le HTML brut d'un texte d'article : un
 * `</div>` en trop (copier-coller depuis Word ou une page web) referme alors
 * les blocs du squelette qui l'entourent. Dans les onglets #mission-tabs
 * (cf js/custom-tabs.js), la suite de la page se retrouve enfant direct du
 * conteneur : un "Onglet 2" sans titre apparaît et les vrais onglets
 * (Discussions, Suivi des réponses) disparaissent.
 *
 * On passe par l'algorithme d'analyse de fragment HTML5 (innerHTML d'un div,
 * PHP 8.4) : c'est exactement ce que fera le navigateur, sauf que le
 * fragment ne peut pas refermer son conteneur — les balises fermantes
 * orphelines sont ignorées et les ouvrantes refermées en fin de texte. Rien
 * n'est filtré (iframes, scripts d'intégration conservés), contrairement à
 * |safehtml.
 *
 * @param string $html
 * @return string
 */
function thematique_html_equilibre($html) {
	$html = (string) $html;
	if (strpos($html, '<') === false || !class_exists(\Dom\HTMLDocument::class)) {
		return $html;
	}

	$document = \Dom\HTMLDocument::createFromString('<!doctype html><body><div></div>', LIBXML_NOERROR);
	$conteneur = $document->body->firstElementChild;
	$conteneur->innerHTML = $html;

	return $conteneur->innerHTML;
}
