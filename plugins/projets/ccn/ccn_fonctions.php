<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

function annee_rub($idr) {
	$annee_scolaire = 0;
	$date = sql_getfetsel('maj', 'spip_rubriques', 'id_rubrique=' . intval($idr));
	if ($date != '') {
		$annee_scolaire = intval(substr($date, 0, 4));
		$mois_scolaire = intval(substr($date, 5, 2));
		if ($mois_scolaire < 9) {
			$annee_scolaire--;
		}
	}
	return $annee_scolaire;
}

function balise_ANNEE_SCOLAIRE_dist($p) {
	// _ANNEE_SCOLAIRE est calculé et validé dans ccn_options.php
	$p->code = '_ANNEE_SCOLAIRE';
	return $p;
}

/**
 * Valeur de l'attribut HTML accept="" à poser sur un input file, pour que
 * le sélecteur de fichiers du navigateur ne propose pas d'emblée des
 * formats de toute façon rejetés côté serveur par ccn_verifier_uploads()
 * (cf inc/uploads.php, chargé ici à la volée car pas autoload).
 */
function balise_ATTRIBUT_ACCEPT_DOCUMENTS_dist($p) {
	$p->code = 'ccn_attribut_accept_documents_balise()';
	return $p;
}

function ccn_attribut_accept_documents_balise() {
	include_spip('inc/uploads');
	return ccn_attribut_accept_documents();
}

function balise_ANNEE_ACTUELLE_dist($p) {
	if (intval(date('m')) >= 9) {
		$p->code = intval(date('Y'));
	} else {
		$p->code = intval(date('Y')) - 1;
	}
	return $p;
}

function afficher_options_date($annee, $mois, $annee_scolaire, $annee_max = null) {
	$texte = '';
	// _ANNEE_SCOLAIRE (ccn_options.php) plutôt qu'un calcul calendaire brut :
	// la rubrique racine de l'année scolaire réelle peut ne pas encore exister
	// (rentrée pas encore jouée) - _ANNEE_SCOLAIRE se replie déjà sur la
	// dernière année existante, ce qui évite de lister ici une option d'année
	// sans contenu. Si $annee_max est passé, il est utilisé à la place (utile
	// pour le sélecteur de footer où on veut toujours afficher toutes les
	// années disponibles, pas seulement celles jusqu'à l'année sélectionnée).
	$annee_actuelle = $annee_max ?? _ANNEE_SCOLAIRE;
	if ($mois < 9) {
		$annee--;
	}
	for ($i = $annee_actuelle; $i >= $annee; $i--) {
		$j = $i + 1;
		$texte .= "<option value='$i'";
		if ($i == $annee_scolaire) {
			$texte .= ' selected';
		}
		$texte .= ">$i/$j</option>";
	}
	return $texte;
}

/**
 * URL du lecteur Vimeo (iframe) pour un document dont le fichier a été remplacé
 * par sa page Vimeo après envoi (cf plugin api_vimeo) : cette page n'est pas un
 * fichier vidéo, une balise <video> ne peut pas la lire.
 * Gère le lien privé vimeo.com/<id>/<hash> (vidéo non répertoriée).
 *
 * @param string $fichier Champ fichier du document
 * @return string URL player.vimeo.com, '' si ce n'est pas une URL Vimeo
 */
function ccn_url_lecteur_vimeo($fichier) {
	if (!preg_match('#^https?://(?:www\.)?vimeo\.com/(\d+)(?:/([0-9a-f]+))?/?(?:[?\#].*)?$#i', trim((string) $fichier), $m)) {
		return '';
	}
	return 'https://player.vimeo.com/video/' . $m[1] . (empty($m[2]) ? '' : '?h=' . $m[2]);
}

/**
 * Rubriques restreintes postées par le formulaire d'auteur (restreintes[] :
 * « rubrique|12 » ou « 12 »), au format attendu par le sélecteur de rubriques
 * (« rubrique|12 »), cf formulaires/inc-instituer_auteur.html.
 *
 * @param mixed $restreintes Valeur postée
 * @return array
 */
function ccn_restreintes_postees($restreintes) {
	$selected = [];
	foreach ((array) $restreintes as $valeur) {
		$id_rubrique = intval(str_starts_with((string) $valeur, 'rubrique|') ? substr((string) $valeur, 9) : $valeur);
		if ($id_rubrique > 0) {
			$selected[] = 'rubrique|' . $id_rubrique;
		}
	}
	return array_values(array_unique($selected));
}

/**
 * Adresse de lien saisie dans un contenu, gardée seulement si elle est en
 * http(s) ou relative : attribut_url et textebrut laissent passer un schéma
 * javascript: (ou data:), exécuté au clic sur un lien ou dans une iframe.
 * Utilisée pour les liens du pied de page de fictions et le contenu lié
 * (url_site) des articles de thematique.
 *
 * Filtre : `[(#URL_SITE|textebrut|ccn_url_http|attribut_url)]`
 *
 * @param mixed $url
 * @return string Adresse, ou chaîne vide si elle est refusée
 */
function ccn_url_http($url): string {
	$url = trim((string) $url);
	if (preg_match('#^https?://#i', $url)) {
		return $url;
	}
	// Relative : sans caractère de contrôle ni espace (un navigateur les retire
	// d'un schéma), et sans ':' avant le premier '/', '?' ou '#'.
	if ($url !== '' && !preg_match('#[\x00-\x20]#', $url) && !preg_match('#^[^/?\#]*:#', $url)) {
		return $url;
	}
	return '';
}
