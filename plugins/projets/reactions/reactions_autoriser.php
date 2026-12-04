<?php
/**
 * Autorisations du plugin Reactions
 *
 * @plugin     Reactions
 * @package    SPIP\Reactions\Autorisations
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Autorisation : voir les réactions et leurs compteurs
 *
 * Ouvert à tout le monde par défaut. Surcharger cette fonction dans
 * mes_options.php si besoin de restreindre (ex: contenu privé).
 *
 * @param string $faire
 * @param string $type
 * @param int $id
 * @param array|null $qui
 * @param array $opt
 * @return bool
 */
function autoriser_reactionvoir_dist($faire, $type, $id, $qui, $opt) {
	return reactions_objet_visible($type, intval($id), $qui);
}

/**
 * L'objet de la réaction est-il visible de $qui ? Pour un article, ceux que
 * thematique affiche à tout visiteur (publiés et proposés), sinon
 * autorisation voir de SPIP. L'objet vient de l'URL de la page : sans ce
 * contrôle, on réagissait à un article en préparation ou refusé, et on en
 * lisait les compteurs.
 *
 * @param string $objet
 * @param int $id_objet
 * @param array|null $qui
 * @return bool
 */
function reactions_objet_visible($objet, $id_objet, $qui = null) {
	$objet = (string) $objet;
	if (!$id_objet || !preg_match('/^\w+$/', $objet)) {
		return false;
	}
	if (
		$objet === 'article'
		&& sql_countsel('spip_articles', 'id_article=' . intval($id_objet) . " AND statut IN ('publie','prop')")
	) {
		return true;
	}
	return autoriser('voir', $objet, $id_objet, $qui);
}

/**
 * Autorisation : poser une réaction
 *
 * Par défaut : ouvert aux connectés, et aux anonymes si la config
 * du plugin l'autorise (reactions_anonymes_autorises()).
 *
 * @param string $faire
 * @param string $type
 * @param int $id
 * @param array|null $qui
 * @param array $opt
 * @return bool
 */
function autoriser_reactionposer_dist($faire, $type, $id, $qui, $opt) {
	if (!reactions_objet_visible($type, intval($id), $qui)) {
		return false;
	}
	if (!empty($qui['id_auteur'])) {
		return true;
	}
	include_spip('reactions_fonctions');
	return reactions_anonymes_autorises();
}

/**
 * Autorisation : configurer le plugin (page de config)
 *
 * Réservé aux administrateurs complets, comme toute config de plugin.
 *
 * @param string $faire
 * @param string $type
 * @param int $id
 * @param array|null $qui
 * @param array $opt
 * @return bool
 */
function autoriser_reactionconfigurer_dist($faire, $type, $id, $qui, $opt) {
	return !empty($qui['statut']) && $qui['statut'] === '0minirezo' && empty($qui['restreint']);
}