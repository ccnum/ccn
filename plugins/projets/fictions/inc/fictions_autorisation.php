<?php
/**
 * Fonctions de calcul des droits d'accès aux chapitres (fictions).
 *
 * Centralise la logique d'autorisation des squelettes inclure/rubrique-cadavres.html
 * et inclure/liste-cadavres-auteur*.html.
 *
 * Autonomes : l'auteur connecté et son statut webmestre sont lus dans sa session,
 * le nombre de chapitres de l'histoire est compté ici. Un refactor précédent faisait
 * transiter ce contexte par #SET{x,valeur|session_set{x}}, qui inverse les
 * arguments de session_set($nom, $valeur) : le contexte restait vide et aucun
 * chapitre n'était affiché ni rédigeable.
 *
 * Usage squelette :
 *   #ID_ARTICLE|LECTURE_DROITS{montre}  'oui' / ''
 *   #ID_ARTICLE|LECTURE_DROITS{mode}    'visible' / 'verrouille' / 'ecriture'
 *   #ID_ARTICLE|ECRIRE_DROITS           'oui' / ''
 *   #ID_ARTICLE|EST_AUTEUR_DROITS       'oui' / ''
 *
 * @package fictions
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

include_spip('inc/session');
include_spip('fictions_fonctions');
include_spip('inc/fictions_participants');

/**
 * La période d'écriture de l'année de l'histoire est-elle ouverte : entre
 * date de lancement et date de clôture. Année non configurée : pas de restriction.
 * Année indéterminable (rubrique d'année renommée, cf fictions_annee_histoire()) :
 * fermée, plutôt que de lever les dates de clôture.
 */
function fictions_ecriture_ouverte(int $id_rubrique): bool {
	return fictions_annee_ecriture_ouverte(fictions_annee_histoire($id_rubrique));
}

/**
 * La période d'écriture de cette année est-elle ouverte (cf
 * fictions_ecriture_ouverte(), qui part de la rubrique d'une histoire).
 * Année 0 (indéterminable) : fermée.
 */
function fictions_annee_ecriture_ouverte(int $annee): bool {
	return $annee && (!fictions_annee_configuree($annee) || fictions_phase_ecriture($annee) === 'ouverte');
}

/**
 * L'article est-il un chapitre d'histoire : dans une sous-rubrique d'une rubrique
 * d'année, elle-même fille de la rubrique à mot rubrique-contenant-annees, hors
 * rubrique blog auteur.
 *
 * Reconnu par la position dans l'arborescence et non par les titres ("NN. Histoire NN"
 * sous "2026") : une histoire ou une année renommée (ou une histoire d'une ancienne
 * année titrée "histoire 3") n'était plus un chapitre, et le participant retrouvait
 * le droit natif de modifier son article hors période d'écriture. Règle par titres
 * gardée en repli si le mot rubrique-contenant-annees n'est posé nulle part.
 */
function fictions_article_est_chapitre(int $id_article): bool {
	$rubrique = sql_fetsel(
		'r.id_rubrique, r.titre, p.titre AS titre_parent, p.id_parent AS id_grand_parent',
		'spip_articles AS a JOIN spip_rubriques AS r ON r.id_rubrique=a.id_rubrique JOIN spip_rubriques AS p ON p.id_rubrique=r.id_parent',
		'a.id_article=' . $id_article
	);
	if (!$rubrique || (int) $rubrique['id_rubrique'] === (int) _FICTIONS_ID_BLOG_AUTEUR) {
		return false;
	}
	$id_conteneur = fictions_id_rubrique_a_mot('rubrique-contenant-annees');
	if ($id_conteneur) {
		return (int) $rubrique['id_grand_parent'] === $id_conteneur;
	}
	return preg_match('/^\d+\./', $rubrique['titre'])
		&& preg_match('/^\d{4}$/', trim($rubrique['titre_parent']));
}

/**
 * Auteur évalué : $qui (tableau auteur passé par autoriser()) ou, à défaut,
 * l'auteur connecté.
 *
 * @return array{0: int, 1: bool} [id_auteur, webmestre]
 */
function fictions_droits_qui(?array $qui = null): array {
	if ($qui === null) {
		return [intval(session_get('id_auteur') ?: 0), session_get('webmestre') === 'oui'];
	}
	return [intval($qui['id_auteur'] ?? 0), ($qui['webmestre'] ?? '') === 'oui'];
}

