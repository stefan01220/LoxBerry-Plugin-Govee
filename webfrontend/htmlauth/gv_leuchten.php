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
    $verlauf = gv_verlauf_lesen();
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
            'pixel' => $g['art'] === 'lan' ? $g['pixel'] : 0,
            'kmin' => $g['kmin'], 'kmax' => max($g['kmin'], $g['kmax']),
            'ok' => $ok, 'an' => $an, 'hell' => $hell === null ? 100 : $hell, 'kelvin' => $kelvin,
            'licht' => '#' . $licht, 'schrift' => gv_l_schrift($licht),
            'text' => $text, 'text_an' => $text_an, 'hinweis' => $hinweis, 'alter' => $alter,
            'verlauf' => gv_l_verlauf(isset($verlauf[$nr]) ? $verlauf[$nr] : null, time()),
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
        return gv_l_band('aus', 'geraet=alle', gv_test_absetzen(array('aktion' => 'aus', 'geraet' => 'alle')));
    }
    if (!in_array($aktion, array('ein', 'aus', 'hell', 'kelvin', 'farbe', 'szene', 'segment', 'balken', 'abruf'), true)) {
        return array(0, gv_t('TEST.M_UNBEKANNT'));
    }
    $wert = 'geraet=' . (isset($_POST['test_geraet']) && is_string($_POST['test_geraet']) ? $_POST['test_geraet'] : '1');
    $feld = 'test_' . ($aktion === 'farbe' ? 'hex' : $aktion);
    if (in_array($aktion, array('hell', 'kelvin', 'farbe', 'szene', 'balken'), true) && isset($_POST[$feld]) && is_string($_POST[$feld])) { $wert .= ' wert=' . $_POST[$feld]; }
    return gv_l_band($aktion, $wert, gv_test_aktion($aktion));
}

