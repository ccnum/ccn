<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

include_spip('inc/cextras');
include_spip('base/thematique_cextras');

/**
 * Installation et mises à jour du schéma du plugin (cf paquet.xml).
 *
 * @param string $nom_meta_base_version Nom de la meta de version du schéma
 * @param string $version_cible Version de schéma visée
 */
function thematique_upgrade($nom_meta_base_version, $version_cible) {

	$maj = [];

	$maj['create'] = [
		['maj_tables', ['spip_articles']],
		['maj_tables', ['spip_syndic_articles']],
		['maj_tables', ['spip_rubriques']],
		['maj_tables', ['spip_forum']],
		['thematique_ajouter_mots_clef'],
		['ecrire_meta', 'articles_mots', 'oui'],
		['ecrire_meta', 'activer_sites', 'oui'],
		['ecrire_meta', 'activer_syndic', 'oui'],
		['ecrire_meta', 'activer_statistiques', 'oui'],
		['ecrire_meta', 'articles_descriptif', 'oui'],
		['ecrire_meta', 'articles_soustitre', 'oui'],
		['ecrire_meta', 'articles_surtitre', 'oui'],
		['ecrire_meta', 'articles_modif', 'oui'],
		['ecrire_meta', 'documents_article', 'oui'],
		['ecrire_meta', 'documents_rubrique', 'oui'],
		['ecrire_meta', 'documents_article', 'oui'],
		['thematique_configurer_meta'],
		['thematique_configurer_rubriques'],
	];
	cextras_api_upgrade(thematique_declarer_champs_extras(), $maj['create']);

	$maj['2.3.3'] = [['thematique_configurer_site']];

	$maj['2.3.4'] = [];
	cextras_api_upgrade(thematique_declarer_champs_extras(), $maj['2.3.4']);

	$maj['2.3.5'] = [];

	$maj['2.3.6'] = [['thematique_ajouter_mots_clef']];

	$maj['2.3.13'] = [['thematique_configurer_meta']];

	$maj['2.4.0'] = [['thematique_configurer_rubriques']];

	$maj['3.0.3'] = [['thematique_ajouter_mots_clef'], ['maj_tables', ['spip_rubriques']]];

	$maj['3.0.7'] = [['maj_tables', ['spip_articles', 'spip_rubriques']]];
	cextras_api_upgrade(thematique_declarer_champs_extras(), $maj['3.0.7']);

	$maj['3.0.8'] = [['maj_tables', ['spip_articles', 'spip_rubriques']]];

	$maj['3.0.9'] = [];
	cextras_api_upgrade(thematique_declarer_champs_extras(), $maj['3.0.9']);

	// mots-clés cap-sur-l-annee/la-rencontre : jamais créés jusqu'ici (absents
	// de thematique_ajouter_mots_clef() avant ce correctif), donc
	// genie/thematique_rentree_annee.php ne pouvait jamais créer les articles
	// jalons sur aucun site existant ("mot-clé introuvable, ignoré" en log).
	// Rejoue thematique_ajouter_mots_clef() (idempotent) pour les ajouter
	// rétroactivement sur tous les sites déjà installés.
	$maj['3.4.0'] = [['thematique_ajouter_mots_clef']];

	// spip_auteurs.nom_complet (prénom+nom réels, cf #SESSION{nom_complet} dans
	// authentification.html) : nouveau champ extra, à créer en base.
	$maj['3.4.1'] = [];
	cextras_api_upgrade(thematique_declarer_champs_extras(), $maj['3.4.1']);

	// Types de id_consigne/id_rubrique_lien alignés entre tables principales
	// et champs extras (sans effet sur une colonne existante, cf 3.4.10).
	$maj['3.4.2'] = [['maj_tables', ['spip_articles', 'spip_rubriques']]];
	cextras_api_upgrade(thematique_declarer_champs_extras(), $maj['3.4.2']);

	$maj['3.4.3'] = [['thematique_migrer_bibliotheques']];

	// spip_forum.id_classe : classe au nom de laquelle un commentaire forumv2
	// est écrit (prof rattaché à plusieurs classes).
	$maj['3.4.4'] = [['maj_tables', ['spip_forum']]];

	// spip_auteurs.classes_ent/classes_ent_choisies : choix par le prof de ses
	// classes inscrites au CCN.
	$maj['3.4.5'] = [];
	cextras_api_upgrade(thematique_declarer_champs_extras(), $maj['3.4.5']);

	// Mot-clé intervenant + fiche de l'intervenant de l'année active, hors
	// cron de rentrée : les sites déjà dans l'année doivent la recevoir même
	// si septembre est passé.
	$maj['3.4.7'] = [['thematique_ajouter_mots_clef'], ['thematique_creer_fiche_intervenant']];

	// Fiches intervenant regroupées dans la rubrique racine « Intervenants »,
	// une par intervenant, années en surtitre.
	$maj['3.4.8'] = [['thematique_migrer_fiches_intervenant'], ['thematique_creer_fiche_intervenant']];

	// Jalons créés vides : on retire l'ancien texte par défaut des existants.
	$maj['3.4.9'] = [['thematique_vider_texte_jalons_par_defaut']];

	// Colonnes partagées créées avant l'ajout de leur DEFAULT 0 : maj_tables()
	// n'altère jamais une colonne existante, on les remet au type déclaré.
	$maj['3.4.10'] = [['thematique_aligner_champs_sql']];

	// Racines "ressources" avec moins de 3 sous-rubriques, laissées telles
	// quelles par la 3.4.3 : on crée les sous-rubriques manquantes.
	$maj['3.4.11'] = [['thematique_migrer_bibliotheques']];

	// Anciens sites : années sorties de la rubrique « Archives » (et de « Travail en
	// cours ») vers la racine ; krimi : année 2022 d'essai supprimée.
	$maj['3.4.12'] = [['thematique_migrer_archives'], ['thematique_supprimer_krimi_2022']];

	include_spip('inc/thematique_migration_archives');
	include_spip('thematique_fonctions');
	include_spip('base/upgrade');
	maj_plugin($nom_meta_base_version, $version_cible, $maj);
}