/**
 * L'auteur est-il affecté à ce chapitre : lié (spip_auteurs_liens) à l'article du
 * chapitre. C'est ce lien que pose le plan d'associations annuel ;
 * en attendant, il s'ajoute à la main dans /ecrire (auteur de l'article). Les
 * participants passent d'une histoire à l'autre : un lien à la rubrique de
 * l'histoire (règle de fictions v1) ne convient pas.
 */
function fictions_auteur_affecte_chapitre(int $id_auteur, int $id_article): bool {
	if (!$id_auteur || !$id_article) {
		return false;
	}
	return (bool) sql_countsel(
		'spip_auteurs_liens',
		'id_auteur=' . $id_auteur . " AND objet='article' AND id_objet=" . $id_article
	);
}

/**
 * Lit les droits de lecture d'un chapitre pour l'utilisateur courant.
 *
 * Règles (visiteur non connecté : comme un autre auteur) :
 *   webmestre : tout visible, 'ecriture' sur le dernier chapitre
 *   N-1       : toujours visible en mode 'visible'
 *   N (dernier), auteur affecté au chapitre, période d'écriture ouverte : 'ecriture'
 *   N (dernier), autre auteur : 'verrouille'
 *   plus anciens : 'verrouille' (titre grisé, texte masqué)
 *
 * @param int $id_article ID de l'article concerné
 * @return array {montre: bool, mode: string}
 */
function fictions_lecture_droits(int $id_article, ?array $qui = null): array {
	// Visiteur non connecté (id_auteur 0) : traité comme un participant non
	// affecté (N-1 visible, N verrouillé), comme dans fictions v1, pas masqué.
	[$id_auteur, $webmestre] = fictions_droits_qui($qui);

	// Rang 1-indexé de l'article dans sa rubrique (publie + prop)
	$id_rubrique = intval(sql_getfetsel('id_rubrique', 'spip_articles', "id_article=$id_article"));
	$max_cadavres = fictions_nb_chapitres_histoire($id_rubrique);
	$pos = sql_countsel('spip_articles',
		"id_rubrique=$id_rubrique AND statut IN ('publie','prop') AND id_article<=$id_article");

	if (!$pos) {
		return ['montre' => false, 'mode' => ''];
	}

	$est_dernier       = ($pos == $max_cadavres);
	$est_avant_dernier = ($pos == $max_cadavres - 1);
	// Hors période d'écriture, le participant affecté ne peut plus écrire
	$est_affecte       = fictions_auteur_affecte_chapitre($id_auteur, $id_article)
		&& fictions_ecriture_ouverte($id_rubrique);

	// Webmestre : tout visible, et il peut écrire le dernier chapitre (règle d'origine,
	// un refactor précédent l'avait laissé en simple lecture)
	if ($webmestre) {
		return ['montre' => true, 'mode' => $est_dernier ? 'ecriture' : 'visible'];
	}

	// N-1 : toujours visible
	if ($est_avant_dernier) {
		return ['montre' => true, 'mode' => 'visible'];
	}

	// N, auteur affecté au chapitre : en cours d'écriture
	if ($est_dernier && $est_affecte) {
		return ['montre' => true, 'mode' => 'ecriture'];
	}

	// N, autre auteur : verrouillé
	if ($est_dernier && !$est_affecte) {
		return ['montre' => true, 'mode' => 'verrouille'];
	}

	// Plus anciens que N-1 : affichés grisés (titre, auteur), texte masqué
	return ['montre' => true, 'mode' => 'verrouille'];
}

/**
 * Lit les droits d'écriture d'un chapitre pour l'utilisateur courant.
 *
 * Règles :
 *   webmestre + dernier : peut écrire
 *   auteur affecté au chapitre + dernier + période ouverte : peut écrire
 *
 * @param int $id_article ID de l'article concerné
 * @return string 'oui' | ''
 */
function fictions_ecriture_droits(int $id_article, ?array $qui = null): string {
	return fictions_ecriture_refus($id_article, $qui) === '' ? 'oui' : '';
}

/**
 * Motif (pour les logs) pour lequel l'auteur ne peut pas écrire ce chapitre, cf
 * règles de fictions_ecriture_droits(). Chaîne vide : il peut l'écrire.
 */
