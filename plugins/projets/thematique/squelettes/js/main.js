/**
 * Première fonction initialisant le document
 * et les variables globales, puis appelant
 * le chargement du projet
 *
 * @see loadDemarrage
 */

function initCCN() {
	CCN.classes = [];
	CCN.intervenants = [];
	CCN.consignes = [];
	CCN.reponses = [];
	CCN.articlesBlog = [];
	CCN.articlesEvenement = [];

	CCN.idRubriqueRessources = null;

	CCN.couleurBlog = '';
	CCN.dureeTransition = 800;

	CCN.timelineLayerConsignes = $('#timeline_layer_consignes');
	CCN.timelineLayerBlogs = $('#timeline_layer_blogs');
	CCN.timelineLayerEvenements = $('#timeline_layer_evenements');
	CCN.timelineLayerLivrables = $('#livrables');

	loadDemarrage(CCN.urlJson + "demarrage");
}
/**
 *  Charge en un seul appel le JSON du projet, des classes et des consignes
 *  (fond "demarrage", qui combine les 3 côté squelette), puis initialise
 *  la timeline.
 *
 * @param {string} fichier - URL du fichier
 */

async function loadDemarrage(fichier) {
	const data = await fetch(fichier).then(r => r.json());

	initProjet(data.projet);
	initClasses(data.classes);
	initConsignes(data.consignes);
	initJalons(data.jalons);
	// Attendre blogs + évènements avant initTimeline() : setContentFromState()
	// peut ouvrir directement un article (lien profond) et a besoin qu'ils soient instanciés.
	await Promise.all([initBlogs(), initEvenements()]);
	initTimeline();
}
/**
 *  Initialise CCN.projet à partir des données JSON du projet.
 *
 * @param {Object} dataForProjet
 */

function initProjet(dataForProjet) {
	dataForProjet.largeur = getLargeurZone();
	dataForProjet.hauteur = getHauteurZone();

	CCN.projet = new Projet();
	CCN.projet.init(dataForProjet);

	CCN.couleurBlog = dataForProjet.couleur_blog;
	CCN.idRubriqueRessources = dataForProjet.id_rubrique_ressources;

	const [idArticleCapSurAnnee, statutCapSurAnnee] = (dataForProjet.article_cap_sur_annee || '0|').split('|');
	CCN.idArticleCapSurAnnee = parseInt(idArticleCapSurAnnee) || 0;
	CCN.statutCapSurAnnee = statutCapSurAnnee || '';

	const [idArticleLaRencontre, statutLaRencontre] = (dataForProjet.article_la_rencontre || '0|').split('|');
	CCN.idArticleLaRencontre = parseInt(idArticleLaRencontre) || 0;
	CCN.statutLaRencontre = statutLaRencontre || '';
}

/**
 *  Initialise CCN.classes/CCN.intervenants/CCN.travailEnCoursId à partir
 *  des données JSON des classes.
 *
 * @param {Object} data
 */

function initClasses(data) {
	data.classes.forEach(dataForClasse => {
		const nouvelleClasse = new Classe();
		nouvelleClasse.init(dataForClasse);
		CCN.classes.push(nouvelleClasse);
	});

	data.intervenants.forEach(dataForIntervenant => {
		const nouvelIntervenant = new Intervenant();
		nouvelIntervenant.init(dataForIntervenant);
		CCN.intervenants.push(nouvelIntervenant);
	});

	CCN.travailEnCoursId = data.travail_en_cours_id;
}
/**
 *  Initialise CCN.consignes (et leurs réponses) à partir des données JSON
 *  des consignes.
 *
 * @param {Object} data
 */

