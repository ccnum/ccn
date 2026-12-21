<?php

// annee_rub, balise_ANNEE_SCOLAIRE_dist, balise_ANNEE_ACTUELLE_dist, afficher_options_date
// sont définis par le plugin ccn (ccn_fonctions.php)

include_spip('base/abstract_sql');
// Filtres LECTURE_DROITS / ECRITURE_DROITS / EST_AUTEUR_DROITS des squelettes
// (liste-cadavres-auteur*.html, rubrique-cadavres.html) : SPIP ne charge que
// <prefixe>_fonctions.php, pas un fichier au nom libre — sans cette inclusion,
// "Filtre EST_AUTEUR_DROITS non défini".
include_spip('lecturedroits');

/**
 * Retourne l'ID du mot-clé correspondant au titre donné, avec cache par requête.
 * Utilisable comme filtre SPIP : [(#VALEUR|fictions_id_mot)]
 */
function fictions_id_mot(string $titre_mot): int {
	static $cache = [];
	if (!array_key_exists($titre_mot, $cache)) {
		$cache[$titre_mot] = (int) sql_getfetsel('id_mot', 'spip_mots', 'titre=' . sql_quote($titre_mot));
	}
	return $cache[$titre_mot];
}

/**
 * Retourne l'ID de la première rubrique (à tout niveau) portant le mot-clé donné.
 * Utilisable comme filtre SPIP : [(#VALEUR|fictions_id_rubrique_a_mot)]
 */
