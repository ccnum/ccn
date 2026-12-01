<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

include_spip('base/abstract_sql');

/**
 * Migration 3.4.12 : années rangées dans une rubrique racine « Archives » et
 * dernière année restée dans « 1. Travail en cours » / « 2. Consignes » (anciens
 * sites), absentes du menu des années et du bloc des participants, qui ne
 * cherchent les années qu'à la racine (cf thematique_id_rubrique_annee_active()).
 *
 * Sans effet sur un site sans rubrique racine « Archives ». Idempotente. Une année
 * ambiguë est laissée telle quelle. Chaque changement est journalisé avec l'ancienne
 * valeur (titre, parent), pour pouvoir revenir en arrière à la main.
 *
 * Années avant _CCN_ANNEE_MIN ignorées : ccn_options.php refuse de les sélectionner.
 */
function thematique_migrer_archives() {
	$racines = sql_allfetsel('id_rubrique, titre', 'spip_rubriques', 'id_parent=0', '', 'id_rubrique');
	$archives = array_filter($racines, fn($r) => preg_match('/^(\d+\.\s*)?archives\s*$/iu', $r['titre']));
	if (!$archives) {
		return;
	}
	foreach (['travail_en_cours', 'consignes'] as $mot) {
		if (!thematique_id_mot($mot)) {
			spip_log("migrer_archives : mot-clé $mot absent, rien n'est migré", 'thematique' . _LOG_ERREUR);
			return;
		}
	}

	$plan = thematique_migration_plan($racines, $archives);
	foreach ($plan as $annee => $p) {
		$refus = $p['refus'] ?: thematique_migration_collision($annee);
		if ($refus) {
			spip_log("migrer_archives : année $annee laissée telle quelle, $refus", 'thematique' . _LOG_ERREUR);
			continue;
		}
		thematique_migration_appliquer($annee, $p);
	}

	foreach ($archives as $r) {
		if (!thematique_migration_contenu($r['id_rubrique']) && count(thematique_migration_branche($r['id_rubrique'])) === 1) {
			thematique_migration_supprimer($r['id_rubrique']);
		}
	}

	include_spip('inc/rubriques');
	propager_les_secteurs();
	calculer_rubriques();
}

/**
 * Années à migrer : [année => id (rubrique de l'année dans Archives, 0 à créer),
 * classes, consignes (ids des conteneurs), refus (motif, vide si migrable)].
 */
