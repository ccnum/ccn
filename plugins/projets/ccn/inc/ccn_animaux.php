<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Animaux (emoji) des CCN : avatar d'une classe dans thematique (classe_icone()),
 * pion d'un participant dans fictions (fictions_animal_chapitre()).
 */
const CCN_ANIMAUX = ['🐝', '🦩', '🦉', '🦔', '🐟', '🐙', '🐜', '🦁', '🦋', '🦊'];

/**
 * Animal d'un numéro (rang), pris modulo le nombre d'animaux.
 *
 * @param int $numero
 * @return string
 */
function ccn_animal($numero): string {
	return CCN_ANIMAUX[((int) $numero % count(CCN_ANIMAUX) + count(CCN_ANIMAUX)) % count(CCN_ANIMAUX)];
}