function initConsignes(data) {
	const jsonConsignes = data.consignes;
	let indexY = 0;

	for (let i = 0; i < jsonConsignes.length; ++i) {

		const jsonConsigne = jsonConsignes[i];
		const dataForConsigne = {};

		dataForConsigne.id = jsonConsigne.id;
		dataForConsigne.intervenant_id = jsonConsigne.intervenant_id;
		dataForConsigne.titre = jsonConsigne.titre;
		dataForConsigne.image = jsonConsigne.image;
		dataForConsigne.image_est_url = jsonConsigne.image_est_url;
		dataForConsigne.image_generique = jsonConsigne.image_generique;
		dataForConsigne.y = jsonConsigne.y;
		dataForConsigne.isLastConsigne = (i==jsonConsignes.length-1)

		if (indexY >= CCN.projet.liste_y_consignes.length) {
			indexY = 0;
		}

		if ((dataForConsigne.y <= 0) || (dataForConsigne.y >= 1.05)) {
			dataForConsigne.y = CCN.projet.liste_y_consignes[indexY];
		}

		indexY++;

		dataForConsigne.date_texte = jsonConsigne.date;
		dataForConsigne.date = parseDate(dataForConsigne.date_texte);
		dataForConsigne.jour_consigne = parseFloat(Math.round((dataForConsigne.date) / (24 * 60 * 60 * 1000)));
		dataForConsigne.nombre_jours = dataForConsigne.jour_consigne - CCN.projet.premier_jour;

		while (dataForConsigne.nombre_jours < 0) {
			dataForConsigne.nombre_jours += 365
		}

		const jsonReponses = jsonConsigne.reponses;

		dataForConsigne.nombre_reponses = jsonReponses.length;
		dataForConsigne.reponses = [];
		// Réponse de chaque classe (la première si elle en a publié plusieurs),
		// ouverte au clic sur sa pastille dans la card de la mission.
		dataForConsigne.reponse_par_classe = {};

		const liste_jours_max = [];
		// Commentaires sur l'article de la mission elle-même, pas la
		// somme de ceux de ses réponses (chacune affiche déjà les siens, cf
		// dataForReponse.nombre_commentaires plus bas).
		dataForConsigne.nombre_commentaires = jsonConsigne.commentaires || 0;

		for (let j = 0; j < jsonReponses.length; j++) {
			const date_jours_max = parseDate(jsonReponses[j].date);

			const jours = parseFloat(Math.round((date_jours_max) / (24 * 60 * 60 * 1000))) - dataForConsigne.jour_consigne;
			liste_jours_max.push(jours);

			dataForConsigne.reponses.push(jsonReponses[j].classe_id);
			if (!(jsonReponses[j].classe_id in dataForConsigne.reponse_par_classe)) {
				dataForConsigne.reponse_par_classe[jsonReponses[j].classe_id] = jsonReponses[j].id;
			}
		}

		dataForConsigne.nombre_jours_max = 0;

		for (let j = 0; j < liste_jours_max.length; j++) {
			if (dataForConsigne.nombre_jours_max < liste_jours_max[j]) {
				dataForConsigne.nombre_jours_max = liste_jours_max[j];
			}
		}
		dataForConsigne.nombre_jours_max += dataForConsigne.nombre_jours_max / 5;
		if (dataForConsigne.nombre_jours_max <= 30) {
			dataForConsigne.nombre_jours_max = 30;
		}

		dataForConsigne.classes = CCN.classes;
		dataForConsigne.intervenant_nom = jsonConsigne.intervenant_nom;
		dataForConsigne.numero = jsonConsigne.rang - 1;

		const nouvelleConsigne = new Consigne();
		nouvelleConsigne.init(dataForConsigne);

		let has_current_classe_already_answered = false;
		let reponse_courante_id = null;

		for (let j = 0; j < jsonReponses.length; j++) {
			const jsonReponse = jsonReponses[j];
			const dataForReponse = {};

			dataForReponse.id = jsonReponse.id;
			dataForReponse.classe_id = jsonReponse.classe_id;
			dataForReponse.titre = jsonReponse.texte;
			dataForReponse.date = jsonReponse.date;
			dataForReponse.date_date = parseDate(dataForReponse.date);

			const jour_reponse = Math.round(dataForReponse.date_date / (24 * 60 * 60 * 1000));
			dataForReponse.x_affichage = get_abscisse_affiche_reponse(dataForConsigne.nombre_jours, dataForConsigne.jour_consigne, jour_reponse)

			dataForReponse.nombre_commentaires = jsonReponse.commentaires;

			dataForReponse.y = jsonReponse.y;
			dataForReponse.y_genere = false;

			if ((dataForReponse.y === 0) || (dataForReponse.y > 0.8) || (dataForReponse.y < -0.2)) {
				// Position de repli figée sur l'ordre des réponses (trié par
				// classe, cf {par id_rubrique} dans json/consignes.html) plutôt
				// qu'aléatoire, pour ne pas mélanger l'ordre à chaque
				// rechargement. Réparties uniformément sur [0,1] ici ; la
				// conversion en marge pixel réelle (pour ne déborder ni sous le
				// header ni sur le footer) se fait dans Reponse.initDOM, une
				// fois la vraie hauteur de la carte connue.
				dataForReponse.y = jsonReponses.length > 1 ? j / (jsonReponses.length - 1) : 0.5;
				dataForReponse.y_genere = true;
			}

			dataForReponse.consigne = nouvelleConsigne;
			dataForReponse.classes = CCN.classes;

			const nouvelleReponse = new Reponse();
			nouvelleReponse.init(dataForReponse);
			nouvelleConsigne.reponses.push(nouvelleReponse);

			if (CCN.idRubriqueClasseAuteur > 0 && CCN.idRubriqueClasseAuteur == dataForReponse.classe_id) {
				has_current_classe_already_answered = true;
				reponse_courante_id = dataForReponse.id;
			}
		}
		
		if (CCN.role === 'prof') {
			if (has_current_classe_already_answered) {
				nouvelleConsigne.showMyReponseButtonInTimeline(reponse_courante_id);
			} else if (!CCN.anneeEstPassee) {
				// Sur une année archivée, on ne propose pas de créer
				// une nouvelle réponse ; consulter une réponse existante reste ok.
				nouvelleConsigne.showNewReponseButtonInTimeline();
			}
		}
		CCN.consignes.push(nouvelleConsigne);
	}
}

