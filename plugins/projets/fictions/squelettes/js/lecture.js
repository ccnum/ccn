$(document).ready(function() {
	window.onresize = resize_global_content;
	resize_global_content();

	var compteur = parseFloat($('body').data('compteur'));
	var num_page_limite = $('.content-left > div').length;

	$('.lecture-page').hide();
	pagination(compteur);
	next_prev(compteur, num_page_limite);

	// Première ou dernière page atteinte : le bouton cliqué est masqué, le focus
	// clavier passe à l'autre bouton (ou au contenu s'il n'y en a plus)
	function garder_focus(bouton, autre) {
		if ($(bouton).is(':visible')) {
			return;
		}
		var $autre = $(autre).filter(':visible').find('button');
		($autre[0] || $('#contenu-principal')[0]).focus({preventScroll: true});
	}

	$('#bt-prev').click(function(event) {
		event.preventDefault();
		compteur -= 2;
		pagination(compteur);
		next_prev(compteur, num_page_limite);
		garder_focus(this, '#bt-next');
	});
	$('#bt-next').click(function(event) {
		event.preventDefault();
		compteur += 2;
		pagination(compteur);
		next_prev(compteur, num_page_limite);
		garder_focus(this, '#bt-prev');
	});
});
