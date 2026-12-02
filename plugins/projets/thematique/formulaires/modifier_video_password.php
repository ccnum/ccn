<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Formulaire de modification du mot de passe Vimeo d'un document déjà joint,
 * accessible depuis le front (cf ajouter_document.html). Répercute le
 * changement sur Vimeo via l'API (plugin api_vimeo), comme le fait déjà
 * api_vimeo_post_edition() pour une édition passant par le formulaire
 * générique d'édition de document.
 *
 * @package SPIP\Thematique\Formulaires
 *
 * @param int|string $id_document Document vidéo concerné
 * @return array Valeurs du formulaire
 */

function formulaires_modifier_video_password_charger_dist($id_document = 0) {
	$mot_de_passe = sql_getfetsel('vimeo_password', 'spip_documents', 'id_document=' . intval($id_document));

	return [
		'id_document' => $id_document,
		// Le mot de passe existant n'est jamais renvoyé au template : même
		// masqué en CSS, il resterait visible dans le code source de la page.
		'a_un_mot_de_passe' => $mot_de_passe ? 'oui' : '',
	];
}

/**
 * Vérifie les droits de modification du document.
 *
 * @param int|string $id_document Document vidéo concerné
 * @return array Erreurs, vide si aucune
 */
function formulaires_modifier_video_password_verifier_dist($id_document = 0) {
	$erreurs = [];

	include_spip('inc/autoriser');
	if (!autoriser('modifier', 'document', $id_document)) {
		$erreurs['message_erreur'] = _T('info_acces_interdit');
	}

	return $erreurs;
}

/**
 * Enregistre le mot de passe et le répercute sur Vimeo.
 *
 * @param int|string $id_document Document vidéo concerné
 * @return array Retour du traitement (message_ok, message_erreur, redirect…)
 */
function formulaires_modifier_video_password_traiter_dist($id_document = 0) {
	$res = ['editable' => true];

	// Seule une vidéo envoyée par le plugin api_vimeo (éventuellement inactif)
	// voit son mot de passe changé côté Vimeo, cf api_vimeo_document_envoye().
	include_spip('inc/api_vimeo');
	$doc = sql_fetsel('fichier, vimeo_statut', 'spip_documents', 'id_document=' . intval($id_document));
	if (!$doc || !function_exists('api_vimeo_document_envoye') || !api_vimeo_document_envoye($doc)) {
		$res['message_erreur'] = _T('thematique:erreur_maj_mot_de_passe_video');
		return $res;
	}

	$mot_de_passe = _request('vimeo_password');

	// Champ laissé vide : comme pour les autres clés secrètes du site
	// (cf champ_extra vimeo_password, 'cle_secrete' => 'oui'), on ne touche
	// pas au mot de passe existant plutôt que de le rendre public.
	if ($mot_de_passe) {
		if (!api_vimeo_set_password($doc['fichier'], $mot_de_passe)) {
			$res['message_erreur'] = _T('thematique:erreur_maj_mot_de_passe_video');
			return $res;
		}

		sql_updateq('spip_documents', ['vimeo_password' => $mot_de_passe], 'id_document=' . intval($id_document));
	}

	$res['message_ok'] = _T('thematique:mot_de_passe_video_modifie');
	// Recharge le bloc documents : referme le formulaire (ré-affiché masqué
	// par défaut) et évite d'avoir à recharger la page à la main.
	$res['message_ok'] .= "<script type='text/javascript'>"
		. "if (window.jQuery) jQuery(function(){ajaxReload('documents');});"
		. '</script>';

	return $res;
}