/**
 * Remet les colonnes de thematique_champs_sql() à leur type déclaré
 * (notamment DEFAULT 0, absent des colonnes créées avant). Idempotente.
 *
 * Le nom réel de la colonne est relu en base (X ou x selon les sites) pour
 * que le MODIFY ne change pas sa casse.
 */
function thematique_aligner_champs_sql() {
	include_spip('base/thematique_install');
	foreach (thematique_champs_sql() as $table => $champs) {
		$desc = sql_showtable($table, true);
		if (!$desc) {
			continue;
		}
		$colonnes = array_change_key_case(array_combine(array_keys($desc['field']), array_keys($desc['field'])));
		foreach ($champs as $champ => $sql) {
			$nom = $colonnes[strtolower($champ)] ?? '';
			if ($nom) {
				sql_alter("TABLE $table MODIFY $nom $sql");
			}
		}
	}
}

/**
 * Réorganise l'arborescence "Ressources" (décision du 18/09/2026) :
 *
 * 1. trouve la rubrique racine (id_parent = 0) portant le mot-clé
 *    "ressources" (celle créée par thematique_configurer_rubriques(),
 *    jusqu'ici titrée "Espace Ressources") ;
 * 2. parmi ses rubriques filles déjà existantes, en renomme jusqu'à 3 en
 *    "Méthodologie", "Pédagogie" et "Thématique" (on réutilise d'abord
 *    des rubriques déjà là, pour ne perdre aucun contenu déjà lié à
 *    elles) et crée celles qui manquent ;
 * 3. déplace tous les articles de tout le secteur (racine + toutes ses
 *    sous-rubriques, à toute profondeur) vers la rubrique "Pédagogie" ;
 * 4. supprime toutes les rubriques du secteur devenues inutiles (tout sauf
 *    la racine et les 3 rubriques renommées) ;
 * 5. renomme la racine en "Ressources".
 *
 * Idempotente : si la racine est déjà titrée "Ressources" et possède déjà
 * une fille "Pédagogie", on considère la migration déjà faite et on ne
 * touche à rien (évite de re-brasser les rubriques à un réexécution du
 * job de maj, cf thematique_rentree_annee.php pour le même principe de
 * garde).
 */