function initJalons(data) {
	const jsonJalons = data.jalons
	$('.badge_timeline').each(function (){
		const est_debut = $( this ).data().estDebut;
		const _thisId = est_debut ? CCN.idArticleCapSurAnnee : CCN.idArticleLaRencontre;
		const dataObject = jsonJalons.find(o=>o.id===_thisId)
		if(dataObject) {
			const y = dataObject.y
			$( this ).css({"top": `${y*100}%`})

		}
		$( this ).draggable({
			axis: "y",
			cancel: '', // Force le drag and drop même s'il y a un button dans la consigne.
			start: function (event, ui) {
				$(this).addClass('no_event');
			},
			drag: function (event, ui) {
				dragWithCollision(this, ui, {
					timeline: CCN.timelineLayerConsignes,
					getVisualBounds: function (objectDOM) {
						const grosCercle = objectDOM.find('.badge_timeline_icone')[0];
						let rect = grosCercle.getBoundingClientRect();
						const top = rect.top;
						let bottomMostElement;
						if(objectDOM.hasClass("est-publie")) {
							bottomMostElement = objectDOM
						} else {
							bottomMostElement = objectDOM.find(".etiquette-associee-container")
						}
						return {
							top,
							bottom: bottomMostElement[0].getBoundingClientRect().bottom
						};
					}
				});
			},
			stop: function (event, ui) {
				const yy = (ui.offset.top - CCN.projet.timeline.offset().top) / CCN.projet.timeline.height();
				if (CCN.admin == 0) {
					$.post(CCN.urlSauverCoordonnees, { id_objet: _thisId, type_objet: "article", X: 0, Y: yy });
				}
				this.y = yy;
				// Réécrit les deux coords en %
				$(this).css({
					top:  (yy * 100) + '%',
				});
				$(this).removeClass('no_event');
			}
		});
	})
}

