/* Reiter "Leuchten": schaltet ohne Neuladen und haelt die Karten aktuell. */
(function () {
	'use strict';
	var wrap = document.querySelector('.sm-wrap');
	var liste = document.querySelector('.gv-liste');
	if (!wrap || !liste) { return; }
	wrap.classList.add('gv-js');

	var fmt = liste.querySelector('input[name="fmt"]').value;
	var meldung = document.querySelector('.gv-meldung');
	var texte = liste.dataset;
	var leuchten = {};      // nr -> { teile: [Karte, Bedienfeld], befehl: Zeitpunkt des letzten Befehls }
	var schlange = Promise.resolve();
	var offen = 0;          // Befehle unterwegs
	var abruf = null, melder = null;

	document.querySelectorAll('.gv-karte, .gv-blatt').forEach(function (t) {
		var l = leuchten[t.dataset.nr] || (leuchten[t.dataset.nr] = { teile: [], befehl: 0, offen: 0 });
		l.teile.push(t);
	});

	function melde(text) {
		meldung.textContent = text;
		meldung.classList.add('gv-da');
		clearTimeout(melder);
		melder = setTimeout(function () { meldung.classList.remove('gv-da'); }, 7000);
	}
	function schrift(hex) {
		var n = parseInt(hex.slice(1), 16);
		return 0.299 * (n >> 16) + 0.587 * (n >> 8 & 255) + 0.114 * (n & 255) > 140 ? '#171b26' : '#ffffff';
	}

	/* ---- Anzeige ---- */
	function zeige(nr, w) {
		if ('text_an' in w) { leuchten[nr].textAn = w.text_an; }
		leuchten[nr].teile.forEach(function (t) {
			var name = t.querySelector('.gv-name').textContent;
			if ('ok' in w) { t.classList.toggle('gv-weg', !w.ok); }
			if ('an' in w) {
				t.dataset.an = w.an ? 1 : 0;
				t.classList.toggle('gv-an', !!w.an && !t.classList.contains('gv-weg'));
				t.classList.toggle('gv-ist-aus', !w.an);
				var s = t.querySelector('.gv-schalter');
				s.value = w.an ? 'aus' : 'ein';
				s.setAttribute('aria-label', (w.an ? texte.ausschalten : texte.ein).replace('%s', name));
			}
			if ('hell' in w) {
				t.style.setProperty('--wert', w.hell);
				t.style.setProperty('--staerke', (0.35 + 0.65 * w.hell / 100).toFixed(2));
				t.querySelector('[data-tut=hell]').value = w.hell;
				t.querySelector('.gv-regler span').textContent = w.hell + ' %';
			}
			if ('licht' in w) {
				t.style.setProperty('--licht', w.licht);
				t.style.setProperty('--schrift', w.schrift || schrift(w.licht));
				t.querySelectorAll('.gv-tupfer').forEach(function (b) {
					b.classList.toggle('gv-gewaehlt', !!w.an && b.dataset.farbe === w.licht);
				});
			}
			if ('kelvin' in w && t.classList.contains('gv-blatt')) {
				t.querySelector('.gv-kwert').textContent = w.kelvin ? w.kelvin + ' K' : '';
				if (w.kelvin) { t.querySelector('.gv-weiss').value = w.kelvin; }
				var punkt = t.querySelector('.gv-feld i');
				punkt.hidden = !!w.kelvin || !w.licht;
				if (!punkt.hidden) {
					var f = ort(w.licht);
					punkt.style.left = f[0] * 100 + '%';
					punkt.style.top = f[1] * 100 + '%';
				}
				if (w.licht) { t.querySelector('[data-tut=farbe]').value = w.licht; }
			}
			if ('text' in w) { t.querySelector('.gv-stand').textContent = w.text; }
			if ('hinweis' in w && t.querySelector('.gv-hinweis')) { t.querySelector('.gv-hinweis').textContent = w.hinweis; }
			t.querySelectorAll('.gv-szene').forEach(function (b) {
				if ('szene' in w || 'licht' in w) { b.classList.toggle('gv-gewaehlt', b.dataset.szene === w.szene); }
			});
		});
	}

	function stand(d) {
		var jetzt = Date.now();
		d.leuchten.forEach(function (l) {
			var x = leuchten[l.nr];
			/* Eine Messung von vor dem letzten Befehl zeigt noch den alten
			 * Zustand - dann gilt, was hier eingestellt wurde. */
			if (!x || x.offen || (x.befehl && l.ok && jetzt - (l.alter + 1) * 1000 < x.befehl)) { return; }
			/* Eine Szene meldet die Leuchte nicht; ihr Name bleibt, bis etwas anderes geschaltet wird. */
			if (x.szene && l.ok && l.an) {
				zeige(l.nr, { ok: l.ok, an: l.an, hell: l.hell, hinweis: l.hinweis });
				return;
			}
			zeige(l.nr, l);
		});
		var e = document.querySelector('.gv-l-erreichbar'), s = document.querySelector('.gv-l-stand');
		if (e) {
			e.querySelector('strong').textContent = d.t_erreichbar;
			e.querySelector('i').className = 'gv-punkt' + (d.erreichbar < d.anzahl ? ' gv-warn' : '');
		}
		if (s) { s.textContent = d.t_stand; }
	}

	/* ---- Verbindung ---- */
	function lies(antwort) {
		if (!antwort.ok) { throw new Error(antwort.status); }
		return antwort.json();
	}
	function sende(tut, felder) {
		var d = new URLSearchParams(felder);
		d.set('leuchte', tut);
		d.set('json', '1');
		d.set('fmt', fmt);
		offen++;
		schlange = schlange.then(function () {
			return fetch('index.php', { method: 'POST', body: d, credentials: 'same-origin' }).then(lies);
		}).then(function (a) {
			offen--;
			if (a.ok !== 1 && a.meldung) { melde(a.meldung); }
			stand(a);
			return a;
		}, function () {
			offen--;
			melde(texte.abruf);
		});
		return schlange;
	}
	/* Kurz nach dem letzten Befehl nachsehen, was die Leuchten melden. */
	function pruefeGleich() {
		clearTimeout(abruf);
		abruf = setTimeout(function () { if (offen) { pruefeGleich(); } else { sende('abruf', { test_geraet: 1 }); } }, 1500);
	}
	function befehl(nr, tut, felder, sofort) {
		var x = leuchten[nr], aus = x.teile[0].dataset.an !== '1';
		x.offen++;
		x.szene = tut === 'szene';
		if (sofort.an && !sofort.text) { sofort.text = x.textAn || texte.farbe; }
		if (sofort.an && !x.szene) { x.textAn = sofort.text; }
		if (aus && tut !== 'ein' && tut !== 'aus') { sende('ein', { test_geraet: nr }); }
		zeige(nr, sofort);
		felder.test_geraet = nr;
		sende(tut, felder).then(function () { x.offen--; x.befehl = Date.now(); });
		pruefeGleich();
	}
	function setzeFarbe(nr, hex) {
		befehl(nr, 'farbe', { test_hex: hex.slice(1) }, { an: 1, licht: hex, kelvin: 0, text: texte.farbe });
	}

	/* ---- Farbfeld: waagrecht der Farbton, nach unten zu Weiss ---- */
	function hexAus(x, y) {
		var h = x * 6, s = 1 - y;
		return '#' + [5, 3, 1].map(function (n) {
			var k = (n + h) % 6;
			return Math.round(255 * (1 - s * Math.max(0, Math.min(k, 4 - k, 1)))).toString(16).padStart(2, '0');
		}).join('');
	}
	function ort(hex) {
		var n = parseInt(hex.slice(1), 16), r = n >> 16, g = n >> 8 & 255, b = n & 255;
		var v = Math.max(r, g, b), c = v - Math.min(r, g, b), h = 0;
		if (c) { h = v === r ? (g - b) / c : v === g ? 2 + (b - r) / c : 4 + (r - g) / c; }
		return [((h + 6) % 6) / 6, v ? 1 - c / v : 1];
	}
	document.querySelectorAll('.gv-feld').forEach(function (feld) {
		var punkt = feld.querySelector('i'), nr = feld.closest('.gv-blatt').dataset.nr, zieht = false, hex = '';
		function hin(e) {
			var r = feld.getBoundingClientRect();
			var x = Math.max(0, Math.min(0.999, (e.clientX - r.left) / r.width));
			var y = Math.max(0, Math.min(1, (e.clientY - r.top) / r.height));
			hex = hexAus(x, y);
			punkt.hidden = false;
			punkt.style.left = x * 100 + '%';
			punkt.style.top = y * 100 + '%';
			leuchten[nr].teile.forEach(function (t) { t.style.setProperty('--licht', hex); });
		}
		feld.addEventListener('pointerdown', function (e) { zieht = true; feld.setPointerCapture(e.pointerId); hin(e); });
		feld.addEventListener('pointermove', function (e) { if (zieht) { hin(e); } });
		feld.addEventListener('pointerup', function () { if (zieht) { zieht = false; setzeFarbe(nr, hex); } });
		feld.addEventListener('pointercancel', function () { zieht = false; });
	});

	/* ---- Bedienung ---- */
	document.addEventListener('submit', function (e) {
		var karte = e.target.closest('.gv-karte'), knopf = e.submitter;
		if (e.target.matches('.gv-alle-aus')) {
			e.preventDefault();
			Object.keys(leuchten).forEach(function (nr) {
				leuchten[nr].befehl = Date.now();
				leuchten[nr].szene = false;
				zeige(nr, { an: 0, text: texte.aus });
			});
			sende('alle_aus', {});
			pruefeGleich();
		} else if (karte && knopf) {
			e.preventDefault();
			if (knopf.value === 'abruf') {
				knopf.disabled = true;
				sende('abruf', { test_geraet: karte.dataset.nr }).then(function () { knopf.disabled = false; });
			} else {
				schalte(karte);
			}
		}
	});
	function schalte(t) {
		var an = t.dataset.an === '1' ? 0 : 1;
		befehl(t.dataset.nr, an ? 'ein' : 'aus', {}, an ? { an: 1 } : { an: 0, text: texte.aus });
	}
	document.addEventListener('click', function (e) {
		var b = e.target.closest('button'), t = e.target.closest('.gv-karte, .gv-blatt');
		if (e.target.matches('dialog.gv-blatt')) { e.target.close(); return; }
		if (!b || !t || b.type === 'submit') { return; }
		if (b.dataset.oeffne) { document.getElementById(b.dataset.oeffne).showModal(); }
		else if (b.matches('.gv-zu')) { t.close(); }
		else if (b.matches('.gv-schalter')) { schalte(t); }
		else if (b.dataset.farbe) { setzeFarbe(t.dataset.nr, b.dataset.farbe); }
		else if (b.dataset.szene) {
			befehl(t.dataset.nr, 'szene', { test_szene: b.dataset.szene },
				{ an: 1, szene: b.dataset.szene, text: texte.szene.replace('%s', b.querySelector('span').textContent) });
		}
	});
	document.addEventListener('input', function (e) {
		var t = e.target.closest('.gv-karte, .gv-blatt');
		if (!t) { return; }
		if (e.target.dataset.tut === 'hell') {
			t.style.setProperty('--wert', e.target.value);
			t.querySelector('.gv-regler span').textContent = e.target.value + ' %';
		} else if (e.target.dataset.tut === 'kelvin') {
			t.querySelector('.gv-kwert').textContent = e.target.value + ' K';
		}
	});
	document.addEventListener('change', function (e) {
		var t = e.target.closest('.gv-karte, .gv-blatt'), w = e.target.value;
		if (!t) { return; }
		if (e.target.dataset.tut === 'hell') {
			befehl(t.dataset.nr, 'hell', { test_hell: w }, { an: 1, hell: +w });
		} else if (e.target.dataset.tut === 'kelvin') {
			befehl(t.dataset.nr, 'kelvin', { test_kelvin: w },
				{ an: 1, kelvin: +w, licht: mische(e.target), text: texte.weiss.replace('%d', w) });
		} else if (e.target.dataset.tut === 'farbe') {
			setzeFarbe(t.dataset.nr, w);
		}
	});
	/* Die Anzeigefarbe zwischen den drei Stuetzstellen des Weiss-Reglers. */
	function mische(regler) {
		var a = (regler.value - regler.min) / (regler.max - regler.min) * 2, i = Math.min(1, Math.floor(a));
		var s = getComputedStyle(regler), f = [i, i + 1].map(function (k) { return parseInt(s.getPropertyValue('--k' + k).trim().slice(1), 16); });
		return '#' + [16, 8, 0].map(function (v) {
			var von = f[0] >> v & 255, bis = f[1] >> v & 255;
			return Math.round(von + (bis - von) * (a - i)).toString(16).padStart(2, '0');
		}).join('');
	}

	/* ---- Aktuell halten, solange der Reiter zu sehen ist ---- */
	function hole() {
		return fetch('index.php?leuchten=json', { credentials: 'same-origin' }).then(lies).then(stand);
	}
	function auffrischen() {
		if (!document.hidden && !offen && liste.offsetParent) { hole().catch(function () {}); }
	}
	auffrischen();
	setInterval(auffrischen, 10000);
	document.querySelectorAll('.sm-tab[data-ziel="tab-leuchten"]').forEach(function (r) { r.addEventListener('click', auffrischen); });
})();
