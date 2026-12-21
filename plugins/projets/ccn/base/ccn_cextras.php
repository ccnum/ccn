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
 * spip_auteurs.avatar : URL de la photo de profil ENT, repli du logo SPIP.
 *
 * @param array $champs Champs extras déjà déclarés, par table
 * @return array
 */
function ccn_declarer_champs_extras($champs = []) {
	foreach (['ent_statut', 'avatar'] as $nom) {
		$champs['spip_auteurs'][$nom] = [
			'saisie' => 'input',
			'options' => [
				'nom' => $nom,
				'label' => $nom === 'avatar' ? _T('ccn:champ_extra_avatar') : _T('ccn:champ_extra_ent_statut'),
				'sql' => "varchar(255) NOT NULL DEFAULT ''",
				'defaut' => '',
				'restrictions' => [
					'voir' => ['auteur' => ''],
					'modifier' => ['auteur' => ['webmestre', '0minirezo']],
				],
			],
		];
	}
	return $champs;
}
