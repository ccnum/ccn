<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

function thematique_autoriser() {
}

/**
 * Joindre un document à un commentaire : réservé à son auteur, quel que soit
 * son rôle (élève compris).
 *
 * Sans elle, l'autorisation générique du plugin medias refuse toujours un
 * forum (spip_forum absent de documents_objets, et forum_modifier vaut
 * false), et exige un statut rédacteur que les comptes SSO (6forum) n'ont
 * pas. Le contrôle des extensions dangereuses (html, php…) est conservé.
 * Appelée par action/ajouter_documents au moment de rattacher le document
 * (cf forumv2_document_publier()).
 *
 * @param string $faire Action demandée
 * @param string $type Type d'objet
 * @param int|string $id Identifiant du message de forum
 * @param array $qui Auteur concerné (visiteur en session si vide)
 * @param array $opt Options (extension, mode)
 * @return bool
 */
function autoriser_forum_joindredocument_dist($faire, $type, $id, $qui, $opt) {
	$id_auteur = intval($qui['id_auteur'] ?? 0);
	if (!$id_auteur || in_array($opt['mode'] ?? '', ['logoon', 'logooff'])) {
		return false;
	}
	if (!empty($opt['extension']) && !autoriser('creer', 'documentextension', $opt['extension'], $qui, $opt)) {
		return false;
	}

	return $id_auteur === intval(sql_getfetsel('id_auteur', 'spip_forum', 'id_forum=' . intval($id)));
}

// declarations d'autorisations
// Uniquement des fonctions courtes ici théoriquement
/**
 * Création d'un onglet du plugin : mêmes droits que sa configuration.
 *
 * @param string $faire Action demandée
 * @param string $type Type d'objet
 * @param int|string $id Identifiant de l'objet
 * @param array $qui Auteur concerné (visiteur en session si vide)
 * @param array $opt Options
 * @return bool
 */
function autoriser_thematique_creer_onglet_dist($faire, $type, $id, $qui, $opt) {
	return autoriser('configurer', 'thematique', $id, $qui, $opt);
}

/**
 * Configuration du plugin, réservée aux webmestres.
 *
 * @param string $faire Action demandée
 * @param string $type Type d'objet
 * @param int|string $id Identifiant de l'objet
 * @param array $qui Auteur concerné (visiteur en session si vide)
 * @param array $opt Options
 * @return bool
 */
function autoriser_thematique_configurer_dist($faire, $type, $id, $qui, $opt) {
	return autoriser('webmestre', $type, $id, $qui, $opt);
}

/**
 * Entrée "Classes vides" du menu Maintenance du BO (cf <menu> de paquet.xml),
 * réservée aux webmestres comme la page elle-même
 * (prive/squelettes/contenu/thematique_classes_vides.html).
 *
 * @param string $faire Action demandée
 * @param string $type Type d'objet
 * @param int|string $id Identifiant de l'objet
 * @param array $qui Auteur concerné (visiteur en session si vide)
 * @param array $opt Options
 * @return bool
 */
function autoriser_thematiqueclassesvides_menu_dist($faire, $type, $id, $qui, $opt) {
	return autoriser('webmestre', $type, $id, $qui, $opt);
}

