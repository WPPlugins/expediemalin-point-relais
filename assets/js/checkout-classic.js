/**
 * Paiement classique : le bloc « Choisir un point relais » est rendu par PHP sous le mode de
 * livraison choisi, et réaffiché à chaque mise à jour du récapitulatif (update_checkout).
 */
(function ($) {
	'use strict';

	function field(name) {
		var shipToOther = $('#ship-to-different-address-checkbox').is(':checked');
		var prefix = shipToOther ? 'shipping_' : 'billing_';
		var value = $('#' + prefix + name).val();
		if (!value && shipToOther) value = $('#billing_' + name).val();
		return value || '';
	}

	$(document.body).on('click', '.em-pr-classic .em-pr-choose', function (e) {
		e.preventDefault();
		var network = $(this).closest('.em-pr-classic').data('network');
		window.ExpedieMalinPR.open({
			network: network,
			postalCode: field('postcode'),
			city: field('city'),
			country: field('country') || 'FR',
			onSelected: function () {
				// Le récapitulatif est redessiné par WooCommerce avec le point gardé en session.
				$(document.body).trigger('update_checkout');
			},
		});
	});
})(jQuery);
