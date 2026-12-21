<?php
/**
 * Autorisations de fictions, chargées via le pipeline "autoriser" (cf paquet.xml).
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

function fictions_autoriser() {
}

/**
 * Association de mots-clés réservée aux admins complets.
 *
 * Tous les mots de fictions sont techniques (rubrique-contenant-annees,
 * presentation, prologue, chapitre1, footer-*...) et pilotent la structure du
 * site pour tout le monde : un article tagué footer-page apparaît dans le
 * footer de toutes les pages, une rubrique taguée
 * rubrique-contenant-annees fausse le sélecteur d'années. La règle native
 * (autoriser_associermots_dist) laisse un admin restreint (prof, lié à ses
 * rubriques de classe) poser n'importe lequel de ces mots depuis /ecrire sur
 * ce qu'il peut modifier.
 */
function autoriser_associermots($faire, $type, $id, $qui, $opt) {
	if (($qui['statut'] ?? '') !== '0minirezo' || !empty($qui['restreint'])) {
		return false;
	}
	return autoriser_associermots_dist($faire, $type, $id, $qui, $opt);
}

/**
 * #AUTORISER{lirechapitre,article,#ID_ARTICLE} : l'auteur connecté peut-il lire
 * le chapitre (cf fictions_lecture_droits()) : affiché en clair ou en écriture.
 * Un chapitre verrouillé (en cours d'écriture par un autre, ou plus ancien que
 * le précédent) est affiché grisé, sans son texte.
 *
 * Auparavant dans autoriser.php, que rien ne chargeait (seul ce fichier est
 * déclaré au pipeline autoriser), et nommées autoriser_<faire>_<type> alors que
 * SPIP cherche autoriser_<type>_<faire> : ces autorisations n'existaient pas.
 */
function autoriser_article_lirechapitre_dist($faire, $type, $id, $qui, $opt) {
	include_spip('inc/fictions_autorisation');
	$droits = fictions_lecture_droits(intval($id), $qui);
	return $droits['montre'] && in_array($droits['mode'], ['visible', 'ecriture'], true);
}

/**
 * #AUTORISER{ecrirechapitre,article,#ID_ARTICLE} : l'auteur connecté peut-il
 * écrire ce chapitre : webmestre, ou participant affecté au chapitre (lien
 * auteur ↔ article posé par le plan d'associations), chapitre en cours.
 */
function autoriser_article_ecrirechapitre_dist($faire, $type, $id, $qui, $opt) {
	include_spip('inc/fictions_autorisation');
	return fictions_ecriture_droits(intval($id), $qui) === 'oui';
}

/**
 * Modifier un chapitre d'histoire : en plus du droit natif (rédacteur lié à
 * l'article non publié), un participant ne modifie que le chapitre en cours
 * d'écriture (statut prop) et seulement pendant la période d'écriture
 * (ecrirechapitre). Sans ça, ces règles n'étaient appliquées que par les
 * squelettes : crayons ou /ecrire permettaient de pré-écrire un chapitre prepa
 * ou de modifier le sien après la clôture (audit 2026-10). Admins complets et
 * webmestres inchangés ; autres articles inchangés.
 *
 * Déclarée seulement si aucun autre plugin ne surcharge déjà cette autorisation
 * (thematique le fait ; les deux ne sont pas censés être actifs ensemble).
 */
if (!function_exists('autoriser_article_modifier')) {
	function autoriser_article_modifier($faire, $type, $id, $qui, $opt) {
		$admin_complet = ($qui['webmestre'] ?? '') === 'oui'
			|| (($qui['statut'] ?? '') === '0minirezo' && empty($qui['restreint']));
		if (!$admin_complet) {
			include_spip('inc/fictions_autorisation');
			// Chapitre publié : son titre et son script (champ texte) restent
			// modifiables par crayon, cf fictions_script_droits(). Crayons passe
			// le champ en chaîne (affichage) ou en tableau (enregistrement).
			$champs = (array) ($opt['champ'] ?? []);
			if (
				$champs
				&& !array_diff($champs, ['texte', 'titre'])
				&& fictions_script_droits(intval($id), $qui)
			) {
				return true;
			}
			if (fictions_article_est_chapitre(intval($id))) {
				$refus = fictions_ecriture_refus(intval($id), $qui);
				fictions_log_refus_modifier(intval($id), $refus, $qui, $champs);
				if ($refus !== '') {
					return false;
				}
			}
		}
		$ok = autoriser_article_modifier_dist($faire, $type, $id, $qui, $opt);
		if (!$admin_complet && !$ok && fictions_article_est_chapitre(intval($id))) {
			fictions_log_refus_modifier(intval($id), 'droit natif de SPIP (statut du compte, lien auteur)', $qui, $champs);
		}
		return $ok;
	}
}

