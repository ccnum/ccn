<?php
/**
 * Installation / migration de fictions
 *
 * Crée un groupe de mots-clés dédié aux contenus fictions ("Fictions v2", ancien nom du plugin)
 * et attache les mots-clés existants aux rubriques/articles
 * qui étaient jusqu'ici identifiés par leurs titres/IDs codés en dur.
 *
 * Fichier <prefix>_administrations.php : seul nom chargé par SPIP pour appeler
 * fictions_upgrade() quand le schema du paquet.xml change (l'ancien
 * install/fictions_install.php n'était jamais exécuté).
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Mots-clés du groupe "Fictions v2", cherchés par le code (cf fictions_ajouter_mots_clef()).
 */
const FICTIONS_MOTS = [
	// parent des rubriques d'années ("2025", "2026"...)
	'rubrique-contenant-annees',
	// année en cours d'écriture (vue "fabrication" de l'accueil)
	'année_en_ecriture',
	// article de présentation (page)
	'presentation',
	// article du prologue
	'prologue',
	// chapitre 1 commun à toutes les histoires de l'année
	'chapitre1',
	// articles de config du footer, recopiés d'une année sur l'autre (cf
	// fictions_assurer_structure_annee())
	'footer-blog-auteur',
	'footer-espace-doc',
	'footer-forum',
	// pages liées dans la colonne de droite du footer (Mode d'emploi, Le projet)
	'footer-page',
];

/**
 * Hook d'upgrade appelé automatiquement par SPIP à l'activation du plugin puis
 * à chaque changement de schema dans paquet.xml.
 */
function fictions_upgrade($nom_meta_base_version, $version_cible) {
	$maj = [];

	// Migration des identifiants/titres codés en dur vers mots-clés
	$maj['create'] = [
		['fictions_reprendre_metas_fictionsv2'],
		['fictions_ajouter_mots_clef'],
		['fictions_migrer_rubriques_articles'],
		['fictions_migrer_rubrique_contenant_annees'],
	];

	// Chapitre 1 commun à toutes les histoires de l'année (cf fictions_id_chapitre1())
	$maj['1.0.1'] = [
		['fictions_ajouter_mots_clef'],
	];

	// rubrique-contenant-annees (sélecteur d'années du footer, rentrée) et
	// mots des articles de config du footer, jusqu'ici créés à la main
	$maj['1.0.2'] = [
		['fictions_ajouter_mots_clef'],
		['fictions_migrer_rubrique_contenant_annees'],
	];

	// Mot année_en_ecriture (vue "fabrication" de l'accueil) créé s'il manque et posé
	// sur l'année active : la rentrée ne le posait pas, l'année s'affichait comme une
	// année terminée (cadres de couverture vides). Sans effet là où le mot est déjà
	// posé (objet_associer ignore un lien existant).
	$maj['1.0.3'] = [
		['fictions_ajouter_mots_clef'],
		['fictions_migrer_annee_en_ecriture'],
	];

	// Mot footer-page posé sur les pages Mode d'emploi / Le projet (rubrique Page) :
	// le pied de page les cherchait sous le mot blog_pedagogique, qui n'est posé
	// que sur une rubrique, et n'affichait aucun des deux liens.
	$maj['1.0.4'] = [
		['fictions_ajouter_mots_clef'],
		['fictions_associer_mot_par_titre', 'footer-page', 'article', 'Mode d%emploi'],
		['fictions_associer_mot_par_titre', 'footer-page', 'article', 'Le projet'],
	];

	// Mot blog_pedagogique abandonné (rubrique de blog pédagogique jamais
	// publiée) : supprimé avec ses liens.
	$maj['1.0.5'] = [
		['fictions_supprimer_mot', 'blog_pedagogique'],
	];

	// Mots-clés sans liaison et inutilisés par le code (reste du site thematique
	// d'origine : consignes, ressources, trombinoscope...), et groupes vidés.
	// agora : cherché par le pied de page pour les salles des profs d'avant 2022.
	$maj['1.0.6'] = [
		['cadavrexquis_nettoyer_mots', array_merge(FICTIONS_MOTS, ['agora'])],
	];

	include_spip('inc/cadavrexquis_mots');
	include_spip('base/upgrade');
	maj_plugin($nom_meta_base_version, $version_cible, $maj);
}

/**
 * Reprend les metas écrites quand ce plugin s'appelait "fictionsv2" (renommé
 * "fictions", l'ancien "fictions" devenant "fictions_archive") : config par année
 * (fictions_annee_<année>), dernière rentrée traitée... Sans ça, une instance où
 * fictionsv2 était déjà actif perdrait sa config et relancerait la rentrée.
 * Ne remplace pas une meta "fictions_*" déjà présente. Sans effet ailleurs.
 */
function fictions_reprendre_metas_fictionsv2() {
	$anciennes = sql_allfetsel('nom, valeur, impt', 'spip_meta', 'nom LIKE ' . sql_quote('fictionsv2%'));
	foreach ($anciennes as $meta) {
		if (!str_starts_with($meta['nom'], 'fictionsv2_')) {
			continue;
		}
		// la version de schéma de fictionsv2 n'a pas de sens pour fictions
		$nom = 'fictions_' . substr($meta['nom'], strlen('fictionsv2_'));
		if ($meta['nom'] !== 'fictionsv2_base_version' && !isset($GLOBALS['meta'][$nom])) {
			ecrire_meta($nom, $meta['valeur'], $meta['impt']);
		}
		effacer_meta($meta['nom']);
	}
}

