<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Un chapitre ne change pas de rubrique, sauf par un admin complet ou un
 * webmestre : article_instituer() accepte tout id_parent existant sans
 * autorisation, et autoriser_article_modifier ne voit pas ce champ. Un
 * participant pouvait ainsi déplacer son chapitre en cours (statut prop) vers
 * une autre histoire par /ecrire, ou hors des histoires, et sortir des règles
 * d'écriture.
 */
function fictions_pre_edition($flux) {
	if (
		($flux['args']['table'] ?? '') !== 'spip_articles'
		|| ($flux['args']['action'] ?? '') !== 'instituer'
		|| !isset($flux['data']['id_rubrique'])
	) {
		return $flux;
	}
	$qui = $GLOBALS['visiteur_session'] ?? [];
	$admin_complet = ($qui['webmestre'] ?? '') === 'oui'
		|| (($qui['statut'] ?? '') === '0minirezo' && empty($qui['restreint']));
	// Sans session (cron, CLI) : traitement du site, pas un choix de visiteur.
	if ($admin_complet || empty($qui['id_auteur'])) {
		return $flux;
	}
	include_spip('inc/fictions_autorisation');
	$id_article = intval($flux['args']['id_objet'] ?? 0);
	if (fictions_article_est_chapitre($id_article)) {
		fictions_log_publication($id_article, 'déplacement vers la rubrique #' . intval($flux['data']['id_rubrique']) . ' refusé : chapitre, admin complet seulement', true);
		unset($flux['data']['id_rubrique'], $flux['data']['id_secteur']);
	}
	return $flux;
}

function fictions_post_edition($flux) {
	fictions_post_edition_rubrique_annee($flux);
	fictions_post_edition_depublication($flux);

	if ($flux['args']['action'] !== 'modifier' || isset($flux['args']['data'])) {
		return $flux;
	}

	if (($flux['args']['objet'] ?? '') !== 'article') {
		return $flux;
	}

	$id_objet   = intval($flux['args']['id_objet'] ?? 0);
	$statut     = $flux['args']['champs_anciens']['statut'] ?? '';
	// $flux['data'] porte les valeurs tout juste enregistrées (post_edition),
	// contrairement à champs_anciens qui est l'état AVANT cette modification. Sur le
	// tout premier enregistrement d'un chapitre, champs_anciens['descriptif'] est
	// encore vide : lire uniquement l'ancienne valeur faisait sortir cette fonction
	// avant la cascade prop->publie.
	$descriptif = $flux['data']['descriptif'] ?? ($flux['args']['champs_anciens']['descriptif'] ?? '');
	$id_rubrique = intval($flux['args']['champs_anciens']['id_rubrique'] ?? 0);

	// Cascade réservée aux chapitres et au blog auteur : sous l'exception
	// publierdans posée plus bas, tout autre article prop (article de structure,
	// ou article créé par un rédacteur dans /ecrire) serait publié sans
	// validation d'un admin.
	include_spip('inc/fictions_autorisation');
	$est_blog_auteur = $id_rubrique && $id_rubrique === (int) _FICTIONS_ID_BLOG_AUTEUR;
	if (!$est_blog_auteur && !fictions_article_est_chapitre($id_objet)) {
		return $flux;
	}
	$champs_log = implode(',', array_keys((array) $flux['data']));

	if (!$id_objet || !$statut || $descriptif === '' || !$id_rubrique) {
		$motif = $descriptif === '' ? 'texte du chapitre (descriptif) vide' : "statut ou rubrique manquant (statut=$statut, rubrique=$id_rubrique)";
		fictions_log_publication($id_objet, "enregistré ($champs_log), pas de publication : $motif");
		return $flux;
	}

	$statut_attendu = $est_blog_auteur ? ['prop', 'prepa'] : ['prop'];
	if (!in_array($statut, $statut_attendu)) {
		$motif = $statut === 'publie' ? 'déjà publié' : "statut $statut, attendu " . implode(' ou ', $statut_attendu);
		fictions_log_publication($id_objet, "enregistré ($champs_log), pas de publication : $motif");
		return $flux;
	}

	include_spip('action/editer_objet');
	include_spip('fictions/fictions_fonctions');
	include_spip('inc/autoriser');

	// Les changements de statut de la cascade (publication du chapitre, chapitre
	// suivant à écrire) passent par objet_instituer(), qui exige
	// autoriser('publierdans') du visiteur : un participant rédacteur (1comite)
	// ne l'a pas, la publication était refusée et le chapitre restait en prop.
	// La cascade est une règle du site, pas un choix du visiteur : exception
	// limitée à la rubrique de l'histoire, le temps de la cascade.
	// Le chapitre précédent n'est pas modifié en base : le masquage se fait à
	// l'affichage (inclure/chapitre-visible.html, chapitre-verrouille.html), son
	// texte complet reste lisible à la fin de l'histoire.
	autoriser_exception('publierdans', 'rubrique', $id_rubrique);

	if ($statut === 'prop') {
		// Passer de prépa à prop le suivant, seulement si le chapitre est bien publié :
		// sinon le collège suivant serait prévenu pour rien.
		if (fictions_changer_statut($id_objet, 'publie')) {
			$id_article = sql_getfetsel('id_article', 'spip_articles', ['id_rubrique=' . $id_rubrique, 'statut=' . sql_quote('prepa')], '', 'id_article', '0,1');
			if (!$id_article) {
				fictions_log_publication($id_objet, "aucun chapitre en attente (prepa) dans la rubrique #$id_rubrique");
			} elseif (fictions_changer_statut(intval($id_article), 'prop')) {
				fictions_notifier_chapitre_a_ecrire($id_objet, intval($id_article));
			}
		}
	}

	// Rubrique blog auteur (une fois créée et la constante surchargée) :
	// publication automatique de l'article.
	if ($est_blog_auteur && $statut === 'prepa') {
		fictions_changer_statut($id_objet, 'publie');
	}

	autoriser_exception('publierdans', 'rubrique', $id_rubrique, false);

	return $flux;
}