function thematique_migrer_bibliotheques() {
	// -----------------------------------------------------------------
	// 1. Trouver la rubrique racine "ressources" (mot-clé, pas titre :
	// le titre est justement ce qu'on va changer, et thematique_-
	// configurer_rubriques() n'a jamais garanti "Bibliothèque" comme titre).
	// -----------------------------------------------------------------

	$id_racine = (int) sql_getfetsel(
		'sr.id_rubrique',
		'spip_rubriques AS sr
			INNER JOIN spip_mots_liens AS sml ON (sr.id_rubrique=sml.id_objet AND sml.objet=' . sql_quote('rubrique') . ')
			INNER JOIN spip_mots AS sm ON sml.id_mot=sm.id_mot',
		'sm.titre=' . sql_quote('ressources') . ' AND sr.id_parent=0'
	);

	if (!$id_racine) {
		spip_log(
			'thematique_migrer_bibliotheques : aucune rubrique racine taguée "ressources", rien à migrer',
			'thematique'
		);
		return;
	}

	// -----------------------------------------------------------------
	// Garde d'idempotence : déjà migré ?
	// -----------------------------------------------------------------

	$deja_migre = sql_countsel('spip_rubriques', 'id_parent=' . $id_racine . ' AND titre=' . sql_quote('Pédagogie'));
	if ($deja_migre) {
		spip_log(
			"thematique_migrer_bibliotheques : rubrique #$id_racine déjà migrée (fille 'Pédagogie' présente), rien à faire",
			'thematique'
		);
		return;
	}

	// -----------------------------------------------------------------
	// 2. Renommer jusqu'à 3 rubriques filles déjà existantes, créer celles
	// qui manquent (racine sans ou avec peu de sous-rubriques, ex. une CCN
	// installée avec seulement "Espace Ressources").
	//
	// Ordre par id_rubrique, "Pédagogie" d'abord : la première rubrique
	// existante garde ainsi ses articles, tout le contenu étant de toute
	// façon re-regroupé dans "Pédagogie" juste après.
	// -----------------------------------------------------------------

	include_spip('action/editer_rubrique');
	$enfants = sql_allfetsel('id_rubrique', 'spip_rubriques', 'id_parent=' . $id_racine, '', 'id_rubrique ASC');
	$id_enfants = array_map('intval', array_column(array_slice($enfants, 0, 3), 'id_rubrique'));

	$nouveaux_titres = ['Pédagogie', 'Méthodologie', 'Thématique'];
	$id_a_conserver = [$id_racine];
	$id_pedagogie = 0;

	foreach ($nouveaux_titres as $index => $titre) {
		$id_enfant = $id_enfants[$index] ?? 0;
		if ($id_enfant) {
			sql_updateq('spip_rubriques', ['titre' => $titre], 'id_rubrique=' . $id_enfant);
		} else {
			$id_enfant = (int) rubrique_inserer($id_racine);
			if (!$id_enfant) {
				spip_log("thematique_migrer_bibliotheques : création de '$titre' sous #$id_racine impossible, abandon", 'thematique' . _LOG_ERREUR);
				return;
			}
			rubrique_modifier($id_enfant, ['titre' => $titre]);
		}
		$id_a_conserver[] = $id_enfant;

		if ($titre === 'Pédagogie') {
			$id_pedagogie = $id_enfant;
		}
	}

	// -----------------------------------------------------------------
	// 3. Construire récursivement toute l'arborescence du secteur
	// (racine comprise), enfants avant parents — utile pour supprimer
	// ensuite dans le bon ordre.
	// -----------------------------------------------------------------

	$vus = [];
	$rubriques_du_secteur = [];

	$ajouter_arborescence = function ($id_rubrique) use (&$ajouter_arborescence, &$vus, &$rubriques_du_secteur) {
		$id_rubrique = intval($id_rubrique);

		if (!$id_rubrique || isset($vus[$id_rubrique])) {
			return;
		}
		$vus[$id_rubrique] = true;

		$enfants = sql_allfetsel('id_rubrique', 'spip_rubriques', 'id_parent=' . $id_rubrique);
		foreach ($enfants as $enfant) {
			$ajouter_arborescence($enfant['id_rubrique']);
		}

		$rubriques_du_secteur[] = $id_rubrique;
	};

	$ajouter_arborescence($id_racine);

	// -----------------------------------------------------------------
	// 4. Déplacer tous les articles du secteur vers "Pédagogie".
	// -----------------------------------------------------------------

	foreach ($rubriques_du_secteur as $id_rubrique) {
		if ($id_rubrique === $id_pedagogie) {
			continue;
		}

		sql_updateq('spip_articles', ['id_rubrique' => $id_pedagogie], 'id_rubrique=' . $id_rubrique);
	}

	// -----------------------------------------------------------------
	// 5. Supprimer les rubriques du secteur devenues inutiles : tout sauf
	// la racine et les 3 rubriques renommées à l'étape 2. On nettoie
	// d'abord leurs associations mots-clés/auteurs (spip_rubriques n'a pas
	// de suppression en cascade), puis on les supprime feuilles d'abord.
	// -----------------------------------------------------------------

	foreach ($rubriques_du_secteur as $id_rubrique) {
		if (in_array($id_rubrique, $id_a_conserver, true)) {
			continue;
		}

		sql_delete('spip_mots_liens', 'objet=' . sql_quote('rubrique') . ' AND id_objet=' . $id_rubrique);
		sql_delete('spip_auteurs_liens', 'objet=' . sql_quote('rubrique') . ' AND id_objet=' . $id_rubrique);
		sql_delete('spip_rubriques', 'id_rubrique=' . $id_rubrique);
	}

	// -----------------------------------------------------------------
	// 6. Renommer la racine en "Ressources".
	// -----------------------------------------------------------------

	sql_updateq('spip_rubriques', ['titre' => 'Ressources'], 'id_rubrique=' . $id_racine);

	// Statuts des rubriques (créées, vidées ou remplies) recalculés.
	include_spip('inc/rubriques');
	calculer_rubriques();

	spip_log(
		"thematique_migrer_bibliotheques : secteur #$id_racine migré, articles regroupés dans 'Pédagogie' (#$id_pedagogie)",
		'thematique'
	);
}