/**
 * Trace le motif du refus de modifier un chapitre, seulement à l'enregistrement
 * (crayon ou formulaire) : l'autorisation est aussi évaluée à chaque affichage.
 * Une fois enregistré, le chapitre passe en publie et la même requête, en
 * réaffichant le champ, obtient un refus normal : plus rien n'est loggé après une
 * première évaluation favorable ou un premier refus.
 */
function fictions_log_refus_modifier(int $id_article, string $refus, array $qui, array $champs): void {
	static $clos = [];
	static $favorable = [];
	$enregistrement = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
		&& (in_array(_request('action'), ['crayons_store', 'editer_article', 'instituer_objet'])
			|| _request('formulaire_action') === 'editer_article');
	if (!$enregistrement || isset($clos[$id_article])) {
		return;
	}
	if ($refus === '') {
		// Le droit natif, évalué juste après, peut encore refuser
		$favorable[$id_article] = true;
		return;
	}
	$clos[$id_article] = true;
	if (isset($favorable[$id_article]) && sql_getfetsel('statut', 'spip_articles', 'id_article=' . $id_article) === 'publie') {
		return;
	}
	spip_log(
		"article #$id_article auteur #" . intval($qui['id_auteur'] ?? 0) . ' (' . (($qui['statut'] ?? '') ?: 'aucun') . ') : enregistrement ('
			. implode(',', $champs) . ") refusé : $refus",
		'fictions' . _LOG_ERREUR
	);
}

/**
 * Joindre ou retirer un document d'un chapitre publié : documents du script,
 * même règle que son texte (fictions_script_droits()). Autres cas : règle
 * native (droit de modifier l'article).
 */
function autoriser_article_joindredocument_dist($faire, $type, $id, $qui, $opt) {
	include_spip('inc/fictions_autorisation');
	if (intval($id) > 0 && empty($opt['mode']) && fictions_script_droits(intval($id), $qui)) {
		return autoriser('creer', 'document', 0, $qui, $opt)
			&& (empty($opt['extension']) || autoriser('creer', 'documentextension', $opt['extension'], $qui, $opt));
	}
	return autoriser_joindredocument_dist($faire, $type, $id, $qui, $opt);
}

function autoriser_article_dissocierdocuments_dist($faire, $type, $id, $qui, $opt) {
	include_spip('inc/fictions_autorisation');
	if (intval($id) > 0 && fictions_script_droits(intval($id), $qui)) {
		return true;
	}
	return autoriser_dissocierdocuments_dist($faire, $type, $id, $qui, $opt);
}

/**
 * #AUTORISER{estauteur,article,#ID_ARTICLE} : l'auteur connecté est-il lié au
 * chapitre.
 */
function autoriser_article_estauteur_dist($faire, $type, $id, $qui, $opt) {
	include_spip('inc/fictions_autorisation');
	return fictions_est_auteur_droits(intval($id), $qui) === 'oui';
}

/**
 * Page des associations (ecrire/?exec=fictions_associations) et ses opérations :
 * administrateurs complets et webmestres.
 */
function autoriser_fictionsassociations_dist($faire, $type, $id, $qui, $opt) {
	return ($qui['webmestre'] ?? '') === 'oui'
		|| (($qui['statut'] ?? '') === '0minirezo' && empty($qui['restreint']));
}

function autoriser_fictionsassociations_menu_dist($faire, $type, $id, $qui, $opt) {
	return autoriser('fictionsassociations', $type, $id, $qui, $opt);
}