async function initBlogs() {
	viderLayer(CCN.timelineLayerBlogs)
	await loadArticles(CCN.urlJson + "articles&type=blogs", 'blogs', CCN.articlesBlog, CCN.projet.liste_y_blogs);
}

async function initEvenements() {
	viderLayer(CCN.timelineLayerEvenements)
	await loadArticles(CCN.urlJson + "articles&type=evenements", 'evenements', CCN.articlesEvenement, CCN.projet.liste_y_evenements);
}

// On garde le timeline_trigger, mais on retire le reste
function viderLayer($layer) {
    $layer.children(':not(.timeline_trigger)').remove();
}

/**
 *  Charge le JSON des articles (blogs ou événements) et les instancie.
 *
 * @param {string} fichier  - URL du fichier JSON
 * @param {string} type     - "blogs" ou "evenements"
 * @param {Array}  ccnArray - Tableau de destination (CCN.articlesBlog ou CCN.articlesEvenement)
 * @param {Array}  listeY   - Séquence de positions Y (CCN.projet.liste_y_blogs ou liste_y_evenements)
 */

async function loadArticles(fichier, type, ccnArray, listeY) {
	ccnArray.length = 0; // évite les doublons au rechargement
	const jsonData = await fetch(fichier, { cache: 'no-store' }).then(r => r.json());
	const jsonArticles = jsonData.articles;
	let indexY = 0;
	
	for (let i = 0; i < jsonArticles.length; i++) {
		const data = { ...jsonArticles[i] };

		if (indexY >= listeY.length) indexY = 0;
		if (data.y == 0) data.y = listeY[indexY];
		indexY++;

		const date = parseDate(data.date);
		data.nombre_jours = parseFloat(Math.round(date / (24 * 60 * 60 * 1000))) - CCN.projet.premier_jour;
		data.nombre_commentaires = data.commentaires;

		const article = new Article();
		article.init(data, type);
		ccnArray.push(article);
	}
}
/**
 *  Affiche/masque un badge jalon ("Cap sur l'année" / "La Rencontre") selon
 *  qu'un article existe. Une fois publié, visible pour tout le monde. Tant
 *  qu'il n'est pas publié, réservé aux admins/intervenants (cf CCN.role,
 *  posé dans sommaire.html) avec un signalement visuel (svg d'étiquette
 *  grise + pastille) ; masqué pour les autres rôles (prof/élève).
 *
 * @param {string} prefixe - "cap_sur_annee" ou "la_rencontre"
 * @param {number} idArticle
 * @param {string} statut
 */

function updateBadgeJalon(prefixe, idArticle, statut) {
	const $badge = $('#badge_' + prefixe);
	if (!idArticle) {
		$badge.hide();
		return;
	}

	const nonPublie = statut !== 'publie';
	const peutVoirNonPublie = CCN.role === 'admin' || CCN.role === 'intervenant';
	if (nonPublie && !peutVoirNonPublie) {
		$badge.hide();
		return;
	}

	// L'image de fond du badge (étiquette + pastille "Article non publié"
	// éventuelle) change selon le statut
	$badge.toggleClass('est-publie', !nonPublie);
	$badge.show();
}

/**
 *  Initialise la vue, la timeline,
 *  définit les événements attribués aux éléments de la timeline.
 */

