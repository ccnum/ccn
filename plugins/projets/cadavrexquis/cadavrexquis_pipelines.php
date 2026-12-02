<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Pages du cœur (squelettes-dist) sans usage dans fictions ni petitfablab,
 * servies en 404 quand aucun des deux plugins ne les surcharge : une histoire
 * se lit dans leurs propres pages, qui masquent le texte des chapitres tant
 * que l'histoire est en cours. Celles du cœur affichaient à tout visiteur le
 * texte ou l'introduction des chapitres publiés (rubrique, flux RSS,
 * recherche, mot-clé, calendrier…), et la page article de petitfablab l'e-mail
 * du participant, enregistré dans le sous-titre. Une page surchargée par le
 * plugin du site (article et rubrique de fictions) reste servie.
 */
function cadavrexquis_styliser($flux) {
	static $pages_absentes = [
		'article', 'rubrique', 'backend', 'recherche', 'mot', 'plan',
		'nouveautes', 'auteur', 'site', 'calendrier', 'ical',
	];
	if (
		in_array($flux['args']['fond'] ?? '', $pages_absentes, true)
		&& str_starts_with((string) $flux['data'], 'squelettes-dist/')
		&& !test_espace_prive()
	) {
		$squelette = trouver_fond('404', '', true);
		if (!empty($squelette['fond'])) {
			$flux['data'] = $squelette['fond'];
		}
	}
	return $flux;
}