/**
 * Marche arrière de la cascade : un chapitre publié repassé en « proposé »
 * redevient le chapitre en cours, et le chapitre suivant, ouvert par sa
 * publication, repasse « en attente » (prepa). Sans ça, deux chapitres sont en
 * prop : le chapitre dépublié n'est plus le dernier de l'histoire et son
 * participant ne peut plus le réécrire (fictions_ecriture_refus()).
 * Rien n'est fait si le chapitre suivant est déjà publié : la suite de
 * l'histoire est écrite, c'est à l'admin de la reprendre à la main.
 */
function fictions_post_edition_depublication(array $flux): void {
	if (
		($flux['args']['action'] ?? '') !== 'instituer'
		|| ($flux['args']['table'] ?? '') !== 'spip_articles'
		|| ($flux['args']['statut_ancien'] ?? '') !== 'publie'
		|| ($flux['data']['statut'] ?? '') !== 'prop'
	) {
		return;
	}
	$id_objet = intval($flux['args']['id_objet'] ?? 0);
	include_spip('inc/fictions_autorisation');
	if (!$id_objet || !fictions_article_est_chapitre($id_objet)) {
		return;
	}
	$id_rubrique = intval(sql_getfetsel('id_rubrique', 'spip_articles', 'id_article=' . $id_objet));
	$suivant = sql_fetsel(
		'id_article, statut',
		'spip_articles',
		['id_rubrique=' . $id_rubrique, 'id_article>' . $id_objet, "statut<>'5poubelle'"],
		'',
		'id_article',
		'0,1'
	);
	if (!$suivant) {
		fictions_log_publication($id_objet, 'dépublié (prop) : dernier chapitre de l\'histoire, rien à remettre en attente');
		return;
	}
	if ($suivant['statut'] !== 'prop') {
		fictions_log_publication($id_objet, "dépublié (prop) : chapitre suivant #{$suivant['id_article']} en {$suivant['statut']}, laissé tel quel", $suivant['statut'] === 'publie');
		return;
	}
	include_spip('action/editer_objet');
	include_spip('inc/autoriser');
	autoriser_exception('publierdans', 'rubrique', $id_rubrique);
	fictions_log_publication($id_objet, "dépublié (prop) : chapitre suivant #{$suivant['id_article']} remis en attente");
	fictions_changer_statut(intval($suivant['id_article']), 'prepa');
	autoriser_exception('publierdans', 'rubrique', $id_rubrique, false);
}

/**
 * Trace dans fictions.log ce que devient un article enregistré, avec l'auteur connecté.
 */