function initTimeline() {

	window.onpopstate = onHashChange;

	CCN.projet.initTimelineMonths();
	// pushUrl=false : ce premier appel ne doit pas écraser l'URL courante
	// (id_article, onglet...) avant que l'état réel ne soit restauré plus
	// bas dans cette même fonction (cf le commentaire sur
	// Projet#showWholeTimeline dans projet.js).
	CCN.projet.showWholeTimeline(false);
	changeTimelineMode('consignes');

	updateBadgeJalon('cap_sur_annee', CCN.idArticleCapSurAnnee, CCN.statutCapSurAnnee);
	updateBadgeJalon('la_rencontre', CCN.idArticleLaRencontre, CCN.statutLaRencontre);

	updateAllConnecteurs();

	$('.reponse_haute')
		.on(
			'mouseover', function () {
				$('body').addClass('hoveringReponse');
				$(this).addClass('hover');
				$('#connecteur_consigne_' + $(this).data('consigne-id') + '_reponse_' + $(this).data('reponse-id')).addClass('hover');
			}
		)
		.on(
			'mouseleave', function () {
				$('body').removeClass('hoveringReponse');
				$(this).removeClass('hover');
				$('.connecteur_timeline').removeClass('hover');
			}
		);

	$('.mois, .timeline_trigger, #timeline_cache').on(
		'click', function () {
			clicSurTimeline()
		}
	);

	// Zoom sur la date au chargement de la page

	if (CCN.dateToShowAtInit != "0") {
		const jd = parseFloat(CCN.dateToShowAtInit.substring(0, 2));
		const md = parseFloat(CCN.dateToShowAtInit.substring(3, 5));
		const yd = parseFloat(CCN.dateToShowAtInit.substring(6, 10));

		const date = new Date();
		date.setDate(jd);
		date.setMonth(md - 1);
		date.setFullYear(yd);

		// On est dans le temps du projet ?

		if (Math.round(date) >= Math.round(CCN.projet.date_debut) && Math.round(date) <= Math.round(CCN.projet.date_fin)) {
			const mois = Math.round((date - CCN.projet.date_debut) / (24 * 60 * 60 * 30.5 * 1000));
			CCN.projet.mois_select = mois;
			const largeur_mois = CCN.projet.nombre_jours / CCN.projet.nombre_mois;
			if (mois < CCN.projet.nombre_mois / 2) {
				CCN.projet.showRangeOfTimeline(90, mois * largeur_mois, 0);
			} else {
				CCN.projet.showRangeOfTimeline(90, (mois + 1) * largeur_mois, 0);
			}
		}
	}

	// Ouverture de la popup projet si première fois

	if (CCN.idObjetToShowAtInit == 0) {
		if (document.cookie.indexOf('visited=true') === -1) {
			const expires = new Date();
			expires.setDate(expires.getDate() + 30);
			document.cookie = "visited=true; expires=" + expires.toUTCString() + "; SameSite=Strict; Secure";
		}
	}

	setContentFromState(
		{
			data: {
				'type_objet': CCN.typePopupToShowAtInit,
				'id_objet': CCN.idObjetToShowAtInit,
				'page': CCN.pageToShowAtInit,
				'id_rubrique': CCN.idRubriqueToShowAtInit,
				'id_article': CCN.idArticleToShowAtInit,
				'id_syndic_article': CCN.idSyndicArticleToShowAtInit
			}
		}
	);

	// Silder colorbox d'aide
	$(".ccn-aide").mediabox({ width: '80%', height: 'auto', href: $(this).attr('href'), current: "{current}/{total}" });
	$('.logo_menu-aide').on("click",
		function () {
			$(".ccn-aide").mediabox({ open: true });
		}
	);

	$('.profil').mediabox({ width: '80%', height: '80%' });

	window.addEventListener("resize", () => updateAllConnecteurs());
}

function clicSurTimeline() {
	if($('body').hasClass("hasSidebarOpen")) {
		CCN.projet.showWholeTimeline();
	} else {
		if($('body').hasClass("show_consignes"))
			return
		changeTimelineMode('consignes');
	}
}

$(function () {
	initCCN();
	initMissionTabs();
});
