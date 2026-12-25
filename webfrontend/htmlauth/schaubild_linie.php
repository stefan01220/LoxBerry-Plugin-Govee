<?php
/** Schaubild der Linie: was gezeigt und bedient wird. Zeichnen, Pruefen und Senden macht schaubild.php. */
if (!function_exists('gv_config')) {
    $gv_sb = basename(dirname(__DIR__)) === 'plugins' ? dirname(__DIR__, 3) . '/html/plugins/' . basename(__DIR__) : dirname(__DIR__) . '/html';
    require_once $gv_sb . '/gv_lib.php';
}
require_once __DIR__ . '/gv_leuchten.php';
if (PHP_SAPI !== 'cli' && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) { http_response_code(403); exit; }

if (!function_exists('gv_schaubild')) {

function gv_schaubild()
{
    $c = gv_config(false);
    $leuchten = gv_geraete($c);
    $lox = gv_loxone();
    $werte = isset($lox['geraete']) && is_array($lox['geraete']) ? $lox['geraete'] : array();
    $verlauf = gv_verlauf_lesen();
    $jetzt = time();
    $ende = (int) floor($jetzt / GV_VERLAUF_SLOT);
    $art = array('EIN' => 'gut', 'BEIDES' => 'gut', 'AUS' => 'grau', 'DA' => 'plan', 'TEILS' => 'warn', 'WEG' => 'schlecht');
    $spuren = array();
    $legende = array();
    $kmin = 0;
    $kmax = 0;
    foreach ($leuchten as $nr => $g) {
        $kmin = max($kmin, $g['kmin']);
        $kmax = $kmax === 0 ? max($g['kmin'], $g['kmax']) : min($kmax, max($g['kmin'], $g['kmax']));
        $z = isset($verlauf[$nr]) ? gv_l_verlauf_zeichen($verlauf[$nr], $ende) : '';
        $strecken = array();
        for ($i = 0; $i < strlen($z); $i += $n) {
            $n = strspn($z, $z[$i], $i);
            $lage = gv_l_verlauf_lage(hexdec($z[$i]));
            if ($lage === 'OHNE') { continue; }
            $von = ($ende - GV_VERLAUF_ANZAHL + 1 + $i) * GV_VERLAUF_SLOT;
            $strecken[] = array('von' => $von, 'bis' => min($jetzt, $von + $n * GV_VERLAUF_SLOT), 'art' => $art[$lage], 'text' => gv_t('LEUCHTEN.V_' . $lage));
            $legende[$art[$lage]] = $lage;
        }
        $w = isset($werte[$nr]) && is_array($werte[$nr]) ? $werte[$nr] : array();
        $da = $w && gv_geraet_frisch($w, $c, $jetzt) && isset($w['an']);
        $spuren[] = array('name' => $g['name'], 'strecken' => $strecken,
            'unter' => gv_t(!$da ? 'BILD.JETZT_OHNE' : ($w['an'] ? 'BILD.JETZT_EIN' : 'BILD.JETZT_AUS')));
    }
    $regler = array();
    if ($leuchten) {
        $regler[] = gv_schaubild_regler('helligkeit', 'BILD.R_HELL', $c, array('min' => 1, 'einheit' => '%', 'anfang' => 50));
        if ($kmin < $kmax) { $regler[] = gv_schaubild_regler('kelvin', 'BILD.R_KELVIN', $c, array('min' => $kmin, 'max' => $kmax, 'einheit' => 'K', 'schritt' => 100, 'anfang' => $kmin)); }
        $regler[] = gv_schaubild_regler('abruf', 'BILD.R_ABRUF', $c);
    }
    foreach ($legende as $a => $lage) { $legende[$a] = gv_t($a === 'gut' ? 'LEUCHTEN.V_EIN' : 'LEUCHTEN.V_' . $lage); }
    $etwas = array_filter($spuren, function ($s) { return (bool) $s['strecken']; });
    return array('stand' => isset($lox['ts']) && is_int($lox['ts']) && $lox['ts'] > 0 ? $lox['ts'] : null, 'alt_ab' => gv_altersgrenze($c),
        'teile' => array(array('art' => 'zeitleiste', 'id' => 'verlauf', 'titel' => gv_t('BILD.T_VERLAUF'), 'text' => $etwas ? gv_t('BILD.X_VERLAUF') : '',
            'von' => ($ende - GV_VERLAUF_ANZAHL + 1) * GV_VERLAUF_SLOT, 'bis' => $jetzt, 'spuren' => $etwas ? $spuren : array(),
            'legende' => $legende, 'leer' => gv_t($leuchten ? 'BILD.LEER_VERLAUF' : 'LEUCHTEN.LEER'))),
        'regler' => $regler);
}

function gv_schaubild_regler($name, $titel, array $c, array $mehr = array())
{
    $aktion = $name === 'helligkeit' ? 'hell' : $name;
    $einzeln = $name === 'abruf';
    return $mehr + array('id' => 'alle_' . $name, 'name' => gv_t($titel), 'befehl' => $einzeln ? $name : '{geraet}/' . $name,
        'teile' => $einzeln ? array() : array('geraet' => 'alle'), 'wert' => null, 'rueckmeldung' => false,
        'hilfe' => $einzeln ? '' : gv_t('BILD.R_HILFE'),
        'http' => 'http://' . gv_host() . '/plugins/' . gv_paths()['plugin'] . '/index.php?aktion=' . $aktion . ($einzeln ? '' : '&geraet=alle&wert={w}') . '&token=' . rawurlencode((string) $c['aktionstoken']));
}

function gv_schaubild_befehle()
{
    $f = gv_paths()['bindir'] . '/befehle_zuordnung.php';
    $z = require is_file($f) ? $f : dirname(__DIR__, 2) . '/bin/befehle_zuordnung.php';
    foreach (array('{geraet}/helligkeit' => 'hell', '{geraet}/kelvin' => 'kelvin', 'abruf' => 'abruf') as $name => $aktion) {
        $z['befehle'][$name]['eingreifend'] = false;     // die Freigabe steuerung_ein prueft sperre
        $z['befehle'][$name]['tun'] = function ($w, $t) use ($aktion) {
            $b = $aktion === 'abruf' ? array('aktion' => 'abruf') : array('aktion' => $aktion, 'geraet' => 'alle', 'wert' => (int) $w);
            return gv_befehl_ergebnis(gv_befehl_annehmen($b, gv_config(false), 'http'));
        };
    }
    return $z;
}

function gv_schaubild_speichern($block)
{
    $c = gv_config();
    $c['schaubild'] = $block;
    return gv_config_speichern($c) ? true : sprintf(gv_t('EINST.FEHLER_SPEICHERN'), gv_paths()['config']);
}

}
return array(
    't' => 'gv_t',
    'titel' => 'Govee',
    'bild' => 'gv_schaubild',
    'cfg' => function () { return gv_config(false); },
    'speichern' => 'gv_schaubild_speichern',
    'befehle' => 'gv_schaubild_befehle',
    'sperre' => function ($befehl, $wert) {
        if (gv_befehl_gesperrt($befehl === 'abruf' ? 'abruf' : 'hell', gv_config(false))) { return gv_t('BILD.G_STEUERUNG'); }
        return gv_dienst_laeuft() ? '' : gv_t('BILD.G_DIENST');
    },
);