if (!function_exists('autoriser_rubrique_creerarticledans')) {
	/**
	 * Restreint la création d'article dans une rubrique : le cœur
	 * SPIP (autoriser_rubrique_creerarticledans_dist) se contente de vérifier
	 * que la rubrique est "visible" — sans plugin de restriction par branche
	 * installé, autoriser('voir','rubrique',...) est vrai pour tout le monde
	 * (cf autoriser_voir_dist) : n'importe quel compte 1comite (prof,
	 * intervenant) pouvait donc créer un article dans N'IMPORTE QUELLE
	 * rubrique du site, pas seulement la sienne — le formulaire public de
	 * publication (formulaires/public_publier_article.php) transmet un
	 * id_rubrique posté en HTTP, contraint seulement visuellement côté
	 * squelette (choix des boutons affichés), jamais revérifié côté serveur.
	 *
	 * Un admin garde un accès complet (comportement inchangé). Pour les autres
	 * rôles, la rubrique ciblée doit être une rubrique à laquelle l'auteur est
	 * effectivement lié (spip_auteurs_liens) : sa/ses classe(s), son(ses)
	 * projet(s) d'intervenant, le blog pédagogique — même mécanisme que
	 * thematique_id_rubrique_classe/_auteur. Exception : la rubrique globale
	 * "Ressources", ouverte à tout rédacteur (cf le hack côté serveur qui y
	 * force id_rubrique dans public_publier_article.php, indépendamment de la
	 * valeur postée).
	 *
	 * Corollaire : le rattachement d'un auteur à une rubrique via l'ENT
	 * (thematique_cioidc_associer_rubriques) donne désormais un vrai droit de
	 * création dans cette rubrique — d'où le resserrement du filtrage des
	 * "groupes libres" pertinents dans inc/thematique_cioidc.php (même issue).
	 *
	 * Garde `function_exists` : comme pour `autoriser_article_modifier`
	 * ci-dessous, le plugin contrib `autorite` (plugins/spip/autorite, pas
	 * maison) déclare conditionnellement (dès que l'option "Auteur modifie
	 * article" de sa page de configuration est cochée, meta
	 * `$GLOBALS['autorite']['auteur_mod_article']`) sa propre
	 * `autoriser_rubrique_creerarticledans()` dans inc/autoriser.php — PHP
	 * fatalait (Cannot redeclare) sans ce garde (500 sur tout le site, cf le
	 * crash constaté sur ccn-ontourne après le déploiement initial de ce
	 * correctif). Sur un tel site, cette fonction-ci est inactive : la
	 * restriction de création est donc appliquée directement dans
	 * formulaires/public_publier_article.php (thematique_auteur_peut_creer_-
	 * dans_rubrique), qui ne dépend pas du hook autoriser() et s'applique
	 * quelle que soit la config d'autorite. Cette fonction reste utile sur les
	 * environnements où l'option autorite n'est pas activée (couverture plus
	 * large que le seul formulaire de publication).
	 *
	 * @param string $faire Action demandée
	 * @param string $type Type d'objet
	 * @param int|string $id Identifiant de l'objet
	 * @param array $qui Auteur concerné (visiteur en session si vide)
	 * @param array $opt Options
	 * @return bool
	 */
	function autoriser_rubrique_creerarticledans($faire, $type, $id, $qui, $opt) {
		if (!autoriser_rubrique_creerarticledans_dist($faire, $type, $id, $qui, $opt)) {
			return false;
		}

		include_spip('thematique_fonctions');
		return thematique_auteur_peut_creer_dans_rubrique($qui['id_auteur'] ?? 0, $id);
	}
} else {
	spip_log(
		'thematique_autoriser : autoriser_rubrique_creerarticledans() déjà déclarée (probablement par le plugin autorite, option "Auteur modifie article") — restriction de création appliquée uniquement dans public_publier_article.php',
		'thematique' . _LOG_ERREUR
	);
}

