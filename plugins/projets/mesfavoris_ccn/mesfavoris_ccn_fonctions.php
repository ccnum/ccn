<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

function favoris_ccn_categories($dummy = '') {
	return [
		'feu'   => ['html' => '&#128293;', 'label' => 'Feu'],
		'coeur' => ['html' => '&#10084;&#65039;', 'label' => 'Cœur'],
		'pouce' => ['html' => '&#128077;', 'label' => 'Pouce'],
	];
}

/** Filtre SPIP : encode une valeur en JSON. */
function favoris_ccn_json($val) {
	return json_encode($val, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE);
}

/**
 * Filtre SPIP : nom accessible d'un bouton de réaction, avec décompte
 * ("Réagir avec Feu, 3 réactions"). Fait en PHP plutôt qu'en assemblant
 * la chaîne dans le squelette : le compilateur SPIP grignote les espaces
 * autour des balises quand elles sont mélangées à du texte littéral.
 */
function favoris_ccn_aria_label($label, $nb) {
	$nb = (int) $nb;
	return 'Réagir avec ' . $label . ', ' . $nb . ' réaction' . ($nb === 1 ? '' : 's');
}

/**
 * Retourne un tableau ['feu' => 3, 'coeur' => 1, 'pouce' => 0]
 * pour un objet donné.
 */
function favoris_ccn_compter($objet, $id_objet) {
	$categories = favoris_ccn_categories();
	$compteurs  = array_fill_keys(array_keys($categories), 0);

	$rows = sql_allfetsel(
		'categorie, COUNT(*) as total',
		'spip_favoris',
		[
			'objet = '    . sql_quote($objet),
			'id_objet = ' . intval($id_objet),
			'categorie IN (' . implode(',', array_map('sql_quote', array_keys($categories))) . ')',
		],
		'categorie'
	);

	foreach ($rows as $row) {
		if (isset($compteurs[$row['categorie']])) {
			$compteurs[$row['categorie']] = (int) $row['total'];
		}
	}

	return $compteurs;
}

/**
 * Retourne la catégorie du favori de l'auteur connecté sur cet objet,
 * ou '' s'il n'en a pas.
 */
function favoris_ccn_mon_favori($objet, $id_objet) {
	$id_auteur = intval($GLOBALS['visiteur_session']['id_auteur'] ?? 0);
	if (!$id_auteur) {
		return '';
	}

	$row = sql_fetsel(
		'categorie',
		'spip_favoris',
		[
			'id_auteur = ' . $id_auteur,
			'id_objet = '  . intval($id_objet),
			'objet = '     . sql_quote($objet),
		]
	);

	return $row ? $row['categorie'] : '';
}

/**
 * Le visiteur peut-il voir l'objet mis en favori ? Pour un article, ceux que
 * thematique affiche à tout visiteur (publiés et proposés, cf
 * ressource_detail2.html), sinon autorisation voir de SPIP.
 *
 * @param string $objet
 * @param int $id_objet
 * @return bool
 */
function mesfavoris_ccn_objet_visible(string $objet, int $id_objet): bool {
	if (
		$objet === 'article'
		&& sql_countsel('spip_articles', 'id_article=' . intval($id_objet) . " AND statut IN ('publie','prop')")
	) {
		return true;
	}
	include_spip('inc/autoriser');
	return autoriser('voir', $objet, $id_objet);
}