function fictions_log_publication(int $id_article, string $message, bool $erreur = false): void {
	$id_auteur = intval($GLOBALS['visiteur_session']['id_auteur'] ?? 0);
	$statut_auteur = $GLOBALS['visiteur_session']['statut'] ?? 'aucun';
	spip_log("article #$id_article auteur #$id_auteur ($statut_auteur) : $message", 'fictions' . ($erreur ? _LOG_ERREUR : ''));
}

/**
 * Change le statut d'un article et vérifie en base qu'il a bien changé :
 * article_instituer() ne renvoie pas d'erreur quand il refuse le changement.
 */
function fictions_changer_statut(int $id_article, string $statut): bool {
	$erreur = objet_modifier('article', $id_article, ['statut' => $statut]);
	$obtenu = sql_getfetsel('statut', 'spip_articles', 'id_article=' . $id_article);
	if ($obtenu === $statut) {
		fictions_log_publication($id_article, "passé en $statut");
		return true;
	}
	fictions_log_publication($id_article, "passage en $statut échoué, resté en $obtenu" . ($erreur ? " : $erreur" : ' (cf spip.log)'), true);
	return false;
}

/**
 * Prévient par mail le participant du chapitre suivant que le chapitre précédent vient
 * d'être publié : c'est à lui d'écrire la suite. Destinataires : les comptes liés au
 * chapitre suivant, c'est-à-dire ceux du participant affecté par le plan validé
 * (cf fictions_plan_appliquer()).
 */
function fictions_notifier_chapitre_a_ecrire(int $id_publie, int $id_suivant): void {
	$destinataires = sql_allfetsel(
		'A.id_auteur, A.email',
		'spip_auteurs_liens AS L JOIN spip_auteurs AS A ON A.id_auteur=L.id_auteur',
		["L.objet='article'", 'L.id_objet=' . $id_suivant, "A.statut<>'5poubelle'", "A.email<>''"]
	);
	if (!$destinataires) {
		spip_log("fictions chapitre #$id_publie publié : aucun compte avec email sur le chapitre suivant #$id_suivant, pas de notification", 'fictions');
		return;
	}
	include_spip('inc/notifications');
	include_spip('inc/ccn_deconnexion');
	$texte = recuperer_fond('notifications/fictions_chapitre_a_ecrire', ['id_article' => $id_publie]);
	// Différé en période de repos (droit à la déconnexion, plugin ccn) : envoi
	// borné comme un événement de notification.
	ccn_deconnexion_notification_debut();
	try {
		notifications_envoyer_mails(array_column($destinataires, 'email'), $texte);
	} finally {
		ccn_deconnexion_notification_fin();
	}
	spip_log("fictions chapitre #$id_publie publié : chapitre suivant #$id_suivant notifié aux auteurs #" . implode(', #', array_column($destinataires, 'id_auteur')), 'fictions');
}

/**
 * Pipeline notifications_destinataires : un message publié dans la salle des profs
 * (forum de l'année, cf fictions_annee_salle_des_profs()) est notifié aux profs de
 * cette année (cf fictions_emails_profs_annee()), avec le mail dédié
 * notifications/fictions_salle_des_profs.html. Son auteur est écarté par
 * forumvalide.
 */
function fictions_notifications_destinataires($flux) {
	$forum = $flux['args']['options']['forum'] ?? [];
	if (($flux['args']['quoi'] ?? '') !== 'forumvalide' || ($forum['objet'] ?? '') !== 'article') {
		return $flux;
	}
	include_spip('fictions_fonctions');
	$annee = fictions_annee_salle_des_profs($forum['id_objet'] ?? 0);
	if (!$annee) {
		return $flux;
	}
	$emails = fictions_emails_profs_annee($annee);
	spip_log('fictions salle des profs ' . $annee . ' : message #' . intval($forum['id_forum'] ?? 0) . ' notifié à ' . count($emails) . ' prof(s)', 'fictions');
	$flux['data'] = array_merge((array) $flux['data'], $emails);
	return $flux;
}

/**
 * Connexion SSO : trace l'inscription d'un prof au projet de l'année (groupe libre ENT
 * "Fictions <année>"). Ne crée plus d'histoire : une histoire par compte faussait
 * le compte (un enseignant peut gérer plusieurs classes) ; les histoires se créent
 * depuis la liste des participants (ecrire/?exec=fictions_associations).
 * Année calendaire réelle, pas _ANNEE_SCOLAIRE qui suit le cookie du sélecteur d'année.
 */