/**
 * Désinstallation : supprime les groupes de mots-clés du plugin, leurs mots et la meta de version.
 *
 * @param string $nom_meta_base_version Nom de la meta de version du schéma
 */
function thematique_vider_tables($nom_meta_base_version) {
	foreach (['Contenus', 'Presentation', 'site'] as $titre) {
		$groupes = sql_allfetsel('id_groupe', 'spip_groupes_mots', 'titre=' . sql_quote($titre));
		foreach ($groupes as $g) {
			$id_groupe = intval($g['id_groupe']);
			$mots = sql_allfetsel('id_mot', 'spip_mots', 'id_groupe=' . $id_groupe);
			foreach ($mots as $m) {
				sql_delete('spip_mots_liens', 'id_mot=' . intval($m['id_mot']));
			}
			sql_delete('spip_mots', 'id_groupe=' . $id_groupe);
			sql_delete('spip_groupes_mots', 'id_groupe=' . $id_groupe);
		}
	}
	effacer_meta($nom_meta_base_version);
}

function thematique_configurer_meta() {

	$documents_objets = lire_config('documents_objets');
	if (!preg_match('/spip\_articles/', $documents_objets)) {
		$documents_objets .= ',spip_articles';
	}
	if (!preg_match('/spip\_rubriques/', $documents_objets)) {
		$documents_objets .= ',spip_rubriques';
	}
	ecrire_meta('documents_objets', $documents_objets);

	ecrire_meta('image_process', 'gd2', 'non');
	ecrire_meta('formats_graphiques', lire_config('gd_formats_read'), 'non');

	ecrire_meta('auto_compress_http', 'oui');
	ecrire_meta('auto_compress_js', 'oui');
	ecrire_meta('auto_compress_closure', 'oui');
	ecrire_meta('auto_compress_css', 'oui');

	ecrire_meta('accepter_visiteurs', 'oui');

	ecrire_meta('forums_publics', 'abo');
	ecrire_meta('formats_documents_forum', '.pdf,.jpg,.jpeg,.png,.gif');

	ecrire_meta('type_urls', 'simple');

	include_spip('inc/config');
	appliquer_modifs_config(true);
}

function thematique_configurer_site() {

	$nom_site_spip = lire_config('nom_site');
	$site_ent_url = '';
	$site_ent_nom = '';

	switch ($nom_site_spip) {
		case 'philo.laclasse.com':
			$nom_site_spip = 'philo';
			$site_ent_nom = '.laclasse.com';
			/*
		if login
		http://www.laclasse.com/pls/education/!page.laclasse?rubrique=428&choix=105&p_env_id=688
		*/
			break;

		case 'design.laclasse.com':
			$nom_site_spip = 'design';
			$site_ent_url = 'Atelier design';
			// $site_ent_nom = $url_site_spip;
			/*
		if login & pgp = cybercolleges42
		$site_parent_url = http://www.cybercolleges42.fr
		$site_parent_nom = ".cybercolleges42.fr"
		if login
		$site_parent_nom = ".laclasse.com"
		$site_parent_url = http://www.laclasse.com
		*/

			break;
		default:
			$site_ent_url = lire_config('th/site_parent_url');
			$site_ent_nom = lire_config('th/site_ent_nom');
	}

	ecrire_config('th/site_ent_url', $site_ent_url);
	ecrire_config('th/site_ent_nom', $site_ent_nom);
	ecrire_config('nom_site', $nom_site_spip);
}