if (!function_exists('autoriser_article_modifier')) {
	/**
	 * Restriction sur le champ 'date' d'un article (règle actée par
	 * ChristoErasme le 09/09) : au-delà de l'autorisation standard de modifier
	 * l'article (autoriser_article_modifier_dist()), la date n'est éditable que
	 * par :
	 * - un admin, sur n'importe quel type de contenu (mission, agenda, salle
	 *   des profs, ressource) ;
	 * - un intervenant, uniquement sur un évènement (agenda) ou un billet de
	 *   salle des profs (blogs) — pas sur une mission (consignes) ni une
	 *   ressource.
	 * "Formateur canopé" n'a volontairement pas de traitement distinct : rôle
	 * fusionné avec "intervenant" (thematique_donner_role() ne le distingue pas), mêmes droits que lui pour cette autorisation.
	 *
	 * Le crayon #EDIT{date} passe systématiquement `champ => 'date'` en option
	 * (cf classe_boucle_crayon() et autoriser_crayonner_dist() dans le plugin
	 * crayons) : toute autre demande de modification d'article retombe sur le
	 * comportement standard, inchangé.
	 *
	 * Fait suite au commit 3d1639a6 qui laissait cette restriction "à
	 * traiter séparément".
	 *
	 * Historique du garde `function_exists` : le plugin contrib `autorite`
	 * (plugins/spip/autorite, pas maison, désinstallé) déclarait
	 * lui aussi `autoriser_article_modifier()` en dur (pas de suffixe `_dist`)
	 * dans inc/autoriser.php, conditionnellement à sa config stockée en meta
	 * (option "auteur peut modifier son article" — `auteur_mod_article`,
	 * activée en prod sur ccn-ontourne via docker-entrypoint.sh). PHP ne
	 * permettant pas de redéclarer une fonction, cette config activait un
	 * `autoriser_article_modifier()` concurrent qui, chargé avant celui-ci,
	 * empêchait la déclaration de CETTE fonction (sans le garde
	 * `function_exists`, Fatal error "Cannot redeclare" → 500 sur tout le
	 * site) — et de toute façon SHADOWAIT silencieusement les restrictions
	 * ci-dessous (date, jalons, année archivée) plutôt que de les compléter, tant qu'il gagnait
	 * la déclaration. D'où la désinstallation du plugin plutôt que la
	 * désactivation de la seule option : la logique qu'il fournissait
	 * ("l'auteur peut modifier son propre article même publié", nécessaire aux
	 * crayons de ré-édition d'une mission/ressource/évènement déjà publiée) est
	 * reprise explicitement ci-dessous, sous les mêmes garde-fous (année
	 * archivée, champ date) que le reste de cette fonction — au lieu de shadower le tout comme
	 * le faisait autorite.
	 *
	 * Réponse à une mission : un prof peut la modifier si elle est publiée dans
	 * l'une de ses classes, quel qu'en soit l'auteur. La réponse appartient à la
	 * classe : un admin qui l'a écrite à sa place, ou un collègue de la même
	 * classe, en est l'auteur SPIP, et le prof ne pouvait plus la corriger.
	 *
	 * @param string $faire Action demandée
	 * @param string $type Type d'objet
	 * @param int|string $id Identifiant de l'objet
	 * @param array $qui Auteur concerné (visiteur en session si vide)
	 * @param array $opt Options
	 * @return bool
	 */
	function autoriser_article_modifier($faire, $type, $id, $qui, $opt) {
		include_spip('thematique_fonctions');

		if (!autoriser_article_modifier_dist($faire, $type, $id, $qui, $opt)) {
			$id_auteur_visiteur = intval($qui['id_auteur'] ?? 0);

			// Les jalons du projet (Cap sur l'année / La Rencontre,
			// cf genie/thematique_rentree_annee.php) sont créés en statut 'prop'
			// et liés au seul "premier intervenant" trouvé sur le projet — la
			// règle SPIP standard (auteurs_objet()) ne laisse alors QUE lui (ou
			// un admin) les éditer. N'importe quel intervenant du projet doit
			// pouvoir les compléter, pas seulement celui assigné à la création.
			$exception_jalon =
				(($opt['statut'] ?? null) === null || !in_array($opt['statut'], ['publie', 'refuse'], true))
				&& thematique_donner_role($id_auteur_visiteur) === 'intervenant'
				&& thematique_article_est_jalon($id)
				// Jalon de son projet : la rubrique du jalon (« Consignes » de l'année)
				// est une ascendante de l'une de ses rubriques de projet — pas le jalon
				// d'une autre année (audit 2026-10).
				&& thematique_auteur_lie_sous_rubrique(
					$id_auteur_visiteur,
					intval(sql_getfetsel('id_rubrique', 'spip_articles', 'id_article=' . intval($id)))
				);

			// Reprise de l'ancienne option "auteur_mod_article" du plugin
			// autorite (cf docstring ci-dessus) : l'auteur d'un article peut
			// le modifier même une fois publié — sinon un prof/intervenant ne
			// pourrait plus jamais corriger sa mission/ressource/évènement
			// après publication (autoriser_article_modifier_dist() n'autorise
			// l'auteur que sur un article encore en 'prop'/'prepa'/'poubelle',
			// pas 'publie').
			$statut_article = sql_getfetsel('statut', 'spip_articles', 'id_article=' . intval($id));
			$exception_auteur_propre_article =
				$id_auteur_visiteur
				&& $statut_article !== 'refuse'
				&& sql_countsel(
					'spip_auteurs_liens',
					"objet='article' AND id_objet=" . intval($id) . ' AND id_auteur=' . $id_auteur_visiteur
				);

			// Fiche intervenant de l'année (cf thematique_creer_fiche_intervenant()) :
			// créée sans auteur si l'intervenant n'était pas encore lié au projet.
			// Un intervenant du projet de l'année doit pouvoir la compléter quand
			// même — il en devient alors l'auteur (cf
			// formulaires/public_publier_article.php), quel que soit son statut.
			// Une fiche qui a déjà un auteur relève de l'exception ci-dessus.
			$exception_fiche_intervenant = !$exception_jalon
				&& $statut_article !== 'refuse'
				&& thematique_donner_role($id_auteur_visiteur) === 'intervenant'
				&& thematique_article_est_fiche_intervenant($id)
				&& !sql_countsel('spip_auteurs_liens', "objet='article' AND id_objet=" . intval($id))
				&& intval($id) === thematique_id_fiche_intervenant_annee(thematique_annee_scolaire())
				&& thematique_auteur_lie_sous_rubrique($id_auteur_visiteur, thematique_id_rubrique_projet());

			// Réponse à une mission (id_consigne renseigné) publiée dans l'une des
			// classes du prof (cf docstring ci-dessus) : seules ses classes de
			// l'année en cours (thematique_classes_auteur()), les années passées
			// étant de toute façon bloquées ci-dessous.
			$exception_reponse_classe = false;
			if ($statut_article !== 'refuse' && thematique_donner_role($id_auteur_visiteur) === 'prof') {
				$article = sql_fetsel('id_rubrique, id_consigne', 'spip_articles', 'id_article=' . intval($id));
				$exception_reponse_classe = $article
					&& intval($article['id_consigne'])
					&& in_array(intval($article['id_rubrique']), thematique_classes_auteur($id_auteur_visiteur), true);
			}

			if (!$exception_jalon && !$exception_auteur_propre_article && !$exception_fiche_intervenant && !$exception_reponse_classe) {
				return false;
			}
			// on continue, sous les mêmes garde-fous (année passée, champ date) que le cas normal
		}

		// Une fois la nouvelle année scolaire créée, plus
		// personne (admin compris) ne peut modifier un contenu (mission,
		// réponse, événement, billet, ressource) d'une année passée.
		if (thematique_annee_est_passee(thematique_annee_article($id))) {
			return false;
		}

		if (($opt['champ'] ?? null) !== 'date') {
			return true;
		}

		$role = thematique_donner_role(intval($qui['id_auteur'] ?? 0));
		if ($role === 'admin') {
			return true;
		}
		if ($role !== 'intervenant') {
			return false;
		}

		return in_array(thematique_type_objet_article($id), ['evenements', 'blogs'], true);
	}
} else {
	spip_log(
		'thematique_autoriser : autoriser_article_modifier() déjà déclarée (probablement par le plugin autorite) — restriction sur le champ date non appliquée',
		'thematique' . _LOG_ERREUR
	);
}

