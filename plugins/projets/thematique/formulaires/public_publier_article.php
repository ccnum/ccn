<?php

/**************************************************************************\
 *  SPIP, Systeme de publication pour l'internet                           *
 *                                                                         *
 *  Copyright (c) 2001-2010                                                *
 *  Arnaud Martin, Antoine Pitrou, Philippe Riviere, Emmanuel Saint-James  *
 *                                                                         *
 *  Ce programme est un logiciel libre distribue sous licence GNU/GPL.     *
 *  Pour plus de details voir le fichier COPYING.txt ou l'aide en ligne.   *
\***************************************************************************/

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Charge le formulaire public de publication ou de modification d'un article.
 *
 * @param int|string $id_rubrique Rubrique de publication
 * @param string $type_article Type de contenu (consignes, travail_en_cours, ressources, blogs, evenements, intervenant…)
 * @param int|string $id_consigne Mission à laquelle répond l'article (0 sinon)
 * @param int|string $id_article Article modifié (0 = création)
 * @return array Valeurs du formulaire
 */
function formulaires_public_publier_article_charger_dist(
	$id_rubrique,
	$type_article,
	$id_consigne = 0,
	$id_article = 0
) {
	$valeurs = [
		'id_rubrique' => $id_rubrique,
		'id_parent' => $id_rubrique,
		'id_consigne' => $id_consigne,
		'type_article' => $type_article,
		'id_article' => 0,
		'titre' => '',
		'texte' => '',
		'date' => date('Y-m-d'),
		// Bornes min/max pour le sélecteur date HTML5.
		'annee_scolaire' => thematique_annee_scolaire_reelle(),
		'min_date_school_year' => constant('_DATE_DEBUT') ?: date('Y-09-01'),
		'max_date_school_year' => constant('_DATE_FIN') ?: date('Y-09-01'),
	];

	// Édition directe d'un article déjà publié (réutilise la
	// modale de publication pour l'édition, cf le bouton "Modifier" de
	// header_sidebar.html/header_blog.html) : #ID_ARTICLE prévaut sur
	// #ID_CONSIGNE, non pertinent dans ce cas (on n'édite pas une réponse à
	// une consigne mais l'article lui-même, quel que soit son type).
	//
	// autoriser('modifier',...) : mêmes règles que le crayon #EDIT{...}
	// (cf thematique_autoriser.php) - un accès direct à cette URL sans
	// autorisation retombe silencieusement sur le formulaire de création
	// vierge plutôt que d'exposer le contenu de l'article visé.
	//
	// include_spip('inc/autoriser') : ce charger_dist peut être atteint via
	// le squelette ajax-detail de la page publier (callModifierArticle,
	// controleurs.js) dans un contexte où inc/autoriser n'a pas encore été
	// inclus, contrairement à un #AUTORISER{} compilé en squelette (qui
	// génère lui-même ce garde) - sans ça, autoriser() est une fonction
	// non définie et la requête part en erreur 500/503.
	include_spip('inc/autoriser');
	if ($id_article && autoriser('modifier', 'article', $id_article)) {
		$article = sql_fetsel(
			'id_article, id_rubrique, titre, texte, date',
			'spip_articles',
			'id_article=' . intval($id_article)
		);

		if ($article) {
			$valeurs['id_article'] = $article['id_article'];
			$valeurs['titre'] = $article['titre'];
			// Texte par défaut posé à la création (fiche intervenant, cf
			// genie/thematique_rentree_annee.php) : champ vide pour afficher le
			// placeholder plutôt qu'un texte à effacer avant d'écrire.
			$textes_par_defaut = [_T('thematique:fiche_intervenant_texte_a_completer')];
			$valeurs['texte'] = in_array(trim($article['texte']), $textes_par_defaut, true) ? '' : $article['texte'];
			$valeurs['id_rubrique'] = $article['id_rubrique'];
			$valeurs['id_parent'] = $article['id_rubrique'];
			// Fiche intervenant (rubrique « Intervenants ») : id_parent sert
			// seulement au retour JS sur la fiche (cf controleurs.js), qui
			// l'affiche depuis la rubrique projet de l'année. En édition,
			// _traiter_dist relit la rubrique de l'article en base.
			if (thematique_article_est_fiche_intervenant($id_article)) {
				$valeurs['id_parent'] = thematique_id_rubrique_projet();
			}
			$valeurs['date'] = $article['date'];
			// Jalon encore vide : l'enregistrer le publie pour la première
			// fois (info au survol du bouton Enregistrer).
			$valeurs['jalon_texte_vide'] = trim($article['texte']) === ''
				&& thematique_article_est_jalon($article['id_article']);
		}
	} elseif ($id_consigne && thematique_consigne_valide($id_consigne)) {
		// Sinon, si on répond à une consigne, chercher une éventuelle
		// réponse existante (édition de sa propre réponse).
		//
		// thematique_consigne_valide() : id_consigne posté en
		// HTTP, on ne fait pas confiance à un id pointant vers un article
		// arbitraire (pas une mission, ou pas encore publiée).
		$reponse = thematique_trouver_reponse_a_une_consigne($id_consigne, $id_rubrique);

		// Préremplir seulement pour qui peut modifier cette réponse : sinon
		// n'importe quel visiteur lisait titre et texte de la réponse d'une
		// autre classe, même non publiée (audit 2026-10).
		if ($reponse && autoriser('modifier', 'article', $reponse['id_article'])) {
			$valeurs['id_article'] = $reponse['id_article'];
			$valeurs['titre'] = $reponse['titre'];
			$valeurs['texte'] = $reponse['texte'];
			$valeurs['id_rubrique'] = $reponse['id_rubrique'];
			$valeurs['id_parent'] = $reponse['id_rubrique'];
			$valeurs['id_consigne'] = $reponse['id_consigne'];
			$valeurs['date'] = $reponse['date'];
		}
	}

	// Réponse à une mission (création, ou édition depuis le bouton "Modifier")
	// par un prof rattaché à plusieurs classes (cf
	// thematique_classes_choix_reponse) : menu de la classe pour laquelle il
	// répond. Changer de classe rouvre la fenêtre sur la réponse de cette
	// classe (ou une nouvelle), cf createReponse() : on ne déplace pas une
	// réponse existante d'une classe à l'autre. La rubrique reste vérifiée en
	// _verifier_dist/_traiter_dist (thematique_auteur_peut_creer_dans_rubrique).
	$valeurs['classes_choix'] = [];
	$valeurs['id_consigne_choix'] = 0;
	if ($type_article === 'travail_en_cours') {
		$id_consigne_choix = $valeurs['id_article']
			? intval(sql_getfetsel('id_consigne', 'spip_articles', 'id_article=' . intval($valeurs['id_article'])))
			: intval($id_consigne);
		$classes_choix = thematique_classes_choix_reponse();
		if ($id_consigne_choix && thematique_consigne_valide($id_consigne_choix)
			&& isset($classes_choix[intval($valeurs['id_rubrique'])])
		) {
			$valeurs['classes_choix'] = $classes_choix;
			$valeurs['id_consigne_choix'] = $id_consigne_choix;
		}
	}

	// Nettoyage des documents orphelins du temp ID -id_auteur : les docs
	// uploadés lors d'une session précédente et non soumis restent liés à
	// ce pseudo-id (négatif) et réapparaissent à l'ouverture suivante du
	// formulaire. On les supprime uniquement en création (pas
	// d'id_article réel) : en édition, l'id_objet document est l'id_article
	// réel, pas le temp, donc ce cleanup ne s'applique pas.
	// Seulement pour un auteur connecté : pour un anonyme, $id_temp valait 0 et
	// ce GET supprimait les liens des documents en attente (id_objet=0).
	$id_temp = 0 - intval($GLOBALS['visiteur_session']['id_auteur'] ?? 0);
	if (!$valeurs['id_article'] && $id_temp) {
		$liens = sql_allfetsel('*', 'spip_documents_liens', "id_objet=$id_temp AND objet='article'");
		foreach ($liens as $lien) {
			sql_delete('spip_documents_liens', 'id_document=' . intval($lien['id_document']));
		}
	}

	// Champ date affiché/verrouillé selon le rôle : toujours éditable
	// à la création (pas encore d'id_article), sinon soumis aux mêmes règles
	// que le crayon #EDIT{date} (cf thematique_autoriser.php).
	$valeurs['peut_modifier_date'] = !$valeurs['id_article']
		|| autoriser('modifier', 'article', $valeurs['id_article'], null, ['champ' => 'date']);

	// Ressource : sous-rubrique de "Ressources" à choisir (onglet de la page
	// Ressources) : celle de l'article en édition, sinon « Pédagogie » (rubrique
	// où thematique_migrer_bibliotheques a regroupé les ressources existantes)
	// si elle existe sous ce titre.
	$valeurs['sous_rubriques_ressources'] = [];
	$valeurs['id_rubrique_ressource'] = '';
	if (public_publier_article_est_ressource($type_article, $valeurs['id_article'])) {
		$valeurs['sous_rubriques_ressources'] = thematique_sous_rubriques_ressources();
		if (isset($valeurs['sous_rubriques_ressources'][intval($valeurs['id_rubrique'])])) {
			$valeurs['id_rubrique_ressource'] = intval($valeurs['id_rubrique']);
		} else {
			$valeurs['id_rubrique_ressource'] = array_search('Pédagogie', $valeurs['sous_rubriques_ressources'], true) ?: '';
		}
	}

	$valeurs['_avertissement_deconnexion'] = public_publier_article_avertissement_deconnexion(
		$type_article,
		$valeurs['id_article']
	);

	return $valeurs;
}

