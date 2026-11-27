/**
 * Fenêtre de choix du point relais (liste + carte OpenStreetMap), commune au paiement classique
 * et au paiement en blocs. Aucune dépendance hormis Leaflet, embarqué dans l'extension.
 *
 * window.ExpedieMalinPR.open({ network, postalCode, city, country, onSelected(point) })
 */
(function () {
	'use strict';

	var cfg = window.expediemalinPR || {};
	// Textes traduits par WordPress (EM_PR_Checkout::enqueue) ; « %s » = nom du réseau.
	var t = cfg.i18n || {};
	function tr(key, fallback) { return t[key] || fallback; }
	var state = { modal: null, map: null, layer: null, markers: {}, points: [], opts: null, busy: false };

	if (window.L && cfg.leafletImages) {
		window.L.Icon.Default.imagePath = cfg.leafletImages;
	}

	function el(tag, attrs, children) {
		var node = document.createElement(tag);
		Object.keys(attrs || {}).forEach(function (k) {
			if (k === 'text') node.textContent = attrs[k];
			else if (k === 'className') node.className = attrs[k];
			else node.setAttribute(k, attrs[k]);
		});
		(children || []).forEach(function (c) { if (c) node.appendChild(c); });
		return node;
	}

	function post(action, data) {
		var body = new FormData();
		body.append('nonce', cfg.nonce || '');
		Object.keys(data).forEach(function (k) { body.append(k, data[k] == null ? '' : data[k]); });
		var url = String(cfg.ajaxUrl || '').replace('%%endpoint%%', action);
		return fetch(url, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) { return r.json().catch(function () { return { success: false }; }); })
			.then(function (json) {
				if (!json || !json.success) {
					var msg = json && json.data && json.data.message;
					throw new Error(msg || tr('searchFailed', 'The pickup point search failed. Please try again in a moment.'));
				}
				return json.data;
			});
	}

	function formatAddress(p) {
		return [p.street, [p.postalCode, p.city].join(' ').trim()].filter(Boolean).join(', ');
	}

	function formatDistance(m) {
		if (m == null) return '';
		return m < 1000 ? m + ' m' : (m / 1000).toFixed(1).replace('.', ',') + ' km';
	}

	function hoursNode(hours) {
		var keys = Object.keys(hours || {});
		if (!keys.length) return null;
		var list = el('dl', { className: 'em-pr-hours' });
		keys.forEach(function (day) {
			var label = day.charAt(0).toUpperCase() + day.slice(1);
			list.appendChild(el('dt', { text: label }));
			list.appendChild(el('dd', { text: hours[day] || tr('closed', 'Closed') }));
		});
		var details = el('details', {}, [el('summary', { text: tr('hours', 'Opening hours') }), list]);
		details.addEventListener('click', function (e) { e.stopPropagation(); });
		return details;
	}

	function close() {
		if (!state.modal) return;
		if (state.map) { state.map.remove(); state.map = null; }
		state.modal.remove();
		state.modal = null;
		state.markers = {};
		document.removeEventListener('keydown', onKey);
		document.body.classList.remove('em-pr-open');
	}

	function onKey(e) { if (e.key === 'Escape') close(); }

	function setMessage(text, isError) {
		var box = state.modal.querySelector('.em-pr-message');
		box.textContent = text || '';
		box.className = 'em-pr-message' + (isError ? ' em-pr-error' : '');
		box.hidden = !text;
	}

	function highlight(id) {
		state.modal.querySelectorAll('.em-pr-item').forEach(function (item) {
			item.classList.toggle('em-pr-active', item.getAttribute('data-id') === id);
		});
		var m = state.markers[id];
		if (m && state.map) {
			state.map.setView(m.getLatLng(), Math.max(state.map.getZoom(), 15));
			m.openPopup();
		}
		var active = state.modal.querySelector('.em-pr-item.em-pr-active');
		if (active && active.scrollIntoView) active.scrollIntoView({ block: 'nearest' });
	}

	function choose(point) {
		if (state.busy) return;
		state.busy = true;
		setMessage(tr('saving', 'Saving your pickup point…'));
		post('expediemalin_pr_select', { network: state.opts.network, id: point.id })
			.then(function (data) {
				cfg.selected = data.selected;
				var cb = state.opts.onSelected;
				close();
				if (cb) cb(data.selected);
			})
			.catch(function (err) { setMessage(err.message, true); })
			.then(function () { state.busy = false; });
	}

	function render(points, selectedId) {
		var list = state.modal.querySelector('.em-pr-list');
		list.innerHTML = '';
		if (state.layer) state.layer.clearLayers();
		state.markers = {};

		points.forEach(function (p) {
			var btn = el('button', { type: 'button', className: 'em-pr-select', text: tr('pick', 'Choose this point') });
			btn.addEventListener('click', function (e) { e.stopPropagation(); choose(p); });
			var dist = formatDistance(p.distanceMeters);
			var item = el('li', { className: 'em-pr-item', 'data-id': p.id, tabindex: '0' }, [
				el('div', { className: 'em-pr-name', text: p.name }),
				el('div', { className: 'em-pr-address', text: formatAddress(p) + (dist ? ' · ' + dist : '') }),
				hoursNode(p.openingHours),
				btn,
			]);
			item.addEventListener('click', function () { highlight(p.id); });
			item.addEventListener('keydown', function (e) { if (e.key === 'Enter') choose(p); });
			list.appendChild(item);

			if (state.layer && p.latitude && p.longitude) {
				var popup = el('div', {}, [
					el('strong', { text: p.name }),
					el('div', { text: formatAddress(p) }),
				]);
				var pick = el('button', { type: 'button', className: 'em-pr-select', text: tr('pick', 'Choose this point') });
				pick.addEventListener('click', function () { choose(p); });
				popup.appendChild(pick);
				var marker = window.L.marker([p.latitude, p.longitude]).bindPopup(popup);
				marker.on('click', function () { highlight(p.id); });
				marker.addTo(state.layer);
				state.markers[p.id] = marker;
			}
		});

		if (state.map && state.layer.getLayers().length) {
			state.map.invalidateSize();
			state.map.fitBounds(state.layer.getBounds(), { padding: [30, 30], maxZoom: 15 });
		}
		if (selectedId && state.markers[selectedId]) highlight(selectedId);
	}

	function search() {
		var form = state.modal.querySelector('form');
		var postalCode = form.elements.postalCode.value.trim();
		var city = form.elements.city.value.trim();
		if (!postalCode) { setMessage(tr('needPostcode', 'Enter a postcode.'), true); return; }
		setMessage(tr('searching', 'Searching for pickup points…'));
		state.modal.querySelector('.em-pr-list').innerHTML = '';
		post('expediemalin_pr_search', {
			network: state.opts.network, postalCode: postalCode, city: city, country: state.opts.country || 'FR',
		})
			.then(function (data) {
				state.points = data.points || [];
				if (!state.points.length) {
					setMessage(tr('noPoints', 'No pickup point found near this postcode. Try a nearby postcode.'), true);
				} else {
					setMessage('');
				}
				render(state.points, data.selected && data.selected.id);
			})
			.catch(function (err) { setMessage(err.message, true); });
	}

	function open(opts) {
		close();
		state.opts = opts || {};
		var network = (cfg.networks || {})[state.opts.network] || { label: '' };

		var form = el('form', { className: 'em-pr-search' }, [
			el('input', { name: 'postalCode', type: 'text', inputmode: 'numeric', autocomplete: 'postal-code', placeholder: tr('postcode', 'Postcode'), 'aria-label': tr('postcode', 'Postcode') }),
			el('input', { name: 'city', type: 'text', autocomplete: 'address-level2', placeholder: tr('city', 'City'), 'aria-label': tr('city', 'City') }),
			el('button', { type: 'submit', className: 'button', text: tr('search', 'Search') }),
		]);
		form.elements.postalCode.value = state.opts.postalCode || '';
		form.elements.city.value = state.opts.city || '';
		form.addEventListener('submit', function (e) { e.preventDefault(); search(); });

		var closeBtn = el('button', { type: 'button', className: 'em-pr-close', 'aria-label': tr('close', 'Close'), text: '×' });
		closeBtn.addEventListener('click', close);

		var dialog = el('div', { className: 'em-pr-dialog', role: 'dialog', 'aria-modal': 'true', 'aria-label': tr('choose', 'Choose a pickup point') }, [
			el('div', { className: 'em-pr-head' }, [el('h3', { text: tr('chooseNetwork', 'Choose a %s pickup point').replace('%s', network.label) }), closeBtn]),
			form,
			el('p', { className: 'em-pr-message', hidden: 'hidden' }),
			el('div', { className: 'em-pr-body' }, [
				el('ul', { className: 'em-pr-list' }),
				el('div', { className: 'em-pr-map' }),
			]),
		]);
		state.modal = el('div', { className: 'em-pr-overlay' }, [dialog]);
		state.modal.addEventListener('click', function (e) { if (e.target === state.modal) close(); });
		document.body.appendChild(state.modal);
		document.body.classList.add('em-pr-open');
		document.addEventListener('keydown', onKey);

		if (window.L) {
			state.map = window.L.map(state.modal.querySelector('.em-pr-map'), { scrollWheelZoom: true }).setView([46.6, 2.4], 5);
			window.L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
				maxZoom: 19,
				attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
			}).addTo(state.map);
			state.layer = window.L.featureGroup().addTo(state.map);
			setTimeout(function () { if (state.map) state.map.invalidateSize(); }, 50);
		}

		if (state.opts.postalCode) search();
		else form.elements.postalCode.focus();
	}

	window.ExpedieMalinPR = {
		open: open,
		close: close,
		formatAddress: formatAddress,
		selected: function (network) {
			if (cfg.selected && cfg.selected.network === network) return cfg.selected;
			return (cfg.remembered || {})[network] || null;
		},
		networkFromRateId: function (rateId) {
			var method = String(rateId || '').split(':')[0];
			var nets = cfg.networks || {};
			for (var key in nets) {
				if (Object.prototype.hasOwnProperty.call(nets, key) && nets[key].methodId === method) return key;
			}
			return null;
		},
		label: function (network) { return ((cfg.networks || {})[network] || {}).label || ''; },
		tr: tr,
	};
})();
