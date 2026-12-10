<?php

/**
 * Installation / migration du socle ccn : champs extras communs (cf
 * base/ccn_cextras.php). Sur un site thematique, ent_statut existe déjà (déclaré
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

	include_spip('base/upgrade');
	maj_plugin($nom_meta_base_version, $version_cible, $maj);
}

/**
 * Désinstallation : on garde la colonne ent_statut, utilisée aussi par thematique.
 */
function ccn_vider_tables($nom_meta_base_version) {
	effacer_meta($nom_meta_base_version);
}
