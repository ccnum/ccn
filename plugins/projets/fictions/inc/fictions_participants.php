<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Participants et calendrier d'une année d'écriture fictions.
 *
 * Un participant est une classe ou l'écrivain : c'est lui, et non le compte SPIP, qui
 * écrit les chapitres et qui apparaît sur le site. Plusieurs classes peuvent partager
 * le même compte enseignant : chacune reste un participant distinct. Une classe peut
 * aussi avoir plusieurs comptes (co-enseignants) : chacun peut écrire ses chapitres.
 *
 * Stockage : une meta par année, fictions_annee_<annee>, tableau sérialisé :
 *   lancement, cloture, finalisation : dates Y-m-d (vides = non fixées)
 *   participants : [id_participant => [type, nom, id_auteurs, actif, etablissement]]
 *                  (id_auteur seul avant les comptes multiples, cf fictions_participant_comptes())
 *   etablissements : [id_auteur => collège du compte, noté à sa connexion SSO]
 *   prochain_id  : compteur des identifiants de participants (jamais réutilisés)
 *   histoires    : [id_participant => id_rubrique de son histoire]
 *   plan, plan_valide : plan d'associations
 *
 * La liste des participants est explicite (saisie par un admin, cf
 * ecrire/?exec=fictions_associations), indépendante de l'ordre ou du moment de
 * connexion des enseignants.
 */

const FICTIONS_TYPES_PARTICIPANT = ['classe', 'ecrivain'];

function fictions_annee_config_defaut(): array {
	return [
		'lancement' => '',
		'cloture' => '',
		'finalisation' => '',
		'participants' => [],
		'prochain_id' => 1,
		'histoires' => [],
		'plan' => [],
		'plan_valide' => '',
		// Profs inscrits au projet de l'année (groupe ENT « Fictions <année> »), notés à
		// leur connexion SSO : [id_auteur => date de dernière connexion]
		'inscrits' => [],
		// Collège de ces profs (premier UAI de l'ENT, cf ccn_cioidc_uai_du_nom()), noté
		// à chaque connexion : [id_auteur => nom de l'établissement]
		'etablissements' => [],
	];
}

function fictions_annee_config(int $annee): array {
	include_spip('inc/meta');
	lire_metas();
	$config = @unserialize($GLOBALS['meta']['fictions_annee_' . $annee] ?? '');
	return array_merge(fictions_annee_config_defaut(), is_array($config) ? $config : []);
}

function fictions_annee_config_ecrire(int $annee, array $config): void {
	// Année bornée : sinon n'importe quel entier crée une meta fictions_annee_<n>.
	if ($annee < 2000 || $annee > 2100) {
		return;
	}
	include_spip('inc/meta');
	ecrire_meta('fictions_annee_' . $annee, serialize(array_merge(fictions_annee_config_defaut(), $config)), 'non');
}

/**
 * L'année a-t-elle été configurée (au moins un participant ou une date) ? Une année
 * non configurée garde le fonctionnement antérieur : pas de restriction de dates.
 */
function fictions_annee_configuree(int $annee): bool {
	$config = fictions_annee_config($annee);
	return $config['participants'] || $config['lancement'] || $config['cloture'];
}

/**
 * Contrôle des dates d'une année : chaque date au format Y-m-d (ou vide), et l'ordre
 * lancement <= clôture <= finalisation respecté.
 *
 * @return string '' si OK, sinon le code d'erreur (item de langue fictions:erreur_<code>)
 */
function fictions_annee_dates_verifier(string $lancement, string $cloture, string $finalisation): string {
	foreach ([$lancement, $cloture, $finalisation] as $date) {
		if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
			return 'date_invalide';
		}
	}
	$renseignees = array_values(array_filter([$lancement, $cloture, $finalisation]));
	$triees = $renseignees;
	sort($triees);
	return $renseignees === $triees ? '' : 'dates_ordre';
}

/**
 * Enregistre les dates de l'année après contrôle (cf fictions_annee_dates_verifier()).
 *
 * @return string '' si OK, sinon le code d'erreur
 */
function fictions_annee_dates_modifier(int $annee, string $lancement, string $cloture, string $finalisation): string {
	$erreur = fictions_annee_dates_verifier($lancement, $cloture, $finalisation);
	if ($erreur) {
		return $erreur;
	}
	$config = fictions_annee_config($annee);
	$config['lancement'] = $lancement;
	$config['cloture'] = $cloture;
	$config['finalisation'] = $finalisation;
	fictions_annee_config_ecrire($annee, $config);
	return '';
}

/**
 * La rubrique d'année porte-t-elle le mot année_en_ecriture : accueil en vue
 * « fabrication » (grille des histoires) plutôt qu'en lecture.
 */
function fictions_annee_en_ecriture(int $id_annee): bool {
	return $id_annee && sql_countsel(
		'spip_mots_liens AS L JOIN spip_mots AS M ON M.id_mot=L.id_mot',
		["L.objet='rubrique'", 'L.id_objet=' . $id_annee, 'M.titre=' . sql_quote('année_en_ecriture')]
	);
}

