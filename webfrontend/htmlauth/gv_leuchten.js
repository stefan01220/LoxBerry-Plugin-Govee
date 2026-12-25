/* Reiter "Leuchten": schaltet ohne Neuladen und haelt die Karten aktuell. */
(function () {
	'use strict';

	/* ---- Segmenttext "1-3:ff0000,7:00ff00" aus den Farben je Pixel ('' = nicht bemalt, 000000 = aus) und zurueck.
	 * null = mehr als 20 Abschnitte bzw. nicht lesbar. ---- */
	function musterText(n, maske, farben) {
		var grenze = maske ? Math.min(n, 16) : n, c = [], teile = [], i, von;
		for (i = 0; i < grenze; i++) { c.push(farben[i] || ''); }
		if (!maske && c.some(function (f) { return f && f !== '000000'; })) {
			c = c.map(function (f) { return f === '000000' ? '' : f; });   // Graffiti: was fehlt, ist ohnehin aus
		}
		for (i = 0; i < grenze; i++) {
			if (!c[i]) { continue; }
			von = i;
			while (i + 1 < grenze && c[i + 1] === c[von]) { i++; }
			teile.push((von === i ? von + 1 : (von + 1) + '-' + (i + 1)) + ':' + c[von]);
		}
		return teile.length > 20 ? null : teile.join(',');
	}
	function musterLesen(n, text) {
		var farben = new Array(n).fill(''), teile = text.replace(/ /g, '').split(','), i, k, m, von, bis;
		if (teile.length > 20) { return null; }
		for (i = 0; i < teile.length; i++) {
			if (teile[i] === '') { continue; }
			m = /^([0-9]{1,3})(?:-([0-9]{1,3}))?:([0-9a-f]{6})$/i.exec(teile[i]);
			von = m && +m[1];
			bis = m && (m[2] === undefined ? von : +m[2]);
			if (!m || von < 1 || bis < von || bis > n) { return null; }
			for (k = von; k <= bis; k++) { farben[k - 1] = m[3].toLowerCase(); }
		}
		return farben;
	}
	document.querySelectorAll('.gv-probe').forEach(function (p) {
		var d = JSON.parse(p.dataset.probe), fehl = 0;
		d.faelle.forEach(function (f) {
			var t = musterText(f[0], !!f[1], f[2]), z = t ? musterLesen(f[0], t) : null;
			if (t !== f[3] || (t && (!z || musterText(f[0], !!f[1], z) !== t))) { fehl++; }
		});
		p.className = fehl ? 'sm-aus' : 'sm-an';
		p.removeAttribute('style');
		p.textContent = fehl ? '\u2718' : '\u2714';
		p.closest('tr').lastElementChild.textContent = fehl ? d.fehl.replace('{n}', fehl).replace('{m}', d.faelle.length) : d.ok;
	});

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
				t.querySelectorAll('.gv-tupfer[data-farbe]').forEach(function (b) {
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
			if (w.muster) { bemale(t, w.muster, w.maske); }
			var v = t.querySelector('.gv-verlauf');
			if (v && 'verlauf' in w && v.dataset.stand !== w.verlauf) { v.innerHTML = v.dataset.stand = w.verlauf; }
			if ('hinweis' in w && t.querySelector('.gv-hinweis')) { t.querySelector('.gv-hinweis').textContent = w.hinweis; }
			t.querySelectorAll('.gv-szene').forEach(function (b) {
				if ('szene' in w || 'licht' in w) { b.classList.toggle('gv-gewaehlt', b.dataset.szene === w.szene); }
			});
		});
	}

	/* Ein Muster auf das Bild legen; was die Bitmaske nicht nennt, behaelt an der Leuchte seine Farbe. */
	function bemale(t, farben, maske) {
		farben.forEach(function (f, i) {
			if (f && f !== '000000') { t.style.setProperty('--seg-' + i, '#' + f); }
			else if (f || !maske) { t.style.setProperty('--seg-' + i, 'transparent'); }
			else { t.style.removeProperty('--seg-' + i); }
		});
		t.classList.add('gv-muster');
	}
	function entmale(t) {
		for (var i = 0; t.style.getPropertyValue('--seg-' + i) !== '' || i < 200; i++) { t.style.removeProperty('--seg-' + i); }
		t.classList.remove('gv-muster');
	}

	function sperre(d) {
		var zu = !(d.laeuft && d.frei), g = document.querySelector('.gv-l-gesperrt'), a = document.querySelector('.gv-alle-aus');
		g.hidden = !!d.frei;
		a.hidden = zu;
		a.querySelector('button').disabled = zu;
		document.querySelectorAll('.gv-karte, .gv-blatt').forEach(function (t) {
			t.querySelectorAll('.gv-schalter, [data-tut], .gv-tupfer, .gv-mehr, .gv-szene, .gv-studio input, .gv-verfahren, .gv-bewegung, .gv-balkenfarbe').forEach(function (b) {
				b.disabled = zu || b.dataset.fest === '1';
			});
			t.querySelectorAll('.gv-feld, .gv-maler').forEach(function (f) { f.classList.toggle('gv-gesperrt', zu); });
		});
		document.dispatchEvent(new CustomEvent('gv-sperre', { detail: zu }));
	}

	function stand(d) {
		var jetzt = Date.now();
		sperre(d);
		d.leuchten.forEach(function (l) {
			var x = leuchten[l.nr];
			/* Eine Messung von vor dem letzten Befehl zeigt noch den alten
			 * Zustand - dann gilt, was hier eingestellt wurde. */
			if (!x || x.offen || (x.befehl && l.ok && jetzt - (l.alter + 1) * 1000 < x.befehl)) { return; }
			/* Eine Szene meldet die Leuchte nicht; ihr Name bleibt, bis etwas anderes geschaltet wird. */
			if ((x.szene || x.muster) && l.ok && l.an) {
				zeige(l.nr, { ok: l.ok, an: l.an, hell: l.hell, hinweis: l.hinweis, verlauf: l.verlauf });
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
		if (sofort.muster) {
			x.muster = sofort.muster;
			x.maske = !!sofort.maske;
		} else if (x.muster && tut !== 'ein' && tut !== 'aus' && tut !== 'hell') {
			x.muster = null;
			x.teile.forEach(entmale);
		}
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
		var pinsel = 'pinselfeld' in feld.dataset;
		function hin(e) {
			var r = feld.getBoundingClientRect();
			var x = Math.max(0, Math.min(0.999, (e.clientX - r.left) / r.width));
			var y = Math.max(0, Math.min(1, (e.clientY - r.top) / r.height));
			hex = hexAus(x, y);
			punkt.hidden = false;
			punkt.style.left = x * 100 + '%';
			punkt.style.top = y * 100 + '%';
			if (pinsel) { feld.dispatchEvent(new CustomEvent('gv-pinsel', { bubbles: true, detail: hex.slice(1) })); }
			else { leuchten[nr].teile.forEach(function (t) { t.style.setProperty('--licht', hex); }); }
		}
		feld.addEventListener('pointerdown', function (e) { zieht = true; feld.setPointerCapture(e.pointerId); hin(e); });
		feld.addEventListener('pointermove', function (e) { if (zieht) { hin(e); } });
		feld.addEventListener('pointerup', function () { if (zieht) { zieht = false; if (!pinsel) { setzeFarbe(nr, hex); } } });
		feld.addEventListener('pointercancel', function () { zieht = false; });
	});

	/* ---- Prozentbalken und Segmente malen ---- */
	function kopiere(text, fertig) {
		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(text).then(fertig);
			return;
		}
		var f = document.createElement('textarea'), wo = document.querySelector('dialog[open]') || document.body;
		f.value = text;
		wo.appendChild(f);
		f.select();
		try { if (document.execCommand('copy')) { fertig(); } } catch (e) {}
		f.remove();
	}
	/* Beim Schliessen und nach dem Verwerfen zeigt das Bild wieder, was zuletzt gesendet wurde. */
	function zurueck(blatt) {
		var x = leuchten[blatt.dataset.nr];
		blatt.classList.remove('gv-vorschau');
		if (x.muster) { bemale(blatt, x.muster, x.maske); } else { entmale(blatt); }
	}
	function vorschau(blatt, farben, maske) {
		blatt.classList.add('gv-vorschau');
		bemale(blatt, farben, maske);
	}
	document.querySelectorAll('.gv-blatt').forEach(function (blatt) {
		blatt.addEventListener('close', function () { zurueck(blatt); });
	});

	document.querySelectorAll('.gv-studio').forEach(function (s) {
		var blatt = s.closest('.gv-blatt'), nr = blatt.dataset.nr, n = +s.dataset.pixel, zu = false;
		var maler = s.querySelector('.gv-maler'), zellen = maler.querySelectorAll('i'), feld = s.querySelector('.gv-mustertext');
		var verfahren = s.querySelector('.gv-verfahren'), bewegung = s.querySelector('.gv-bewegung'), weg = s.querySelector('.gv-weg-wahl');
		var hinweis = s.querySelector('.gv-musterhinweis'), senden = s.querySelector('[data-senden]'), kopie = s.querySelector('[data-kopieren]');
		var auswahl = s.querySelector('.gv-pinsel'), flaeche = s.querySelector('.gv-feld'), kopieText = kopie.textContent;
		var farben = new Array(n).fill(''), pinsel = '', letzte = -1, text = '';

		function maske() { return verfahren.value === 'maske'; }
		function nimm(hex) {
			pinsel = hex;
			if (hex !== '000000') { auswahl.value = '#' + hex; }
			flaeche.style.setProperty('--licht', '#' + hex);
			s.querySelectorAll('[data-pinsel]').forEach(function (b) {
				b.classList.toggle('gv-gewaehlt', b.dataset.pinsel === hex);
				b.setAttribute('aria-pressed', b.dataset.pinsel === hex);
			});
		}
		function zeichne(ausText) {
			var m = maske(), http = weg.value === 'http', viele;
			zellen.forEach(function (z, i) {
				z.style.setProperty('--c', farben[i] ? '#' + farben[i] : 'transparent');
				z.classList.toggle('gv-z-aus', farben[i] === '000000');
				z.classList.toggle('gv-z-zu', m && i > 15);
			});
			if (!ausText) { text = musterText(n, m, farben); }
			viele = text === null;
			if (!ausText && !viele) { feld.value = text; }
			var nurHttp = m || bewegung.value !== '9';
			hinweis.textContent = viele ? texte.mViele : text === false ? texte.mForm.replace('{n}', n)
				: text === '' ? texte.mLeer : nurHttp && !http ? texte.mMqtt : '';
			hinweis.classList.toggle('gv-z-fehler', viele || text === false);
			senden.disabled = zu || !text;
			kopie.disabled = !text || (nurHttp && !http);
			kopie.textContent = kopieText;
			if (text) { vorschau(blatt, farben, m); } else { zurueck(blatt); }
		}
		function male(i) {
			if (i < 0 || i >= n || (maske() && i > 15) || farben[i] === pinsel) { return false; }
			farben[i] = pinsel;
			return true;
		}
		function unter(e) {
			var z = document.elementFromPoint(e.clientX, e.clientY);
			return z && z.parentNode === maler ? +z.dataset.i : -1;
		}
		/* Bei schneller Bewegung ueberspringt der Zeiger Felder; innerhalb einer Reihe werden sie nachgezogen. */
		function strich(i) {
			var neu = false, sp = Math.min(20, n), k;
			if (i < 0) { letzte = -1; return; }
			if (letzte >= 0 && Math.floor(letzte / sp) === Math.floor(i / sp)) {
				for (k = Math.min(letzte, i); k <= Math.max(letzte, i); k++) { neu = male(k) || neu; }
			} else {
				neu = male(i);
			}
			letzte = i;
			if (neu) { zeichne(); }
		}
		maler.addEventListener('pointerdown', function (e) {
			if (zu) { return; }
			e.preventDefault();
			maler.setPointerCapture(e.pointerId);
			letzte = -1;
			strich(unter(e));
		});
		maler.addEventListener('pointermove', function (e) { if (maler.hasPointerCapture(e.pointerId)) { strich(unter(e)); } });
		s.addEventListener('gv-pinsel', function (e) { nimm(e.detail); });
		auswahl.addEventListener('input', function () { nimm(auswahl.value.slice(1).toLowerCase()); });
		feld.addEventListener('input', function () {
			var g = musterLesen(n, feld.value), m = maske();
			text = feld.value.replace(/ /g, '');
			if (g === null || (m && g.some(function (f, i) { return f && i > 15; }))) { text = false; } else { farben = g; if (!g.some(Boolean)) { text = ''; } }
			zeichne(true);
		});
		[verfahren, bewegung, weg].forEach(function (w) { w.addEventListener('change', function () { zeichne(); }); });
		document.addEventListener('gv-sperre', function (e) {
			if (zu !== e.detail) { zu = e.detail; senden.disabled = zu || !text; }
		});
		s.addEventListener('click', function (e) {
			var b = e.target.closest('button');
			if (!b) { return; }
			if (b.dataset.pinsel) { nimm(b.dataset.pinsel); }
			else if (b.dataset.leeren) { farben = new Array(n).fill(''); zeichne(); }
			else if (b.dataset.senden && text) {
				blatt.classList.remove('gv-vorschau');
				befehl(nr, 'segment', { test_segmente: text, test_verfahren: verfahren.value, test_bewegung: bewegung.value },
					{ an: 1, muster: farben.slice(), maske: maske(), text: texte.muster });
			} else if (b.dataset.kopieren && text) {
				kopiere(weg.value === 'http'
					? texte.adresse + '&aktion=segment&geraet=' + nr + '&segmente=' + text + '&verfahren=' + verfahren.value + (maske() ? '' : '&bewegung=' + bewegung.value)
					: 'publish ' + texte.thema + '/befehl/geraet' + nr + '/segment ' + text,
				function () { kopie.textContent = texte.kopiert; });
			}
		});
		nimm(auswahl.value.slice(1));
		zeichne();
	});

	document.querySelectorAll('.gv-studio-balken').forEach(function (s) {
		var blatt = s.closest('.gv-blatt'), n = +blatt.querySelector('.gv-studio').dataset.pixel;
		var regler = s.querySelector('[data-tut=balken]'), farbe = s.querySelector('.gv-balkenfarbe'), kasten = s.querySelector('.gv-balken');
		function bild() {
			var bis = Math.round(regler.value / 100 * n), hex = farbe.value.slice(1);
			return new Array(n).fill('').map(function (f, i) { return i < bis ? hex : ''; });
		}
		function zeigeBalken() {
			kasten.style.setProperty('--wert', regler.value);
			kasten.style.setProperty('--licht', farbe.value);
			kasten.querySelector('span').textContent = regler.value + ' %';
			vorschau(blatt, bild(), false);
		}
		function sendeBalken() {
			zeigeBalken();
			blatt.classList.remove('gv-vorschau');
			befehl(blatt.dataset.nr, 'balken', { test_balken: regler.value, test_balkenfarbe: farbe.value.slice(1) },
				{ an: 1, muster: bild(), text: texte.balken.replace('{n}', regler.value) });
		}
		regler.addEventListener('input', zeigeBalken);
		farbe.addEventListener('input', zeigeBalken);
		regler.addEventListener('change', sendeBalken);
		farbe.addEventListener('change', sendeBalken);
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
				{ an: 1, szene: b.dataset.szene, text: texte.szene.replace('{n}', b.querySelector('span').textContent) });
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
		var a = (regler.value - regler.min) / Math.max(1, regler.max - regler.min) * 2, i = Math.min(1, Math.floor(a));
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
