<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

// Première année scolaire sélectionnable (novaterra commence en 2009).
if (!defined('_CCN_ANNEE_MIN')) {
	define('_CCN_ANNEE_MIN', 2009);
}

// Groupe libre ENT des intervenants CCN (profil ENS comme un prof, cf
// ccn_cioidc_est_intervenant()). Plusieurs noms acceptés, séparés par | (le nom peut
// contenir une virgule) : l'ancien nom reste reconnu le temps du renommage dans l'ENT.
if (!defined('_CCN_GROUPE_INTERVENANTS')) {
	define('_CCN_GROUPE_INTERVENANTS', 'CCN Intervenants, Médiateurs et Partenaires|CCN Intervenants & Médiateurs');
}

/**
 * Années scolaires (titres de rubrique « 2017 ») qui ont du contenu : année
 * par défaut (repli de _ANNEE_SCOLAIRE ci-dessous) et sélecteur d'années
 * (thematique, noisettes/menu_haut.html).
 *
 * - une année à la racine compte si son secteur a au moins un article publié ;
 * - une année rangée sous une autre rubrique (fictions, anciens sites) compte
 *   toujours : son contenu n'est pas dans son secteur, pas de test fiable ;
 * - sur un projet actif (_CCN_PROJET_ACTIVE), l'année calendaire en cours
 *   compte même vide : à la rentrée, sa structure vient d'être créée et rien
 *   n'est encore publié.
 *
 * @return int[]
 */
function ccn_annees_avec_contenu(): array {
	static $annees = null;
	if ($annees === null) {
		include_spip('base/abstract_sql');
		$rubriques = sql_allfetsel(
			'r.titre, r.id_parent, (SELECT COUNT(*) FROM spip_articles AS a WHERE a.id_secteur=r.id_rubrique AND a.statut=\'publie\') AS nb',
			'spip_rubriques AS r',
			'r.titre REGEXP ' . sql_quote('^[0-9]{4}$')
		);
		$annee_en_cours = intval(date('m')) >= 9 ? intval(date('Y')) : intval(date('Y')) - 1;
		$projet_actif = !defined('_CCN_PROJET_ACTIVE') || _CCN_PROJET_ACTIVE;
		$annees = [];
		foreach ($rubriques ?: [] as $r) {
			$annee = intval($r['titre']);
			if (
				intval($r['id_parent']) !== 0
				|| intval($r['nb']) > 0
				|| ($projet_actif && $annee === $annee_en_cours)
			) {
				$annees[$annee] = $annee;
			}
		}
		$annees = array_values($annees);
	}
	return $annees;
}

/**
 * Filtre : l'année a-t-elle du contenu ? (cf ccn_annees_avec_contenu())
 *
 * @param int|string $annee
 * @return bool
 */
function ccn_annee_avec_contenu($annee): bool {
	return in_array(intval($annee), ccn_annees_avec_contenu(), true);
}

// Calcul de l'année scolaire — cookie partagé entre tous les plugins CCN
$_annee_cookie = isset($_COOKIE['laclasse_annee_scolaire']) ? intval($_COOKIE['laclasse_annee_scolaire']) : 0;
if ($_annee_cookie >= _CCN_ANNEE_MIN && $_annee_cookie < 2100) {
	$annee_scolaire = $_annee_cookie;
} else {
	if (intval(date('m')) >= 9) {
		$annee_scolaire = intval(date('Y'));
	} else {
		$annee_scolaire = intval(date('Y')) - 1;
	}
}
unset($_annee_cookie);

// Année courante calculée (sans cookie) — utile pour le sélecteur de footer qui
// doit toujours afficher toutes les années disponibles, pas seulement celles
// jusqu'à l'année sélectionnée.
if (intval(date('m')) >= 9) {
	define('_ANNEE_ACTUELLE_CALCULEE', intval(date('Y')));
} else {
	define('_ANNEE_ACTUELLE_CALCULEE', intval(date('Y')) - 1);
}

if (isset($_GET['annee_scolaire'])) {
	$_annee_get = intval($_GET['annee_scolaire']);
	if ($_annee_get >= _CCN_ANNEE_MIN && $_annee_get < 2100) {
		$annee_scolaire = $_annee_get;
		// SameSite + Secure (si la requête arrive en https, y compris derrière l'ingress),
		// comme les cookies posés côté JS (cf thematique/squelettes/js/controleurs.js).
		$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
			|| strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
		setcookie('laclasse_annee_scolaire', $annee_scolaire, [
			'expires' => time() + 3600 * 12,
			'path' => '/',
			'secure' => $https,
			'samesite' => 'Lax',
		]);
	}
	unset($_annee_get);
}