function fictions_id_rubrique_a_mot(string $titre_mot): int {
	static $cache = [];

	if (array_key_exists($titre_mot, $cache)) {
		return $cache[$titre_mot];
	}

	$id_mot = fictions_id_mot($titre_mot);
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

// Si balise_FIN_dist = false -> affichage de la grille sur la page d'accueil
// Si balise_FIN_dist = true -> affichage des couvertures et liens pdf sur la page d'accueil

function balise_FIN_dist($p) {
    $p->code = "'true'";
    return $p;
}

// Si balise_LECTURE_dist = false -> les textes sont masqués dans la vue lecture
// Si balise_LECTURE_dist = true -> les textes sont affichés dans la vue lecture

function balise_LECTURE_dist($p) {
    $p->code = "'true'";
    return $p;
}

/**
 * Masque les $nbDeCaracteresATronquerALaFin derniers caractères d'un texte
 * en remplaçant toutes les lettres (Unicode) par 'X'. Retourne une chaîne vide
 * si le texte est plus court que le seuil.
 *
 * Utilisable comme filtre SPIP : [(#DESCRIPTIF|textebrut|masquerTexteChapitre{400})]
 */
function masquerTexteChapitre(string $texteAMasquer = '', int $nbDeCaracteresATronquerALaFin = 325): string {
    if (mb_strlen($texteAMasquer) < $nbDeCaracteresATronquerALaFin) {
        return '';
    }
    $texteTronque = mb_substr($texteAMasquer, 0, mb_strlen($texteAMasquer) - $nbDeCaracteresATronquerALaFin);

    return preg_replace('/\p{L}/u', 'X', $texteTronque);
}

/**
 * Retourne les $nbDeDerniersCaracteresAAfficher derniers caractères d'un texte,
 * précédés de $chaineAConcatenerAuDebut. Retourne le texte complet si sa longueur
 * est inférieure au seuil.
 *
 * Utilisable comme filtre SPIP : [(#DESCRIPTIF|textebrut|recupererDernieresLignesChapitres{400})]
 */
function recupererDernieresLignesChapitres(string $texteChapitre = '', int $nbDeDerniersCaracteresAAfficher = 325, string $chaineAConcatenerAuDebut = '(...)'): string {
    if (mb_strlen($texteChapitre) < $nbDeDerniersCaracteresAAfficher) {
        return $texteChapitre;
    }
    return $chaineAConcatenerAuDebut . mb_substr($texteChapitre, -$nbDeDerniersCaracteresAAfficher);
}

/**
 * Balise PAGE : retourne le nom de la page SPIP courante.
 * Détecté via $_GET['page'] ou $_SERVER['REQUEST_URI'] en fallback.
 * Utilisable dans les squelettes : [(#PAGE)]
 *
 * Pages supportées : sommaire, page, rubrique, article, forum, forum_reponse,
 *                    lecture, lecture-texte, lecture-script
 */
function balise_PAGE_dist($p) {
	$page = '';

	// Via $_GET['page']
	if (isset($_GET['page']) && is_string($_GET['page']) && $_GET['page'] !== '') {
		$page = $_GET['page'];
	}
	// Via REQUEST_URI fallback
	else {
		$uri = $_SERVER['REQUEST_URI'] ?? '';
		$uri = parse_url($uri, PHP_URL_QUERY) ?? '';
		if (preg_match('/page=([^&]+)/', $uri, $m)) {
			$page = $m[1];
		}
	}

	$p->result = $page;
	return $p;
}

/**
 * Filtre fictions_js_page : mappe un nom de page SPIP vers le nom de fichier JS.
 * Utilisable comme filtre SPIP : [(#PAGE|fictions_js_page)]
 * Ex: sommaire -> sommaire, lecture-texte -> lecture-texte, forum -> forum
 */
function fictions_js_page($page) {
	// Mapping explicite page -> fichier JS (certains noms de page ≠ nom de fichier)
	$map = [
		'sommaire' => 'sommaire',
		'page' => 'page',
		'rubrique' => 'rubrique',
		'article' => 'page', // les articles utilisent le squelette page.html
		'forum' => 'forum',
		'forum_reponse' => 'forum',
		'lecture' => 'lecture',
		'lecture-texte' => 'lecture',
		'lecture-script' => 'lecture-script',
		'lecture_forum' => 'forum',
	];

	return isset($map[$page]) ? $map[$page] : $page;
}

/**
 * Formate une année scolaire : "2025" -> "2025/2026".
 * Utilisable comme filtre SPIP : [(#TITRE|filtre_fictions_annee_label)]
 */
function filtre_fictions_annee_label($annee) {
	$annee = intval($annee);
	if ($annee < 2000 || $annee > 2100) {
		return $annee;
	}
	return $annee . '/' . ($annee + 1);
}

/**
 * Retourne l'ID de la rubrique de l'année scolaire donnée (titre "2026"), avec cache
 * par requête. Même recherche que les squelettes ({titre==#EVAL{_ANNEE_SCOLAIRE}}{tout}) :
 * la rubrique de l'année est cherchée où qu'elle soit (ex: sous "Collèges").
 */
function fictions_id_rubrique_annee($annee): int {
	static $cache = [];
	$annee = (string) intval($annee);
	// 0 non mis en cache : la rubrique peut être créée plus loin dans la même requête
	// (cf fictions_assurer_structure_annee()).
	if (empty($cache[$annee])) {
		$cache[$annee] = (int) sql_getfetsel('id_rubrique', 'spip_rubriques', 'titre=' . sql_quote($annee), '', 'id_rubrique', '0,1');
	}
	return $cache[$annee];
}

/**
 * Retourne l'ID de l'article "chapitre 1" commun à toutes les histoires d'une année :
 * article de la rubrique de l'année portant le mot-clé "chapitre1". À partir de
 * _FICTIONS_ANNEE_CHAPITRE1_COMMUN, le premier chapitre n'est plus copié dans chaque
 * histoire mais affiché depuis cet article unique. 0 si aucun (années antérieures).
 * Utilisable comme filtre SPIP : [(#ANNEE_SCOLAIRE|fictions_id_chapitre1)]
 */
function fictions_id_chapitre1($annee): int {
	static $cache = [];
	$annee = intval($annee);
	if (array_key_exists($annee, $cache)) {
		return $cache[$annee];
	}
	$id_mot = fictions_id_mot('chapitre1');
	$id_annee = fictions_id_rubrique_annee($annee);
	if ($annee < _FICTIONS_ANNEE_CHAPITRE1_COMMUN || !$id_mot || !$id_annee) {
		return $cache[$annee] = 0;
	}
	return $cache[$annee] = (int) sql_getfetsel(
		'a.id_article',
		['spip_articles AS a', 'spip_mots_liens AS ml'],
		[
			'ml.id_objet=a.id_article',
			'ml.objet=' . sql_quote('article'),
			'ml.id_mot=' . intval($id_mot),
			'a.id_rubrique=' . intval($id_annee),
			'a.statut=' . sql_quote('publie'),
		],
		'',
		'a.id_article',
		'0,1'
	);
}

/**
 * Chapitre 1 commun de l'histoire donnée : l'année est le titre de sa rubrique parente
 * (et non _ANNEE_SCOLAIRE, qui suit le cookie du sélecteur d'année).
 * Utilisable comme filtre SPIP : [(#ID_RUBRIQUE|fictions_id_chapitre1_histoire)]
 */
function fictions_id_chapitre1_histoire($id_rubrique): int {
	$annee = sql_getfetsel(
		'p.titre',
		['spip_rubriques AS r', 'spip_rubriques AS p'],
		['p.id_rubrique=r.id_parent', 'r.id_rubrique=' . intval($id_rubrique)]
	);
	return preg_match('/^\d{4}$/', (string) $annee) ? fictions_id_chapitre1($annee) : 0;
}

/**
 * Nombre de chapitres écrits ou en cours d'écriture (publie + prop) d'une histoire.
 * Utilisable comme filtre SPIP : [(#ID_RUBRIQUE|fictions_nb_chapitres_histoire)]
 */
function fictions_nb_chapitres_histoire($id_rubrique): int {
	return (int) sql_countsel('spip_articles', [
		'id_rubrique=' . intval($id_rubrique),
		sql_in('statut', ['publie', 'prop']),
	]);
}

/**
 * Texte complet d'un chapitre lisible dans les pages publiques de lecture
 * (lecture, lecture-texte, textetravail) : histoire terminée (année sans le mot
 * année_en_ecriture, ou plus aucun chapitre à écrire ni en attente), ou
 * webmestre. Sinon ces pages affichaient en entier, même à un anonyme, les
 * chapitres qu'une histoire en cours masque (cf fictions_lecture_droits).
 *
 * Appelée comme filtre avec #SESSION{id_auteur} en argument, pour que SPIP mette
 * la page en cache par session :
 * `#ID_ARTICLE|fictions_texte_chapitre_lisible{#SESSION{id_auteur}}`
 *
 * @param int $id_article
 * @param mixed $_ Valeur ignorée (cache par session)
 * @return bool
 */
function fictions_texte_chapitre_lisible($id_article, $_ = null): bool {
	include_spip('inc/session');
	if (session_get('webmestre') === 'oui') {
		return true;
	}
	$rubrique = sql_fetsel(
		'r.id_rubrique, r.id_parent',
		'spip_articles AS a JOIN spip_rubriques AS r ON r.id_rubrique=a.id_rubrique',
		'a.id_article=' . intval($id_article)
	);
	if (!$rubrique) {
		return false;
	}
	include_spip('inc/fictions_participants');
	if (!fictions_annee_en_ecriture(intval($rubrique['id_parent']))) {
		return true;
	}
	return !sql_countsel('spip_articles', [
		'id_rubrique=' . intval($rubrique['id_rubrique']),
		sql_in('statut', ['prop', 'prepa']),
	]);
}

/**
 * Nombre de messages publiés (réponses comprises) du forum d'un chapitre.
 * Filtre : [(#ID_ARTICLE|fictions_nb_messages_forum)]. Remplace un
 * #TOTAL_BOUCLE placé après </BOUCLE_x>, vide quand la boucle FORUMS est
 * imbriquée dans une autre boucle.
 */
function fictions_nb_messages_forum($id_article): int {
	static $cache = [];
	$id_article = intval($id_article);
	return $cache[$id_article] ??= (int) sql_countsel('spip_forum', [
		"objet='article'",
		'id_objet=' . $id_article,
		"statut='publie'",
	]);
}

/**
 * Noms des classes (participants) gérées par un compte pour une année, séparés par des
 * virgules, '' si aucune. Filtre :
 * [(#SESSION{id_auteur}|fictions_noms_classes_auteur{#ENV{annee_scolaire}})]
 */
function fictions_noms_classes_auteur($id_auteur, $annee): string {
	include_spip('inc/fictions_participants');
	$classes = array_filter(
		fictions_participants_auteur(intval($annee), intval($id_auteur)),
		fn($participant) => $participant['type'] === 'classe'
	);
	return implode(', ', array_column($classes, 'nom'));
}

/**
 * Animal (emoji, cf ccn_animal()) du participant affecté à un chapitre, pion de la
 * grille des histoires. Tiré du numéro du participant dans la config de l'année,
 * fixe pour toute l'année. '' pour l'écrivain (il garde sa photo, comme les
 * intervenants de thematique) ou un chapitre sans participant. Filtre :
 * #SET{animal, #ID_ARTICLE|fictions_animal_chapitre}
 */
function fictions_animal_chapitre($id_article): string {
	include_spip('inc/fictions_plan');
	include_spip('inc/ccn_animaux');
	$id_participant = fictions_participant_chapitre(intval($id_article));
	if (!$id_participant) {
		return '';
	}
	$id_rubrique = (int) sql_getfetsel('id_rubrique', 'spip_articles', 'id_article=' . intval($id_article));
	$participant = fictions_participants(fictions_annee_histoire($id_rubrique), false)[$id_participant] ?? null;
	if (!$participant || $participant['type'] === 'ecrivain') {
		return '';
	}
	return ccn_animal($id_participant);
}

/**
 * Un compte est-il celui d'un écrivain (participant de l'année affichée) ou d'un
 * intervenant (profil ENT) ? Les autres comptes représentent des classes.
 */
function fictions_est_ecrivain(int $id_auteur): bool {
	static $cache = [];
	if (!isset($cache[$id_auteur])) {
		include_spip('inc/fictions_participants');
		$types = array_column(fictions_participants_auteur(intval(_ANNEE_SCOLAIRE), $id_auteur), 'type');
		$cache[$id_auteur] = in_array('ecrivain', $types, true)
			|| sql_getfetsel('ent_statut', 'spip_auteurs', 'id_auteur=' . $id_auteur) === 'intervenant';
	}
	return $cache[$id_auteur];
}

/**
 * Photo d'un compte : son logo SPIP, sinon, pour un écrivain ou un intervenant, sa photo
 * ENT (spip_auteurs.avatar), comme dans thematique. La photo ENT d'un prof n'est pas
 * utilisée : son compte représente une classe. Les pictogrammes par défaut de l'ENT
 * (blancs sans fond) ne comptent pas comme une photo.
 *
 * @return array{type: string, valeur: string} type 'logo' (chemin local), 'ent' (URL) ou
 *   '' (aucune), au format attendu par notifications/inc_avatar.html de ccn
 */
function fictions_avatar_auteur($id_auteur): array {
	static $cache = [];
	$id_auteur = intval($id_auteur);
	if (isset($cache[$id_auteur])) {
		return $cache[$id_auteur];
	}
	$avatar = ['type' => '', 'valeur' => ''];
	if ($id_auteur) {
		include_spip('public/quete');
		$logo = quete_logo_objet($id_auteur, 'auteur', 'on');
		if ($logo) {
			$avatar = ['type' => 'logo', 'valeur' => $logo['chemin']];
		} elseif (fictions_est_ecrivain($id_auteur)) {
			$url = (string) sql_getfetsel('avatar', 'spip_auteurs', 'id_auteur=' . $id_auteur);
			if (preg_match('#^https?://#i', $url) && !preg_match('#/avatar_(masculin|feminin|neutre)\.svg(?:\?|$)#', $url)) {
				$avatar = ['type' => 'ent', 'valeur' => $url];
			}
		}
	}
	return $cache[$id_auteur] = $avatar;
}

/**
 * Balise de la photo d'un compte (cf fictions_avatar_auteur()). Sans photo : un picto pour
 * un écrivain ou un intervenant, rien pour les autres. Filtre :
 * [(#ID_AUTEUR|fictions_photo_auteur{42,#NOM})]
 */
function fictions_photo_auteur($id_auteur, $taille = 42, $alt = ''): string {
	$taille = intval($taille);
	$avatar = fictions_avatar_auteur($id_auteur);
	if ($avatar['type'] === 'logo') {
		include_spip('inc/filtres_images_mini');
		return inserer_attribut(image_reduire($avatar['valeur'], $taille, $taille), 'alt', (string) $alt);
	}
	if ($avatar['type'] === 'ent') {
		return '<img class="photo-ent" src="' . attribut_url($avatar['valeur']) . '" width="' . $taille . '" height="' . $taille
			. '" alt="' . attribut_html((string) $alt) . '">';
	}
	return $id_auteur && fictions_est_ecrivain(intval($id_auteur)) ? '<span class="photo-secours" aria-hidden="true">✍️</span>' : '';
}

/**
 * Nom du participant (classe suivie de son collège, ou écrivain, cf
 * fictions_participant_libelle()) affecté à un chapitre, '' si aucun : c'est lui, et
 * non le compte SPIP, qui apparaît sur le site. Filtre :
 * [(#ID_ARTICLE|fictions_nom_participant_chapitre|sinon{#NOM})]
 */
function fictions_nom_participant_chapitre($id_article): string {
	include_spip('inc/fictions_plan');
	$id_participant = fictions_participant_chapitre(intval($id_article));
	if (!$id_participant) {
		return '';
	}
	$id_rubrique = (int) sql_getfetsel('id_rubrique', 'spip_articles', 'id_article=' . intval($id_article));
	$annee = fictions_annee_histoire($id_rubrique);
	$participant = fictions_participants($annee, false)[$id_participant] ?? null;
	return $participant ? fictions_participant_libelle($annee, $participant) : '';
}

/**
 * Données de la page des associations. Filtre :
 * #SET{donnees, #GET{annee}|fictions_associations_donnees}
 */
function fictions_associations_donnees_filtre($annee): array {
	include_spip('inc/fictions_plan');
	return fictions_associations_donnees(intval($annee));
}

/**
 * Calendrier d'écriture affiché aux participants (inclure/calendrier-ecriture.html) :
 * phase du jour, dates de lancement et de clôture, échéances indicatives de chaque
 * chapitre (cf fictions_plan_echeances()). Vide si l'année n'est pas en écriture
 * (mot année_en_ecriture) ou si ni lancement ni clôture ne sont fixés.
 * L'année est celle de l'histoire $id_rubrique si elle est donnée.
 * Filtre : #ENV{annee}|fictions_calendrier_ecriture{#ENV{id_rubrique}}
 */
function fictions_calendrier_ecriture($annee, $id_rubrique = 0): array {
	include_spip('inc/fictions_plan');
	if (intval($id_rubrique) && intval($id_rubrique) === (int) _FICTIONS_ID_BLOG_AUTEUR) {
		return [];
	}
	$annee = intval($id_rubrique) ? fictions_annee_histoire(intval($id_rubrique)) : intval($annee);
	if (!$annee) {
		return [];
	}
	$config = fictions_annee_config($annee);
	if ((!$config['lancement'] && !$config['cloture']) || !fictions_annee_en_ecriture(fictions_id_rubrique_annee($annee))) {
		return [];
	}
	$jour = date('Y-m-d');
	$echeances = [];
	foreach (fictions_plan_echeances($annee) as $chapitre => $echeance) {
		$echeances[] = $echeance + [
			'chapitre' => $chapitre,
			'en_cours' => $echeance['debut'] <= $jour && $jour <= $echeance['fin'],
		];
	}
	return [
		'phase' => fictions_phase_ecriture($annee, $jour),
		'lancement' => $config['lancement'],
		'cloture' => $config['cloture'],
		'echeances' => $echeances,
	];
}

/**
 * Année de la salle des profs si l'article en est une, 0 sinon. Salle des profs :
 * article tagué footer-forum (créé à la rentrée, cf inc/fictions_rentree.php) ou,
 * jusqu'en 2021, agora, rangé dans la rubrique de l'année (cf footer.html).
 * Filtre : #ENV{id_objet}|fictions_annee_salle_des_profs
 */
function fictions_annee_salle_des_profs($id_article): int {
	static $cache = [];
	$id_article = intval($id_article);
	if (!$id_article) {
		return 0;
	}
	if (!array_key_exists($id_article, $cache)) {
		$est_salle = sql_countsel(
			'spip_mots_liens AS L JOIN spip_mots AS M ON M.id_mot=L.id_mot',
			["L.objet='article'", 'L.id_objet=' . $id_article, sql_in('M.titre', ['footer-forum', 'agora'])]
		);
		$titre = $est_salle ? (string) sql_getfetsel(
			'R.titre',
			'spip_articles AS A JOIN spip_rubriques AS R ON R.id_rubrique=A.id_rubrique',
			'A.id_article=' . $id_article
		) : '';
		$cache[$id_article] = preg_match('/^\d{4}$/', trim($titre)) ? intval($titre) : 0;
	}
	return $cache[$id_article];
}

/**
 * Forum de la salle des profs que le visiteur ne peut pas lire : réservé aux
 * admins et rédacteurs (profs inscrits), comme le lien du pied de page. Vérifie
 * l'article demandé et, pour une réponse (forum_reponse), l'article du message
 * id_forum, pris lui aussi dans l'URL.
 *
 * Appelée comme filtre avec #SESSION{statut} en argument, pour que SPIP mette
 * la page en cache par session :
 * `#ENV{id_article}|fictions_forum_reserve{#SESSION{statut}, #ENV{id_forum}}`
 *
 * @param int $id_article
 * @param string $statut Statut de l'auteur en session
 * @param int $id_forum
 * @return bool
 */
function fictions_forum_reserve($id_article, $statut = '', $id_forum = 0): bool {
	if (in_array($statut, ['0minirezo', '1comite'], true)) {
		return false;
	}
	if (fictions_annee_salle_des_profs($id_article)) {
		return true;
	}
	$id_forum = intval($id_forum);
	if ($id_forum) {
		$forum = sql_fetsel('objet, id_objet', 'spip_forum', 'id_forum=' . $id_forum);
		if ($forum && $forum['objet'] === 'article' && fictions_annee_salle_des_profs($forum['id_objet'])) {
			return true;
		}
	}
	return false;
}

/**
 * Emails des profs d'une année : comptes des participants actifs (tous ceux de chaque
 * classe, écrivain) et profs inscrits au projet (groupe ENT, cf fictions_cioidc_userinfo),
 * rédacteurs ou admins, hors poubelle.
 *
 * @return string[]
 */
function fictions_emails_profs_annee(int $annee): array {
	include_spip('inc/fictions_participants');
	$config = fictions_annee_config($annee);
	$ids = array_merge(
		array_keys($config['inscrits']),
		...array_map('fictions_participant_comptes', array_values(fictions_participants($annee)))
	);
	$ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
	if (!$ids) {
		return [];
	}
	$emails = sql_allfetsel('email', 'spip_auteurs', [
		sql_in('id_auteur', $ids),
		sql_in('statut', ['0minirezo', '1comite']),
		"email<>''",
	]);
	return array_column($emails, 'email');
}
