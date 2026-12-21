<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Reconnaissance, à la connexion SSO (CIOIDC / ENT laclasse.com), d'un prof inscrit au
 * projet de l'année (groupe libre ENT "Fictions <année>"), appelée depuis
 * fictions_cioidc_userinfo() dans fictions_pipelines.php.
 *
 * Les histoires ne sont plus créées ici : une par compte enseignant ne
 * correspondait pas aux participants (classes). Elles se créent depuis la liste
 * des participants de l'année (inc/fictions_histoires.php).
 **/

include_spip('fictions_fonctions');
include_spip('inc/ccn_cioidc');

// Inscrit au projet de CE site pour l'année : un groupe libre dont le nom COMMENCE par
// "<site> <année>" (ex: "Fictions 2026" pour nom_site "fictions.laclasse.com"), même
// règle que thematique_cioidc_groupes_libres_pertinents().
function fictions_cioidc_est_inscrit(array $groupes_libres, string $nom_site, int $annee) {
	$site = ccn_cioidc_normaliser_nom(explode('.', $nom_site)[0]);
	if (!$site) {
		return false;
	}
	$prefixe = $site . $annee;
	foreach ($groupes_libres as $groupe) {
		if (str_starts_with(ccn_cioidc_normaliser_nom($groupe->name ?? ''), $prefixe)) {
			return true;
		}
	}
	return false;
}

// Photo de profil ENT recopiée dans spip_auteurs.avatar (champ extra de ccn) à chaque
// connexion, comme thematique : repli du logo SPIP pour l'écrivain et les intervenants
// (cf fictions_avatar_auteur()). Sans effet si le compte n'existe pas encore.
function fictions_cioidc_maj_avatar(string $uid, string $avatar): void {
	if ($uid === '' || $avatar === '') {
		return;
	}
	$auteur = sql_fetsel('id_auteur, avatar', 'spip_auteurs', 'login=' . sql_quote($uid));
	if ($auteur && $auteur['avatar'] !== $avatar) {
		sql_updateq('spip_auteurs', ['avatar' => $avatar], 'id_auteur=' . intval($auteur['id_auteur']));
		spip_log("fictions uid=$uid auteur #{$auteur['id_auteur']} avatar => $avatar", 'cioidc');
	}
}
