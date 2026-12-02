<?php

/***************************************************************************
 * \
 *  SPIP, Systeme de publication pour l'internet                           *
 *                                                                         *
 *  Copyright (c) 2001-2012                                                *
 *  Arnaud Martin, Antoine Pitrou, Philippe Riviere, Emmanuel Saint-James  *
 *                                                                         *
 *  Ce programme est un logiciel libre distribue sous licence GNU/GPL.     *
 *  Pour plus de details voir le fichier COPYING.txt ou l'aide en ligne.   *
\
 ***************************************************************************/

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

include_spip('inc/actions');
include_spip('inc/editer');

// http://doc.spip.org/@inc_editer_article_dist
function formulaires_editer_article_charger_dist($id_article = 'new', $id_rubrique = 0, $retour = '', $lier_trad = 0, $config_fonc = 'articles_edit_config', $row = [], $hidden = '') {
	$valeurs = formulaires_editer_objet_charger('article', $id_article, $id_rubrique, $lier_trad, $retour, $config_fonc, $row, $hidden);
	// il faut enlever l'id_rubrique car la saisie se fait sur id_parent
	// et id_rubrique peut etre passe dans l'url comme rubrique parent initiale
	// et sera perdue si elle est supposee saisie
	return $valeurs;
}

/**
 * Identifier le formulaire en faisant abstraction des parametres qui
 * ne representent pas l'objet edite
 */
function formulaires_editer_article_identifier_dist($id_article = 'new', $id_rubrique = 0, $retour = '', $lier_trad = 0, $config_fonc = 'articles_edit_config', $row = [], $hidden = '') {
	return serialize([intval($id_article), $lier_trad]);
}

// Choix par defaut des options de presentation
// http://doc.spip.org/@articles_edit_config
function articles_edit_config($row) {
	global $spip_lang;

	$config = $GLOBALS['meta'];
	$config['lignes'] = 8;
	$config['langue'] = $spip_lang;

	$config['restreint'] = ($row['statut'] == 'publie');
	return $config;
}

function formulaires_editer_article_verifier_dist($id_article = 'new', $id_rubrique = 0, $retour = '', $lier_trad = 0, $config_fonc = 'articles_edit_config', $row = [], $hidden = '') {
	// auto-renseigner le titre si il n'existe pas
	titre_automatique('titre', ['descriptif', 'chapo', 'texte']);
	// on ne demande pas le titre obligatoire : il sera rempli a la volee dans editer_article si vide
	$erreurs = formulaires_editer_objet_verifier('article', $id_article, ['id_parent']);
	if (!function_exists('autoriser')) {
		include_spip('inc/autoriser'); // si on utilise le formulaire dans le public
	}
	if (
		!isset($erreurs['id_parent'])
		and !autoriser('creerarticledans', 'rubrique', _request('id_parent'))
	) {
		$erreurs['id_parent'] = _T('info_creerdansrubrique_non_autorise');
	}
	// Création d'un chapitre : dans la rubrique de l'histoire passée au formulaire
	// (argument signé), pas dans un id_parent posté, et 5 chapitres au plus — la
	// limite n'était appliquée que par inclure/rubrique.html (audit 2026-10).
	// La rubrique passée au formulaire vient de rub_jeu, dans l'URL de la page
	// ecriture : il faut pouvoir la modifier (animateur de l'atelier, admin
	// restreint), sinon on publiait un chapitre dans l'histoire d'un autre atelier
	// ou dans une rubrique hors jeu (valider_chapitre lève ensuite le contrôle).
	if (!intval($id_article) && intval($id_rubrique)) {
		if (
			intval(_request('id_parent')) !== intval($id_rubrique)
			or !autoriser('modifier', 'rubrique', intval($id_rubrique))
		) {
			$erreurs['id_parent'] = _T('info_creerdansrubrique_non_autorise');
		} elseif (sql_countsel('spip_articles', ['id_rubrique=' . intval($id_rubrique), "statut<>'poubelle'"]) >= 5) {
			$erreurs['message_erreur'] = _T('petitfablab:histoire_complete');
		}
	}
	// Le champ « Email » (soustitre) reçoit en copie les mails de valider_chapitre() :
	// une seule adresse, avec le même contrôle que valider_chapitre() (email_valide()
	// accepte aussi une liste ou « Nom <adresse> », que le mail ignorait ensuite).
	$email = trim((string) _request('soustitre'));
	if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
		$erreurs['soustitre'] = _T('info_email_invalide');
	}
	return $erreurs;
}

// http://doc.spip.org/@inc_editer_article_dist
function formulaires_editer_article_traiter_dist($id_article = 'new', $id_rubrique = 0, $retour = '', $lier_trad = 0, $config_fonc = 'articles_edit_config', $row = [], $hidden = '') {
	// ici on ignore changer_lang qui est poste en cas de trad,
	// car l'heuristique du choix de la langue est pris en charge par article_inserer
	// en fonction de la config du site et de la rubrique choisie
	set_request('changer_lang');
	// Seuls les champs du formulaire public sont enregistrés : un POST forgé
	// pouvait aussi fixer la date (ordre des chapitres), le statut, une
	// redirection (chapo =URL, virtuel) ou un lien (url_site, nom_site), que la
	// configuration du site masque à l'écriture.
	include_spip('inc/filtres');
	$champs_formulaire = ['titre', 'texte', 'surtitre', 'soustitre', 'ps', 'descriptif', 'id_parent'];
	$champs_ignores = array_merge(
		(array) objet_info('article', 'champs_editables'),
		['date', 'date_redac', 'statut', 'lang', 'virtuel', 'changer_virtuel']
	);
	foreach (array_diff($champs_ignores, $champs_formulaire) as $champ) {
		set_request($champ, null);
	}
	// Adresse enregistrée telle que vérifiée (sans espaces autour)
	set_request('soustitre', trim((string) _request('soustitre')));
	$res = formulaires_editer_objet_traiter('article', $id_article, $id_rubrique, $lier_trad, $retour, $config_fonc, $row, $hidden);
	// La page ecriture publie le chapitre au retour (valider_chapitre) : on y passe
	// un jeton lié à l'auteur et à l'article, sans lequel un simple lien GET
	// suffisait à publier le brouillon d'un auteur connecté (CSRF, audit 2026-10).
	if (!empty($res['redirect']) && !empty($res['id_article'])) {
		include_spip('inc/securiser_action');
		$res['redirect'] = parametre_url(
			$res['redirect'],
			'valider',
			calculer_action_auteur('valider_chapitre-' . intval($res['id_article'])),
			'&'
		);
	}
	return $res;
}
