/* RankCiter: report a visit that came from an AI assistant (ChatGPT, Perplexity, Gemini…). Nothing is sent for other visits. */
(function () {
	try {
		// Speed plugins sometimes re-insert scripts without their attributes, so fall back to the original tag.
		var el = document.currentScript;
		if (!el || !el.getAttribute('data-url')) el = document.querySelector('script[data-rankciter][data-url]');
		if (!el || !window.fetch) return;
		var url = el.getAttribute('data-url');
		var hosts = (el.getAttribute('data-hosts') || '').split(',');
		if (!url || !hosts.length) return;
		var host = '';
		var src = '';
		try { src = new URLSearchParams(window.location.search).get('utm_source') || ''; } catch (e) {}
		if (document.referrer) {
			try { host = new URL(document.referrer).hostname; } catch (e) {}
		}
		// utm_source=chatgpt.com (added by ChatGPT to its links) counts even when the referrer is this site,
		// for example after a reload or a redirect. A referrer from this site alone is just internal browsing.
		var same = host && host.replace(/^www\./, '') === window.location.hostname.replace(/^www\./, '');
		var cand = same ? [src.toLowerCase()] : [src.toLowerCase(), host];
		var hit = '';
		for (var i = 0; i < cand.length && !hit; i++) {
			var h = (cand[i] || '').replace(/^www\./, '');
			if (!h) continue;
			for (var j = 0; j < hosts.length; j++) {
				var s = hosts[j];
				if (s && (h === s || h.slice(-(s.length + 1)) === '.' + s)) { hit = h; break; }
			}
		}
		if (!hit) return;
		var key = 'rankciter_ref_' + window.location.pathname;
		try { if (sessionStorage.getItem(key)) return; } catch (e) {}
		fetch(url, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify({ h: hit, p: window.location.pathname }),
			keepalive: true,
			credentials: 'omit'
		}).then(function (r) {
			if (r.ok) { try { sessionStorage.setItem(key, '1'); } catch (e) {} }
		}).catch(function () {});
	} catch (e) {}
})();