/**
 * Encadré « droit à la déconnexion » en tête du formulaire : la publication
 * déclenchera des e-mails de notification (création, ou republication d'un
 * article non publié, cf _traiter_dist et l'événement instituerarticle) et on
 * est en période de repos, où ces e-mails sont différés (cf
 * ccn/inc/ccn_deconnexion.php).
 *
 * @param string $type_article Type de publication : texte propre aux
 *   missions (consignes), texte commun aux autres types
 * @param int $id_article 0 en création
 * @return string Texte de l'encadré, vide s'il n'y a pas lieu de l'afficher
 */
function public_publier_article_avertissement_deconnexion($type_article, $id_article) {
	if ($id_article) {
		$statut = sql_getfetsel('statut', 'spip_articles', 'id_article=' . intval($id_article));
		// Déjà publié : pas de nouvel e-mail. Poubelle/refusé : pas republié.
		if (in_array($statut, ['publie', 'poubelle', 'refuse'], true)) {
			return '';
		}
	}

	include_spip('inc/ccn_deconnexion');
	if (!ccn_fin_deconnexion()) {
		return '';
	}

	return _T($type_article === 'consignes'
		? 'thematique:avertissement_deconnexion_mission'
		: 'thematique:avertissement_deconnexion', [
		'debut' => _CCN_DECONNEXION_HEURE_DEBUT,
		'fin' => _CCN_DECONNEXION_HEURE_FIN,
	]);
}