/**
 * Suppression d'un commentaire de forum, règle actée par
 * ChristoErasme le 24/08 :
 * - un élève ne peut jamais supprimer, même son propre message ;
 * - un intervenant ne peut supprimer que ses propres messages ;
 * - un prof peut supprimer ses propres messages, ou ceux d'un élève de sa
 *   classe (comparaison des rubriques classe via thematique_id_rubrique_-
 *   classe_prof/_auteur, pas juste "un élève quelconque") ;
 * - un admin peut tout supprimer.
 *
 * Seule fonction d'autorisation pour cette action : le bouton "supprimer"
 * (forumv2/forum_card.html) teste désormais
 * #AUTORISER{forumsupprimer,...} directement, la même permission que
 * l'action instituer_forum vérifie réellement — plus de double check
 * incohérent entre affichage et action.
 *
 * @param string $faire Action demandée
 * @param string $type Type d'objet
 * @param int|string $id Identifiant de l'objet
 * @param array $qui Auteur concerné (visiteur en session si vide)
 * @param array $opt Options
 * @return bool
 */
function autoriser_forumsupprimer_dist($faire, $type, $id, $qui, $opt) {
	$id_auteur_visiteur = intval($qui['id_auteur'] ?? 0);
	if (!$id_auteur_visiteur) {
		return false;
	}

	include_spip('thematique_fonctions');

	$forum = sql_fetsel('id_auteur, id_objet', 'spip_forum', 'id_forum=' . intval($id) . " AND objet='article'");
	if (!$forum) {
		return false;
	}

	// Plus aucune suppression de commentaire (admin compris)
	// sur un article d'une année scolaire passée, une fois la nouvelle
	// année créée.
	if (thematique_annee_est_passee(thematique_annee_article(intval($forum['id_objet'])))) {
		return false;
	}

	$role_visiteur = thematique_donner_role($id_auteur_visiteur);

	if ($role_visiteur === 'admin') {
		return true;
	}
	if ($role_visiteur === 'eleve') {
		return false;
	}

	$id_auteur_commentaire = intval($forum['id_auteur']);

	// Ses propres messages : toujours autorisé (prof comme intervenant)
	if ($id_auteur_commentaire === $id_auteur_visiteur) {
		return true;
	}

	// Intervenant : uniquement ses propres messages
	if ($role_visiteur === 'intervenant') {
		return false;
	}

	// Prof : le message d'un élève de sa classe uniquement
	if (thematique_donner_role($id_auteur_commentaire) !== 'eleve') {
		return false;
	}

	// Un prof peut avoir plusieurs classes : n'importe laquelle, pas
	// seulement sa classe active.
	$id_rubrique_classe_eleve = thematique_id_rubrique_classe_auteur($id_auteur_commentaire);

	return $id_rubrique_classe_eleve
		&& in_array($id_rubrique_classe_eleve, thematique_classes_auteur($id_auteur_visiteur), true);
}

