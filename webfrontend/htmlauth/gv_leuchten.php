<?php
/**
 * Der Reiter "Leuchten": je Leuchte eine Karte mit Ein/Aus, Helligkeit, Farbe
 * und Szenen. Stil und Verhalten stehen daneben in gv_leuchten.css und
 * gv_leuchten.js.
 *
 * Geschaltet wird ueber gv_test_aktion() - dieselbe Pruefung und derselbe Weg
 * in die Warteschlange wie im Reiter Test, hier steht keine zweite Fassung.
 * Ohne JavaScript bleiben Ein/Aus, "Alle ausschalten" und "Erneut abfragen"
 * bedienbar: das sind gewoehnliche Formulare.
 */

/** Farbtemperatur als RRGGBB, fuer die Anzeige (Naeherung nach Tanner Helland). */
function gv_l_kelvin_hex($k)
{
    $t = max(1000, min(12000, (int) $k)) / 100;
    $r = $t <= 66 ? 255 : 329.698727446 * pow($t - 60, -0.1332047592);
    $g = $t <= 66 ? 99.4708025861 * log($t) - 161.1195681661 : 288.1221695283 * pow($t - 60, -0.0755148492);
    $b = $t >= 66 ? 255 : ($t <= 19 ? 0 : 138.5177312231 * log($t - 10) - 305.0447927307);
    $z = function ($x) { return (int) max(0, min(255, round($x))); };
    return sprintf('%02x%02x%02x', $z($r), $z($g), $z($b));
}

/** Schriftfarbe, die auf der Farbe lesbar ist. */
function gv_l_schrift($hex)
{
    $h = 0.299 * hexdec(substr($hex, 0, 2)) + 0.587 * hexdec(substr($hex, 2, 2)) + 0.114 * hexdec(substr($hex, 4, 2));
    return $h > 140 ? '#171b26' : '#ffffff';
}

/** "45 Minuten" aus Sekunden. */
function gv_l_dauer($sek)
{
    $d = gv_dauer($sek);
    return $d[0] . ' ' . $d[1];
}

/**
 * Alles, was der Reiter zeigt: die eingerichteten Leuchten mit ihren letzten
 * Werten. EINE Quelle fuer das ausgelieferte HTML und die Antwort an das
 * Skript.
 */
function gv_l_stand()
{
    $cfg = gv_config();
    $werte = gv_werte();
    $laeuft = gv_dienst_laeuft() ? 1 : 0;
    $liste = array();
    $erreichbar = 0;
    foreach (gv_geraete() as $nr => $g) {
        $w = isset($werte[$nr]) ? $werte[$nr] : array();
        $an = isset($w['an']) ? (int) $w['an'] : null;
        $hell = isset($w['hell']) ? max(0, min(100, (int) $w['hell'])) : null;
        $kelvin = !empty($w['kelvin']) ? (int) $w['kelvin'] : 0;
        $hex = !empty($w['hex']) ? strtolower((string) $w['hex']) : '';
        $alter = isset($w['alter']) ? (int) $w['alter'] : -1;
        $ok = !empty($w['ok']) ? 1 : 0;
        $erreichbar += $ok;
        /* Meldet die Leuchte eine Farbtemperatur, leuchtet sie weiss; die
         * Farbe daneben ist dann 000000 oder ein alter Wert. */
        if ($kelvin > 0) {
            $licht = gv_l_kelvin_hex($kelvin);
        } elseif (preg_match('/^[0-9a-f]{6}\z/', $hex) && $hex !== '000000') {
            $licht = $hex;
        } else {
            $licht = 'ffd9a8';
        }
        $text_an = $kelvin > 0 ? sprintf(gv_t('LEUCHTEN.WEISS_K'), $kelvin) : gv_t('LEUCHTEN.FARBE');
        if ($an === null) {
            $text = gv_t('LEUCHTEN.UNBEKANNT');
        } elseif (!$an) {
            $text = gv_t('LEUCHTEN.AUS');
        } else {
            $text = $text_an;
        }
        $hinweis = '';
        if (!$ok) {
            if (!$laeuft) {
                $hinweis = gv_t('LEUCHTEN.H_DIENST');
            } elseif ($alter < 0) {
                $hinweis = gv_t('LEUCHTEN.H_NIE');
            } else {
                $hinweis = sprintf(gv_t('LEUCHTEN.H_WEG'), gv_l_dauer($alter));
            }
            $text = gv_t($laeuft ? 'LEUCHTEN.WEG' : 'LEUCHTEN.UNBEKANNT');
        }
        $liste[] = array(
            'nr' => (int) $nr, 'name' => $g['name'], 'sku' => strtoupper($g['sku']), 'art' => $g['art'],
            'kmin' => $g['kmin'], 'kmax' => max($g['kmin'] + 1, $g['kmax']),
            'ok' => $ok, 'an' => $an, 'hell' => $hell === null ? 100 : $hell, 'kelvin' => $kelvin,
            'licht' => '#' . $licht, 'schrift' => gv_l_schrift($licht),
            'text' => $text, 'text_an' => $text_an, 'hinweis' => $hinweis, 'alter' => $alter,
        );
    }
    $alter = gv_alter();
    return array(
        'laeuft' => $laeuft,
        'frei' => !empty($cfg['steuerung_ein']) ? 1 : 0,
        'erreichbar' => $erreichbar,
        'anzahl' => count($liste),
        't_erreichbar' => sprintf(gv_t('LEUCHTEN.ERREICHBAR'), $erreichbar, count($liste)),
        't_stand' => $alter < 0 ? gv_t('LEUCHTEN.KEIN_STAND') : sprintf(gv_t('LEUCHTEN.STAND'), gv_l_dauer($alter)),
        'leuchten' => $liste,
    );
}