/**
 * Message d'erreur si l'auteur connecté n'a pas un rôle qui permet de publier
 * (prof, intervenant, admin), vide sinon.
 *
 * @param int $id_auteur Auteur connecté (0 si session expirée)
 * @param string|null $role Rôle de l'auteur (cf thematique_donner_role)
 * @return string
 */
function public_publier_article_erreur_role($id_auteur, $role) {
	if (!$id_auteur) {
		return _T('thematique:publier_erreur_non_connecte');
	}
	if ($role === 'eleve') {
		return _T('thematique:publier_erreur_eleve');
	}
	if (!$role) {
		return _T('thematique:publier_erreur_sans_role');
	}
	return '';
}

/**
 * Le formulaire publie-t-il une ressource ? En édition, d'après la rubrique
 * de l'article en base et non le type posté : un type « ressources » forgé
 * déplacerait sinon n'importe quel article modifiable dans les ressources.
 *
 * @param string $type_article Type de contenu posté
 * @param int|string $id_article Article modifié (0 = création)
 * @return bool
 */
function public_publier_article_est_ressource($type_article, $id_article) {
	include_spip('thematique_fonctions');
	if (!intval($id_article)) {
		return $type_article === 'ressources';
	}
	$id_ressources = thematique_id_rubrique_ressources();
	$id_rubrique = sql_getfetsel('id_rubrique', 'spip_articles', 'id_article=' . intval($id_article));
	return $id_ressources && in_array($id_ressources, thematique_ascendants_rubrique($id_rubrique));
}