/**
 * Phase d'écriture à une date donnée (aujourd'hui par défaut) :
 *   'avant'   : avant la date de lancement, personne n'écrit (hors webmestre)
 *   'ouverte' : entre lancement et clôture inclus
 *   'close'   : après la clôture, participants désactivés
 * Date non fixée = pas de borne de ce côté.
 */
function fictions_phase_ecriture(int $annee, string $jour = ''): string {
	$jour = $jour ?: date('Y-m-d');
	$config = fictions_annee_config($annee);
	if ($config['lancement'] && $jour < $config['lancement']) {
		return 'avant';
	}
	if ($config['cloture'] && $jour > $config['cloture']) {
		return 'close';
	}
	return 'ouverte';
}

/**
 * Participants de l'année, triés par identifiant (ordre de saisie).
 *
 * @return array<int, array{type: string, nom: string, id_auteurs: int[], actif: bool, etablissement?: string}>
 */
function fictions_participants(int $annee, bool $actifs_seulement = true): array {
	$participants = fictions_annee_config($annee)['participants'];
	ksort($participants);
	if ($actifs_seulement) {
		$participants = array_filter($participants, fn($p) => !empty($p['actif']));
	}
	return $participants;
}

/**
 * Comptes SPIP d'un participant, dans l'ordre de saisie. Lit aussi l'ancien format
 * (un seul compte, clé id_auteur), réécrit au format id_auteurs à la prochaine
 * modification du participant.
 *
 * @return int[]
 */
function fictions_participant_comptes(array $participant): array {
	$ids = $participant['id_auteurs'] ?? [$participant['id_auteur'] ?? 0];
	return array_values(array_unique(array_filter(array_map('intval', (array) $ids))));
}

/**
 * Comptes d'un formulaire : entiers non nuls, sans doublon.
 *
 * @return int[]
 */
function fictions_participant_comptes_normaliser($id_auteurs): array {
	return fictions_participant_comptes(['id_auteurs' => $id_auteurs]);
}

/**
 * Nom d'un participant tel qu'affiché sur le site : pour une classe, son nom suivi de
 * son collège (« 4ème B - Collège Jean Jaurès »), comme le nom des comptes des autres
 * CCN. Le collège est celui saisi sur le participant, à défaut celui du premier de ses
 * comptes noté à sa dernière connexion SSO. L'écrivain garde son nom seul.
 */
function fictions_participant_libelle(int $annee, array $participant): string {
	$nom = (string) ($participant['nom'] ?? '');
	if (($participant['type'] ?? '') !== 'classe') {
		return $nom;
	}
	$etablissement = trim((string) ($participant['etablissement'] ?? ''));
	if ($etablissement === '') {
		$etablissements = fictions_annee_config($annee)['etablissements'];
		foreach (fictions_participant_comptes($participant) as $id_auteur) {
			if ($etablissement = (string) ($etablissements[$id_auteur] ?? '')) {
				break;
			}
		}
	}
	return $etablissement !== '' ? $nom . ' - ' . $etablissement : $nom;
}

function fictions_participant_nom_normalise(string $nom): string {
	include_spip('inc/charsets');
	return preg_replace('/[^a-z0-9]/', '', strtolower(translitteration($nom)));
}

/**
 * Contrôle d'un participant avant ajout/modification.
 *
 * @return string '' si OK, sinon le code d'erreur
 */
function fictions_participant_verifier(int $annee, string $type, string $nom, array $id_auteurs, int $id_participant = 0): string {
	if (!in_array($type, FICTIONS_TYPES_PARTICIPANT, true)) {
		return 'type_invalide';
	}
	if (trim($nom) === '') {
		return 'nom_obligatoire';
	}
	if (!$id_auteurs || fictions_comptes_invalides($id_auteurs)) {
		return 'auteur_invalide';
	}
	// Pas de doublon : deux participants de même nom (casse, accents et ponctuation
	// ignorés) dans la même année.
	$cle = fictions_participant_nom_normalise($nom);
	foreach (fictions_participants($annee, false) as $id => $participant) {
		if ($id !== $id_participant && fictions_participant_nom_normalise($participant['nom']) === $cle) {
			return 'participant_doublon';
		}
	}
	return '';
}

/**
 * Comptes absents ou à la poubelle parmi $id_auteurs.
 *
 * @param int[] $id_auteurs
 * @return int[]
 */
function fictions_comptes_invalides(array $id_auteurs): array {
	if (!$id_auteurs) {
		return [];
	}
	$valides = array_map('intval', array_column(
		sql_allfetsel('id_auteur', 'spip_auteurs', [sql_in('id_auteur', $id_auteurs), "statut<>'5poubelle'"]),
		'id_auteur'
	));
	return array_values(array_diff($id_auteurs, $valides));
}

/**
 * Ajoute un participant. Refusé une fois le plan d'associations verrouillé :
 * pas de modification silencieuse d'une année déjà démarrée.
 *
 * @return array{0: int, 1: string} [id_participant (0 si refus), code d'erreur]
 */