function fictions_cioidc_userinfo($flux) {
	include_spip('inc/fictions_cioidc');

	// Mêmes traces que thematique_cioidc_userinfo() : ce que l'ENT a envoyé (JSON complet
	// ou noms des attributs, cf _CCN_CIOIDC_LOG_COMPLET), puis chaque décision, pour
	// diagnostiquer une inscription non reconnue.
	include_spip('inc/ccn_cioidc');
	ccn_cioidc_log_userinfo($flux, 'fictions');

	$uid = (string) (reset($flux['args']) ?: '');
	$avatar = trim((string) ($flux['data']['avatar'] ?? ''));
	// Avant le tri enseignant/inscrit : l'écrivain n'est pas forcément inscrit au projet
	fictions_cioidc_maj_avatar($uid, $avatar);
	$profils = (string) ($flux['data']['ENTPersonProfils [ENS|TUT|ELV]'] ?? '');
	$is_enseignant = strpos($profils, 'ENS') !== false;
	spip_log("fictions userinfo uid=$uid ENTPersonProfils=$profils => enseignant:" . ($is_enseignant ? 'oui' : 'non'), 'cioidc');
	if (!$uid || !$is_enseignant) {
		return $flux;
	}

	$annee = intval(_ANNEE_ACTUELLE_CALCULEE);
	$nom_site = $GLOBALS['meta']['nom_site'] ?? '';
	$groupes_libres = ccn_cioidc_normaliser_liste($flux['data']['ENTGroupesLibres'] ?? []);
	spip_log(
		"fictions userinfo uid=$uid groupes libres=" . json_encode(array_map(fn($g) => $g->name ?? '', $groupes_libres), JSON_UNESCAPED_UNICODE)
			. " préfixe attendu=" . ccn_cioidc_normaliser_nom(explode('.', $nom_site)[0]) . $annee,
		'cioidc'
	);
	if (!fictions_cioidc_est_inscrit($groupes_libres, $nom_site, $annee)) {
		spip_log("fictions uid=$uid non inscrit au projet $annee", 'cioidc');
		return $flux;
	}
	spip_log("fictions uid=$uid inscrit au projet $annee (participants et histoires : ecrire/?exec=fictions_associations)", 'cioidc');

	// Un prof inscrit doit être rédacteur (1comite) : cioidc crée les comptes en visiteur
	// (_CIOIDC_CREER_AUTEUR = 6forum), qui ne peut ni être choisi comme compte d'un
	// participant (formulaires/fictions_participant.php) ni écrire ses chapitres.
	// Première connexion : le pipeline passe avant la création du compte par cioidc, on le
	// crée donc ici avec les mêmes champs (cioidc le retrouve ensuite par son login).
	// Un compte à la poubelle est réactivé : cioidc ignore les comptes 5poubelle et en
	// créerait sinon un second pour le même prof. Jamais de rétrogradation d'un admin.
	$auteur = sql_fetsel('id_auteur, nom, statut, webmestre', 'spip_auteurs', 'login=' . sql_quote($uid));
	if (!$auteur) {
		$id_auteur = (int) sql_insertq('spip_auteurs', [
			'login' => $uid,
			'nom' => (string) (($flux['data']['name'] ?? '') ?: $uid),
			'email' => (string) ($flux['data']['MailAdressePrincipal'] ?? ''),
			'statut' => '1comite',
			'webmestre' => 'non',
			'pass' => '',
			'source' => 'oidc',
		]);
		spip_log("fictions uid=$uid compte créé en rédacteur (#$id_auteur)", 'cioidc');
		fictions_cioidc_maj_avatar($uid, $avatar);
		$auteur = $id_auteur ? sql_fetsel('id_auteur, nom, statut, webmestre', 'spip_auteurs', 'id_auteur=' . $id_auteur) : null;
	} elseif (in_array($auteur['statut'], ['6forum', '5poubelle'], true)) {
		sql_updateq('spip_auteurs', ['statut' => '1comite'], 'id_auteur=' . intval($auteur['id_auteur']));
		spip_log("fictions uid=$uid auteur #{$auteur['id_auteur']} passé de {$auteur['statut']} à rédacteur (1comite)", 'cioidc');
		$auteur['statut'] = '1comite';
	}

	// Email de l'ENT recopié dans le compte (cioidc ne le renseigne pas en mode login),
	// comme le fait thematique : il sert à retrouver le prof sur la page des associations.
	$email = trim((string) ($flux['data']['MailAdressePrincipal'] ?? ''));
	if ($auteur && $email !== '') {
		$email_actuel = (string) sql_getfetsel('email', 'spip_auteurs', 'id_auteur=' . intval($auteur['id_auteur']));
		if ($email_actuel !== $email) {
			sql_updateq('spip_auteurs', ['email' => $email], 'id_auteur=' . intval($auteur['id_auteur']));
			spip_log("fictions uid=$uid auteur #{$auteur['id_auteur']} email « $email_actuel » => « $email »", 'cioidc');
		}
	}

	// Nom de l'ENT resynchronisé à chaque connexion (il n'était écrit qu'à la création
	// du compte : un nom changé côté ENT, ou un compte préexistant, gardait l'ancien).
	$nom = trim((string) ($flux['data']['name'] ?? ''));
	if ($auteur && $nom !== '' && $nom !== $auteur['nom']) {
		sql_updateq('spip_auteurs', ['nom' => $nom], 'id_auteur=' . intval($auteur['id_auteur']));
		spip_log("fictions uid=$uid auteur #{$auteur['id_auteur']} nom « {$auteur['nom']} » => « $nom »", 'cioidc');
		$auteur['nom'] = $nom;
	}

	// Profil ENT (enseignant ou intervenant, cf ccn_cioidc_profil_ent()) mémorisé dans
	// ent_statut comme sur thematique : l'ENT envoie un intervenant avec le même profil
	// ENS qu'un prof, seul le groupe des intervenants CCN, sans classe réelle, l'en
	// distingue. Sans effet sur les droits ni sur les mails : un intervenant inscrit au
	// projet est rédacteur et reçoit les mails de l'année comme un prof.
	if ($auteur) {
		$classes_reelles = ccn_cioidc_classes_reelles(ccn_cioidc_normaliser_liste($flux['data']['ENTClassesGroupes'] ?? []));
		$is_webmestre = ($auteur['webmestre'] ?? '') === 'oui';
		$is_intervenant = ccn_cioidc_est_intervenant(
			$is_enseignant,
			$is_webmestre,
			ccn_cioidc_dans_groupe_intervenants($groupes_libres),
			$classes_reelles
		);
		$profil_ent = ccn_cioidc_profil_ent($profils, $is_webmestre, $is_intervenant);
		$profil_actuel = (string) sql_getfetsel('ent_statut', 'spip_auteurs', 'id_auteur=' . intval($auteur['id_auteur']));
		if ($profil_actuel !== $profil_ent) {
			sql_updateq('spip_auteurs', ['ent_statut' => $profil_ent], 'id_auteur=' . intval($auteur['id_auteur']));
		}
		spip_log(
			"fictions uid=$uid auteur #{$auteur['id_auteur']} classes ENT=" . count($classes_reelles)
				. " profil ENT=$profil_ent" . ($profil_actuel !== $profil_ent ? " (avant : « $profil_actuel »)" : ''),
			'cioidc'
		);
	}

	// Inscription notée dans la configuration de l'année : la page des associations
	// propose ces comptes en premier pour créer les participants. Le collège du prof
	// (celui de sa première classe ENT, sinon de son premier UAI) y est noté aussi : il
	// suit le nom des classes qu'il gère sur le site (cf fictions_participant_libelle()).
	// Établissement introuvable (UAI 00000CCN, API indisponible) : on garde le précédent.
	if ($auteur) {
		include_spip('inc/fictions_participants');
		$id_auteur = intval($auteur['id_auteur']);
		$etablissement = '';
		foreach (ccn_cioidc_uai_du_nom($classes_reelles, array_map('strval', ccn_cioidc_normaliser_liste($flux['data']['ENTAllUai'] ?? []))) as $uai) {
			if ($etablissement = ccn_cioidc_nom_etablissement($uai)) {
				break;
			}
		}
		spip_log("fictions uid=$uid auteur #$id_auteur établissement=" . ($etablissement ?: '(inconnu)'), 'cioidc');
		$config = fictions_annee_config($annee);
		$config['inscrits'][$id_auteur] = date('Y-m-d H:i:s');
		if ($etablissement !== '') {
			$config['etablissements'][$id_auteur] = $etablissement;
		}
		fictions_annee_config_ecrire($annee, $config);
	}

	// Compte SPIP rattaché à cet uid et classes gérées cette année
	if ($auteur) {
		spip_log(
			"fictions uid=$uid auteur #{$auteur['id_auteur']} statut={$auteur['statut']} webmestre={$auteur['webmestre']}"
				. ' classes ' . $annee . ' : ' . (fictions_noms_classes_auteur($auteur['id_auteur'], $annee) ?: 'aucune'),
			'cioidc'
		);
		ccn_cioidc_log_rubriques_auteur(intval($auteur['id_auteur']), 'fictions');
	} else {
		spip_log("fictions uid=$uid pas encore de compte SPIP (créé par cioidc à cette connexion)", 'cioidc');
	}
	return $flux;
}

