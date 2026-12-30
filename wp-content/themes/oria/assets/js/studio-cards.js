/* Oria Digital cards: pick one per visit, draw it, count views and clicks. */
(function () {
	var S = window.ORIA_STUDIO, slots = document.querySelectorAll('[data-ostu]');
	if (!S || !S.cards.length || !slots.length) return;
	var KEY = 'oria_studio', id = '';
	try { id = sessionStorage.getItem(KEY) || ''; } catch (e) {}
	var card = S.cards.filter(function (c) { return c.id === id; })[0];
	if (!card) {
		card = S.cards[Math.floor(Math.random() * S.cards.length)];
		try { sessionStorage.setItem(KEY, card.id); } catch (e) {}
	}
	var device = window.matchMedia('(max-width: 760px)').matches ? 'phone' : 'computer';

	function el(tag, cls, text) {
		var n = document.createElement(tag);
		n.className = cls;
		if (text) n.textContent = text;
		return n;
	}
	function count(type, place) {
		var body = new URLSearchParams({ card: card.id, place: place, device: device, type: type });
		if (!(navigator.sendBeacon && navigator.sendBeacon(S.url, body))) {
			fetch(S.url, { method: 'POST', body: body, keepalive: true }).catch(function () {});
		}
		(window.dataLayer = window.dataLayer || []).push({ event: 'studio_card_' + type, studio_card: card.id, studio_place: place });
	}

	slots.forEach(function (slot) {
		var place = slot.getAttribute('data-ostu'), to = new URL(card.to);
		to.searchParams.set('utm_source', 'oriahaven');
		to.searchParams.set('utm_medium', 'banner');
		to.searchParams.set('utm_campaign', card.id);
		to.searchParams.set('utm_content', place);
		to.searchParams.set('utm_term', device);
		var a = el('a', 'ostu__card ostu__card--' + card.id), img = el('img', 'ostu__img'), body = el('span', 'ostu__body');
		a.href = to.href; a.target = '_blank'; a.rel = 'sponsored noopener';
		img.alt = ''; img.loading = 'lazy'; img.width = 1600; img.height = 900; img.src = card.img;
		body.append(el('span', 'ostu__by', S.by), el('span', 'ostu__head', card.head), el('span', 'ostu__text', card.text), el('span', 'ostu__go', card.cta + ' →'));
		a.append(img, body);
		slot.appendChild(a);
		a.addEventListener('click', function () { count('click', place); });
		a.addEventListener('auxclick', function (e) { if (e.button === 1) count('click', place); });

		if (!('IntersectionObserver' in window)) return;
		var timer = 0, seen = new IntersectionObserver(function (es) {
			clearTimeout(timer);
			if (es[es.length - 1].intersectionRatio >= 0.5) {
				timer = setTimeout(function () {
					if (document.visibilityState !== 'visible') return;
					seen.disconnect();
					count('view', place);
				}, 1000);
			}
		}, { threshold: [0, 0.5] });
		seen.observe(a);
	});
})();
