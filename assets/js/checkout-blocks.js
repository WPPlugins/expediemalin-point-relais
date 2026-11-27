/**
 * Paiement en blocs : panneau « Choisir un point relais » sous les modes de livraison.
 * Sans point choisi, une erreur de validation empêche « Commander » ; le serveur revérifie
 * de toute façon à la création de la commande.
 */
(function () {
	'use strict';

	var wp = window.wp || {};
	var wc = window.wc || {};
	if (!wp.element || !wp.plugins || !wp.data || !wc.blocksCheckout) return;

	var h = wp.element.createElement;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var useSelect = wp.data.useSelect;
	var Fill = wc.blocksCheckout.ExperimentalOrderShippingPackages || wc.blocksCheckout.ExperimentalOrderMeta;
	var PR = window.ExpedieMalinPR;
	var ERROR_KEY = 'expediemalin-pickup-point';

	function chosenNetwork(packages) {
		for (var i = 0; i < (packages || []).length; i++) {
			var rates = packages[i].shipping_rates || [];
			for (var j = 0; j < rates.length; j++) {
				if (rates[j].selected) {
					var net = PR.networkFromRateId(rates[j].rate_id);
					if (net) return net;
				}
			}
		}
		return null;
	}

	function Panel() {
		var data = useSelect(function (select) {
			var cart = select('wc/store/cart');
			var customer = cart.getCustomerData ? cart.getCustomerData() : {};
			return {
				packages: cart.getShippingRates ? cart.getShippingRates() : [],
				address: (customer && customer.shippingAddress) || {},
			};
		}, []);
		var network = chosenNetwork(data.packages);
		var initial = network ? PR.selected(network) : null;
		var pointState = useState(initial);
		var point = pointState[0];
		var setPoint = pointState[1];

		// Changement de réseau ou de pays : le point gardé ne vaut plus.
		var valid = point && point.network === network
			&& (!data.address.country || String(point.country || 'FR').toUpperCase() === String(data.address.country).toUpperCase());

		useEffect(function () {
			var validation = wp.data.dispatch('wc/store/validation');
			if (!validation) return;
			if (network && !valid) {
				validation.setValidationErrors({
					[ERROR_KEY]: { message: PR.tr('mustChoose', 'Choose a pickup point for delivery.'), hidden: true },
				});
			} else {
				validation.clearValidationError(ERROR_KEY);
			}
			return function () { validation.clearValidationError(ERROR_KEY); };
		}, [network, valid]);

		if (!network) return null;

		function openPicker() {
			PR.open({
				network: network,
				postalCode: data.address.postcode || '',
				city: data.address.city || '',
				country: data.address.country || 'FR',
				onSelected: function (selected) { setPoint(selected); },
			});
		}

		return h('div', { className: 'em-pr-blocks' },
			valid
				? h('div', { className: 'em-pr-selected' },
					h('strong', null, point.name), h('br'), PR.formatAddress(point))
				: h('p', { className: 'em-pr-required' }, PR.tr('required', 'Choose your %s pickup point to complete your order.').replace('%s', PR.label(network))),
			h('button', {
				type: 'button',
				className: 'wc-block-components-button wp-element-button em-pr-choose' + (valid ? ' outlined' : ' contained'),
				onClick: openPicker,
			}, h('span', { className: 'wc-block-components-button__text' }, valid ? PR.tr('change', 'Change pickup point') : PR.tr('choose', 'Choose a pickup point')))
		);
	}

	wp.plugins.registerPlugin('expediemalin-point-relais', {
		scope: 'woocommerce-checkout',
		render: function () { return h(Fill, null, h(Panel)); },
	});
})();