function thematique_migration_plan(array $racines, array $archives): array {
	$est_classes = fn($r) => preg_match('/^(\d+\.\s*)?(travail en cours|travail des classes|explorations en cours)\s*$/iu', $r['titre']);
	$plan = [];
	foreach ($archives as $archive) {
		foreach (sql_allfetsel('id_rubrique, titre', 'spip_rubriques', 'id_parent=' . intval($archive['id_rubrique'])) as $r) {
			if (!preg_match('/(?<!\d)(20\d\d)(?:\s*[-\/]\s*20\d\d)?\s*$/', $r['titre'], $m) || intval($m[1]) < _CCN_ANNEE_MIN) {
				continue;
			}
			$p = ['id' => intval($r['id_rubrique']), 'classes' => 0, 'consignes' => 0, 'plat' => [], 'intervenants' => [], 'refus' => ''];
			foreach (sql_allfetsel('id_rubrique, titre', 'spip_rubriques', 'id_parent=' . $p['id']) as $enfant) {
				if ($est_classes($enfant)) {
					$p['classes'] = intval($enfant['id_rubrique']);
				} elseif (preg_match('/^(\d+\.\s*)?consignes\s*$/iu', $enfant['titre'])) {
					$p['consignes'] = intval($enfant['id_rubrique']);
				} elseif (thematique_migration_a_mot($p['id'], 'travail_en_cours')) {
					// Plus anciens : classes (et intervenant) directement sous l'année
					if (thematique_migration_a_mot($enfant['id_rubrique'], 'consignes')) {
						$p['intervenants'][] = intval($enfant['id_rubrique']);
					} elseif (
						!thematique_migration_a_mot($enfant['id_rubrique'], 'blogs')
						&& !preg_match('/agenda|ressource|blog|actualit|discuter|fiche|posez vos questions/iu', $enfant['titre'])
					) {
						$p['plat'][] = intval($enfant['id_rubrique']);
					}
				}
			}
			$p['refus'] = ($p['classes'] || $p['plat']) ? '' : 'aucune classe';
			$dates = thematique_migration_annees($p['id']);
			if ($dates && array_key_first($dates) !== intval($m[1])) {
				$p['refus'] = 'articles datés surtout de ' . array_key_first($dates);
			}
			if (isset($plan[$m[1]])) {
				$p['refus'] = 'deux rubriques dans Archives';
			}
			$plan[$m[1]] = $p;
		}
	}

	// Dernière année, à la racine : déduite de la date des articles des classes
	$classes = array_values(array_filter($racines, $est_classes));
	$consignes = array_values(array_filter($racines, fn($r) => preg_match('/^\d+\.\s*consignes\s*$/iu', $r['titre'])));
	$annees = $classes ? thematique_migration_annees($classes[0]['id_rubrique']) : [];
	if ($annees && array_key_first($annees) >= _CCN_ANNEE_MIN) {
		$annee = array_key_first($annees);
		$annees_consignes = $consignes ? thematique_migration_annees($consignes[0]['id_rubrique']) : [];
		$refus = '';
		if (isset($plan[$annee])) {
			$refus = 'présente dans Archives et dans Travail en cours';
		} elseif (count($classes) > 1 || count($consignes) > 1) {
			$refus = 'plusieurs rubriques de classes ou de consignes';
		} elseif ($annees[$annee] < 0.9 * array_sum($annees)) {
			$refus = 'articles de plusieurs années';
		} elseif ($annees_consignes && array_key_first($annees_consignes) !== $annee) {
			$refus = 'consignes et classes de deux années';
		}
		$plan[$annee] = [
			'id' => 0,
			'classes' => intval($classes[0]['id_rubrique']),
			'consignes' => intval($consignes[0]['id_rubrique'] ?? 0),
			'plat' => [],
			'intervenants' => [],
			'refus' => $refus,
		];
	}
	return $plan;
}

/**
 * Nombre d'articles publiés par année scolaire (août à juillet) dans une branche,
 * année la plus fournie en tête.
 */
function thematique_migration_annees($id_rubrique): array {
	$annees = [];
	$where = [sql_in('id_rubrique', thematique_migration_branche($id_rubrique)), "statut='publie'"];
	foreach (sql_allfetsel('date', 'spip_articles', $where) as $article) {
		$annee = intval(substr($article['date'], 0, 4)) - (intval(substr($article['date'], 5, 2)) < 8 ? 1 : 0);
		$annees[$annee] = ($annees[$annee] ?? 0) + 1;
	}
	arsort($annees);
	return $annees;
}

/** La rubrique porte-t-elle elle-même ce mot-clé ? */
function thematique_migration_a_mot($id_rubrique, string $mot): bool {
	return (bool) sql_countsel(
		'spip_mots_liens',
		"objet='rubrique' AND id_objet=" . intval($id_rubrique) . ' AND id_mot=' . intval(thematique_id_mot($mot))
	);
}

function thematique_migration_creer(string $titre, $id_parent): int {
	$id = intval(sql_insertq('spip_rubriques', [
		'titre' => $titre,
		'id_parent' => intval($id_parent),
		'statut' => 'publie',
		'lang' => $GLOBALS['meta']['langue_site'],
		'langue_choisie' => 'non',
		'descriptif' => '',
		'texte' => '',
	]));
	spip_log("migrer_archives : rubrique #$id « $titre » créée (parent #$id_parent)", 'thematique' . _LOG_INFO_IMPORTANTE);
	return $id;
}