/**
 * Suppression d'un article : un admin peut supprimer tout article de son
 * périmètre (tout le site, ou ses rubriques s'il est restreint), les autres
 * uniquement les articles dont ils sont auteurs. Même règle que
 * article_instituer(), qui refuse sinon la mise à la poubelle : le bouton
 * « Supprimer » n'apparaît que là où il fonctionne.
 *
 * @param string $faire Action demandée
 * @param string $type Type d'objet
 * @param int|string $id Identifiant de l'objet
 * @param array $qui Auteur concerné (visiteur en session si vide)
 * @param array $opt Options
 * @return bool
 */
function autoriser_article_supprimer($faire, $type, $id, $qui, $opt) {
	$id = intval($id);
	if (!$id || empty($qui['id_auteur'])) {
		return false;
	}
	// Admins : tout, dans leur périmètre (un admin restreint n'a que ses rubriques)
	if (
		$qui['statut'] === '0minirezo'
		&& autoriser(
			'publierdans',
			'rubrique',
			intval(sql_getfetsel('id_rubrique', 'spip_articles', 'id_article=' . $id)),
			$qui
		)
	) {
		return true;
	}
	// Les autres, et les admins hors de leur périmètre : leurs propres publications
	return (bool) sql_countsel(
		'spip_auteurs_liens',
		'objet=' . sql_quote('article')
		. ' AND id_objet=' . $id
		. ' AND id_auteur=' . intval($qui['id_auteur'])
	);
}
