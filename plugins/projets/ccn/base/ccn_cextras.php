<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Pipeline declarer_champs_extras : champs extras communs aux sites CCN.
 *
 * spip_auteurs.ent_statut : profil ENT résolu à la connexion SSO (admin, intervenant,
 * enseignant, eleve, cf ccn_cioidc_profil_ent()), seul moyen de distinguer hors
 * connexion un enseignant d'un intervenant, qui arrivent tous deux avec le profil ENS.
 *
 * @param array $champs Champs extras déjà déclarés, par table
 * @return array
 */
function ccn_declarer_champs_extras($champs = []) {
	$champs['spip_auteurs']['ent_statut'] = [
		'saisie' => 'input',
		'options' => [
			'nom' => 'ent_statut',
			'label' => _T('ccn:champ_extra_ent_statut'),
			'sql' => "varchar(255) NOT NULL DEFAULT ''",
			'defaut' => '',
			'restrictions' => [
				'voir' => ['auteur' => ''],
				'modifier' => ['auteur' => ['webmestre', '0minirezo']],
			],
		],
	];
	return $champs;
}