/**
 * Rubrique où ranger une ressource : la sous-rubrique de "Ressources"
 * postée, la racine "Ressources" s'il n'y en a aucune, 0 si la valeur postée
 * n'est pas l'une d'elles ou si "Ressources" est introuvable.
 *
 * @return int
 */
function public_publier_article_rubrique_ressource() {
	$sous_rubriques = thematique_sous_rubriques_ressources();
	if (!$sous_rubriques) {
		return thematique_id_rubrique_ressources();
	}
	$id_rubrique = intval(_request('id_rubrique_ressource'));
	return isset($sous_rubriques[$id_rubrique]) ? $id_rubrique : 0;
}

/**
 * Vérifie les droits, la rubrique et les champs du formulaire de publication.
 *
 * @param int|string $id_rubrique Rubrique de publication
 * @param string $type_article Type de contenu (consignes, travail_en_cours, ressources, blogs, evenements, intervenant…)
 * @param int|string $id_consigne Mission à laquelle répond l'article (0 sinon)
 * @param int|string $id_article Article modifié (0 = création)
 * @return array Erreurs, vide si aucune
 */
function formulaires_public_publier_article_verifier_dist(
	$id_rubrique,
	$type_article,
	$id_consigne = 0,
	$id_article = 0
) {
	include_spip('inc/autoriser');
	include_spip('inc/editer');
	include_spip('inc/session');
	include_spip('prive/formulaires/editer_article');
	include_spip('thematique_fonctions');

	// Ce formulaire n'était protégé par aucun contrôle de rôle
	// côté serveur — seul le menu "Publier" est masqué aux élèves/visiteurs
	// côté squelette (thematique_role_publie), un accès direct à l'URL (ou
	// un POST forgé) atteignait ce traitement sans distinction de rôle. Un
	// élève/visiteur n'a légitimement aucun cas d'usage ici (ni création, ni
	// édition, ni réponse à une consigne).
	$role_visiteur = thematique_donner_role(intval(session_get('id_auteur') ?? 0));
	if ($erreur_role = public_publier_article_erreur_role(intval(session_get('id_auteur') ?? 0), $role_visiteur)) {
		return ['message_erreur' => $erreur_role];
	}

	$id_article_poste = intval(_request('id_article'));

	if (!$id_article_poste && $type_article === 'ressources' && !thematique_peut_publier_ressource($role_visiteur)) {
		return ['message_erreur' => _T('thematique:publier_erreur_ressource_interdite')];
	}

	// cf la même vérification dans le charger : un id_article posté sans
	// autorisation de modification ne doit rien pouvoir écrire.
	if ($id_article_poste && !autoriser('modifier', 'article', $id_article_poste)) {
		return ['message_erreur' => _T('thematique:publier_erreur_modifier_interdit')];
	}

	// Article supprimé ou refusé (ex. pendant que la fenêtre était ouverte) :
	// _traiter_dist ne le republie pas, on le dit plutôt que d'enregistrer un
	// texte que personne ne verra.
	if ($id_article_poste && in_array(
		sql_getfetsel('statut', 'spip_articles', 'id_article=' . $id_article_poste),
		['poubelle', 'refuse'],
		true
	)) {
		return ['message_erreur' => _T('thematique:publier_erreur_article_supprime')];
	}

	// id_consigne posté sans référencer une mission publiée existante (cf
	// thematique_consigne_valide) : on ne laisse pas passer une
	// valeur qui serait de toute façon ignorée en traitement, plutôt que de
	// créer silencieusement un article avec un id_consigne qu'on n'aura pas
	// écrit.
	include_spip('thematique_fonctions');
	if ($id_consigne && !thematique_consigne_valide($id_consigne)) {
		return ['message_erreur' => _T('thematique:publier_erreur_mission_invalide')];
	}

	// À la création (pas une édition, cf $id_article_poste
	// ci-dessus), id_rubrique doit être une rubrique où l'auteur connecté a
	// effectivement le droit de créer (thematique_auteur_peut_creer_dans_-
	// rubrique) — sans ce contrôle, n'importe quel id_rubrique posté en HTTP
	// était accepté (autoriser('creerarticledans',...) shadowé par le
	// plugin autorite sur ce site, cf thematique_autoriser.php). Exclu pour
	// 'ressources' : id_rubrique posté n'est pas significatif pour ce type,
	// la vraie rubrique cible est forcée côté serveur en traitement.
	if (!$id_article_poste && $type_article !== 'ressources'
		&& !thematique_auteur_peut_creer_dans_rubrique(session_get('id_auteur'), $id_rubrique)
	) {
		return ['message_erreur' => _T('thematique:publier_erreur_rubrique_interdite')];
	}
	if (!$id_article_poste && $type_article === 'consignes' && !$id_consigne
		&& !thematique_rubrique_mission_valide($id_rubrique)
	) {
		return ['message_erreur' => _T('thematique:mission_rubrique_hors_annee')];
	}

	$erreurs = formulaires_editer_objet_verifier('article', $id_article_poste ?: 'new', ['titre', 'texte']);
	// formulaires_editer_objet_verifier() n'écarte que la chaîne vide : un
	// titre ou un texte fait seulement d'espaces, retours à la ligne,
	// tabulations, espaces insécables ou de largeur nulle est aussi refusé.
	foreach (['titre', 'texte'] as $champ) {
		if (empty($erreurs[$champ]) && preg_replace('/[\s\p{Z}\x{200B}\x{FEFF}]+/u', '', (string) _request($champ)) === '') {
			$erreurs[$champ] = _T('info_obligatoire');
		}
	}
	if (public_publier_article_est_ressource($type_article, $id_article_poste)
		&& thematique_id_rubrique_ressources()
		&& !public_publier_article_rubrique_ressource()
	) {
		$erreurs['id_rubrique_ressource'] = _T('thematique:publier_erreur_rubrique_ressource');
	}
	$max_caracteres = 50;
	if (empty($erreurs['titre']) && strlen(_request('titre')) > $max_caracteres) {
		$erreurs['titre'] = _T('thematique:titre_trop_long', ['max' => $max_caracteres]);
	}

	// Validation date hors année scolaire : uniquement à la création,
	// l'édition d'un article existant conserve sa date historique.
	if (!$id_article_poste && $role_visiteur !== 'eleve' && autoriser(
		'modifier',
		'article',
		$id_article_poste ?: 'new',
		null,
		['champ' => 'date']
	)) {
		$date_postee = _request('date');
		if ($date_postee) {
			$date_min = constant('_DATE_DEBUT') ?: date('Y-09-01');
			$date_max = constant('_DATE_FIN') ?: date('Y-09-01');
			if ($date_postee < $date_min || $date_postee > $date_max) {
				$erreurs['date'] = _T('thematique:date_hors_annee_scolaire', [
					'min' => $date_min,
					'max' => $date_max,
				]);
			}
		}
	}
	return $erreurs;
}

