<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Fin d'année : à la date de finalisation du calendrier, l'accueil passe en lecture
 * (retrait du mot année_en_ecriture de la rubrique de l'année). La vue lecture
 * affiche une couverture (logo de la rubrique) et le PDF de chaque histoire :
 * la bascule attend que toutes les histoires publiées aient les deux, sinon
 * l'accueil montrerait des cadres vides.
 */

include_spip('inc/fictions_participants');

/**
 * Histoires publiées de l'année et ce qui manque à chacune pour la vue lecture.
 *
 * @return array{histoires: int, manques: array<int, array{id_rubrique: int, titre: string, couverture: bool, pdf: bool}>}
 */
function fictions_finalisation_etat(int $id_annee): array {
	$histoires = sql_allfetsel(
		'id_rubrique, titre',
		'spip_rubriques',
		['id_parent=' . $id_annee, 'id_rubrique<>' . intval(_FICTIONS_ID_BLOG_AUTEUR), "statut='publie'"],
		'',
		'titre'
	);
	$chercher_logo = charger_fonction('chercher_logo', 'inc');
	$manques = [];
	foreach ($histoires as $histoire) {
		$id_rubrique = intval($histoire['id_rubrique']);
		$couverture = (bool) $chercher_logo($id_rubrique, 'id_rubrique', 'on');
		$pdf = (bool) sql_countsel(
			'spip_documents AS D JOIN spip_documents_liens AS L ON L.id_document=D.id_document',
			["L.objet='rubrique'", 'L.id_objet=' . $id_rubrique, "D.mode='document'", "D.extension='pdf'"]
		);
		if (!$couverture || !$pdf) {
			$manques[] = ['id_rubrique' => $id_rubrique, 'titre' => $histoire['titre'], 'couverture' => $couverture, 'pdf' => $pdf];
		}
	}
	return ['histoires' => count($histoires), 'manques' => $manques];
}

/**
 * Passe l'année en lecture si sa date de finalisation est atteinte, qu'elle est
 * encore en écriture et que chaque histoire a sa couverture et son PDF. Une année
 * remise en écriture à la main après la bascule repasse en lecture au passage
 * suivant : pour la rouvrir, repousser ou vider la date de finalisation.
 *
 * @return bool l'année vient de passer en lecture
 */
function fictions_finalisation_annee(int $annee, string $jour = ''): bool {
	$jour = $jour ?: date('Y-m-d');
	$finalisation = fictions_annee_config($annee)['finalisation'];
	if (!$finalisation || $jour < $finalisation) {
		return false;
	}
	include_spip('fictions_fonctions');
	$id_annee = fictions_id_rubrique_annee($annee);
	if (!$id_annee || !fictions_annee_en_ecriture($id_annee)) {
		return false;
	}
	$etat = fictions_finalisation_etat($id_annee);
	if (!$etat['histoires'] || $etat['manques']) {
		$detail = array_map(
			fn($m) => "#{$m['id_rubrique']}" . ($m['couverture'] ? '' : ' sans couverture') . ($m['pdf'] ? '' : ' sans PDF'),
			$etat['manques']
		);
		$motif = $etat['histoires'] ? implode(', ', $detail) : 'aucune histoire publiée';
		spip_log("fictions_finalisation $annee : bascule en lecture reportée, $motif", 'fictions' . _LOG_ERREUR);
		return false;
	}
	include_spip('action/editer_liens');
	objet_dissocier(['mot' => fictions_id_mot('année_en_ecriture')], ['rubrique' => $id_annee]);
	if (fictions_annee_en_ecriture($id_annee)) {
		spip_log("fictions_finalisation $annee : retrait du mot année_en_ecriture de la rubrique #$id_annee échoué", 'fictions' . _LOG_ERREUR);
		return false;
	}
	include_spip('inc/invalideur');
	suivre_invalideur("id='rubrique/$id_annee'");
	spip_log("fictions_finalisation $annee : rubrique #$id_annee passée en lecture ({$etat['histoires']} histoires)", 'fictions');
	return true;
}

/**
 * Années ayant une configuration (meta fictions_annee_<annee>).
 *
 * @return int[]
 */
function fictions_annees_configurees(): array {
	$noms = sql_allfetsel('nom', 'spip_meta', 'nom REGEXP ' . sql_quote('^fictions_annee_[0-9]{4}$'));
	return array_map(fn($r) => (int) substr($r['nom'], strlen('fictions_annee_')), $noms);
}
