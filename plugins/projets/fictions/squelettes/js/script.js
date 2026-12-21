function confirmation(txt) {
    return window.confirm(txt);
}

// Rollover générique : lit data-src-hover sur l'img pour le state hover,
// déclenché au survol comme au focus clavier du lien/bouton qui la contient
$(document).ready(function() {
    $('.btn-rollover').each(function() {
        var $img = $(this);
        var $cible = $img.closest('a, button');
        ($cible.length ? $cible : $img).on('mouseenter focusin', function() {
            var hover = $img.data('src-hover');
            if (hover && !$img.data('src-normal')) {
                $img.data('src-normal', $img.attr('src')).attr('src', hover);
            }
        }).on('mouseleave focusout', function() {
            var normal = $img.data('src-normal');
            if (normal) $img.attr('src', normal).removeData('src-normal');
        });
    });

    // Échap ferme l'infobulle de la grille des histoires
    $(document).on('keydown', function(event) {
        if (event.key === 'Escape') $('#liste-tooltip').hide();
    });
});

// Tooltip de la grille des histoires : s'ouvre sous la case survolée,
// ou au-dessus si elle déborderait du bas de la fenêtre ; la bulle (flèche)
// est placée côté case.
function afficher_tooltip_liste(el, decalage_gauche) {
    var $el = $(el);
    var $tooltip = $('#liste-tooltip');
    var $contenu = $el.find('.liste-tooltip-content');
    // Chapitre à venir, case d'édition : pas d'infobulle
    if (!$contenu.length) {
        $tooltip.hide();
        return;
    }
    $tooltip.removeClass('en-bas').show().html($contenu.html());
    var hauteur = $tooltip.find('.liste-tooltip-inner').outerHeight();
    var hauteur_bulle = $tooltip.find('.liste-tooltip-bulle').outerHeight() || 0;
    $tooltip.height(hauteur + hauteur_bulle);
    var offset = $el.offset();
    var rect = el.getBoundingClientRect();
    var place_dessous = window.innerHeight - rect.bottom;
    var en_haut = place_dessous < hauteur + hauteur_bulle + 5 && rect.top > place_dessous;
    var top;
    if (en_haut) {
        top = offset.top - hauteur - hauteur_bulle - 5;
    } else {
        $tooltip.addClass('en-bas').find('.liste-tooltip-bulle').prependTo($tooltip);
        top = offset.top + $el.outerHeight() + 5;
    }
    $tooltip.css({top: Math.round(top), left: Math.round(offset.left) + decalage_gauche});
}

function resize_global_content() {
    // hauteur du livre (#global) : fenêtre - 20px de marge haute - 40px de footer
    var h = $(window).height() - 60;
    $('.global-content').height(h);
    var stitches_margin = ((h - 60) - 258) / 4;
    $('.stitches-inner').css({'margin-top': stitches_margin});
}

function pagination(var_compteur) {
    var num_page_gauche, num_page_droite;
    if (var_compteur % 2 === 0) {
        num_page_gauche = var_compteur - 1;
        num_page_droite = var_compteur;
    } else {
        num_page_gauche = var_compteur;
        num_page_droite = var_compteur + 1;
    }
    $('.lecture-page').hide();
    $('#page-gauche-' + num_page_gauche).show();
    $('#page-droite-' + num_page_droite).show();
}

function next_prev(var_compteur, var_limite) {
    $('#bt-next, #bt-prev').show();
    if (var_compteur >= var_limite - 1) {
        $('#bt-next').hide();
    }
    if (var_compteur === 1 || var_compteur === 2) {
        $('#bt-prev').hide();
    }
}