/**
 * En édition, reposte la valeur en base des champs extras de l'article
 * (id_consigne, x, y…) absents du formulaire.
 *
 * cextras_pre_edition() réécrit chaque champ extra que l'auteur a le droit de
 * modifier (statut 0minirezo ou webmestre, cf base/thematique_cextras.php)
 * avec sa valeur postée, ou '' s'il n'est pas posté : un admin, ou un prof
 * hors SSO (compte local admin restreint, ex. Edifice), qui modifiait une
 * réponse remettait son id_consigne à 0 et la détachait de sa mission — elle
 * disparaissait de la consigne et de la classe.
 *
 * @param int $id_article Article modifié
 */
function public_publier_article_conserver_champs_extras($id_article) {
	if (!include_spip('cextras_pipelines') || !function_exists('champs_extras_objet')) {
		return;
	}
	include_spip('inc/cextras');
	$noms = [];
	foreach (champs_extras_saisies_lister_avec_sql(champs_extras_objet('spip_articles')) as $saisie) {
		$nom = $saisie['options']['nom'] ?? '';
		if ($nom && _request($nom) === null) {
			$noms[] = $nom;
		}
	}
	if (!$noms) {
		return;
	}
	$valeurs = sql_fetsel($noms, 'spip_articles', 'id_article=' . intval($id_article));
	foreach ($valeurs ?: [] as $nom => $valeur) {
		set_request($nom, $valeur);
	}
}

