<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Passe en lecture les années dont la date de finalisation est atteinte (cf
 * fictions_finalisation_annee()). Enregistrée via le pipeline taches_generales_cron
 * (fictions_pipelines.php), toutes les 24h. Désactivable via _CCN_PROJET_ACTIVE.
 *
 * @param int $last
 * @return int
 */
function genie_fictions_finalisation_dist($last) {
	if (defined('_CCN_PROJET_ACTIVE') && !_CCN_PROJET_ACTIVE) {
		return 1;
	}
	include_spip('inc/fictions_finalisation');
	foreach (fictions_annees_configurees() as $annee) {
		fictions_finalisation_annee($annee);
	}
	return 1;
}