function fictions_ecriture_refus(int $id_article, ?array $qui = null): string {
	[$id_auteur, $webmestre] = fictions_droits_qui($qui);

	if (!$id_auteur) {
		return 'non connecté (session expirée ?)';
	}

	// Seul le chapitre en cours d'écriture (prop) s'écrit : le rang ci-dessous,
	// compté parmi publie + prop, faisait aussi passer un chapitre prepa pour le
	// dernier (audit 2026-10).
	$article = sql_fetsel('id_rubrique, statut', 'spip_articles', "id_article=$id_article");
	if (!$article) {
		return 'article introuvable';
	}
	if ($article['statut'] !== 'prop') {
		return "chapitre en statut {$article['statut']}, attendu prop";
	}

	// Rang 1-indexé de l'article dans sa rubrique (publie + prop)
	$id_rubrique = intval($article['id_rubrique']);
	$max_cadavres = fictions_nb_chapitres_histoire($id_rubrique);
	$pos = sql_countsel('spip_articles',
		"id_rubrique=$id_rubrique AND statut IN ('publie','prop') AND id_article<=$id_article");

	if ($pos != $max_cadavres) {
		return "pas le dernier chapitre de l'histoire #$id_rubrique (rang $pos sur $max_cadavres)";
	}
	if ($webmestre) {
		return '';
	}
	if (!fictions_auteur_affecte_chapitre($id_auteur, $id_article)) {
		return 'auteur non affecté à ce chapitre';
	}
	if (!fictions_ecriture_ouverte($id_rubrique)) {
		return 'hors période (année ' . fictions_annee_histoire($id_rubrique) . ')';
	}
	return '';
}

/**
 * L'auteur peut-il modifier le titre, le script (champ texte) et les documents
 * d'un chapitre déjà publié : chapitre d'une histoire ou chapitre 1 commun de
 * l'année, auteur lié à l'article, période d'écriture de l'année ouverte.
 *
 * Le texte du chapitre (descriptif) reste verrouillé une fois publié
 * (autoriser_article_modifier) ; le script, lui, accompagne le chapitre
 * suivant (inclure/chapitre-visible.html) et son auteur doit pouvoir le
 * compléter. Le titre aussi : les participants publient souvent le texte
 * avant de penser à le titrer. Sans cette règle, seul un admin le pouvait :
 * le chapitre 1 commun, publié par un admin, n'était même pas modifiable par
 * l'écrivain.
 */
function fictions_script_droits(int $id_article, ?array $qui = null): bool {
	[$id_auteur] = fictions_droits_qui($qui);
	$article = sql_fetsel('id_rubrique, statut', 'spip_articles', 'id_article=' . $id_article);
	if (
		!$article
		|| $article['statut'] !== 'publie'
		|| !fictions_auteur_affecte_chapitre($id_auteur, $id_article)
	) {
		return false;
	}
	$id_rubrique = (int) $article['id_rubrique'];
	if (fictions_article_est_chapitre($id_article)) {
		return fictions_ecriture_ouverte($id_rubrique);
	}
	// Chapitre 1 commun : directement dans la rubrique de l'année
	$annee = trim((string) sql_getfetsel('titre', 'spip_rubriques', 'id_rubrique=' . $id_rubrique));
	return preg_match('/^\d{4}$/', $annee)
		&& fictions_id_chapitre1($annee) === $id_article
		&& fictions_annee_ecriture_ouverte((int) $annee);
}

/**
 * Vérifie si l'utilisateur courant est l'auteur d'un article.
 *
 * Utilisé dans liste-cadavres-auteur*.html pour déterminer le style du lien
 * (auteur vs verrouille).
 *
 * @param int $id_article ID de l'article concerné
 * @return string 'oui' | ''
 */
function fictions_est_auteur_droits(int $id_article, ?array $qui = null): string {
	[$id_auteur] = fictions_droits_qui($qui);
	if (!$id_auteur) {
		return '';
	}

	// Vérifier si cet article a un lien avec cet auteur dans spip_auteurs_liens
	$count = sql_countsel('spip_auteurs_liens',
		"id_auteur=$id_auteur AND objet='article' AND id_objet=$id_article");
	return ($count > 0) ? 'oui' : '';
}
