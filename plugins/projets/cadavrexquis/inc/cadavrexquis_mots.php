<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Supprime les mots-clés liés à aucun contenu, sauf ceux de $a_garder (titres que
 * le code du site cherche, même quand ils ne sont pas encore posés), puis les
 * groupes de mots que cette suppression a vidés. Fictions et petitfablab, copiés
 * à l'origine d'un site thematique, gardaient ses mots (consignes, ressources,
 * trombinoscope...) sans s'en servir.
 *
 * @param string[] $a_garder titres de mots à garder même sans liaison
 * @return string[] titres des mots supprimés
 */
function cadavrexquis_nettoyer_mots(array $a_garder): array {
	$where = ['L.id_mot IS NULL'];
	if ($a_garder) {
		$where[] = sql_in('M.titre', $a_garder, 'NOT');
	}
	$mots = sql_allfetsel(
		'M.id_mot, M.titre, M.id_groupe',
		'spip_mots AS M LEFT JOIN spip_mots_liens AS L ON L.id_mot=M.id_mot',
		$where,
		'M.id_mot'
	);
	if (!$mots) {
		return [];
	}
	sql_delete('spip_mots', sql_in('id_mot', array_column($mots, 'id_mot')));
	foreach (array_unique(array_column($mots, 'id_groupe')) as $id_groupe) {
		if (!sql_countsel('spip_mots', 'id_groupe=' . intval($id_groupe))) {
			sql_delete('spip_groupes_mots', 'id_groupe=' . intval($id_groupe));
		}
	}
	$titres = array_column($mots, 'titre');
	spip_log('mots-clés sans liaison supprimés : ' . implode(', ', $titres), 'cadavrexquis');
	return $titres;
}