function fictions_participant_ajouter(int $annee, string $type, string $nom, array $id_auteurs, string $etablissement = ''): array {
	if (fictions_plan_verrouille($annee)) {
		return [0, 'plan_verrouille'];
	}
	$id_auteurs = fictions_participant_comptes_normaliser($id_auteurs);
	$erreur = fictions_participant_verifier($annee, $type, $nom, $id_auteurs);
	if ($erreur) {
		return [0, $erreur];
	}
	$config = fictions_annee_config($annee);
	$id = (int) $config['prochain_id'];
	$config['participants'][$id] = [
		'type' => $type,
		'nom' => trim($nom),
		'id_auteurs' => $id_auteurs,
		'actif' => true,
		'etablissement' => trim($etablissement),
	];
	$config['prochain_id'] = $id + 1;
	fictions_annee_config_ecrire($annee, $config);
	spip_log("fictions associations $annee : participant #$id ajouté ($type, " . trim($nom) . ', auteur(s) #' . implode(', #', $id_auteurs) . ')', 'fictions');
	return [$id, ''];
}

/**
 * Modifie le nom, le type, les comptes ou le collège d'un participant. Le changement de
 * comptes (classe qui change d'enseignant, co-enseignant ajouté ou retiré) reste possible
 * une fois l'année démarrée : les liens de ses chapitres non écrits suivent aussitôt
 * (fictions_plan_appliquer()).
 *
 * @return string '' si OK, sinon le code d'erreur
 */
function fictions_participant_modifier(int $annee, int $id_participant, string $type, string $nom, array $id_auteurs, string $etablissement = ''): string {
	$config = fictions_annee_config($annee);
	if (!isset($config['participants'][$id_participant])) {
		return 'participant_inconnu';
	}
	$id_auteurs = fictions_participant_comptes_normaliser($id_auteurs);
	$erreur = fictions_participant_verifier($annee, $type, $nom, $id_auteurs, $id_participant);
	if ($erreur) {
		return $erreur;
	}
	// Ancien format (id_auteur seul) remplacé par la liste des comptes
	unset($config['participants'][$id_participant]['id_auteur']);
	$config['participants'][$id_participant] = array_merge(
		$config['participants'][$id_participant],
		['type' => $type, 'nom' => trim($nom), 'id_auteurs' => $id_auteurs, 'etablissement' => trim($etablissement)]
	);
	fictions_annee_config_ecrire($annee, $config);
	spip_log("fictions associations $annee : participant #$id_participant modifié ($type, " . trim($nom) . ', auteur(s) #' . implode(', #', $id_auteurs) . ')', 'fictions');
	// Comptes changés : les chapitres non écrits suivent si le plan est validé
	include_spip('inc/fictions_plan');
	fictions_plan_appliquer($annee);
	return '';
}

/**
 * Retire un participant (et son histoire attitrée, la rubrique restant en place).
 * Refusé une fois le plan verrouillé.
 *
 * @return string '' si OK, sinon le code d'erreur
 */
function fictions_participant_retirer(int $annee, int $id_participant): string {
	if (fictions_plan_verrouille($annee)) {
		return 'plan_verrouille';
	}
	$config = fictions_annee_config($annee);
	if (!isset($config['participants'][$id_participant])) {
		return 'participant_inconnu';
	}
	unset($config['participants'][$id_participant], $config['histoires'][$id_participant]);
	fictions_annee_config_ecrire($annee, $config);
	spip_log("fictions associations $annee : participant #$id_participant retiré", 'fictions');
	return '';
}

/**
 * Participants actifs gérés par un compte SPIP (seul ou avec d'autres) : un enseignant
 * peut gérer plusieurs classes, chacune reste un participant à part entière (sa propre
 * histoire, ses propres affectations de chapitres).
 *
 * @return array<int, array> [id_participant => participant]
 */
function fictions_participants_auteur(int $annee, int $id_auteur): array {
	return array_filter(
		fictions_participants($annee),
		fn($participant) => in_array($id_auteur, fictions_participant_comptes($participant), true)
	);
}

/**
 * Plan verrouillé : validé et écriture démarrée. Défini ici pour que les
 * contrôles des participants n'aient pas à charger tout le plan.
 */
function fictions_plan_verrouille(int $annee): bool {
	$config = fictions_annee_config($annee);
	return $config['plan_valide'] !== '' && fictions_phase_ecriture($annee) !== 'avant';
}

/**
 * Année d'une histoire (titre de sa rubrique parente), 0 si introuvable.
 */
function fictions_annee_histoire(int $id_rubrique): int {
	static $cache = [];
	if (!isset($cache[$id_rubrique])) {
		$titre = (string) sql_getfetsel(
			'p.titre',
			['spip_rubriques AS r', 'spip_rubriques AS p'],
			['p.id_rubrique=r.id_parent', 'r.id_rubrique=' . $id_rubrique]
		);
		$cache[$id_rubrique] = preg_match('/^\d{4}$/', $titre) ? (int) $titre : 0;
	}
	return $cache[$id_rubrique];
}
