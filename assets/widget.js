/* Tuấn Nguyễn AI Chat – widget trợ lý tư vấn xe */
(function () {
	'use strict';
	var C = window.TNAC;
	if (!C || !C.api || document.getElementById('tnac-root')) return;

	var LS = {
		get: function (k) { try { return window.localStorage.getItem(k); } catch (e) { return null; } },
		set: function (k, v) { try { window.localStorage.setItem(k, v); } catch (e) {} }
	};
	var SS = {
		get: function (k) { try { return window.sessionStorage.getItem(k); } catch (e) { return null; } },
		set: function (k, v) { try { window.sessionStorage.setItem(k, v); } catch (e) {} }
	};

	/* ---------- Tracking nguồn khách (cookie 30 ngày) ---------- */
	function getCookie(n) { var m = document.cookie.match('(?:^|; )' + n + '=([^;]*)'); return m ? decodeURIComponent(m[1]) : ''; }
	function setCookie(n, v) {
		document.cookie = n + '=' + encodeURIComponent(String(v).slice(0, 900)) + '; path=/; max-age=2592000; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
	}
	(function track() {
		try {
			var ref = document.referrer || '';
			var external = ref && ref.indexOf(location.protocol + '//' + location.hostname) !== 0;
			var campaign = /[?&](gclid|gbraid|wbraid|fbclid|ttclid|utm_[a-z]+)=/i.test(location.search);
			if (!getCookie('tnac_land') || external || campaign) {
				setCookie('tnac_land', location.href);
				setCookie('tnac_ref', external ? ref : (getCookie('tnac_ref') || ''));
			}
		} catch (e) {}
	})();

	/* ---------- Phiên chat ---------- */
	function rid() {
		var s = '', a = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
		var r = window.crypto && window.crypto.getRandomValues ? window.crypto.getRandomValues(new Uint8Array(32)) : null;
		for (var i = 0; i < 32; i++) s += a[(r ? r[i] : Math.floor(Math.random() * 256)) % a.length];
		return s;
	}
	var DAY = 86400000;
	var sid = LS.get('tnac_sid'), born = +LS.get('tnac_sid_at') || 0;
	if (!sid || Date.now() - born > DAY) { // Hội thoại mới sau 24 giờ.
		sid = rid(); LS.set('tnac_sid', sid); LS.set('tnac_sid_at', String(Date.now())); LS.set('tnac_log', '[]'); LS.set('tnac_n', '');
	}
	var log = [];
	try { log = JSON.parse(LS.get('tnac_log') || '[]') || []; } catch (e) { log = []; }
	function saveLog() { LS.set('tnac_log', JSON.stringify(log.slice(-60))); }

	/* ---------- Định dạng chữ an toàn ---------- */
	function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
	function fmt(text) {
		var lines = esc(text).split(/\n/), out = [], list = false;
		lines.forEach(function (l) {
			var t = l.trim();
			var li = /^([-*•]|\d+[.)])\s+/.test(t);
			if (li) { if (!list) { out.push('<ul>'); list = true; } out.push('<li>' + inline(t.replace(/^([-*•]|\d+[.)])\s+/, '')) + '</li>'); }
			else { if (list) { out.push('</ul>'); list = false; } if (t) out.push('<p>' + inline(t) + '</p>'); }
		});
		if (list) out.push('</ul>');
		return out.join('');
	}
	function inline(t) {
		return t
			.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
			.replace(/(^|[\s(])(https?:\/\/[^\s<)]+)/g, '$1<a href="$2" target="_blank" rel="noopener nofollow">$2</a>')
			.replace(/(^|[\s(])(0\d{9,10})(?=[\s.,)]|$)/g, '$1<a href="tel:$2">$2</a>');
	}

	/* ---------- Giao diện ---------- */
	var right = C.position !== 'left';
	var root = document.createElement('div');
	root.id = 'tnac-root';
	root.className = 'tnac ' + (right ? 'tnac-right' : 'tnac-left');
	root.style.setProperty('--tnac', C.color || '#1464F4');
	root.style.setProperty('--tnac-off-d', (Number(C.offsetDesk) || 24) + 'px');
	root.style.setProperty('--tnac-off-m', (Number(C.offsetMobile) || 16) + 'px');

	var botIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2a1 1 0 0 1 1 1v1.07A7 7 0 0 1 19 11v5a3 3 0 0 1-3 3h-1.17l-2.12 2.12a1 1 0 0 1-1.42 0L9.17 19H8a3 3 0 0 1-3-3v-5a7 7 0 0 1 6-6.93V3a1 1 0 0 1 1-1zm-3 9.25a1.25 1.25 0 1 0 0 2.5 1.25 1.25 0 0 0 0-2.5zm6 0a1.25 1.25 0 1 0 0 2.5 1.25 1.25 0 0 0 0-2.5z"/></svg>';
	var avatar = C.avatar ? '<img src="' + esc(C.avatar) + '" alt="">' : botIcon;

	root.innerHTML =
		'<div class="tnac-teaser" hidden><button type="button" class="tnac-teaser-x" aria-label="Đóng">×</button><span></span></div>' +
		'<button type="button" class="tnac-launcher" aria-label="Mở ' + esc(C.botName) + '" aria-expanded="false">' +
			'<span class="tnac-launcher-ico">' + avatar + '</span><span class="tnac-launcher-txt">' + esc(C.launcher || 'Trợ lý ảo') + '</span><span class="tnac-dot"></span>' +
		'</button>' +
		'<div class="tnac-panel" role="dialog" aria-label="' + esc(C.botName) + '" hidden>' +
			'<div class="tnac-head">' +
				'<span class="tnac-ava">' + avatar + '</span>' +
				'<span class="tnac-who"><b>' + esc(C.botName) + '</b><small><i></i>' + esc(C.subtitle || '') + '</small></span>' +
				(C.hotline ? '<a class="tnac-hbtn" href="tel:' + esc(String(C.hotline).replace(/[^\d+]/g, '')) + '" aria-label="Gọi hotline"><svg viewBox="0 0 24 24"><path fill="currentColor" d="M6.6 10.8a15.1 15.1 0 0 0 6.6 6.6l2.2-2.2a1 1 0 0 1 1-.25 11.4 11.4 0 0 0 3.6.57 1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.45.57 3.57a1 1 0 0 1-.25 1z"/></svg></a>' : '') +
				'<button type="button" class="tnac-hbtn tnac-close" aria-label="Thu nhỏ"><svg viewBox="0 0 24 24"><path fill="currentColor" d="M6 11h12v2H6z"/></svg></button>' +
			'</div>' +
			'<div class="tnac-body" aria-live="polite"></div>' +
			'<div class="tnac-chips"></div>' +
			'<form class="tnac-form">' +
				'<textarea rows="1" maxlength="1000" placeholder="Nhập câu hỏi hoặc số Zalo..." aria-label="Tin nhắn"></textarea>' +
				'<button type="submit" aria-label="Gửi"><svg viewBox="0 0 24 24"><path fill="currentColor" d="M3.4 20.4 21 12 3.4 3.6l-.02 6.53L15 12l-11.62 1.87z"/></svg></button>' +
			'</form>' +
			(C.consent ? '<p class="tnac-consent">' + esc(C.consent) + '</p>' : '') +
		'</div>';
	document.body.appendChild(root);
	// Popup của theme (Magnific/Flatsome, Bootstrap modal…) hay "giữ focus" bằng sự kiện focusin trên document
	// → khách không gõ được vào ô chat. Chặn focusin của khung chat lan ra ngoài.
	root.addEventListener('focusin', function (e) { e.stopPropagation(); });

	var $ = function (s) { return root.querySelector(s); };
	var launcher = $('.tnac-launcher'), panel = $('.tnac-panel'), body = $('.tnac-body'), chips = $('.tnac-chips');
	var form = $('.tnac-form'), input = $('textarea'), sendBtn = form.querySelector('button'), teaser = $('.tnac-teaser');
	var busy = false;

	function bubble(role, text, store) {
		var el = document.createElement('div');
		el.className = 'tnac-msg tnac-' + (role === 'user' ? 'user' : 'bot');
		el.innerHTML = role === 'user' ? '<p>' + esc(text).replace(/\n/g, '<br>') + '</p>' : fmt(text);
		body.appendChild(el);
		body.scrollTop = body.scrollHeight;
		if (role === 'owner') { // Tin do nhân viên gõ, không phải AI.
			el.className += ' tnac-agent';
			var who = document.createElement('small'); who.textContent = C.agent || 'Nhân viên tư vấn';
			el.insertBefore(who, el.firstChild);
			body.scrollTop = body.scrollHeight;
		}
		if (store) { log.push({ r: role, t: text }); saveLog(); }
	}

	/* ---------- Nhận tin nhân viên gửi vào giữa chừng ---------- */
	var seen = parseInt(LS.get('tnac_n'), 10) || 0; // Số tin trên máy chủ mà khung chat đã có.
	var human = false, pollTimer = 0;
	function touch() { LS.set('tnac_act', String(Date.now())); }
	function receive(d) {
		if (typeof d.n !== 'number') return 0;
		human = !!d.human;
		var got = 0, agent = false;
		(d.msgs || []).forEach(function (m) {
			if (m.i < seen) return;
			got++; if (m.r === 'owner') agent = true;
			if (body.children.length) bubble(m.r, m.t, true);
			else { log.push({ r: m.r, t: m.t }); saveLog(); } // Khung chưa mở lần nào: open() sẽ vẽ lại đủ.
		});
		if (d.n > seen) { seen = d.n; LS.set('tnac_n', String(seen)); }
		if (got) touch();
		if (agent && panel.hidden) {
			teaser.querySelector('span').textContent = (C.agent || 'Nhân viên tư vấn') + ' vừa trả lời anh/chị. Bấm để xem.';
			teaser.hidden = false;
		}
		return got;
	}
	function poll(first) { // first: vừa mở trang, luôn hỏi 1 lần để nhận tin gửi lúc khách vắng mặt.
		clearTimeout(pollTimer);
		if (!C.poll || !seen || !first && Date.now() - (+LS.get('tnac_act') || 0) > 1800000) return; // Ngừng hỏi sau 30 phút không ai nhắn.
		pollTimer = setTimeout(function () {
			if (busy) return poll();
			fetch(C.poll, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ sid: sid, after: seen }), credentials: 'omit' })
				.then(function (r) { return r.json(); }).then(receive).catch(function () {}).then(function () { poll(); });
		}, first ? 1500 : panel.hidden || document.hidden ? 20000 : human ? 4000 : 8000);
	}
	function typing(on) {
		var t = body.querySelector('.tnac-typing');
		if (on && !t) { t = document.createElement('div'); t.className = 'tnac-msg tnac-bot tnac-typing'; t.innerHTML = '<span></span><span></span><span></span>'; body.appendChild(t); body.scrollTop = body.scrollHeight; }
		if (!on && t) t.remove();
	}
	function renderChips() {
		chips.innerHTML = '';
		var hasUser = log.some(function (m) { return m.r === 'user'; });
		if (hasUser || !C.quick || !C.quick.length) { chips.hidden = true; return; }
		chips.hidden = false;
		C.quick.forEach(function (q) {
			var b = document.createElement('button'); b.type = 'button'; b.textContent = q;
			b.addEventListener('click', function () { send(q); });
			chips.appendChild(b);
		});
	}
	function restore() {
		body.innerHTML = '';
		if (C.greeting) bubble('model', C.greeting, false);
		log.forEach(function (m) { bubble(m.r, m.t, false); });
		renderChips();
	}

	function closeSitePopup() {
		try {
			var jq = window.jQuery;
			if (jq && jq.magnificPopup && jq.magnificPopup.instance && jq.magnificPopup.instance.isOpen) jq.magnificPopup.close();
		} catch (e) {}
	}
	function open() {
		closeSitePopup();
		panel.hidden = false;
		root.classList.add('tnac-open');
		launcher.setAttribute('aria-expanded', 'true');
		teaser.hidden = true;
		SS.set('tnac_teased', '1');
		if (!body.children.length) restore();
		body.scrollTop = body.scrollHeight;
		if (window.matchMedia('(min-width: 768px)').matches) setTimeout(function () { input.focus(); }, 50);
		LS.set('tnac_open', '1');
		poll();
	}
	function close() {
		panel.hidden = true;
		root.classList.remove('tnac-open');
		launcher.setAttribute('aria-expanded', 'false');
		LS.set('tnac_open', '0');
	}

	/* ---------- Sự kiện chuyển đổi khi có SĐT ---------- */
	function fireConversion() {
		if (LS.get('tnac_conv_' + sid)) return;
		LS.set('tnac_conv_' + sid, '1');
		var cv = C.conv || {};
		try {
			if (typeof window.gtag === 'function') {
				if (cv.gads) window.gtag('event', 'conversion', { send_to: cv.gads });
				if (Number(cv.ga4)) window.gtag('event', 'generate_lead', { method: 'ai_chat' });
			}
			if (Number(cv.fb) && typeof window.fbq === 'function') window.fbq('track', 'Lead', { content_name: 'AI Chat' });
			if (Number(cv.dl)) { window.dataLayer = window.dataLayer || []; window.dataLayer.push({ event: 'tnac_lead', lead_source: 'ai_chat' }); }
		} catch (e) {}
	}

	function send(text) {
		text = String(text || '').trim();
		if (!text || busy) return;
		busy = true; sendBtn.disabled = true;
		chips.hidden = true;
		bubble('user', text, true);
		input.value = ''; autosize();
		typing(true);
		var payload = {
			sid: sid, message: text,
			page: location.href, title: document.title,
			land: getCookie('tnac_land'), ref: getCookie('tnac_ref'),
			after: seen
		};
		touch();
		fetch(C.api, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload), credentials: 'omit' })
			.then(function (r) { return r.json().catch(function () { return {}; }); })
			.then(function (d) {
				typing(false);
				var got = receive(d);
				if (!got && !d.human) bubble('model', d.reply || d.error || 'Xin lỗi, có lỗi kết nối. Anh/chị thử lại giúp em nhé.', !!d.reply);
				if (d.lead) fireConversion();
			})
			.catch(function () {
				typing(false);
				bubble('model', 'Mất kết nối mạng. Anh/chị kiểm tra mạng rồi gửi lại giúp em nhé.' + (C.hotline ? ' Hoặc gọi **' + C.hotline + '**.' : ''), false);
			})
			.then(function () { busy = false; sendBtn.disabled = false; poll(); });
	}

	function autosize() { input.style.height = 'auto'; input.style.height = Math.min(input.scrollHeight, 110) + 'px'; }

	launcher.addEventListener('click', function () { panel.hidden ? open() : close(); });
	$('.tnac-close').addEventListener('click', close);
	form.addEventListener('submit', function (e) { e.preventDefault(); send(input.value); });
	input.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); send(input.value); } });
	input.addEventListener('input', autosize);
	input.addEventListener('focus', closeSitePopup);
	input.addEventListener('touchstart', closeSitePopup, { passive: true });
	document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !panel.hidden) close(); });
	teaser.addEventListener('click', function (e) { if (e.target.classList.contains('tnac-teaser-x')) { teaser.hidden = true; SS.set('tnac_teased', '1'); } else open(); });

	// Cho nút / link khác trên web mở chat: href="#tro-ly-ai" hoặc class "tnac-open-chat".
	document.addEventListener('click', function (e) {
		var a = e.target.closest && e.target.closest('a[href$="#tro-ly-ai"], .tnac-open-chat');
		if (a) { e.preventDefault(); open(); }
	});
	window.TNACOpen = open;

	// Mở lại nếu khách đang chat dở ở trang trước; hoặc tự mở / lời mời sau X giây.
	if (LS.get('tnac_open') === '1' && log.length) open();
	else if (Number(C.autoOpen) && !SS.get('tnac_teased')) setTimeout(function () { if (panel.hidden) open(); }, (Number(C.teaserDelay) || 8) * 1000);
	else if (C.teaser && !SS.get('tnac_teased') && !log.length) {
		setTimeout(function () {
			if (!panel.hidden || log.length) return;
			teaser.querySelector('span').textContent = C.teaser;
			teaser.hidden = false;
		}, (Number(C.teaserDelay) || 8) * 1000);
	}
	poll(true);
})();