/**
 * À partir de _FICTIONS_ANNEE_CHAPITRE1_COMMUN, le chapitre 1 publié n'est plus dans
 * l'histoire (article "chapitre1" commun de l'année) : une histoire dont le chapitre 2
 * est encore en cours d'écriture (prop) n'a aucun article publié, et SPIP la dépublierait,
 * la retirant des boucles RUBRIQUES du site. On la garde publiée tant qu'elle a un
 * chapitre publié ou à écrire ; une histoire désactivée (tout en prepa) reste masquée.
 */
function fictions_calculer_rubriques($flux) {
	$annees = sql_allfetsel(
		'id_rubrique',
		'spip_rubriques',
		'titre REGEXP ' . sql_quote('^[0-9]{4}$') . ' AND titre>=' . sql_quote((string) _FICTIONS_ANNEE_CHAPITRE1_COMMUN)
	);
	if (!$annees) {
		return $flux;
	}

	$histoires = sql_allfetsel(
		'R.id_rubrique AS id, max(A.date) AS date_h',
		'spip_rubriques AS R JOIN spip_articles AS A ON R.id_rubrique=A.id_rubrique',
		[sql_in('R.id_parent', array_column($annees, 'id_rubrique')), sql_in('A.statut', ['publie', 'prop'])],
		'R.id_rubrique'
	);
	foreach ($histoires as $row) {
		sql_update('spip_rubriques', [
			'statut_tmp' => sql_quote('publie'),
			'date_tmp' => 'GREATEST(date_tmp, ' . sql_quote($row['date_h']) . ')',
		], 'id_rubrique=' . intval($row['id']));
	}
	return $flux;
}

