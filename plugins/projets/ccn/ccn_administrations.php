<?php

/**
 * Installation / migration du socle ccn : champs extras communs (cf
 * base/ccn_cextras.php). Sur un site thematique, ent_statut et avatar existent déjà (déclarés
 * par thematique jusque-là) : cextras_api_upgrade() n'ajoute que les colonnes absentes.
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

include_spip('inc/cextras');
include_spip('base/ccn_cextras');

function ccn_upgrade($nom_meta_base_version, $version_cible) {
	$maj = [];

	$maj['create'] = [];
	cextras_api_upgrade(ccn_declarer_champs_extras(), $maj['create']);

	// spip_auteurs.avatar (photo ENT), jusque-là propre à thematique
	$maj['1.0.1'] = [];
	cextras_api_upgrade(ccn_declarer_champs_extras(), $maj['1.0.1']);

	include_spip('base/upgrade');
	maj_plugin($nom_meta_base_version, $version_cible, $maj);
}

/**
 * Désinstallation : on garde les colonnes ent_statut et avatar, utilisées aussi par thematique.
 */
function ccn_vider_tables($nom_meta_base_version) {
	effacer_meta($nom_meta_base_version);
}