/** Ids d'une rubrique et de toute sa descendance, parents d'abord. */
function thematique_migration_branche($id_rubrique): array {
	$ids = [intval($id_rubrique)];
	foreach (sql_allfetsel('id_rubrique', 'spip_rubriques', 'id_parent=' . intval($id_rubrique)) as $r) {
		$ids = array_merge($ids, thematique_migration_branche($r['id_rubrique']));
	}
	return $ids;
}

/**
 * La branche a-t-elle du contenu (articles, sites, documents, comptes, commentaires) ?
 * Une requête en échec compte comme du contenu : on ne supprime pas dans le doute.
 */
function thematique_migration_contenu($id_rubrique): bool {
	$ids = thematique_migration_branche($id_rubrique);
	$lies = "objet='rubrique' AND " . sql_in('id_objet', $ids);
	foreach ([
		'spip_articles' => sql_in('id_rubrique', $ids),
		'spip_syndic' => sql_in('id_rubrique', $ids),
		'spip_documents_liens' => $lies,
		'spip_auteurs_liens' => $lies,
		'spip_forum' => $lies,
	] as $table => $where) {
		$nb = sql_countsel($table, $where);
		if ($nb === false || $nb > 0) {
			return true;
		}
	}
	return false;
}

/** Motif de refus si une racine de cette année existe déjà avec du contenu. */
function thematique_migration_collision($annee): string {
	foreach (sql_allfetsel('id_rubrique', 'spip_rubriques', 'id_parent=0 AND titre LIKE ' . sql_quote("%$annee%")) as $r) {
		if (thematique_migration_contenu($r['id_rubrique'])) {
			return "racine #{$r['id_rubrique']} existante non vide";
		}
	}
	return '';
}

function thematique_migration_appliquer($annee, array $p): void {
	// Racine vide créée à tort (thematique_creer_fiche_intervenant() en 3.4.7/3.4.8)
	$vides = sql_allfetsel('id_rubrique', 'spip_rubriques', 'id_parent=0 AND titre LIKE ' . sql_quote("%$annee%"));
	foreach ($vides as $r) {
		thematique_migration_supprimer($r['id_rubrique']);
	}
	// json/classes.html prend la première rubrique titrée de l'année, où qu'elle soit
	// (ex : images de fond sous « Contenu éditorial »)
	$homonymes = sql_allfetsel(
		'id_rubrique, id_parent, titre',
		'spip_rubriques',
		['id_parent>0', 'titre LIKE ' . sql_quote("$annee%"), 'id_rubrique<>' . $p['id']]
	);
	foreach ($homonymes as $r) {
		thematique_migration_modifier($r['id_rubrique'], 'Fond ' . $r['titre'], $r['id_parent']);
	}

	$id_annee = $p['id'] ?: thematique_migration_creer((string) $annee, 0);
	if (!$id_annee) {
		spip_log("migrer_archives : création de la rubrique $annee impossible", 'thematique' . _LOG_ERREUR);
		return;
	}
	include_spip('action/editer_liens');
	foreach (['classes' => 'plat', 'consignes' => 'intervenants'] as $cle => $a_ranger) {
		if ($p[$a_ranger] && !$p[$cle]) {
			$p[$cle] = thematique_migration_creer($cle === 'classes' ? 'Travail des classes' : 'Consignes', $id_annee);
		}
		foreach ($p[$cle] ? $p[$a_ranger] : [] as $id) {
			thematique_migration_modifier($id, sql_getfetsel('titre', 'spip_rubriques', 'id_rubrique=' . $id), $p[$cle]);
		}
	}
	foreach (['consignes' => 'Consignes', 'classes' => 'Travail des classes'] as $cle => $titre) {
		if ($p[$cle]) {
			$mot = $cle === 'classes' ? 'travail_en_cours' : 'consignes';
			thematique_migration_modifier($p[$cle], $titre, $id_annee);
			objet_associer(['mots' => intval(thematique_id_mot($mot))], ['rubriques' => $p[$cle]]);
		}
	}
	if ($p['classes']) {
		objet_dissocier(['mots' => intval(thematique_id_mot('travail_en_cours'))], ['rubriques' => $id_annee]);
	}
	// En dernier : tant que l'année est dans Archives, une migration interrompue reprend
	thematique_migration_modifier($id_annee, (string) $annee, 0);
}