/** Eine Aktion des Reiters. Rueckgabe wie gv_test_aktion(): array(stand, Meldung). */
function gv_l_aktion($aktion)
{
    if ($aktion === 'alle_aus') {
        return gv_test_absetzen(array('aktion' => 'aus', 'geraet' => 'alle'));
    }
    if (!in_array($aktion, array('ein', 'aus', 'hell', 'kelvin', 'farbe', 'szene', 'abruf'), true)) {
        return array(0, gv_t('TEST.M_UNBEKANNT'));
    }
    return gv_test_aktion($aktion);
}

/** Antwort an gv_leuchten.js, beendet die Anfrage. */
function gv_l_json($ok, $meldung)
{
    while (ob_get_level() > 0) { @ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(array('ok' => (int) $ok, 'meldung' => (string) $meldung) + gv_l_stand(),
        JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/** Die Szenen, die zum Modell passen: Katalog und eigene (eigene ohne SKU gelten fuer alle). */
function gv_l_szenen($l, $cfg)
{
    $out = array();
    if ($l['art'] !== 'lan') {
        return $out;
    }
    foreach (gv_szenen_alle($cfg) as $s => $sz) {
        $sku = strtoupper(trim($sz['sku']));
        if (($sku !== '' && $sku === $l['sku']) || ($sku === '' && !empty($sz['eigen']))) {
            $out[$s] = array('name' => gv_szene_name($sz),
                             'bild' => empty($sz['eigen']) ? preg_replace('/^[a-z0-9]+_/', '', $s) : 'eigen');
        }
    }
    return $out;
}

/**
 * Das Bild ueber der Karte: eine Lichterkette, bei allen anderen Modellen ein
 * Leuchtband. Gezeichnet wird mit den CSS-Variablen der Karte (--licht,
 * --staerke) - aendert das Skript sie, aendert sich das Bild mit.
 */
function gv_l_bild($l, $kennung, $n = 11, $w = 400, $h = 148)
{
    $verlauf = '<svg viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="xMidYMid slice" aria-hidden="true">'
        . '<defs><radialGradient id="' . $kennung . '"><stop class="gv-s0" offset="0"/><stop class="gv-s1" offset=".35"/>'
        . '<stop class="gv-s2" offset="1"/></radialGradient></defs>';
    if (!preg_match('/^H(70|68)/', $l['sku'])) {
        return $verlauf . sprintf('<ellipse class="gv-schein" cx="%1$.1F" cy="%2$.1F" rx="%3$.1F" ry="%4$.1F" fill="url(#%5$s)"/>'
            . '<rect class="gv-birne" x="%6$.1F" y="%7$.1F" width="%8$.1F" height="%9$.1F" rx="%10$.1F"/>'
            . '<rect class="gv-kern" x="%6$.1F" y="%11$.1F" width="%8$.1F" height="%12$.1F" rx="%10$.1F"/></svg>',
            $w / 2, $h * 0.5, $w * 0.5, $h * 0.62, $kennung,
            $w * 0.14, $h * 0.46, $w * 0.72, $h * 0.08, $h * 0.04, $h * 0.485, $h * 0.03);
    }
    $y = function ($x) use ($w, $h) {
        return $h * 0.26 + sin($x / $w * M_PI * 2 - 0.4) * $h * 0.055 - pow(($x / $w - 0.5) * 2, 2) * $h * 0.06;
    };
    $kabel = '';
    for ($x = -10; $x <= $w + 10; $x += 10) {
        $kabel .= ($kabel === '' ? 'M' : 'L') . sprintf('%d %.1F', $x, $y($x));
    }
    $scheine = '';
    $birnen = '';
    $r = $h * 0.052;
    for ($i = 0; $i < $n; $i++) {
        $x = ($i + 0.5) * $w / $n;
        $oben = $y($x);
        $unten = $oben + $h * (0.13 + 0.13 * (($i * 7) % 3));
        $scheine .= sprintf('<circle class="gv-schein" cx="%.1F" cy="%.1F" r="%.1F" fill="url(#%s)"/>', $x, $unten, $h * 0.3, $kennung);
        $birnen .= sprintf('<path class="gv-draht" d="M%1$.1F %2$.1FV%3$.1F"/><rect class="gv-fassung" x="%4$.1F" y="%5$.1F" width="5.2" height="6" rx="1"/>'
            . '<circle class="gv-birne" cx="%1$.1F" cy="%6$.1F" r="%7$.1F"/><circle class="gv-kern" cx="%1$.1F" cy="%6$.1F" r="%8$.1F"/>',
            $x, $oben, $unten - $r, $x - 2.6, $unten - $r - 5, $unten, $r, $r * 0.55);
    }
    return $verlauf . $scheine . '<path class="gv-kabel" d="' . $kabel . '"/>' . $birnen . '</svg>';
}

/** Klasse und Farben einer Karte. */
function gv_l_rahmen($l)
{
    return 'class="gv-karte ' . (!$l['ok'] ? 'gv-weg' : ($l['an'] ? 'gv-an' : 'gv-ist-aus')) . '"'
        . ' style="--licht:' . gv_e($l['licht']) . ';--schrift:' . gv_e($l['schrift'])
        . ';--wert:' . (int) $l['hell'] . ';--staerke:' . sprintf('%.2F', 0.35 + 0.65 * $l['hell'] / 100) . '"';
}

/** Der Bereich "Leuchten" ohne seinen Rahmen <div class="sm-seite">. */
function gv_l_seite($gv_fmt, $gv_cfg)
{
    $gv_st = gv_l_stand();
    $gv_schnell = array('ffb46b' => 'WARMWEISS', 'fff1e5' => 'NEUTRALWEISS', 'ff3b30' => 'ROT',
                        'ff4fa0' => 'PINK', '2f8cff' => 'BLAU', '21c35b' => 'GRUEN');
    $gv_strom = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v8M6.5 6.8a8 8 0 1 0 11 0"/></svg>';
    $gv_zu = $gv_st['laeuft'] && $gv_st['frei'] ? '' : ' disabled';
?>
<?php if (!$gv_st['leuchten']) { ?>
<div class="gv-leer">
  <b><?= gv_e(gv_t('LEUCHTEN.LEER_T')) ?></b>
  <p><?= gv_e(gv_t('LEUCHTEN.LEER')) ?></p>
<?php if ($gv_st['laeuft']) { ?>
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <input data-role="none" type="hidden" name="fmt" value="<?= gv_e($gv_fmt) ?>">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="suche"><?= gv_e(gv_t('TEST.K_SUCHE')) ?></button>
  </form>
<?php } ?>
  <a href="index.php?form=settings"><?= gv_e(gv_t('LEUCHTEN.K_EINRICHTEN')) ?></a>
</div>
<?php return; } ?>
<?php if (!$gv_st['frei']) { ?>
<div class="sm-warnung"><?= gv_e(gv_t('LEUCHTEN.GESPERRT')) ?>
  <a href="index.php?form=settings#steuerung"><?= gv_e(gv_t('LEUCHTEN.K_ERLAUBEN')) ?></a></div>
<?php } ?>
<div class="sm-legende">
<span><i class="sm-punkt sm-b-lesen"></i> <?= gv_t('LEGENDE.LESEN') ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?= gv_t('LEGENDE.AKTION') ?></span>
</div>
<div class="gv-lage">
  <span class="gv-l-erreichbar"><i class="gv-punkt<?= $gv_st['erreichbar'] < $gv_st['anzahl'] ? ' gv-warn' : '' ?>"></i><strong><?= gv_e($gv_st['t_erreichbar']) ?></strong></span>
  <span class="gv-l-stand"><?= gv_e($gv_st['t_stand']) ?></span>
<?php if ($gv_zu === '') { ?>
  <form class="gv-alle-aus" action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-leuchten">
    <input data-role="none" type="hidden" name="fmt" value="<?= gv_e($gv_fmt) ?>">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="leuchte" value="alle_aus"><?= gv_e(gv_t('LEUCHTEN.K_ALLE_AUS')) ?></button>
  </form>
<?php } ?>
</div>
<div class="gv-liste" data-abruf="<?= gv_e(gv_t('LEUCHTEN.FEHLER_NETZ')) ?>" data-szene="<?= gv_e(gv_t('LEUCHTEN.SZENE')) ?>"
     data-aus="<?= gv_e(gv_t('LEUCHTEN.AUS')) ?>" data-weiss="<?= gv_e(gv_t('LEUCHTEN.WEISS_K')) ?>" data-farbe="<?= gv_e(gv_t('LEUCHTEN.FARBE')) ?>"
     data-ein="<?= gv_e(gv_t('LEUCHTEN.K_EIN')) ?>" data-ausschalten="<?= gv_e(gv_t('LEUCHTEN.K_AUS')) ?>">
<?php foreach ($gv_st['leuchten'] as $gv_l) { $gv_n = (int) $gv_l['nr']; ?>
<article <?= gv_l_rahmen($gv_l) ?> data-nr="<?= $gv_n ?>" data-an="<?= (int) $gv_l['an'] ?>">
  <div class="gv-buehne"><?= gv_l_bild($gv_l, 'gv-g' . $gv_n) ?></div>
  <form class="gv-unten" action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-leuchten">
    <input data-role="none" type="hidden" name="fmt" value="<?= gv_e($gv_fmt) ?>">
    <input data-role="none" type="hidden" name="test_geraet" value="<?= $gv_n ?>">
    <div class="gv-zeile">
      <div><h2 class="gv-name"><?= gv_e($gv_l['name']) ?></h2><div class="gv-stand"><?= gv_e($gv_l['text']) ?></div></div>
      <button data-role="none" class="gv-schalter" type="submit" name="leuchte" value="<?= $gv_l['an'] ? 'aus' : 'ein' ?>"<?= $gv_zu ?>
        aria-label="<?= gv_e(sprintf(gv_t($gv_l['an'] ? 'LEUCHTEN.K_AUS' : 'LEUCHTEN.K_EIN'), $gv_l['name'])) ?>"><?= $gv_strom ?></button>
    </div>
    <div class="gv-wegtext"><p class="gv-hinweis"><?= gv_e($gv_l['hinweis']) ?></p>
      <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="leuchte" value="abruf"><?= gv_e(gv_t('LEUCHTEN.K_ABRUF')) ?></button></div>
    <div class="gv-regler gv-js-nur"><i></i><b><?= gv_e(gv_t('ALLG.HELL')) ?></b><b class="gv-auf-licht" aria-hidden="true"><?= gv_e(gv_t('ALLG.HELL')) ?></b><span><?= (int) $gv_l['hell'] ?> %</span>
      <input data-role="none" type="range" min="1" max="100" value="<?= max(1, (int) $gv_l['hell']) ?>" data-tut="hell"<?= $gv_zu ?>
        aria-label="<?= gv_e(gv_t('ALLG.HELL') . ' ' . $gv_l['name']) ?>"></div>
    <div class="gv-farben gv-js-nur">
<?php foreach ($gv_schnell as $gv_hex => $gv_fn) { ?>
      <button data-role="none" class="gv-tupfer" type="button" style="--c:#<?= $gv_hex ?>" data-farbe="#<?= $gv_hex ?>"<?= $gv_zu ?>
        aria-label="<?= gv_e(gv_t('LEUCHTEN.F_' . $gv_fn)) ?>" title="<?= gv_e(gv_t('LEUCHTEN.F_' . $gv_fn)) ?>"></button>
<?php } ?>
      <button data-role="none" class="gv-mehr" type="button" data-oeffne="gv-blatt-<?= $gv_n ?>"<?= $gv_zu ?>
        aria-label="<?= gv_e(sprintf(gv_t('LEUCHTEN.MEHR_ZU'), $gv_l['name'])) ?>"><?= gv_e(gv_t('LEUCHTEN.MEHR')) ?></button>
    </div>
  </form>
</article>
<?php } ?>
</div>

<?php foreach ($gv_st['leuchten'] as $gv_l) { $gv_n = (int) $gv_l['nr']; $gv_szn = gv_l_szenen($gv_l, $gv_cfg); ?>
<dialog id="gv-blatt-<?= $gv_n ?>" <?= str_replace('gv-karte', 'gv-blatt', gv_l_rahmen($gv_l)) ?> data-nr="<?= $gv_n ?>" data-an="<?= (int) $gv_l['an'] ?>" aria-labelledby="gv-bn-<?= $gv_n ?>">
  <div class="gv-buehne"><?= gv_l_bild($gv_l, 'gv-b' . $gv_n, 10, 480, 210) ?>
    <button data-role="none" class="gv-zu" type="button" aria-label="<?= gv_e(gv_t('LEUCHTEN.SCHLIESSEN')) ?>">&times;</button></div>
  <div class="gv-unten">
    <div class="gv-zeile">
      <div><h2 class="gv-name" id="gv-bn-<?= $gv_n ?>"><?= gv_e($gv_l['name']) ?></h2><div class="gv-stand"><?= gv_e($gv_l['text']) ?></div></div>
      <button data-role="none" class="gv-schalter" type="button" aria-label="<?= gv_e(sprintf(gv_t($gv_l['an'] ? 'LEUCHTEN.K_AUS' : 'LEUCHTEN.K_EIN'), $gv_l['name'])) ?>"><?= $gv_strom ?></button>
    </div>
    <div class="gv-regler"><i></i><b><?= gv_e(gv_t('ALLG.HELL')) ?></b><b class="gv-auf-licht" aria-hidden="true"><?= gv_e(gv_t('ALLG.HELL')) ?></b><span><?= (int) $gv_l['hell'] ?> %</span>
      <input data-role="none" type="range" min="1" max="100" value="<?= max(1, (int) $gv_l['hell']) ?>" data-tut="hell" aria-label="<?= gv_e(gv_t('ALLG.HELL')) ?>"></div>
    <section>
      <h3><?= gv_e(gv_t('LEUCHTEN.WEISS')) ?><span class="gv-kwert"><?= $gv_l['kelvin'] ? (int) $gv_l['kelvin'] . ' K' : '' ?></span></h3>
      <input data-role="none" class="gv-weiss" type="range" data-tut="kelvin" min="<?= (int) $gv_l['kmin'] ?>" max="<?= (int) $gv_l['kmax'] ?>" step="50"
        value="<?= $gv_l['kelvin'] ? (int) $gv_l['kelvin'] : (int) $gv_l['kmin'] ?>" aria-label="<?= gv_e(gv_t('ALLG.KELVIN')) ?>"
        style="--k0:#<?= gv_l_kelvin_hex($gv_l['kmin']) ?>;--k1:#<?= gv_l_kelvin_hex(($gv_l['kmin'] + $gv_l['kmax']) / 2) ?>;--k2:#<?= gv_l_kelvin_hex($gv_l['kmax']) ?>">
    </section>
    <section>
      <h3><?= gv_e(gv_t('LEUCHTEN.FARBE')) ?><label class="gv-genau"><?= gv_e(gv_t('LEUCHTEN.GENAU')) ?>
        <input data-role="none" type="color" value="<?= gv_e($gv_l['licht']) ?>" data-tut="farbe"></label></h3>
      <div class="gv-feld"><i></i></div>
    </section>
    <section>
      <h3><?= gv_e(gv_t('LEUCHTEN.SZENEN')) ?></h3>
<?php if ($gv_szn) { ?>
      <div class="gv-szenen">
<?php foreach ($gv_szn as $gv_s => $gv_sz) { ?>
        <button data-role="none" class="gv-szene" type="button" data-szene="<?= gv_e($gv_s) ?>"><i class="gv-sb-<?= gv_e($gv_sz['bild']) ?>"></i><span><?= gv_e($gv_sz['name']) ?></span></button>
<?php } ?>
      </div>
<?php } else { ?>
      <p class="gv-stand"><?= gv_e($gv_l['art'] === 'lan' ? sprintf(gv_t('LEUCHTEN.KEINE_SZENEN'), $gv_l['sku'] !== '' ? $gv_l['sku'] : $gv_l['name']) : gv_t('LEUCHTEN.SZENEN_CLOUD')) ?></p>
<?php } ?>
    </section>
  </div>
</dialog>
<?php } ?>
<div class="gv-meldung" role="status" aria-live="polite"></div>
<?php
}
