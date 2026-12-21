<?php

/**
 * Connexion SSO (pipeline cioidc_userinfo), commun aux plugins thematique et fictions :
 * lecture des attributs ENT, profil enseignant/intervenant (mémorisé dans
 * spip_auteurs.ent_statut, champ extra déclaré par ccn), nom de l'établissement
 * (annuaire de l'Éducation nationale) et traces écrites dans tmp/log/cioidc.log.
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Trace ce que l'ENT a envoyé à la connexion. Avec _CCN_CIOIDC_LOG_COMPLET (par défaut,
 * cf ccn_options.php ; variable Docker CCN_CIOIDC_LOG_COMPLET=false pour le couper) : le
 * JSON complet des arguments et des attributs (identité, classes, groupes : données
 * personnelles, y compris d'élèves). Sinon seulement l'identifiant et le nom des attributs.
 *
 * @param array $flux Flux du pipeline cioidc_userinfo (args, data)
 * @param string $prefixe Plugin à l'origine de la trace (thematique, fictions)
 */
function ccn_cioidc_log_userinfo(array $flux, string $prefixe): void {
	$args = (array) ($flux['args'] ?? []);
	$data = (array) ($flux['data'] ?? []);
	$uid = (string) ($args['uid'] ?? (reset($args) ?: ''));

	if (defined('_CCN_CIOIDC_LOG_COMPLET') && _CCN_CIOIDC_LOG_COMPLET) {
		$json = fn($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
		spip_log("$prefixe userinfo uid=$uid args=" . $json($args), 'cioidc');
		spip_log("$prefixe userinfo uid=$uid data=" . $json($data), 'cioidc');
		return;
	}
	spip_log("$prefixe userinfo uid=$uid attributs=" . implode(',', array_keys($data)), 'cioidc');
}

/**
 * Trace les rubriques auxquelles l'auteur est lié (id:titre), pour vérifier le résultat
 * d'une connexion (classes, projets, admin restreint).
 */
function ccn_cioidc_log_rubriques_auteur(int $id_auteur, string $prefixe): void {
	$rubriques = sql_allfetsel(
		'r.id_rubrique, r.titre, r.id_secteur',
		'spip_auteurs_liens AS l JOIN spip_rubriques AS r ON r.id_rubrique=l.id_objet',
		['l.id_auteur=' . $id_auteur, 'l.objet=' . sql_quote('rubrique')],
		'',
		'r.id_secteur, r.id_rubrique'
	);
	$liste = array_map(fn($r) => $r['id_rubrique'] . ':' . $r['titre'] . ' (secteur ' . $r['id_secteur'] . ')', $rubriques);
	spip_log("$prefixe userinfo auteur #$id_auteur lié à " . count($liste) . ' rubrique(s) : ' . ($liste ? implode(' | ', $liste) : 'aucune'), 'cioidc');
}

/**
 * Normalise un attribut ENT multivalué : arrive en objet ou valeur unique (pas en
 * tableau) quand il n'y a qu'une seule valeur.
 *
 * @param mixed $valeur Attribut ENT (tableau, objet, valeur unique ou vide)
 * @return array
 */
function ccn_cioidc_normaliser_liste($valeur): array {
	if (is_array($valeur)) {
		return $valeur;
	}
	return ($valeur === null || $valeur === '' || $valeur === false) ? [] : [$valeur];
}

// Minuscules sans accents, espaces ni ponctuation : "On tourne 2026" => "ontourne2026".
function ccn_cioidc_normaliser_nom(string $nom): string {
	include_spip('inc/charsets');
	return preg_replace('/[^a-z0-9]/', '', strtolower(translitteration($nom)));
}

// ENTClassesGroupes (group_type=CLS) : classe(s) réellement enseignée(s). Absent chez
// un intervenant, qui n'a qu'un groupe projet (ENTGroupesLibres).
function ccn_cioidc_classes_reelles(array $classes_groupes): array {
	return array_values(array_filter(
		$classes_groupes,
		fn ($groupe) => ($groupe->group_type ?? '') === 'CLS' && !empty($groupe->group_name)
	));
}

// Membre du groupe libre ENT des intervenants CCN (cf _CCN_GROUPE_INTERVENANTS).
function ccn_cioidc_dans_groupe_intervenants(array $groupes_libres): bool {
	$noms_groupe = array_filter(array_map('ccn_cioidc_normaliser_nom', explode('|', _CCN_GROUPE_INTERVENANTS)));
	foreach ($groupes_libres as $groupe) {
		if (in_array(ccn_cioidc_normaliser_nom($groupe->name ?? ''), $noms_groupe, true)) {
			return true;
		}
	}
	return false;
}

// L'ENT laclasse.com n'a pas de profil "intervenant" : un intervenant arrive avec le
// même profil ENS qu'un prof. Il se distingue par le groupe des intervenants CCN, sans
// classe réelle ; un membre du groupe qui a une classe CLS dans l'ENT reste enseignant.
function ccn_cioidc_est_intervenant(
	bool $is_enseignant,
	bool $is_webmestre,
	bool $dans_groupe_intervenants,
	array $classes_reelles
): bool {
	return $is_enseignant && !$is_webmestre && $dans_groupe_intervenants && !$classes_reelles;
}

// Profil ENT résolu à la connexion, à mémoriser dans spip_auteurs.ent_statut : seul
// moyen de distinguer, hors connexion, un enseignant d'un intervenant. Vide pour un
// tuteur ou un profil inconnu.
function ccn_cioidc_profil_ent(string $profils, bool $is_webmestre, bool $is_intervenant): string {
	if ($is_webmestre) {
		return 'admin';
	}
	if (strpos($profils, 'ENS') !== false) {
		return $is_intervenant ? 'intervenant' : 'enseignant';
	}
	if (strpos($profils, 'ELV') !== false) {
		return 'eleve';
	}
	return '';
}

/**
 * Nom d'un établissement depuis son UAI (ex: "0440001A", cf ENTAllUai/
 * _THEMATIQUE_RNE_WEBMESTRES de thematique), via l'API publique "Annuaire de l'éducation"
 * (data.education.gouv.fr, sans clé). Passe par
 * recuperer_url_cache() (cache fichier SPIP, cf ecrire/inc/distant.php)
 * plutôt qu'un appel direct à chaque connexion SSO : un nom d'établissement
 * change quasiment jamais, un aller-retour réseau au login serait une
 * dépendance externe synchrone inutile — et recuperer_url_cache() réutilise
 * le dernier résultat en cache si l'API est temporairement indisponible,
 * plutôt que de faire échouer la résolution (et donc perdre l'info) le temps
 * d'un incident réseau.
 *
 * @param string $uai UAI de l'établissement
 * @return string Nom de l'établissement, '' si inconnu
 */
function ccn_cioidc_nom_etablissement($uai) {
	$uai = trim((string) $uai);
	if (!preg_match('/^[0-9]{7}[A-Za-z]$/', $uai)) {
		return '';
	}

	include_spip('inc/distant');
	$url = 'https://data.education.gouv.fr/api/explore/v2.1/catalog/datasets/fr-en-annuaire-education/records'
		. '?where=' . urlencode('identifiant_de_l_etablissement="' . $uai . '"')
		. '&select=nom_etablissement&limit=1';

	// 30 jours : cf commentaire ci-dessus, inutile de retaper l'API plus souvent.
	$reponse = recuperer_url_cache($url, ['delai_cache' => 30 * 86400]);
	if (!$reponse || empty($reponse['page'])) {
		spip_log("userinfo échec résolution établissement uai=$uai", 'cioidc' . _LOG_ERREUR);
		return '';
	}

	$donnees = json_decode($reponse['page'], true);
	$nom_etablissement = $donnees['results'][0]['nom_etablissement'] ?? '';
	spip_log("userinfo résolution établissement uai=$uai => " . ($nom_etablissement ?: '(introuvable)'), 'cioidc');
	return $nom_etablissement;
}

// UAI d'un compte, dans l'ordre où citer leur établissement : celui de la première
// classe d'abord (un prof peut enseigner dans plusieurs), ceux du compte (ENTAllUai) à
// défaut. Sert au nom affiché par thematique et au collège des classes de fictions.
function ccn_cioidc_uai_du_nom(array $classes, array $uai_liste = []): array {
	return array_values(array_filter(array_merge([(string) ($classes[0]->group_structure_id ?? '')], $uai_liste)));
}