function thematique_migration_modifier($id_rubrique, string $titre, $id_parent): void {
	$avant = sql_fetsel('titre, id_parent', 'spip_rubriques', 'id_rubrique=' . intval($id_rubrique));
	sql_updateq('spip_rubriques', ['titre' => $titre, 'id_parent' => intval($id_parent)], 'id_rubrique=' . intval($id_rubrique));
	spip_log(
		"migrer_archives : rubrique #$id_rubrique « {$avant['titre']} » (parent #{$avant['id_parent']}) => « $titre » (parent #$id_parent)",
		'thematique' . _LOG_INFO_IMPORTANTE
	);
}

function thematique_migration_supprimer($id_rubrique): void {
	foreach (array_reverse(thematique_migration_branche($id_rubrique)) as $id) {
		$r = sql_fetsel('titre, id_parent', 'spip_rubriques', 'id_rubrique=' . $id);
		foreach (['spip_mots_liens', 'spip_auteurs_liens'] as $table) {
			sql_delete($table, "objet='rubrique' AND id_objet=" . $id);
		}
		sql_delete('spip_rubriques', 'id_rubrique=' . $id);
		spip_log(
			"migrer_archives : rubrique #$id « {$r['titre']} » (parent #{$r['id_parent']}) supprimée",
			'thematique' . _LOG_INFO_IMPORTANTE
		);
	}
}

/**
 * Migration 3.4.12, site krimi seulement : supprime l'année 2022, ouverte pour des
 * essais (quatre articles au texte par défaut). Refuse dès qu'un article a un autre
 * titre, un texte long, un commentaire ou un document.
 */
function thematique_supprimer_krimi_2022() {
	if (strcasecmp(trim($GLOBALS['meta']['nom_site'] ?? ''), 'krimi') !== 0) {
		return;
	}
	$id = intval(sql_getfetsel('id_rubrique', 'spip_rubriques', "id_parent=0 AND titre='2022'"));
	if (!$id) {
		return;
	}
	$ids = thematique_migration_branche($id);
	$lies = "objet='rubrique' AND " . sql_in('id_objet', $ids);
	$refus = sql_countsel('spip_documents_liens', $lies) || sql_countsel('spip_forum', $lies)
		|| sql_countsel('spip_syndic', sql_in('id_rubrique', $ids));
	$articles = sql_allfetsel('id_article, titre, texte, statut, date, id_rubrique', 'spip_articles', sql_in('id_rubrique', $ids));
	foreach ($articles as $a) {
		$lie = "objet='article' AND id_objet=" . intval($a['id_article']);
		$refus = $refus || trim($a['titre']) !== 'Ecrire le nom de votre projet' || strlen($a['texte']) > 200
			|| sql_countsel('spip_documents_liens', $lie) || sql_countsel('spip_forum', $lie)
			|| sql_countsel('spip_articles', ['id_consigne=' . intval($a['id_article']), sql_in('id_rubrique', $ids, 'NOT')]);
	}
	if ($refus) {
		spip_log("krimi : année 2022 (#$id) non vide, conservée", 'thematique' . _LOG_ERREUR);
		return;
	}
	foreach ($articles as $a) {
		foreach (['spip_mots_liens', 'spip_auteurs_liens'] as $table) {
			sql_delete($table, "objet='article' AND id_objet=" . intval($a['id_article']));
		}
		sql_delete('spip_articles', 'id_article=' . intval($a['id_article']));
		spip_log('krimi : article supprimé ' . json_encode($a, JSON_UNESCAPED_UNICODE), 'thematique' . _LOG_INFO_IMPORTANTE);
	}
	thematique_migration_supprimer($id);
	include_spip('inc/rubriques');
	calculer_rubriques();
}
