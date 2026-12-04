<?php
/**
 * Installation / migration de petitfablab
 *
 * Fichier <prefix>_administrations.php : seul nom chargé par SPIP pour appeler
 * petitfablab_upgrade() quand le schema du paquet.xml change.
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Hook d'upgrade appelé automatiquement par SPIP à l'activation du plugin puis
 * à chaque changement de schema dans paquet.xml.
 */
function petitfablab_upgrade($nom_meta_base_version, $version_cible) {
	$maj = [];

	// E-mails des participants (sous-titre des chapitres) laissés par les
	// histoires terminées avant que valider_chapitre() ne les vide, et par les
	// histoires abandonnées, qui n'enverront jamais le mail de fin.
	$maj['create'] = [
		['petitfablab_purger_emails_histoires'],
	];

	// Mots-clés sans liaison (reste du site thematique d'origine : consignes,
	// ressources, trombinoscope...), et groupes vidés. visible : cherché par la
	// page lecture.
	$maj['1.0.1'] = [
		['cadavrexquis_nettoyer_mots', ['visible']],
	];

	include_spip('inc/cadavrexquis_mots');
	include_spip('base/upgrade');
	maj_plugin($nom_meta_base_version, $version_cible, $maj);
}

/**
 * Désinstallation : rien à supprimer (aucune table ni meta propre).
 */
function petitfablab_vider_tables($nom_meta_base_version) {
	effacer_meta($nom_meta_base_version);
}

/**
 * Vide l'e-mail des participants des histoires terminées (5 chapitres publiés)
 * ou sans nouveau chapitre depuis plus d'un an.
 */
function petitfablab_purger_emails_histoires(): void {
	$histoires = sql_allfetsel(
		'id_rubrique',
		'spip_articles',
		'',
		'id_rubrique',
		'',
		'',
		"SUM(soustitre <> '') > 0 AND (SUM(statut = 'publie') >= 5 OR MAX(date) < "
			. sql_quote(date('Y-m-d H:i:s', strtotime('-1 year'))) . ')'
	);
	$ids = array_column($histoires, 'id_rubrique');
	include_spip('petitfablab_fonctions');
	petitfablab_vider_emails_histoires($ids);
	spip_log('e-mails des participants vidés sur ' . count($ids) . ' histoire(s)', 'petitfablab');
}