/** Die Knoepfe des Reiters stehen im selben Befehlsband wie HTTP und MQTT. */
function gv_l_band($aktion, $wert, array $r)
{
    schaubild_band_merken('web', $aktion, $wert, (int) $r[0] === 1, (int) $r[0] === 1 ? '' : strip_tags((string) $r[1]));
    return $r;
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

/** Die gezeichnete Bauform zu einer SKU; reine Anzeige. */
function gv_l_bauform($sku)
{
    if (preg_match('/^H607[268]/', $sku)) { return 'stab'; }
    if (preg_match('/^H61/', $sku)) { return 'band'; }
    if (preg_match('/^H(70|68)/', $sku)) { return 'kette'; }
    return 'leiste';
}

/**
 * Das Bild ueber der Karte: Stehlampe, LED-Band, Lichterkette oder Leuchtleiste. Farben kommen aus den CSS-Variablen
 * der Karte: jedes Teil nimmt --seg-<Pixel ab 0> und ohne sie --licht. Ab 2 Pixeln traegt jedes Teil data-seg;
 * mehr als 50 Pixel (Kette: 20) stehen gebuendelt, jedes Teil zeigt dann seinen ersten.
 */
function gv_l_bild($l, $kennung, $w = 400, $h = 148)
{
    $form = gv_l_bauform($l['sku']);
    $pixel = (int) $l['pixel'] > 1 ? (int) $l['pixel'] : 0;
    $teile = $pixel ? min($pixel, $form === 'kette' ? 20 : 50) : ($form === 'kette' ? 11 : 1);
    $seg = function ($i) use ($pixel, $teile) {
        $s = $pixel ? (int) floor($i * $pixel / $teile) : 0;
        return $pixel ? ' data-seg="' . $s . '" style="--c:var(--seg-' . $s . ',var(--licht))"' : '';
    };
    $schein = function ($i, $x, $y, $rx, $ry) use ($seg, $kennung) {
        return sprintf('<ellipse class="gv-schein" cx="%.1F" cy="%.1F" rx="%.1F" ry="%.1F" mask="url(#%s-m)"%s/>', $x, $y, $rx, $ry, $kennung, $seg($i));
    };
    $svg = '<svg viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="xMidYMid slice" aria-hidden="true">'
        . '<defs><radialGradient id="' . $kennung . '-v"><stop offset="0" stop-color="#fff" stop-opacity=".75"/>'
        . '<stop offset=".35" stop-color="#fff" stop-opacity=".28"/><stop offset="1" stop-color="#fff" stop-opacity="0"/></radialGradient>'
        . '<mask id="' . $kennung . '-m" maskContentUnits="objectBoundingBox"><rect width="1" height="1" fill="url(#' . $kennung . '-v)"/></mask></defs>';
    $lichter = '';
    $koerper = '';
    $vorn = '';
    $n_schein = $form === 'kette' ? $teile : min($teile, 10);
    $mitte = function ($k) use ($n_schein, $teile) { return (int) floor(($k + 0.5) * $teile / $n_schein); };

    if ($form === 'kette') {
        $y = function ($x) use ($w, $h) {
            return $h * 0.26 + sin($x / $w * M_PI * 2 - 0.4) * $h * 0.055 - pow(($x / $w - 0.5) * 2, 2) * $h * 0.06;
        };
        $kabel = '';
        for ($x = -10; $x <= $w + 10; $x += 10) {
            $kabel .= ($kabel === '' ? 'M' : 'L') . sprintf('%d %.1F', $x, $y($x));
        }
        $koerper = '<path class="gv-kabel" d="' . $kabel . '"/>';
        $r = $h * 0.052;
        for ($i = 0; $i < $teile; $i++) {
            $x = ($i + 0.5) * $w / $teile;
            $oben = $y($x);
            $unten = $oben + $h * (0.13 + 0.13 * (($i * 7) % 3));
            $lichter .= $schein($i, $x, $unten, $h * 0.3, $h * 0.3);
            $vorn .= sprintf('<path class="gv-draht" d="M%1$.1F %2$.1FV%3$.1F"/><rect class="gv-fassung" x="%4$.1F" y="%5$.1F" width="5.2" height="6" rx="1"/>'
                . '<circle class="gv-birne" cx="%1$.1F" cy="%6$.1F" r="%7$.1F"%9$s/><circle class="gv-kern" cx="%1$.1F" cy="%6$.1F" r="%8$.1F"/>',
                $x, $oben, $unten - $r, $x - 2.6, $unten - $r - 5, $unten, $r, $r * 0.55, $seg($i));
        }
        return $svg . $lichter . $koerper . $vorn . '</svg>';
    }

    if ($form === 'band') {
        $punkt = function ($t) use ($w, $h) {
            return array($w * (0.06 + 0.88 * $t), $h * (0.5 + 0.2 * sin($t * M_PI * 3)));
        };
        for ($k = 0; $k < $n_schein; $k++) {
            $p = $punkt(($k + 0.5) / $n_schein);
            $lichter .= $schein($mitte($k), $p[0], $p[1], $h * 0.5, $h * 0.5);
        }
        $luecke = $teile > 1 ? min(0.18, 0.004 * $teile) : 0;
        $kern = '';
        for ($i = 0; $i < $teile; $i++) {
            $weg = '';
            $stufen = max(3, (int) ceil(48 / $teile));
            for ($s = 0; $s <= $stufen; $s++) {
                $p = $punkt(($i + $luecke + (1 - 2 * $luecke) * $s / $stufen) / $teile);
                $weg .= ($s ? 'L' : 'M') . sprintf('%.1F %.1F', $p[0], $p[1]);
            }
            $vorn .= '<path class="gv-birne gv-strich" stroke-width="' . sprintf('%.1F', $h * 0.075) . '" d="' . $weg . '"' . $seg($i) . '/>';
            $kern .= $weg;
        }
        return $svg . $lichter . $vorn . '<path class="gv-kern gv-strich" stroke-width="' . sprintf('%.1F', $h * 0.022) . '" d="' . $kern . '"/></svg>';
    }

    /* Stab (Pixel 1 unten) und Leiste (Pixel 1 links): dieselbe Reihe, einmal senkrecht, einmal waagrecht. */
    $stab = $form === 'stab';
    $lang = $stab ? $h * 0.66 : $w * 0.72;
    $von = $stab ? $h * 0.80 : $w * 0.14;
    $dick = $h * 0.08;
    $quer = $stab ? $w * 0.5 : $h * 0.5;
    if ($stab) {
        $koerper = sprintf('<ellipse class="gv-fassung" cx="%.1F" cy="%.1F" rx="%.1F" ry="%.1F"/><rect class="gv-fassung" x="%.1F" y="%.1F" width="%.1F" height="%.1F"/>',
            $quer, $h * 0.865, $h * 0.19, $h * 0.03, $quer - $dick * 0.3, $h * 0.79, $dick * 0.6, $h * 0.08);
    }
    for ($k = 0; $k < $n_schein; $k++) {
        $a = $lang * ($k + 0.5) / $n_schein;
        $r = $n_schein > 1 ? $h * 0.55 : $lang * ($stab ? 0.95 : 0.7);
        $lichter .= $stab ? $schein($mitte($k), $quer, $von - $a, $n_schein > 1 ? $h * 0.8 : $h * 1.05, $r)
                          : $schein($mitte($k), $von + $a, $quer, $r, $h * 0.62);
    }
    $schritt = $lang / $teile;
    $spalt = $teile > 1 ? min(2.5, $schritt * 0.18) : 0;
    $rund = $teile > 1 ? min(3, $schritt * 0.3) : $dick / 2;
    for ($i = 0; $i < $teile; $i++) {
        $a = $schritt * $i + $spalt / 2;
        $b = $schritt - $spalt;
        $vorn .= $stab
            ? sprintf('<rect class="gv-birne" x="%.1F" y="%.1F" width="%.1F" height="%.1F" rx="%.1F"%s/>', $quer - $dick / 2, $von - $a - $b, $dick, $b, $rund, $seg($i))
            : sprintf('<rect class="gv-birne" x="%.1F" y="%.1F" width="%.1F" height="%.1F" rx="%.1F"%s/>', $von + $a, $quer - $dick / 2, $b, $dick, $rund, $seg($i));
    }
    $vorn .= $stab
        ? sprintf('<rect class="gv-kern" x="%.1F" y="%.1F" width="%.1F" height="%.1F" rx="%.1F"/>', $quer - $dick * 0.18, $von - $lang * 0.98, $dick * 0.36, $lang * 0.96, $dick * 0.18)
        : sprintf('<rect class="gv-kern" x="%.1F" y="%.1F" width="%.1F" height="%.1F" rx="%.1F"/>', $von + $lang * 0.01, $quer - $dick * 0.18, $lang * 0.98, $dick * 0.36, $dick * 0.18);
    return $svg . $lichter . $koerper . $vorn . '</svg>';
}

/** Die 96 Viertelstunden bis zur Viertelstunde $bis, eine Hexziffer je Stueck; '' = nichts aus den letzten 24 Stunden. */
function gv_l_verlauf_zeichen(array $e, $bis)
{
    if ($bis - $e['bis'] >= GV_VERLAUF_ANZAHL) { return ''; }
    $z = $bis >= $e['bis'] ? $e['z'] . str_repeat('0', $bis - $e['bis']) : $e['z'];
    return str_pad(substr($z, -GV_VERLAUF_ANZAHL), GV_VERLAUF_ANZAHL, '0', STR_PAD_LEFT);
}

/** Lage einer Viertelstunde, Endung des Textes LEUCHTEN.V_... */
function gv_l_verlauf_lage($s)
{
    return $s === 0 ? 'OHNE' : ($s === 4 ? 'WEG' : (($s & 4) ? 'TEILS' : ((($s & 3) === 3) ? 'BEIDES' : (($s & 1) ? 'EIN' : (($s & 2) ? 'AUS' : 'DA')))));
}

/** Der 24-Stunden-Verlauf als einzeiliges Band: gleiche Viertelstunden zusammengefasst, mit Uhrzeit. '' ohne Aufzeichnung. */
function gv_l_verlauf($e, $jetzt)
{
    $bis = (int) floor($jetzt / GV_VERLAUF_SLOT);
    $z = $e === null ? '' : gv_l_verlauf_zeichen($e, $bis);
    if ($z === '') { return ''; }
    $b = 4;
    $svg = '';
    for ($i = 0; $i < GV_VERLAUF_ANZAHL; $i += $n) {
        $n = strspn($z, $z[$i], $i);
        $s = hexdec($z[$i]);
        $art = gv_l_verlauf_lage($s);
        $von = ($bis - GV_VERLAUF_ANZAHL + 1 + $i) * GV_VERLAUF_SLOT;
        $titel = '<title>' . gv_e(sprintf(gv_t('LEUCHTEN.V_ZEIT'), date('H:i', $von), date('H:i', $von + $n * GV_VERLAUF_SLOT), gv_t('LEUCHTEN.V_' . $art))) . '</title>';
        $x = $i * $b;
        $svg .= $s === 0
            ? '<g>' . $titel . '<rect class="gv-v-leer" x="' . $x . '" y="0" width="' . ($n * $b) . '" height="12"/><path class="gv-v-ohne" d="M' . $x . ' 6h' . ($n * $b) . '"/></g>'
            : '<g>' . $titel . '<rect class="' . ($s === 4 ? 'gv-v-weg' : (($s & 1) ? 'gv-v-ein' : 'gv-v-aus')) . '" x="' . $x . '" y="0" width="' . ($n * $b) . '" height="12"/>'
                . ($s !== 4 && ($s & 4) ? '<rect class="gv-v-weg" x="' . $x . '" y="7" width="' . ($n * $b) . '" height="5"/>' : '') . '</g>';
    }
    $gefragt = GV_VERLAUF_ANZAHL - substr_count($z, '0');
    $gut = $gefragt - preg_match_all('/[4-7c-f]/', $z);
    return '<svg viewBox="0 0 ' . (GV_VERLAUF_ANZAHL * $b) . ' 12" preserveAspectRatio="none" role="img" aria-label="'
        . gv_e(sprintf(gv_t('LEUCHTEN.V_LAGE'), $gut, $gefragt)) . '">' . $svg . '</svg><span aria-hidden="true"><i>' . gv_e(gv_t('LEUCHTEN.V_VON')) . '</i><i>'
        . gv_e(gv_t('LEUCHTEN.V_BIS')) . '</i></span>';
}

/** Schrittweite des Weiss-Reglers, mit der sich auch das obere Ende einstellen laesst. */
function gv_l_schritt($kmin, $kmax)
{
    $s = $kmax - $kmin;
    return $s % 50 === 0 ? 50 : ($s % 10 === 0 ? 10 : 1);
}

/** Klasse und Farben einer Karte. */
function gv_l_rahmen($l)
{
    return 'class="gv-karte ' . (!$l['ok'] ? 'gv-weg' : ($l['an'] ? 'gv-an' : 'gv-ist-aus')) . '"'
        . ' style="--licht:' . gv_e($l['licht']) . ';--schrift:' . gv_e($l['schrift'])
        . ';--wert:' . (int) $l['hell'] . ';--staerke:' . sprintf('%.2F', 0.35 + 0.65 * $l['hell'] / 100) . '"';
}

/** Der Bereich "Leuchten" ohne seinen Rahmen <div class="sm-seite">. */
function gv_l_seite($gv_fmt, $gv_cfg, $gv_basis)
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
<div class="sm-warnung gv-l-gesperrt"<?= $gv_st['frei'] ? ' hidden' : '' ?>><?= gv_e(gv_t('LEUCHTEN.GESPERRT')) ?>
  <a href="index.php?form=settings#steuerung"><?= gv_e(gv_t('LEUCHTEN.K_ERLAUBEN')) ?></a></div>
<div class="sm-legende">
<span><i class="sm-punkt sm-b-lesen"></i> <?= gv_t('LEGENDE.LESEN') ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?= gv_t('LEGENDE.AKTION') ?></span>
</div>
<div class="gv-lage">
  <span class="gv-l-erreichbar"><i class="gv-punkt<?= $gv_st['erreichbar'] < $gv_st['anzahl'] ? ' gv-warn' : '' ?>"></i><strong><?= gv_e($gv_st['t_erreichbar']) ?></strong></span>
  <span class="gv-l-stand"><?= gv_e($gv_st['t_stand']) ?></span>
  <form class="gv-alle-aus" action="index.php" method="post"<?= $gv_zu === '' ? '' : ' hidden' ?>>
    <input data-role="none" type="hidden" name="activetab" value="tab-leuchten">
    <input data-role="none" type="hidden" name="fmt" value="<?= gv_e($gv_fmt) ?>">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="leuchte" value="alle_aus"<?= $gv_zu ?>><?= gv_e(gv_t('LEUCHTEN.K_ALLE_AUS')) ?></button>
  </form>
</div>
<div class="gv-liste" data-abruf="<?= gv_e(gv_t('LEUCHTEN.FEHLER_NETZ')) ?>" data-szene="<?= gv_e(gv_t('LEUCHTEN.SZENE')) ?>"
     data-aus="<?= gv_e(gv_t('LEUCHTEN.AUS')) ?>" data-weiss="<?= gv_e(gv_t('LEUCHTEN.WEISS_K')) ?>" data-farbe="<?= gv_e(gv_t('LEUCHTEN.FARBE')) ?>"
     data-ein="<?= gv_e(gv_t('LEUCHTEN.K_EIN')) ?>" data-ausschalten="<?= gv_e(gv_t('LEUCHTEN.K_AUS')) ?>"
     data-muster="<?= gv_e(gv_t('LEUCHTEN.MUSTER')) ?>" data-balken="<?= gv_e(gv_t('LEUCHTEN.BALKEN_STAND')) ?>"
     data-m-form="<?= gv_e(gv_t('LEUCHTEN.M_FORM')) ?>" data-m-viele="<?= gv_e(gv_t('LEUCHTEN.M_VIELE')) ?>" data-m-leer="<?= gv_e(gv_t('LEUCHTEN.M_LEER')) ?>"
     data-m-mqtt="<?= gv_e(gv_t('LEUCHTEN.M_MQTT')) ?>" data-kopiert="<?= gv_e(gv_t('LOX.EB_KOPIERT')) ?>"
     data-thema="<?= gv_e(trim((string) $gv_cfg['mqtt_topic'], '/')) ?>" data-adresse="<?= gv_e($gv_basis . '?token=' . gv_token()) ?>">
<?php foreach ($gv_st['leuchten'] as $gv_l) { $gv_n = (int) $gv_l['nr']; ?>
<article <?= gv_l_rahmen($gv_l) ?> data-nr="<?= $gv_n ?>" data-an="<?= (int) $gv_l['an'] ?>">
  <div class="gv-buehne"><?= gv_l_bild($gv_l, 'gv-g' . $gv_n) ?></div>
  <div class="gv-verlauf"><?= $gv_l['verlauf'] ?></div>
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
  <div class="gv-buehne"><?= gv_l_bild($gv_l, 'gv-b' . $gv_n, 480, 210) ?>
    <button data-role="none" class="gv-zu" type="button" aria-label="<?= gv_e(gv_t('LEUCHTEN.SCHLIESSEN')) ?>">&times;</button></div>
  <div class="gv-unten">
    <div class="gv-zeile">
      <div><h2 class="gv-name" id="gv-bn-<?= $gv_n ?>"><?= gv_e($gv_l['name']) ?></h2><div class="gv-stand"><?= gv_e($gv_l['text']) ?></div></div>
      <button data-role="none" class="gv-schalter" type="button"<?= $gv_zu ?> aria-label="<?= gv_e(sprintf(gv_t($gv_l['an'] ? 'LEUCHTEN.K_AUS' : 'LEUCHTEN.K_EIN'), $gv_l['name'])) ?>"><?= $gv_strom ?></button>
    </div>
    <div class="gv-regler"><i></i><b><?= gv_e(gv_t('ALLG.HELL')) ?></b><b class="gv-auf-licht" aria-hidden="true"><?= gv_e(gv_t('ALLG.HELL')) ?></b><span><?= (int) $gv_l['hell'] ?> %</span>
      <input data-role="none" type="range" min="1" max="100" value="<?= max(1, (int) $gv_l['hell']) ?>" data-tut="hell"<?= $gv_zu ?> aria-label="<?= gv_e(gv_t('ALLG.HELL')) ?>"></div>
    <section>
      <h3><?= gv_e(gv_t('LEUCHTEN.WEISS')) ?><span class="gv-kwert"><?= $gv_l['kelvin'] ? (int) $gv_l['kelvin'] . ' K' : '' ?></span></h3>
      <input data-role="none" class="gv-weiss" type="range" data-tut="kelvin" min="<?= (int) $gv_l['kmin'] ?>" max="<?= (int) $gv_l['kmax'] ?>" step="<?= gv_l_schritt($gv_l['kmin'], $gv_l['kmax']) ?>"<?= $gv_l['kmin'] < $gv_l['kmax'] ? $gv_zu : ' disabled data-fest="1"' ?>
        value="<?= $gv_l['kelvin'] ? (int) $gv_l['kelvin'] : (int) $gv_l['kmin'] ?>" aria-label="<?= gv_e(gv_t('ALLG.KELVIN')) ?>"
        style="--k0:#<?= gv_l_kelvin_hex($gv_l['kmin']) ?>;--k1:#<?= gv_l_kelvin_hex(intdiv($gv_l['kmin'] + $gv_l['kmax'], 2)) ?>;--k2:#<?= gv_l_kelvin_hex($gv_l['kmax']) ?>">
    </section>
    <section>
      <h3><?= gv_e(gv_t('LEUCHTEN.FARBE')) ?><label class="gv-genau"><?= gv_e(gv_t('LEUCHTEN.GENAU')) ?>
        <input data-role="none" type="color" value="<?= gv_e($gv_l['licht']) ?>" data-tut="farbe"<?= $gv_zu ?>></label></h3>
      <div class="gv-feld"><i></i></div>
    </section>
    <section>
      <h3><?= gv_e(gv_t('LEUCHTEN.SZENEN')) ?></h3>
<?php if ($gv_szn) { ?>
      <div class="gv-szenen">
<?php foreach ($gv_szn as $gv_s => $gv_sz) { ?>
        <button data-role="none" class="gv-szene" type="button"<?= $gv_zu ?> data-szene="<?= gv_e($gv_s) ?>"><i class="gv-sb-<?= gv_e($gv_sz['bild']) ?>"></i><span><?= gv_e($gv_sz['name']) ?></span></button>
<?php } ?>
      </div>
<?php } else { ?>
      <p class="gv-stand"><?= gv_e($gv_l['art'] === 'lan' ? sprintf(gv_t('LEUCHTEN.KEINE_SZENEN'), $gv_l['sku'] !== '' ? $gv_l['sku'] : $gv_l['name']) : gv_t('LEUCHTEN.SZENEN_CLOUD')) ?></p>
<?php } ?>
    </section>
<?php if ($gv_l['pixel'] >= 2) { ?>
    <section class="gv-studio-balken">
      <h3><?= gv_e(gv_t('LEUCHTEN.BALKEN')) ?><label class="gv-genau"><?= gv_e(gv_t('LEUCHTEN.FARBE')) ?>
        <input data-role="none" class="gv-balkenfarbe" type="color" value="#21c35b"<?= $gv_zu ?>></label></h3>
      <div class="gv-regler gv-balken"><i></i><b><?= gv_e(gv_t('LEUCHTEN.ANTEIL')) ?></b><span>0 %</span>
        <input data-role="none" type="range" min="0" max="100" value="0" data-tut="balken"<?= $gv_zu ?> aria-label="<?= gv_e(gv_t('LEUCHTEN.BALKEN')) ?>"></div>
      <p class="gv-stand"><?= gv_e(gv_t('LEUCHTEN.H_BALKEN')) ?></p>
    </section>
    <section class="gv-studio" data-pixel="<?= (int) $gv_l['pixel'] ?>">
      <h3><?= gv_e(gv_t('LEUCHTEN.SEGMENTE')) ?><label class="gv-genau"><?= gv_e(gv_t('LEUCHTEN.GENAU')) ?>
        <input data-role="none" class="gv-pinsel" type="color" value="#ff3b30"<?= $gv_zu ?>></label></h3>
      <div class="gv-farben" role="group" aria-label="<?= gv_e(gv_t('LEUCHTEN.PINSEL')) ?>">
<?php foreach ($gv_schnell as $gv_hex => $gv_fn) { ?>
        <button data-role="none" class="gv-tupfer" type="button" style="--c:#<?= $gv_hex ?>" data-pinsel="<?= $gv_hex ?>"<?= $gv_zu ?>
          aria-label="<?= gv_e(gv_t('LEUCHTEN.F_' . $gv_fn)) ?>" title="<?= gv_e(gv_t('LEUCHTEN.F_' . $gv_fn)) ?>"></button>
<?php } ?>
        <button data-role="none" class="gv-tupfer gv-tupfer-aus" type="button" style="--c:#171b26" data-pinsel="000000"<?= $gv_zu ?>
          aria-label="<?= gv_e(gv_t('LEUCHTEN.AUS')) ?>" title="<?= gv_e(gv_t('LEUCHTEN.AUS')) ?>"></button>
        <button data-role="none" class="gv-mehr" type="button" data-leeren="1"<?= $gv_zu ?>><?= gv_e(gv_t('LEUCHTEN.LEEREN')) ?></button>
      </div>
      <div class="gv-feld gv-feld-pinsel" data-pinselfeld="1"><i hidden></i></div>
      <div class="gv-maler" style="--spalten:<?= min(20, (int) $gv_l['pixel']) ?>" role="img" aria-label="<?= gv_e(sprintf(gv_t('LEUCHTEN.MALER'), (int) $gv_l['pixel'])) ?>">
<?php for ($gv_i = 0; $gv_i < $gv_l['pixel']; $gv_i++) { echo '<i data-i="' . $gv_i . '" title="' . ($gv_i + 1) . '"></i>'; } ?>

      </div>
      <p class="gv-stand"><?= gv_e(gv_t('LEUCHTEN.H_MALEN')) ?></p>
      <label class="gv-zeilenfeld"><?= gv_e(gv_t('TEST.L_SEGMENTE')) ?>
        <input data-role="none" class="gv-mustertext" type="text" maxlength="300" spellcheck="false" autocomplete="off" value=""<?= $gv_zu ?>></label>
      <div class="gv-paar">
        <label class="gv-zeilenfeld"><?= gv_e(gv_t('TEST.L_VERFAHREN')) ?>
          <select data-role="none" class="gv-verfahren"<?= $gv_zu ?>>
<?php foreach (gv_segmentverfahren() as $gv_vf => $gv_vs) { ?>
            <option value="<?= gv_e($gv_vf) ?>"><?= gv_e(gv_t($gv_vs)) ?></option>
<?php } ?>
          </select></label>
        <label class="gv-zeilenfeld"><?= gv_e(gv_t('TEST.L_BEWEGUNG')) ?>
          <select data-role="none" class="gv-bewegung"<?= $gv_zu ?>>
<?php foreach (gv_bewegungsmodi() as $gv_bw => $gv_bs) { ?>
            <option value="<?= (int) $gv_bw ?>"<?= $gv_bw === 0x09 ? ' selected' : '' ?>><?= gv_e(gv_t($gv_bs)) ?></option>
<?php } ?>
          </select></label>
      </div>
      <p class="gv-stand gv-musterhinweis" role="status"></p>
      <button data-role="none" class="sm-btn sm-b-aktion" type="button" data-senden="1" disabled><?= gv_e(gv_t('LEUCHTEN.K_SENDEN')) ?></button>
      <div class="gv-kopie">
        <select data-role="none" class="gv-weg-wahl" aria-label="<?= gv_e(gv_t('LEUCHTEN.WEG_WAHL')) ?>">
          <option value="mqtt"><?= gv_e(gv_t('LEUCHTEN.WEG_MQTT')) ?></option>
          <option value="http"><?= gv_e(gv_t('LEUCHTEN.WEG_HTTP')) ?></option>
        </select>
        <button data-role="none" class="sm-btn sm-b-lesen" type="button" data-kopieren="1" disabled><?= gv_e(gv_t('LEUCHTEN.K_KOPIEREN')) ?></button>
      </div>
<?php if (empty($gv_cfg['befehle_mqtt_ein'])) { ?>
      <p class="gv-stand"><?= gv_e(gv_t('LEUCHTEN.MQTT_AUS')) ?></p>
<?php } ?>
    </section>
<?php } ?>
  </div>
</dialog>
<?php } ?>
<div class="gv-meldung" role="status" aria-live="polite"></div>
<?php
}