/**
 * Crée un mot-clé dans un groupe s'il n'existe pas déjà.
 *
 * @param string $titre Titre du mot-clé
 * @param int|string $id_groupe Groupe de mots-clés
 */
function thematique_ajouter_mot($titre, $id_groupe) {
	if (!sql_getfetsel('id_mot', 'spip_mots', 'titre=' . sql_quote($titre) . ' AND id_groupe=' . intval($id_groupe))) {
		sql_insertq('spip_mots', ['titre' => $titre, 'id_groupe' => $id_groupe]);
	}
}

/**
 * Retourne le groupe de mots-clés de ce titre, créé s'il n'existe pas.
 *
 * @param string $titre Titre du groupe
 * @param string $tables_liees Tables liées (ex: 'articles')
 * @param string $condition_extra Condition SQL supplémentaire pour retrouver un groupe existant
 * @return int|string Identifiant du groupe
 */
function thematique_ajouter_groupe_mots($titre, $tables_liees, $condition_extra = '') {
	$condition = 'titre=' . sql_quote($titre);
	if ($condition_extra) {
		$condition .= " AND $condition_extra";
	}
	if (!$id_groupe = sql_getfetsel('id_groupe', 'spip_groupes_mots', $condition)) {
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

function thematique_ajouter_mots_clef() {

	// Groupe Contenus
	$id_groupe = thematique_ajouter_groupe_mots('Contenus', 'rubriques');
	foreach (['travail_en_cours', 'consignes', 'evenements', 'blogs', 'ressources', 'images_background'] as $mot) {
		thematique_ajouter_mot($mot, $id_groupe);
	}

	// Groupe Presentation_rubriques
	$id_groupe = thematique_ajouter_groupe_mots('Presentation', 'rubriques', "tables_liees LIKE '%rubriques%'");
	foreach (['blog', 'pas_une', 'laclasse.com', 'trombinoscope'] as $mot) {
		thematique_ajouter_mot($mot, $id_groupe);
	}

	// Groupe Presentation_articles
	$id_groupe = thematique_ajouter_groupe_mots('Presentation', 'articles', "tables_liees LIKE '%articles%'");
	// cap-sur-l-annee/la-rencontre : tags des 2 articles jalons du projet
	// (cf genie/thematique_rentree_annee.php), pas des articles "présentation"
	// au sens strict, mais rattachés à ce groupe existant plutôt qu'un
	// groupe dédié pour 2 mots-clés seulement.
	foreach (['laclasse.com', 'sommaire_edito', 'cap-sur-l-annee', 'la-rencontre', 'intervenant'] as $mot) {
		thematique_ajouter_mot($mot, $id_groupe);
	}

	// Groupe Sites
	thematique_ajouter_groupe_mots('site', '');
}

function thematique_configurer_rubriques() {
	$mots = [
		'travail_en_cours' => 'Travail des classes',
		'consignes' => 'Consignes',
		'ressources' => 'Ressources',
		'blogs' => 'Agenda',
		'evenements' => 'Blog pédagogique',
		'images_background' => 'Contenu éditorial',
	];
	foreach ($mots as $mot => $titre) {
		$count = (int) sql_countsel(
			'spip_rubriques as sr
				LEFT JOIN spip_mots_liens as sml
					ON (sr.id_rubrique = sml.id_objet AND sml.objet = "rubrique")
				LEFT JOIN spip_mots as sm
					ON (sml.id_mot = sm.id_mot)',
			['sm.titre = ' . sql_quote($mot), 'sr.id_parent = 0']
		);

		if ($count < 1) {
			include_spip('action/editer_rubrique');
			$id_rubrique = rubrique_inserer(0);
			rubrique_modifier($id_rubrique, ['titre' => $titre]);

			$id_mot = (int) sql_getfetsel('id_mot', 'spip_mots', 'titre = ' . sql_quote($mot));

			include_spip('action/editer_liens');
			objet_associer(['mots' => $id_mot], ['rubriques' => $id_rubrique]);
		}
	}

	// Sous-rubriques Méthodologie / Pédagogie / Thématique de "Ressources"
	thematique_migrer_bibliotheques();
}
