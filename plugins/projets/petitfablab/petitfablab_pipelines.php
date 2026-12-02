<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Pages du cœur (squelettes-dist) sans usage dans petitfablab, servies en 404 :
 * une histoire se lit dans la page lecture, qui masque le texte des chapitres
 * tant que l'histoire est en cours. Ces pages, faute de surcharge, affichaient
 * à tout visiteur le texte ou l'introduction des chapitres publiés (rubrique,
 * flux RSS, recherche, mot-clé, plan, calendrier), et la page article l'e-mail
 * du participant, enregistré dans le sous-titre.
 */
function petitfablab_styliser($flux) {
	static $pages_absentes = [
		'article', 'rubrique', 'backend', 'recherche', 'mot', 'plan',
		'nouveautes', 'auteur', 'site', 'calendrier', 'ical',
	];
	if (in_array($flux['args']['fond'] ?? '', $pages_absentes, true) && !test_espace_prive()) {
		$squelette = trouver_fond('404', '', true);
		if (!empty($squelette['fond'])) {
			$flux['data'] = $squelette['fond'];
		}
	}
	return $flux;
}