/**
 * Désinstallation : on garde les mots-clés et leurs liaisons (contenu éditorial).
 */
function fictions_vider_tables($nom_meta_base_version) {
	effacer_meta('fictions_histoires_createurs');
	effacer_meta($nom_meta_base_version);
}

/**
 * Crée le groupe de mots-clés "Fictions v2" et les mots-clés nécessaires.
 * Idempotent : ne recrée pas ce qui existe déjà.
 */
function fictions_ajouter_mots_clef() {
	$id_groupe = fictions_ajouter_groupe_mots('Fictions v2', 'rubriques,articles');
	foreach (FICTIONS_MOTS as $titre) {
		fictions_ajouter_mot($titre, $id_groupe);
	}
}

/**
 * Attache les mots-clés aux rubriques/articles existants qui étaient
 * jusqu'ici identifiés par leurs titres codés en dur.
 */
function fictions_migrer_rubriques_articles() {
	// Articles "presentation…" → mot "presentation"
	fictions_associer_mot_par_titre('presentation', 'article', 'presentation%');
	// Articles "prologue…" → mot "prologue"
	fictions_associer_mot_par_titre('prologue', 'article', 'prologue%');
}

/**
 * Attache "rubrique-contenant-annees" au parent de la rubrique d'année la plus récente,
 * si aucune rubrique ne le porte encore (ne touche pas à un tag posé à la main).
 */
function fictions_migrer_rubrique_contenant_annees() {
	$id_mot = intval(sql_getfetsel('id_mot', 'spip_mots', 'titre=' . sql_quote('rubrique-contenant-annees')));
	if (!$id_mot || sql_countsel('spip_mots_liens', ['id_mot=' . $id_mot, 'objet=' . sql_quote('rubrique')])) {
		return;
	}
	$id_parent = intval(sql_getfetsel(
		'id_parent',
		'spip_rubriques',
		'titre REGEXP ' . sql_quote('^[0-9]{4}$'),
		'',
		'titre DESC',
		'0,1'
	));
	if (!$id_parent) {
		return;
	}
	include_spip('action/editer_liens');
	objet_associer(['mot' => $id_mot], ['rubrique' => $id_parent]);
}

/**
 * Pose année_en_ecriture sur la rubrique de l'année scolaire active (une seule fois,
 * à la migration).
 */
function fictions_migrer_annee_en_ecriture() {
	include_spip('fictions_fonctions');
	include_spip('inc/fictions_rentree');
	$id_annee = fictions_id_rubrique_annee(_ANNEE_SCOLAIRE);
	if ($id_annee) {
		fictions_marquer_annee_en_ecriture($id_annee);
	}
}

/**
 * Associe le mot $titre_mot à tous les objets dont le titre correspond au motif LIKE.
 * objet_associer() ignore les liaisons déjà existantes.
 */
function fictions_associer_mot_par_titre($titre_mot, $objet, $motif) {
	$id_mot = intval(sql_getfetsel('id_mot', 'spip_mots', 'titre=' . sql_quote($titre_mot)));
	if (!$id_mot) {
		return;
	}
	include_spip('action/editer_liens');
	$id_table = id_table_objet($objet);
	$rows = sql_allfetsel($id_table, table_objet_sql($objet), 'titre LIKE ' . sql_quote($motif));
	foreach ($rows as $row) {
		objet_associer(['mot' => $id_mot], [$objet => intval($row[$id_table])]);
	}
}

/**
 * Supprime un mot-clé (par titre) et ses liens. Sans effet s'il n'existe pas.
 */
function fictions_supprimer_mot($titre) {
	$id_mot = intval(sql_getfetsel('id_mot', 'spip_mots', 'titre=' . sql_quote($titre)));
	if (!$id_mot) {
		return;
	}
	sql_delete('spip_mots_liens', 'id_mot=' . $id_mot);
	sql_delete('spip_mots', 'id_mot=' . $id_mot);
}

/**
 * Crée un groupe de mots-clés s'il n'existe pas déjà.
 */
function fictions_ajouter_groupe_mots($titre, $tables_liees) {
	$id_groupe = sql_getfetsel('id_groupe', 'spip_groupes_mots', 'titre=' . sql_quote($titre));
	if (!$id_groupe) {
		$id_groupe = sql_insertq('spip_groupes_mots', [
			'titre' => $titre,
			'unseul' => 'non',
			'tables_liees' => $tables_liees,
			'minirezo' => 'oui',
			'comite' => 'non',
			'forum' => 'non',
		]);
	}
	return $id_groupe;
}

/**
 * Crée un mot-clé s'il n'existe dans aucun groupe : les squelettes et
 * fictions_id_mot() le cherchent par titre seul, un mot déjà créé à la main
 * (ex: dans le groupe "Présentation") suffit et ne doit pas être dupliqué.
 */
function fictions_ajouter_mot($titre, $id_groupe) {
	if (sql_getfetsel('id_mot', 'spip_mots', 'titre=' . sql_quote($titre))) {
		return;
	}
	$type = sql_getfetsel('titre', 'spip_groupes_mots', 'id_groupe=' . intval($id_groupe));
	sql_insertq('spip_mots', ['titre' => $titre, 'id_groupe' => intval($id_groupe), 'type' => $type]);
}
