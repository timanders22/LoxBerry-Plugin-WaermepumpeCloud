<?php
/** Schaubild der Linie: was gezeigt und bedient wird. Zeichnen, Pruefen und Senden macht schaubild.php. */
if (!function_exists('wp_config')) { require_once __DIR__ . '/wp_lib.php'; }
if (PHP_SAPI !== 'cli' && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) { http_response_code(403); exit; }

if (!function_exists('wp_schaubild')) {

function wp_schaubild()
{
    $c = wp_config(false);
    $s = wp_stand();
    $w = is_array($s['werte']) ? $s['werte'] : array();
    $z = function ($k) use ($w) { return isset($w[$k]) && is_numeric($w[$k]) ? (float) $w[$k] : null; };
    $gilt = wp_stufe_gilt($s, $c);
    $ringe = array();
    foreach (array(array('VORLAUF', 'VLSOLL', 15, 65), array('WW', 'WWSOLL', 15, 65), array('RAUM', 'SOLL', 10, 30)) as $x) {
        $ist = $z($x[0]);
        if ($ist === null) { continue; }
        $soll = $z($x[1]);
        $ringe[] = array('name' => wp_t('BILD.RING_' . $x[0]), 'wert' => $ist, 'einheit' => '°C', 'stellen' => 1, 'min' => min($x[2], floor($ist)), 'max' => max($x[3], ceil($ist)),
            'marken' => $soll === null ? array() : array(array('name' => wp_t('BILD.SOLLWERT'), 'wert' => $soll)));
    }
    $h = wp_hersteller_info($c['hersteller']);
    if ($h && !empty($h['budget']) && is_dir(wp_paths()['bestand'])) {
        $rest = wp_budget_rest($c['hersteller']);
        $ringe[] = array('name' => wp_t('BILD.ABRUFE'), 'wert' => $rest, 'stellen' => 0, 'min' => 0, 'max' => (int) $h['budget'],
            'unter' => sprintf(wp_t('BILD.VON'), (int) $h['budget']), 'art' => $rest > (int) $c['budget_schreiben'] ? 'gut' : ($rest > 0 ? 'warn' : 'schlecht'));
    }
    $jetzt = time();
    $wechsel = array();
    foreach (is_array($s['sg_verlauf']) ? $s['sg_verlauf'] : array() as $e) {
        if (is_array($e) && isset($e['zeit'], $e['stufe']) && (int) $e['stufe'] >= 1 && (int) $e['stufe'] <= 4) { $wechsel[(int) $e['zeit']] = $e; }
    }
    ksort($wechsel);
    $zeiten = array_keys($wechsel);
    $von = $zeiten ? max($jetzt - 172800, min($zeiten[0], $jetzt - 21600)) : $jetzt - 172800;
    $arten = array(1 => 'schlecht', 2 => 'grau', 3 => 'gut', 4 => 'warn');
    $strecken = array();
    foreach ($zeiten as $i => $t) {
        $bis = isset($zeiten[$i + 1]) ? $zeiten[$i + 1] : $jetzt;
        if ($bis <= $von) { continue; }
        $n = (int) $wechsel[$t]['stufe'];
        $strecken[] = array('von' => max($t, $von), 'bis' => $bis, 'art' => $arten[$n], 'text' => $n . ' – ' . wp_t('SG.STUFE' . $n));
    }
    $kurve = array();
    foreach (array('VORLAUF', 'RAUM') as $f) {
        $p = array();
        foreach ($wechsel as $t => $e) {
            if ($t < $von) { continue; }
            if (isset($e['vor_' . $f])) { $p[$t] = array($t, (float) $e['vor_' . $f]); }
            if (!empty($e['nach']) && (int) $e['nach'] > 0 && isset($e['nach_' . $f])) { $p[(int) $e['nach']] = array((int) $e['nach'], (float) $e['nach_' . $f]); }
        }
        if ($p && $z($f) !== null && (int) $s['zeit'] > max(array_keys($p))) { $p[(int) $s['zeit']] = array((int) $s['zeit'], $z($f)); }
        ksort($p);
        if (count($p) > 1) { $kurve[] = array('name' => wp_t('BILD.RING_' . $f), 'punkte' => array_values($p)); }
    }
    $teile = array(
        array('art' => 'ring', 'id' => 'werte', 'titel' => wp_t('BILD.T_WERTE'), 'ringe' => $ringe, 'leer' => wp_t('BILD.LEER_WERTE')),
        array('art' => 'zeitleiste', 'id' => 'sg', 'titel' => wp_t('BILD.T_SG'), 'text' => wp_t('BILD.X_SG'), 'von' => $von, 'bis' => $jetzt, 'jetzt' => $jetzt, 'leer' => wp_t('BILD.LEER_SG'),
            'spuren' => $strecken ? array(array('name' => 'SG Ready', 'unter' => $gilt === '-' ? '' : (string) $gilt, 'strecken' => $strecken)) : array(),
            'legende' => array('schlecht' => wp_t('SG.STUFE1'), 'grau' => wp_t('SG.STUFE2'), 'gut' => wp_t('SG.STUFE3'), 'warn' => wp_t('SG.STUFE4'))));
    if ($kurve) {
        $teile[] = array('art' => 'verlauf', 'id' => 'wechsel', 'titel' => wp_t('BILD.T_WECHSEL'), 'text' => wp_t('BILD.X_WECHSEL'), 'einheit' => '°C', 'stellen' => 1, 'von' => $von, 'bis' => $jetzt, 'luecke' => 172800, 'reihen' => $kurve);
    }
    $regler = array(array('id' => 'sgready', 'name' => wp_t('BILD.B_SG'), 'befehl' => 'sgready', 'wert' => $gilt === '-' ? null : (string) $gilt,
        'werte' => array('1' => '1 – ' . wp_t('SG.STUFE1'), '2' => '2 – ' . wp_t('SG.STUFE2'), '3' => '3 – ' . wp_t('SG.STUFE3'), '4' => '4 – ' . wp_t('SG.STUFE4')),
        'hilfe' => $c['hersteller'] !== '' && !wp_sg_echt($c['hersteller']) ? wp_t('BILD.H_SG') : '', 'gefahr' => true, 'frage' => wp_t('BILD.F_SG'), 'http' => wp_schaubild_adresse('sgready', 'stufe', $c)));
    if (wp_ww_moeglich($c['hersteller'])) {
        $ww = $z('WWZWANG');
        $regler[] = array('id' => 'ww_boost', 'name' => wp_t('BILD.B_WW'), 'befehl' => 'ww_boost', 'wert' => $ww === 1.0 ? '1' : ($ww === 0.0 ? '0' : null), 'rueckmeldung' => $ww !== null,
            'gefahr' => true, 'frage' => wp_t('BILD.F_WW'), 'http' => wp_schaubild_adresse('ww_boost', 'ein', $c));
    }
    return array('stand' => (int) $s['zeit'] > 0 ? (int) $s['zeit'] : null, 'alt_ab' => 3 * max(60, (int) $c['takt']), 'teile' => $teile, 'regler' => $regler);
}

function wp_schaubild_adresse($aktion, $feld, array $c)
{
    if (!is_string($c['aktionstoken']) || $c['aktionstoken'] === '') { return ''; }
    return wp_endpunkt($aktion) . '&' . $feld . '={w}';
}

function wp_schaubild_sperre($befehl, $wert)
{
    $c = wp_config(false);
    if ($c['hersteller'] === '') { return wp_t('BILD.G_HERSTELLER'); }
    if ($befehl === 'sgready' && empty($c['sg_ein'])) { return wp_t('BILD.G_SG_AUS'); }
    $h = wp_hersteller_info($c['hersteller']);
    if ($h && !empty($h['budget']) && is_dir(wp_paths()['bestand']) && !wp_budget_frei($c['hersteller'])) { return wp_t('BILD.G_ABRUFE'); }
    return '';
}

function wp_schaubild_linie()
{
    static $L = null;
    if ($L !== null) { return $L; }
    $L = array(
        't' => 'wp_t',
        'titel' => wp_t('ALLG.TITEL'),
        'bild' => 'wp_schaubild',
        'cfg' => function () { return wp_config(false); },
        'speichern' => function ($block) {
            $c = wp_config(false);
            $c['schaubild'] = $block;
            return wp_config_write($c) ? true : wp_t('BILD.F_SPEICHERN');
        },
        'befehle' => function () {
            $p = wp_paths();
            $f = basename(dirname(__DIR__)) === 'plugins' ? $p['home'] . '/bin/plugins/' . $p['plugin'] : dirname(__DIR__, 2) . '/bin';
            if (!is_file($f . '/befehle_zuordnung.php')) { return array(); }
            $z = require $f . '/befehle_zuordnung.php';
            $z['befehle']['sgready']['tun'] = function ($w, $t) { return wp_befehl_bruecke(wp_befehl_ausfuehren('sgready', array('stufe' => (string) $w), 'web')); };
            $z['befehle']['ww_boost']['tun'] = function ($w, $t) { return wp_befehl_bruecke(wp_befehl_ausfuehren('ww_boost', array('ein' => (string) $w), 'web')); };
            return $z;
        },
        'sperre' => 'wp_schaubild_sperre',
    );
    return $L;
}

}
return wp_schaubild_linie();