/**
 * Crée ou modifie l'article, puis le publie.
 *
 * @param int|string $id_rubrique Rubrique de publication
 * @param string $type_article Type de contenu (consignes, travail_en_cours, ressources, blogs, evenements, intervenant…)
 * @param int|string $id_consigne Mission à laquelle répond l'article (0 sinon)
 * @param int|string $id_article Article modifié (0 = création)
 * @return array Retour du traitement (message_ok, message_erreur, redirect…)
 */
function formulaires_public_publier_article_traiter_dist(
	$id_rubrique,
	$type_article,
	$id_consigne = 0,
	$id_article = 0
) {
	include_spip('inc/session');
	include_spip('inc/autoriser');
	include_spip('thematique_fonctions');

	$titre = _request('titre');
	$texte = _request('texte');
	$id_auteur = session_get('id_auteur'); // auteur connecté, vient de la session SPIP

	// cf la même vérification dans _verifier_dist : revérifiée
	// ici, _traiter_dist pouvant être invoqué indépendamment.
	$role_visiteur = thematique_donner_role(intval($id_auteur ?? 0));
	if ($erreur_role = public_publier_article_erreur_role(intval($id_auteur ?? 0), $role_visiteur)) {
		return ['message_erreur' => $erreur_role];
	}

	// Ceci est un système anti-spam : si on appuie plusieurs fois très vite sur "enregistrer un article",
	// on ne l'enregistrera qu'une fois.
	$cle = 'creation_article_' . md5($titre . $texte . $id_rubrique . $type_article . $id_consigne . $id_auteur);
	$derniere = session_get($cle); // timestamp (int) ou null si absent
	if ($derniere && (time() - $derniere) < 3) {
		// soumission dupliquée détectée récemment : on bloque
		return [];
	}
	session_set($cle, time());

	include_spip('inc/editer');
	include_spip('prive/formulaires/editer_article');

	// Si une réponse existe déjà, ou qu'on édite un article existant,
	// id_article est transmis par le formulaire. Sinon, on crée un nouvel article.
	$id_article = intval(_request('id_article'));

	$edition = (bool) $id_article;
	// Statut avant modification : un article mis à la poubelle ou refusé par un
	// admin ne doit pas être republié par une simple édition (cf plus bas).
	$statut_avant = $edition ? sql_getfetsel('statut', 'spip_articles', 'id_article=' . intval($id_article)) : '';

	if (!$id_article) {
		// cf la même vérification dans _verifier_dist : revérifiée
		// ici, _traiter_dist pouvant être invoqué indépendamment.
		if ($type_article === 'ressources' && !thematique_peut_publier_ressource($role_visiteur)) {
			return ['message_erreur' => _T('thematique:publier_erreur_ressource_interdite')];
		}
		if ($type_article !== 'ressources' && !thematique_auteur_peut_creer_dans_rubrique($id_auteur, $id_rubrique)) {
			return ['message_erreur' => _T('thematique:publier_erreur_rubrique_interdite')];
		}
		if ($type_article === 'consignes' && !$id_consigne && !thematique_rubrique_mission_valide($id_rubrique)) {
			return ['message_erreur' => _T('thematique:mission_rubrique_hors_annee')];
		}
		// Le core crée l'article dans _request('id_parent') (cf
		// action_editer_article_dist), pas dans $id_rubrique : on aligne la
		// rubrique réellement utilisée sur celle qui vient d'être vérifiée.
		set_request('id_parent', $id_rubrique);
		$id_article = 'new';
	} else {
		// Édition : l'article reste dans sa rubrique. id_parent est un champ
		// caché (cf charger) ; posté tel quel, le core déplaçait l'article dans
		// n'importe quelle rubrique, publiée ensuite via l'exception publierdans
		// ci-dessous (audit 2026-10). Les ressources restent forcées plus bas.
		set_request('id_parent', sql_getfetsel('id_rubrique', 'spip_articles', 'id_article=' . intval($id_article)));
		if (!autoriser('modifier', 'article', $id_article, null, ['champ' => 'date'])) {
			// Champ date non autorisé pour ce rôle sur cet article : même
			// masqué côté squelette, on ne fait pas confiance à un POST forgé -
			// on retire la valeur postée avant qu'action_editer_article ne
			// l'applique telle quelle.
			set_request('date');
		}
		public_publier_article_conserver_champs_extras($id_article);
	}
	// Les ressources sont créées depuis la page "Ressources" (popup sans
	// id_rubrique, cf callNouvelleRessource) : la rubrique cible est la
	// sous-rubrique choisie dans le formulaire, contrôlée côté serveur (cf
	// public_publier_article_rubrique_ressource). Le core la relit depuis la
	// requête HTTP (cf action_editer_article_dist : _request('id_parent')), le
	// 3e argument de formulaires_editer_objet_traiter() étant ignoré — d'où le
	// set_request.
	if (public_publier_article_est_ressource($type_article, $edition ? $id_article : 0)) {
		$id_rubrique_ressource = public_publier_article_rubrique_ressource();
		if ($id_rubrique_ressource) {
			$id_rubrique = $id_rubrique_ressource;
			set_request('id_parent', $id_rubrique);
		} elseif (!$edition) {
			// Création sans rubrique « Ressources » valide : id_parent posté aurait
			// décidé seul de la rubrique (contrôle de rôle sauté pour ce type) — on
			// refuse. En édition, id_parent est déjà figé à la rubrique de l'article.
			return ['message_erreur' => _T('thematique:publier_erreur_ressources_introuvable')];
		}
	}
	$res = formulaires_editer_objet_traiter('article', $id_article, $id_rubrique);
	if (empty($res['erreurs']) && !empty($res['id_article'])) {

		$id_article = $res['id_article'];

		// Les documents joints via #FORMULAIRE_JOINDRE_DOCUMENT (sidebar-etape-2-container,
		// cf public_publier_article.html) sont déjà en base à ce stade — soit
		// liés directement à $id_article (réponse à consigne existante), soit
		// à l'id_objet temporaire -id_auteur (nouvel article) : dans ce
		// second cas ils sont automatiquement réassociés à $id_article par le
		// pipeline post_insertion du plugin medias
		// (cf medias_post_insertion() dans plugins-dist/medias/medias_pipelines.php),
		// déclenché par formulaires_editer_objet_traiter() ci-dessus. Rien à
		// faire ici.

		include_spip('action/editer_liens');

		// Lier l'auteur connecté à l'article (source = auteur, car auteur est associable),
		// à la création seulement : en édition, celui qui modifie (prof, admin) ne
		// devient pas auteur de l'article d'un autre.
		if ($id_auteur && !$edition) {
			objet_associer(['auteur' => $id_auteur], ['article' => $id_article]);
		}
		// Exception : la fiche intervenant, créée sans auteur si l'intervenant
		// n'était pas encore lié au projet (cf thematique_creer_fiche_intervenant()).
		// Le premier intervenant qui la complète en devient l'auteur — pas un
		// admin, qui ne fait que corriger.
		elseif (
			$id_auteur
			&& $role_visiteur === 'intervenant'
			&& thematique_article_est_fiche_intervenant($id_article)
			&& !sql_countsel('spip_auteurs_liens', "objet='article' AND id_objet=" . intval($id_article))
		) {
			objet_associer(['auteur' => $id_auteur], ['article' => $id_article]);
		}
		// Si c'est une réponse à une consigne, associer l'article à la
		// consigne — déjà validée en _verifier_dist (thematique_consigne_valide),
		// mais on revérifie ici : _traiter_dist peut être invoqué
		// indépendamment d'un appel préalable à _verifier_dist (cf l'API des
		// formulaires CVT), on ne fait donc confiance à aucun état supposé
		// acquis d'une autre étape pour une écriture en base.
		include_spip('thematique_fonctions');
		if ($id_consigne && thematique_consigne_valide($id_consigne)) {
			include_spip('action/editer_objet');
			objet_modifier('article', $id_article, [
				'id_consigne' => intval($id_consigne),
			]);
		}

		// Publier l'article (sans effet si déjà publié : cas d'une édition).
		// article_instituer() exige 'publierdans' sur la rubrique de
		// l'article (cf ecrire/action/editer_article.php) : les admins
		// restreints (statut 0minirezo, liés à leurs rubriques via
		// spip_auteurs_liens objet='rubrique') ne l'ont donc pas sur une
		// rubrique hors de leurs restrictions (ex. la rubrique globale
		// "Ressources") et l'article
		// resterait en 'prepa', invisible du front — sans aucun message
		// d'erreur. L'accès à ce formulaire est déjà borné aux rôles
		// "publie" (thematique_role_publie, cf le menu "Publier" du header),
		// la création étant elle-même contrôlée par 'creerarticledans' dans
		// action_editer_article : on accorde donc l'autorisation
		// exceptionnelle pour le hit courant.
		//
		// En édition, pas pour un article mis à la poubelle ou refusé (statuts
		// posés par un admin). Un article 'prop' se republie : c'est l'état
		// laissé par le bouton Dépublier (action thematique_statut_article), que l'auteur lui-même
		// utilise (jalons) puis annule en rééditant.
		$publier = !$edition || !in_array($statut_avant, ['poubelle', 'refuse'], true);
		$id_rubrique_article = sql_getfetsel('id_rubrique', 'spip_articles', 'id_article=' . intval($id_article));
		if ($publier) {
			if ($id_rubrique_article) {
				autoriser_exception('publierdans', 'rubrique', $id_rubrique_article, true);
			}
			article_instituer($id_article, [
				'statut' => 'publie',
				'date' => _request('date'),
			]);
		}

		// article_instituer() refuse silencieusement (un simple spip_log en
		// 'editer_article X refus ...') : vérifier le statut final pour que
		// un refus ne laisse pas un article en 'prepa' sans explication.
		$statut_final = sql_getfetsel('statut', 'spip_articles', 'id_article=' . intval($id_article));
		if ($statut_final !== 'publie') {
			spip_log(
				"publication de l'article $id_article refusée (statut restant : " . var_export($statut_final, true) . ')',
				'thematique' . _LOG_ERREUR
			);
			return [
				'id_article' => $id_article,
				'message_erreur' => _T($publier
					? 'thematique:publier_erreur_non_publie'
					: 'thematique:publier_erreur_article_supprime'),
			];
		}

		$res['message_ok'] = $edition
			? _T('thematique:article_modifie_succes')
			: _T('thematique:article_publie_succes');

		$res['redirect'] = generer_url_public('article', 'id_article=' . $id_article . '&mode=complet');
	}

	return $res;
}