// Ne jamais retenir une année dont la rubrique n'existe pas encore sur CETTE
// instance : le calcul calendaire ci-dessous suppose que la rentrée a déjà
// créé la rubrique de l'année en cours (cf genie/thematique_rentree_annee.php,
// déclenché le 1er septembre mais pas instantané - fenêtre de battement avant
// le prochain passage du cron), et une instance CCN peut aussi ne jamais ouvrir
// une année donnée. Sans ce repli, tout le site (menu, filtrage des boucles
// RUBRIQUES/ARTICLES par #CONST{_ANNEE_SCOLAIRE}) pointe sur une année vide.
// Repli sur la dernière rubrique d'année réellement existante (titre
// numérique pur, ex. "2025"). Les années peuvent être à la racine
// (thematique), enfants d'une rubrique tagée "rubrique-contenant-annees"
// (fictions) ou enfants d'une rubrique parente arbitraire (ex: 177 sur
// certains sites) — on cherche le titre de l'année où qu'elle se trouve.
//
// Ce repli ne s'applique que si l'année vient du calcul calendaire pur
// (pas de cookie, pas de GET) : si l'utilisateur a explicitement choisi
// une année (via le sélecteur du footer), on conserve son choix même si
// la rubrique n'existe pas — le site affichera alors simplement du vide
// plutôt que de masquer le choix en pointant vers une autre année.
//
// Les années sans contenu sont ignorées (cf ccn_annees_avec_contenu()) : sur
// un CCN archivé, une rentrée automatique passée a pu laisser une rubrique
// d'année vide, plus récente que les années réellement travaillées.
$_choix_explicite = isset($_COOKIE['laclasse_annee_scolaire'])
	|| isset($_GET['annee_scolaire']);
if (!$_choix_explicite) {
	$_annees = array_filter(
		ccn_annees_avec_contenu(),
		function ($annee) use ($annee_scolaire) {
			return $annee <= $annee_scolaire;
		}
	);
	if ($_annees) {
		$annee_scolaire = max($_annees);
	} else {
		// Aucune année avec contenu : dernière rubrique d'année existante.
		include_spip('base/abstract_sql');
		$_annee_existante = sql_getfetsel(
			'titre',
			'spip_rubriques',
			'titre REGEXP ' . sql_quote('^[0-9]{4}$') . ' AND titre<=' . sql_quote((string) $annee_scolaire),
			'',
			'titre DESC',
			'0,1'
		);
		if ($_annee_existante !== null && $_annee_existante !== false && $_annee_existante !== '') {
			$annee_scolaire = intval($_annee_existante);
		}
		unset($_annee_existante);
	}
	unset($_annees);
}
unset($_choix_explicite);

$annee_scolaire = intval($annee_scolaire);
define('_ANNEE_SCOLAIRE', $annee_scolaire);
define('_COOKIE_ANNEE_SCOLAIRE', 'laclasse_annee_scolaire');
define('_DATE_DEBUT', $annee_scolaire . '-09-01');
define('_DATE_FIN', ($annee_scolaire + 1) . '-09-01');

// Limite de taille des documents (hors mp4, poussés vers Vimeo), en Mo.
// Utilisée par ccn_verifier_uploads() (inc/uploads.php) et affichable en
// squelette via #CONST{_CCN_UPLOAD_TAILLE_MAX_MO}.
define('_CCN_UPLOAD_TAILLE_MAX_MO', 100);

// Connexion SSO : JSON complet des attributs ENT dans tmp/log/cioidc.log (cf
// inc/ccn_cioidc.php). Contient des données personnelles, élèves compris : à couper
// via la variable Docker CCN_CIOIDC_LOG_COMPLET=false (docker-entrypoint.sh).
if (!defined('_CCN_CIOIDC_LOG_COMPLET')) {
	define('_CCN_CIOIDC_LOG_COMPLET', true);
}

// Envoi de fichiers suspendu (faille PHP sur les requêtes multipart) :
// CCN_UPLOADS_SUSPENDUS=true dans l'image Docker (docker-entrypoint.sh, qui fait
// aussi refuser ces requêtes par Apache). Hors Docker (ddev), sans effet.
if (!defined('_CCN_UPLOADS_SUSPENDUS')) {
	define('_CCN_UPLOADS_SUSPENDUS', false);
}

// Droit à la déconnexion (cf inc/ccn_deconnexion.php) : les e-mails de
// notification produits entre ces deux heures, ou le week-end, partent au
// premier instant ouvré suivant (avec 20h -> 7h : lendemain ou lundi à 7h).
// La plage peut passer minuit (début > fin) ou tenir dans la journée (début <
// fin, pratique pour tester) ; début = fin : seul le week-end est au repos.
if (!defined('_CCN_DECONNEXION_HEURE_DEBUT')) {
	define('_CCN_DECONNEXION_HEURE_DEBUT', 20);
}
if (!defined('_CCN_DECONNEXION_HEURE_FIN')) {
	define('_CCN_DECONNEXION_HEURE_FIN', 7);
}

/**
 * Surcharge de inc_notifications_dist() (charger_fonction('notifications', 'inc')
 * préfère inc_notifications) : borne chaque événement de notification
 * (publication d'article, commentaire...) pour que les e-mails qu'il envoie
 * soient différés en période de repos, sans toucher à ceux que le cœur envoie
 * directement (mot de passe oublié, inscription), cf inc/ccn_deconnexion.php.
 *
 * Définie ici plutôt que dans un fichier inc/ : charger_fonction() ne trouve une
 * surcharge sans _dist que si elle existe déjà, ou dans un fichier
 * inc/notifications.php qui masquerait celui du cœur.
 *
 * @param string $quoi
 * @param int $id
 * @param array $options
 */
function inc_notifications($quoi, $id = 0, $options = []) {
	include_spip('inc/notifications');
	include_spip('inc/ccn_deconnexion');
	ccn_deconnexion_notification_debut();
	try {
		inc_notifications_dist($quoi, $id, $options);
	} finally {
		ccn_deconnexion_notification_fin();
	}
}