/**
 * Tâches de fond : création de la structure de l'année scolaire à la rentrée,
 * passage en lecture à la date de finalisation.
 */
function fictions_taches_generales_cron($taches_generales) {
	$taches_generales['fictions_rentree_annee'] = 86400;
	$taches_generales['fictions_finalisation'] = 86400;
	return $taches_generales;
}

/**
 * Une rubrique d'année ("2026") créée ou renommée à la main sous la rubrique des années
 * reçoit tout de suite ses articles (Présentation, Prologue, chapitre 1 commun, footer),
 * sans attendre la tâche de rentrée (cf fictions_assurer_structure_annee()).
 * Dans l'espace privé, une rubrique est insérée ("Nouvelle rubrique") puis titrée par
 * une modification : c'est ce passage du titre à une année qui déclenche.
 */
function fictions_post_edition_rubrique_annee($flux) {
	if (($flux['args']['objet'] ?? '') !== 'rubrique' || ($flux['args']['action'] ?? '') !== 'modifier') {
		return;
	}
	$titre = trim((string) ($flux['data']['titre'] ?? ''));
	if (!preg_match('/^\d{4}$/', $titre) || $titre === trim((string) ($flux['args']['champs_anciens']['titre'] ?? ''))) {
		return;
	}
	$id_rubrique = intval($flux['args']['id_objet'] ?? 0);
	include_spip('inc/fictions_rentree');
	if (!fictions_est_rubrique_des_annees(intval(sql_getfetsel('id_parent', 'spip_rubriques', 'id_rubrique=' . $id_rubrique)))) {
		return;
	}
	[, $ok] = fictions_assurer_structure_annee(intval($titre));
	spip_log("fictions rubrique d'année $titre (#$id_rubrique) titrée à la main : structure " . ($ok ? 'OK' : 'incomplète'), 'fictions');
}
