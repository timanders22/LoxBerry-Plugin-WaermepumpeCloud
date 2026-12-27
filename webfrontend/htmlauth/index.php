<?php
/**
 * Waermepumpe Cloud fuer LoxBerry - Bedienoberflaeche
 *
 * NUR Oberflaeche. Der Datenabruf steht in bin/wp_abruf.php, der Endpunkt
 * fuer den Miniserver in webfrontend/html/index.php. Drei Aufgaben, drei
 * Dateien - ein Plugin, das beim Aufruf der Oberflaeche die Herstellercloud
 * anfragt, waere bei Daikin nach ein paar Klicks am Tagesbudget.
 */

require_once __DIR__ . '/eingaben.php';
eingaben_pruefen(array('tts_ziel_art' => 1, 'tts_ziel_ein' => 1, 'tts_ziel_laut' => 1, 'tts_ziel_loeschen' => 1,
    'tts_ziel_sprache' => 1, 'tts_ziel_wo' => 1));
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
require_once __DIR__ . '/wp_lib.php';
require_once __DIR__ . '/wp_test.php';

/* ACHTUNG, hier lag bis 0.9.11 ein Fehler, der die ganze Seite gekostet hat.
 *
 * Die Variable hiess `$p` - ein Name, der in jedem fremden Quelltext vorkommt.
 * `require_once` bindet im GLEICHEN Gueltigkeitsbereich ein: was die
 * LoxBerry-Bibliothek in Zeile 3 unten an `$p` schreibt (und sei es nur als
 * Schleifenvariable), ueberschreibt das, was hier oben steht. Gemessen am
 * 17.08.2026 auf dem Geraet: Zeile 2 fand die Datei noch mit richtigem Pfad,
 * Zeile 4 suchte danach unter `/libs/phplib/loxberry_web.php` - also ab dem
 * Wurzelverzeichnis, weil `home` verschwunden war. Ergebnis: HTTP 500 mit
 * leerem Rumpf, die Oberflaeche war nie erreichbar.
 *
 * Zwei Vorkehrungen, beide noetig:
 *   1. Der Name traegt das Plugin-Kuerzel - so machen es 38 von 41 Linien im
 *      Bestand. Nur EVCC, SignalBot und dieses Plugin hiessen `$p`.
 *   2. Der Heimatpfad wird VOR dem Einbinden in eine eigene Zeichenkette
 *      gerettet. Damit ist die zweite Zeile auch dann richtig, wenn eine
 *      kuenftige Bibliotheksfassung wieder etwas anderes ueberschreibt.
 */
$wp_p = wp_paths();
$wp_home = (string) $wp_p['home'];
if ($wp_home !== '' && file_exists($wp_home . '/libs/phplib/loxberry_system.php')) {
    require_once $wp_home . '/libs/phplib/loxberry_system.php';
    require_once $wp_home . '/libs/phplib/loxberry_web.php';
    // Nach dem Einbinden neu holen: wp_paths() haelt seinen eigenen Zwischen-
    // stand, der Aufruf kostet nichts und stellt sicher, dass unten wirklich
    // die Pfade dieses Plugins stehen.
    $wp_p = wp_paths();
}

/* Drei Stellen gehoeren immer zusammen: Reiterleiste, Bereich (sm-seite mit
   gleicher id) und diese Positivliste. Fehlt ein Name hier, ist der Reiter
   sichtbar und anklickbar - aber nach jedem Absenden springt die Seite
   zurueck auf Einstellungen. */
/* EINE Quelle fuer Reihenfolge, Positivliste und Beschriftung. Die Namen
 * standen bis 0.9.0 an drei Stellen: in diesem Muster, in der Reiterleiste
 * und in den sechs Flaechen-ids. Wer einen Reiter ergaenzt und eine davon
 * vergisst, bekommt keinen Fehler, sondern eine Seite, die nach jedem
 * Absenden auf Einstellungen zurueckspringt. */
$wp_reiter_ids = array('settings', 'schaubild', 'sgready', 'mqtt', 'loxone', 'test', 'log');
$wp_muster = '/^tab-(' . implode('|', $wp_reiter_ids) . ')\z/';
$wp_tab = preg_match($wp_muster, (string) (isset($_POST['activetab']) ? $_POST['activetab'] : ''))
    ? (string) $_POST['activetab'] : 'tab-settings';
/* is_array() vor der Umwandlung, nicht nur (string).
 *
 * Mit ?form[]=test liefert $_GET['form'] ein Array. Nachgemessen: es gibt
 * KEINEN TypeError, wie manchmal vermutet - es gibt "Array to string
 * conversion" (7.4 Notice, 8.1 Warning), und preg_match liefert 0, der
 * Reiter faellt also richtig auf Einstellungen zurueck. Die Meldung steht
 * aber in der Seite.
 *
 * Ein blosses (string) davor hilft NICHT: eine Array-in-Zeichenkette-
 * Umwandlung meldet genau dasselbe. Nur die Typpruefung schweigt. */
if (isset($_GET['form']) && !is_array($_GET['form'])
    && preg_match($wp_muster, 'tab-' . (string) $_GET['form'])) {
    $wp_tab = 'tab-' . (string) $_GET['form'];
}

$wp_post = (isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '') === 'POST';
$wp_meldungen = array();
$wp_fehler = array();
$wp_testausgabe_flash = '';
/* X-2 (Regeln/04, Bauliste O2): nach einer Beanstandung reisen die Eingaben des
 * einen Formulars in der Einmalmeldung mit und stehen wieder im Formular, die
 * beanstandeten Felder markiert. Geheimnisse (Passwort, Client Secret,
 * EMS-Token, Codes) reisen nie mit. Ueber $GLOBALS, weil die Helfer unten sie
 * auch lesen, wenn diese Datei in einer Funktion eingebunden wird. */
$GLOBALS['wp_eingaben'] = array();
$GLOBALS['wp_falsch'] = array();
$wp_sb = require __DIR__ . '/schaubild_linie.php';
$wp_sb_felder = wp_fmt() . '<input data-role="none" type="hidden" name="activetab" value="tab-schaubild">';
if (!$wp_post) {
    schaubild_abruf($wp_sb, $wp_sb_felder);
    /* Das Ergebnis des vorigen POST (siehe wp_einmalmeldung_lesen). */
    $wp_flash = wp_einmalmeldung_lesen();
    foreach (array('meldungen' => 'wp_meldungen', 'fehler' => 'wp_fehler') as $wp_fk => $wp_fv) {
        if (!empty($wp_flash[$wp_fk]) && is_array($wp_flash[$wp_fk])) {
            foreach ($wp_flash[$wp_fk] as $wp_fz) { ${$wp_fv}[] = (string) $wp_fz; }
        }
    }
    if (!empty($wp_flash['testausgabe'])) { $wp_testausgabe_flash = (string) $wp_flash['testausgabe']; }
    if (!empty($wp_flash['eingaben']) && is_array($wp_flash['eingaben'])) {
        foreach ($wp_flash['eingaben'] as $wp_fk => $wp_fz) {
            if (is_string($wp_fk) && is_string($wp_fz)) { $GLOBALS['wp_eingaben'][$wp_fk] = $wp_fz; }
        }
    }
    if (!empty($wp_flash['falsch']) && is_array($wp_flash['falsch'])) {
        foreach ($wp_flash['falsch'] as $wp_fz) {
            if (is_string($wp_fz)) { $GLOBALS['wp_falsch'][] = $wp_fz; }
        }
    }
}

/* ---------------------------------------------------------------- *
 * Der Wachposten - EIN Posten, vor allen Handlern.
 * Abgewiesen heisst gemeldet, und es wird NICHTS ausgefuehrt: $_POST
 * wird geleert, nur der aktive Reiter bleibt stehen, damit der Bediener
 * nach der Abweisung dort steht, wo er war.
 * ---------------------------------------------------------------- */
wp_geheim_heilen();
$wp_wache = wp_wachposten();
if ($wp_wache !== '') {
    $wp_reiter_merk = isset($_POST['activetab']) && is_string($_POST['activetab'])
        ? (string) $_POST['activetab'] : null;
    $_POST = array();
    if ($wp_reiter_merk !== null) {
        $_POST['activetab'] = $wp_reiter_merk;
    }
    $wp_fehler[] = $wp_wache;
}

$wp_testausgabe = $wp_testausgabe_flash;

/** Ein Formularfeld holen: nur Steuerzeichen entfernen, sonst nichts.
 *  Ein preg_replace auf eine Positivliste zerstoert eingefuegte Adressen -
 *  aus http://... wird dann http192168 und niemand sieht, warum. */
function wp_g($feld, $vorgabe = '')
{
    if (!isset($_POST[$feld])) { return $vorgabe; }
    return trim(preg_replace('/[\x00-\x1F\x7F]/', '', (string) $_POST[$feld]));
}

/** Der Wert eines Feldes: nach einer Beanstandung die Eingabe, sonst $wert. */
function wp_ein($feld, $wert)
{
    return array_key_exists($feld, $GLOBALS['wp_eingaben']) ? (string) $GLOBALS['wp_eingaben'][$feld] : $wert;
}

/** Ein Haken: nach einer Beanstandung wie eingegeben, sonst $an. */
function wp_an($feld, $an)
{
    return array_key_exists($feld, $GLOBALS['wp_eingaben']) ? $GLOBALS['wp_eingaben'][$feld] === '1' : (bool) $an;
}

/** Markierung eines beanstandeten Feldes (Attribut, oder ''). */
function wp_mark($feld)
{
    return in_array($feld, $GLOBALS['wp_falsch'], true)
        ? ' style="outline:2px solid #b00000;background:#fdecec;" aria-invalid="true"' : '';
}

/**
 * Bei einer Beanstandung: nichts speichern, ehrliche Ueberschrift, Eingaben
 * merken (Bauliste O1/O2). $felder sind Textfelder, $haken Ankreuzfelder,
 * $falsch die beanstandeten. Geheimnisse stehen in keiner der Listen.
 * Ein Wert, der kein gueltiges UTF-8 ist, reist nicht mit - er wuerde die
 * Einmalmeldung samt Beanstandung unschreibbar machen.
 */
function wp_nichts_gespeichert(&$fehler, $ab, $felder, $haken, $falsch)
{
    array_splice($fehler, $ab, 0, array(wp_t('EINST.NICHTS_GESPEICHERT')));
    $e = array();
    foreach ($felder as $f) {
        if (!isset($_POST[$f]) || is_array($_POST[$f])) { continue; }
        $v = (string) $_POST[$f];
        if (preg_match('//u', $v) !== 1 || strlen($v) > WP_ZUORDNUNG_MAX * 4) { continue; }
        $e[$f] = $v;
    }
    foreach ($haken as $f) { $e[$f] = !empty($_POST[$f]) ? '1' : '0'; }
    $GLOBALS['wp_eingaben'] = $e;
    $GLOBALS['wp_falsch'] = array_values(array_unique($falsch));
}

/* ================= Schaubild (schaubild.php, schaubild_linie.php) ================= */
if ($wp_post && isset($_POST['action']) && $_POST['action'] === 'schaubild') {
    list($wp_sb_ok, $wp_sb_satz) = schaubild_absenden($wp_sb, $_POST);
    if ($wp_sb_ok) { $wp_meldungen[] = wp_e($wp_sb_satz); } else { $wp_fehler[] = wp_e($wp_sb_satz); }
    $wp_tab = 'tab-schaubild';
}

$wp_cfg = wp_config();
$wp_geh = wp_geheim();

/* ==================================================================
 * DIE HANDLER STEHEN VOR lbheader() - DAS IST BAUVORSCHRIFT
 * ==================================================================
 *
 * Stand der Kopf davor, war er beim Aufruf von header() schon
 * geschrieben - "Cannot modify header information", und der Knopf
 * "Einstellungen sichern" lieferte eine Seite mit angehaengtem JSON
 * statt einer Datei.
 *
 * Am PHP-CLI ist das unsichtbar: header() ist dort wirkungslos und
 * headers_sent() immer falsch. Und wer OHNE gueltiges Formularmerkmal
 * misst, wird vom Wachposten abgewiesen, bevor der Handler anlaeuft.
 * Beides hat den Fehler lange verdeckt.
 *
 * Reihenfolge: Bibliothek, Konfiguration, Wachposten, Reiterwahl,
 * ALLE Handler samt Downloads, dann erst lbheader(), dann HTML.
 * ================================================================== */
/* ================= Vorlage herunterladen ================= */
if ($wp_post && isset($_POST['download'])) {
    $v = ($_POST['download'] === 'xml_out') ? wp_vorlage_aus() : wp_vorlage_ein();
    while (ob_get_level() > 0) { @ob_end_clean(); }
    header('Content-Type: application/x-download');
    // Die Anfuehrungszeichen um den Dateinamen sind Pflicht - ohne sie bricht
    // jeder Name, der ein Leerzeichen enthaelt.
    header('Content-Disposition: attachment; filename="' . $v[0] . '"');
    header('Content-Length: ' . strlen($v[1]));
    echo $v[1];
    exit;
}

/* ================= Vorlage der MQTT-Befehle (Gruppe 4 / MQTT, 0.9.35) =================
 * Eigener Ausgang "Wärmepumpe Cloud MQTT-Befehle" aus der Tabelle der Befehlsbruecke (bb_vorlage(),
 * wp_befehle_vorlage()). Liest nur. */
if ($wp_post && isset($_POST['vorlage_bb'])) {
    $wp_bv = wp_befehle_vorlage();
    if (is_array($wp_bv)) {
        while (ob_get_level() > 0) { @ob_end_clean(); }
        header('Content-Type: application/x-download');
        header('Content-Disposition: attachment; filename="' . $wp_bv[0] . '"');
        header('Content-Length: ' . strlen($wp_bv[1]));
        echo $wp_bv[1];
        exit;
    }
    $wp_fehler[] = wp_t('BEFEHL.FEHLER_VORLAGE');
    $wp_tab = 'tab-loxone';
}

/* ================= Zugangsdaten speichern ================= */
/* NICHTS SPEICHERN BEI EINER BEANSTANDUNG - in allen vier Formularen dieses
 * Reiters und im Reiter SG Ready (Entscheidung Nr. 16, Bauliste O1).
 *
 * Bis 0.9.26 stand hier "Melden, nicht blockieren": jede Pruefung uebernahm ihr
 * Feld nur im gueltigen Fall, gespeichert wurde der Rest. Gemessen
 * (waermepumpe_agenten/oberflaeche Befund 1): zone=99 plus drei gueltige
 * Aenderungen - die drei landeten in der Datei, darueber stand "Einstellungen
 * gespeichert." UND die Beanstandung; MQTT-Haken aus mit falschem Thema - der
 * Haken war aus; E-Mail ohne @ mit neuem Passwort - das Passwort war
 * gespeichert. Jetzt bleibt bei JEDER Beanstandung alles, wie es war; die
 * Ueberschrift sagt "Es wurde nichts gespeichert", die Eingaben kommen
 * markiert zurueck (X-2), Geheimnisse nie (wp_nichts_gespeichert()). */
if ($wp_post && isset($_POST['speichern_zugang'])) {
    $wp_f0 = count($wp_fehler);
    $wp_ff = array();
    $neu = $wp_geh;
    $h = wp_g('hersteller');
    if (!wp_hersteller_info($h)) {
        $wp_fehler[] = wp_t('EINST.FEHLER_HERSTELLER');
        $wp_ff[] = 'hersteller';
    } else {
        $wp_cfg['hersteller'] = $h;
    }

    if ($h === 'vaillant') {
        // Marke und Land bestimmen den Anmeldebereich - geprueft gegen die
        // Liste, nicht gegen ein Muster. Ausgewertet nur, wenn das Feld auch
        // abgeschickt wurde (es steht nur bei gespeichertem Vaillant im
        // Formular); fehlt es, bleibt der bisherige Wert.
        $mk = isset($_POST['marke']) ? wp_g('marke') : (string) $wp_cfg['marke'];
        $wp_marken = wp_va_marken();
        if (!isset($wp_marken[$mk])) {
            $wp_fehler[] = wp_t('EINST.FEHLER_MARKE');
            $wp_ff[] = 'marke';
        } else {
            $wp_cfg['marke'] = $mk;
            $ld = isset($_POST['land']) ? wp_g('land') : (string) $wp_cfg['land'];
            $erlaubt = wp_va_laender($mk);
            if (!$erlaubt) {
                $wp_cfg['land'] = '';     // diese Marke kennt kein Land
            } elseif (!isset($erlaubt[$ld])) {
                $wp_fehler[] = wp_t('EINST.FEHLER_LAND');
                $wp_ff[] = 'land';
            } else {
                $wp_cfg['land'] = $ld;
            }
        }
    }

    if ($h === 'emsesp') {
        // Die Adresse des Gateways: Form pruefen, nicht den Inhalt. Das Feld
        // gibt es nur bei gespeichertem EMS-ESP - sonst bleibt der Wert.
        if (isset($_POST['ems_url'])) {
            $u = trim(wp_g('ems_url'));
            if ($u !== '' && !preg_match('#^https?://#i', $u)) {
                $wp_fehler[] = sprintf(wp_t('EINST.FEHLER_EMS_URL'), wp_e($u));
                $wp_ff[] = 'ems_url';
            } else {
                $wp_cfg['ems_url'] = rtrim($u, '/');
            }
        }
        $tk = wp_g('ems_token');
        if ($tk !== '') {
            // Ein JWT hat drei durch Punkte getrennte Teile.
            if (substr_count($tk, '.') !== 2 || strlen($tk) < 40) {
                $wp_fehler[] = wp_t('EINST.FEHLER_EMS_TOKEN');
                $wp_ff[] = 'ems_token';
            } else {
                $neu['ems_token'] = $tk;
            }
        }
        if (!empty($_POST['ems_token_loeschen'])) { $neu['ems_token'] = ''; }

    } elseif ($h === 'melcloud' || $h === 'vaillant') {
        $b = wp_g('benutzer');
        if ($b !== '') {
            if (!filter_var($b, FILTER_VALIDATE_EMAIL)) {
                $wp_fehler[] = wp_t('EINST.FEHLER_EMAIL');
                $wp_ff[] = 'benutzer';
            } else {
                $neu['benutzer'] = $b;
            }
        }
        // Leere Felder loeschen nichts: kommt das Passwortfeld leer zurueck,
        // bleibt das gespeicherte stehen. Geloescht wird ueber den Haken.
        $pw = wp_g('passwort');
        if ($pw !== '') { $neu['passwort'] = $pw; }
        if (!empty($_POST['passwort_loeschen'])) { $neu['passwort'] = ''; }
        if ($neu['passwort'] !== '' && $neu['benutzer'] === '') {
            $wp_fehler[] = wp_t('EINST.FEHLER_PW_OHNE_BENUTZER');
            $wp_ff[] = 'benutzer';
        }
    } elseif ($h !== 'emsesp') {
        $ci = wp_g('client_id');
        if ($ci !== '') {
            // Beide Anbieter geben eine GUID aus.
            if (!preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/', $ci)) {
                $wp_fehler[] = wp_t('EINST.FEHLER_CLIENTID');
                $wp_ff[] = 'client_id';
            } else {
                $neu['client_id'] = $ci;
            }
        }
        $cs = wp_g('client_secret');
        if ($cs !== '') {
            if (strlen($cs) < 16) {
                $wp_fehler[] = wp_t('EINST.FEHLER_SECRET');
                $wp_ff[] = 'client_secret';
            } else {
                $neu['client_secret'] = $cs;
            }
        }
        if (!empty($_POST['secret_loeschen'])) { $neu['client_secret'] = ''; }

        if ($h === 'onecta') {
            $ru = wp_g('redirect_uri');
            if ($ru !== '') {
                if (!preg_match('#^https?://#i', $ru)) {
                    $wp_fehler[] = wp_t('EINST.FEHLER_REDIRECT');
                    $wp_ff[] = 'redirect_uri';
                } else {
                    $neu['redirect_uri'] = $ru;
                }
            }
        }
    }

    if (count($wp_fehler) > $wp_f0) {
        wp_nichts_gespeichert($wp_fehler, $wp_f0,
            array('hersteller', 'marke', 'land', 'benutzer', 'ems_url', 'client_id', 'redirect_uri'),
            array(), $wp_ff);
    } else {
        $wp_alt_geh = wp_geheim();
        $okA = wp_geheim_write($neu);
        if ($okA && (!empty($_POST['ems_token_loeschen']) || !empty($_POST['passwort_loeschen']) || !empty($_POST['secret_loeschen']))
            && is_file($wp_p['geheim'] . '.kaputt')) { @unlink($wp_p['geheim'] . '.kaputt'); }
        $okB = wp_config_write($wp_cfg);
        foreach (array('client_id', 'client_secret', 'benutzer', 'passwort') as $wp_k) {
            if ((string) $wp_alt_geh[$wp_k] !== (string) $neu[$wp_k]) { wp_anmeldungen_verwerfen(); break; }
        }
        if ($okA && $okB) {
            $wp_meldungen[] = wp_t('EINST.GESPEICHERT');
            wp_log('Zugangsdaten gespeichert (Hersteller ' . $wp_cfg['hersteller'] . ')');
        } else {
            $wp_fehler[] = sprintf(wp_t('EINST.FEHLER_SPEICHERN'), wp_e($wp_p['configdir']));
        }
    }
    $wp_cfg = wp_config();
    $wp_geh = wp_geheim();
    $wp_tab = 'tab-settings';
}

/* ================= Onecta: Code einloesen ================= */
if ($wp_post && isset($_POST['onecta_code'])) {
    $code = wp_g('code');
    if ($code === '') {
        $wp_fehler[] = wp_t('EINST.FEHLER_CODE_LEER');
    } else {
        // Wer die ganze Adresse aus der Adresszeile einfuegt, meint den Code
        // darin - also herausloesen, statt die Eingabe abzuweisen.
        if (preg_match('/[?&]code=([^&\s]+)/', $code, $m)) { $code = urldecode($m[1]); }
        list($ok, $grund) = wp_oc_code_einloesen($code);
        if ($ok) {
            $wp_meldungen[] = wp_t('EINST.CODE_OK');
            wp_log('Onecta: Anmeldung abgeschlossen');
        } elseif ($grund === 'ERNEUERUNG_NICHT_GESPEICHERT') {
            // Bauliste C8: eingeloest, aber nicht gespeichert - das ist KEIN
            // Erfolg, und der Grund ist nicht "Code abgelaufen".
            $wp_fehler[] = sprintf(wp_t('EINST.ERNEUERUNG_NICHT_GESPEICHERT'), wp_e($wp_p['configdir']));
        } else {
            $wp_fehler[] = sprintf(wp_t('EINST.CODE_FEHL'), wp_e($grund));
        }
    }
    $wp_geh = wp_geheim();
    $wp_tab = 'tab-settings';
}

/* ================= myVAILLANT: Anmeldung im Browser (NEU 0.9.22) ================= */
if ($wp_post && isset($_POST['va_browser_start'])) {
    // Bauliste C8: "Adresse neu" nur, wenn das Pruefwort abgelegt ist.
    if (wp_va_browser_starten() === '') {
        $wp_fehler[] = sprintf(wp_t('EINST.VA_BROWSER_START_FEHL'), wp_e(wp_paths()['tmpdir']));
    } else {
        $wp_meldungen[] = wp_t('EINST.VA_BROWSER_ADRESSE_NEU');
    }
    $wp_tab = 'tab-settings';
}
if ($wp_post && isset($_POST['va_browser_code'])) {
    $wp_vc = wp_g('va_code');
    if ($wp_vc === '') {
        $wp_fehler[] = wp_t('EINST.FEHLER_CODE_LEER');
    } else {
        list($ok, $grund) = wp_va_browser_einloesen($wp_vc);
        if ($ok) {
            wp_log('myVAILLANT: Anmeldung im Browser abgeschlossen');
            $wp_meldungen[] = wp_t('EINST.VA_BROWSER_OK');
        } elseif ($grund === 'ERNEUERUNG_NICHT_GESPEICHERT') {
            wp_log('myVAILLANT: Code eingeloest, Erneuerungsmerkmal NICHT gespeichert');
            $wp_fehler[] = sprintf(wp_t('EINST.ERNEUERUNG_NICHT_GESPEICHERT'), wp_e($wp_p['configdir']));
        } else {
            wp_log('myVAILLANT: Code aus dem Browser nicht eingeloest (' . $grund . ')');
            $wp_fehler[] = sprintf(wp_t('EINST.VA_BROWSER_FEHL'), wp_e($grund));
        }
    }
    $wp_tab = 'tab-settings';
}

/* ================= Geraet und Takt speichern ================= */
if ($wp_post && isset($_POST['speichern_geraet'])) {
    $wp_f0 = count($wp_fehler);
    $wp_ff = array();
    $wp_stand_vor = wp_stand();
    /* Kennungen werden GEPRUEFT, nicht gefiltert (seit 0.9.10). */
    foreach (array('geraet', 'gebaeude', 'system') as $wp_kf) {
        $wp_kw = trim(wp_g($wp_kf, (string) $wp_cfg[$wp_kf]));
        if ($wp_kw !== '' && !preg_match('/^[A-Za-z0-9_\-]{1,128}$/', $wp_kw)) {
            $wp_fehler[] = sprintf(wp_t('EINST.FEHLER_KENNUNG'),
                wp_e(wp_t('EINST.L_' . strtoupper($wp_kf))), wp_e($wp_kw));
            $wp_ff[] = $wp_kf;
            continue;
        }
        $wp_cfg[$wp_kf] = $wp_kw;
    }

    // Den MELCloud-Geraetetyp aus der Suche uebernehmen, statt ihn erfragen
    // zu lassen.
    if ($wp_cfg['hersteller'] === 'melcloud' && $wp_cfg['geraet'] !== '') {
        $wp_gefunden = false;
        foreach ($wp_stand_vor['geraete'] as $wp_d) {
            if ((string) $wp_d['id'] === $wp_cfg['geraet']) {
                $wp_cfg['geraetetyp'] = isset($wp_d['typ']) ? (int) $wp_d['typ'] : -1;
                if ($wp_cfg['gebaeude'] === '' && $wp_d['system'] !== '') {
                    $wp_cfg['gebaeude'] = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $wp_d['system']);
                }
                $wp_gefunden = true;
                break;
            }
        }
        if (!$wp_gefunden) { $wp_cfg['geraetetyp'] = -1; }
    }

    if ($wp_cfg['hersteller'] === 'vaillant') {
        /* Zone, Warmwasserkreis, Laufzeit der Schnellabweichung und das
         * Fenster der Arbeitszahl. Was ausserhalb liegt, wird abgewiesen. */
        foreach (array(
            'zone'         => array(0, 10),
            'dhw'          => array(0, 255),
            'veto_stunden' => array(1, 24),
            'cop_tage'     => array(1, 365),
        ) as $wp_f => $wp_gr) {
            $wp_w = trim(wp_g($wp_f, (string) $wp_cfg[$wp_f]));
            if (!preg_match('/^[0-9]+$/', $wp_w)) {
                $wp_fehler[] = sprintf(wp_t('EINST.FEHLER_ZAHL'), wp_t('EINST.L_' . strtoupper($wp_f)));
                $wp_ff[] = $wp_f;
                continue;
            }
            if ((int) $wp_w < $wp_gr[0] || (int) $wp_w > $wp_gr[1]) {
                $wp_fehler[] = sprintf(wp_t('EINST.FEHLER_BEREICH'),
                    wp_t('EINST.L_' . strtoupper($wp_f)), $wp_gr[0], $wp_gr[1]);
                $wp_ff[] = $wp_f;
                continue;
            }
            $wp_cfg[$wp_f] = (int) $wp_w;
        }
        $wp_cfg['cop_ein'] = isset($_POST['cop_ein']) ? 1 : 0;

        /* Wechselt das System, wird die Reglerart beim naechsten Abruf neu
         * ermittelt. */
        $wp_alt = wp_config();
        if ((string) $wp_alt['system'] !== (string) $wp_cfg['system']) {
            $wp_cfg['regler'] = '';
        }
    }

    /* Takt und Schreibreserve: GEPRUEFT, nicht gekappt und nicht angehoben
     * (Entscheidung Nr. 19, Bauliste O3). Bis 0.9.26 wurde der Takt mit (int)
     * gelesen - "1200.7" wurde 1200, "600abc" 600, 99999 stand so in der Datei,
     * und bei Onecta hob wp_config() einen zu kleinen Takt still auf den
     * Budgettakt an (gemessen, waermepumpe_agenten/oberflaeche Befund 3). Die
     * Untergrenze ist dieselbe Rechnung wie in wp_config(), jetzt beanstandet. */
    $info = wp_hersteller_info($wp_cfg['hersteller']);
    if ($info && !empty($info['budget'])) {
        $wp_res = trim(wp_g('budget_schreiben', (string) $wp_cfg['budget_schreiben']));
        // Hoechstens 150: mehr kappt wp_config() ohnehin.
        $wp_res_max = min(150, (int) $info['budget'] - 10);
        if (!preg_match('/^[0-9]+$/', $wp_res) || (int) $wp_res > $wp_res_max) {
            $wp_fehler[] = sprintf(wp_t('EINST.FEHLER_RESERVE'), $wp_res_max);
            $wp_ff[] = 'budget_schreiben';
        } else {
            $wp_cfg['budget_schreiben'] = (int) $wp_res;
        }
    }
    $takt = trim(wp_g('takt', (string) $wp_cfg['takt']));
    $wp_unten = wp_takt_untergrenze($wp_cfg['hersteller'], (int) $wp_cfg['budget_schreiben']);
    if (!preg_match('/^[0-9]+$/', $takt)) {
        $wp_fehler[] = sprintf(wp_t('EINST.FEHLER_ZAHL'), wp_t('EINST.L_TAKT'));
        $wp_ff[] = 'takt';
    } elseif ((int) $takt < $wp_unten) {
        $wp_fehler[] = sprintf(wp_t('EINST.FEHLER_TAKT'), (int) $takt, $wp_unten,
                               wp_e($info ? $info['name'] : ''));
        $wp_ff[] = 'takt';
    } elseif ((int) $takt > 3600) {
        $wp_fehler[] = sprintf(wp_t('EINST.FEHLER_BEREICH'), wp_e(wp_t('EINST.L_TAKT')), $wp_unten, 3600);
        $wp_ff[] = 'takt';
    } else {
        $wp_cfg['takt'] = (int) $takt;
    }

    if ($wp_cfg['hersteller'] === 'emsesp') {
        $hc = trim(wp_g('ems_hc', (string) $wp_cfg['ems_hc']));
        if (!preg_match('/^[0-9]+$/', $hc) || (int) $hc < 1 || (int) $hc > 8) {
            $wp_fehler[] = sprintf(wp_t('EINST.FEHLER_BEREICH'), wp_e(wp_t('EINST.L_EMS_HC')), 1, 8);
            $wp_ff[] = 'ems_hc';
        } else {
            $wp_cfg['ems_hc'] = (int) $hc;
        }
        $wp_cfg['ems_thermostat'] = !empty($_POST['ems_thermostat']) ? 1 : 0;

        $art = wp_g('ems_sg_art', (string) $wp_cfg['ems_sg_art']);
        if (!in_array($art, array('nachbildung', 'klemmen'), true)) {
            $wp_fehler[] = sprintf(wp_t('EINST.FEHLER_AUSWAHL'), wp_e(wp_t('EINST.L_EMS_SG_ART')));
            $wp_ff[] = 'ems_sg_art';
        } else {
            $wp_cfg['ems_sg_art'] = $art;
        }
        foreach (array('ems_gpio1', 'ems_gpio4') as $wp_gf) {
            $v = trim(wp_g($wp_gf, (string) $wp_cfg[$wp_gf]));
            if (!preg_match('/^[0-9]+$/', $v) || (int) $v > 48) {
                $wp_fehler[] = sprintf(wp_t('EINST.FEHLER_BEREICH'),
                    wp_e(wp_t('EINST.L_' . strtoupper($wp_gf))), 0, 48);
                $wp_ff[] = $wp_gf;
            } else {
                $wp_cfg[$wp_gf] = (int) $v;
            }
        }
        /* "Klemmen" ohne zwei verschiedene Pins waere ein eingeschalteter
         * Schalter, der nichts tut - beanstandet, und es wird nichts
         * gespeichert (bis 0.9.26 fiel nur dieser Weg auf den alten Wert
         * zurueck, der Rest wurde gespeichert). */
        if ($wp_cfg['ems_sg_art'] === 'klemmen'
            && ((int) $wp_cfg['ems_gpio1'] <= 0 || (int) $wp_cfg['ems_gpio4'] <= 0)) {
            $wp_fehler[] = wp_t('EINST.FEHLER_EMS_GPIO');
            $wp_ff[] = 'ems_gpio1';
            $wp_ff[] = 'ems_gpio4';
        }
        if ($wp_cfg['ems_sg_art'] === 'klemmen'
            && (int) $wp_cfg['ems_gpio1'] === (int) $wp_cfg['ems_gpio4']
            && (int) $wp_cfg['ems_gpio1'] > 0) {
            $wp_fehler[] = wp_t('EINST.FEHLER_EMS_GPIO_GLEICH');
            $wp_ff[] = 'ems_gpio1';
            $wp_ff[] = 'ems_gpio4';
        }
    }

    /* mqtt_ein und mqtt_topic werden hier NICHT angefasst: sie wohnen im
     * Reiter MQTT und haben dort ein eigenes Formular. */

    if (count($wp_fehler) > $wp_f0) {
        wp_nichts_gespeichert($wp_fehler, $wp_f0,
            array('geraet', 'gebaeude', 'system', 'zone', 'dhw', 'veto_stunden', 'cop_tage', 'takt',
                  'budget_schreiben', 'ems_hc', 'ems_sg_art', 'ems_gpio1', 'ems_gpio4'),
            array('cop_ein', 'ems_thermostat'), $wp_ff);
    } elseif (wp_config_write($wp_cfg)) {
        $wp_meldungen[] = wp_t('EINST.GESPEICHERT');
    } else {
        $wp_fehler[] = sprintf(wp_t('EINST.FEHLER_SPEICHERN'), wp_e($wp_p['configdir']));
    }
    $wp_cfg = wp_config();
    $wp_tab = 'tab-settings';
}

/* ---------------- MQTT (eigener Reiter, eigenes Formular) ----------------
 *
 * Eigenes Formular UND eigener Handler gehoeren zusammen. Loesten beide
 * Formulare denselben Handler aus, setzte dieser die Haken des jeweils
 * nicht abgeschickten Formulars per isset() auf 0. */
if ($wp_post && isset($_POST['save_mqtt'])) {
    $wp_f0 = count($wp_fehler);
    $wp_malt = wp_config();
    $wp_mcfg = $wp_malt;
    $wp_mcfg['mqtt_ein'] = !empty($_POST['mqtt_ein']) ? 1 : 0;
    /* Gruppe 4 / MQTT (0.9.35): die beiden Haken der Befehlsbruecke (ab Werk aus). */
    $wp_mcfg['befehle_mqtt_ein'] = !empty($_POST['befehle_mqtt_ein']) ? 1 : 0;
    $wp_mcfg['befehle_mqtt_steuern'] = !empty($_POST['befehle_mqtt_steuern']) ? 1 : 0;
    /* PRUEFEN, nicht zurechtbiegen (seit 0.9.10). */
    $wp_mt = trim((string) (isset($_POST['mqtt_topic']) && !is_array($_POST['mqtt_topic'])
        ? $_POST['mqtt_topic'] : ''));
    if ($wp_mt === '') {
        $wp_fehler[] = wp_t('EINST.FEHLER_TOPIC');
    } elseif (!preg_match('#^[A-Za-z0-9_\-]+(/[A-Za-z0-9_\-]+)*$#', $wp_mt)) {
        $wp_fehler[] = sprintf(wp_t('EINST.FEHLER_TOPIC_ZEICHEN'), wp_e($wp_mt));
    } elseif (hb_bereich($wp_mt) !== '' && $wp_mt !== (string) wp_config(false)['mqtt_topic']) {   // nur NEUE Eingaben: ein schon gespeichertes Praefix sperrt das Speichern
        // des Reiters nicht (Regeln/07; Bauart Einspeisebremse 0.9.25)
        /* 0.9.53 (Entscheidung des Hausherrn 23.11.2026 "Nur gemeinsame Bereiche", Regeln/07): kein Praefix auf einem
         * gemeinsamen Bereich unter haus/ - nur hier und beim Zurueckspielen, nicht in der Pruefung beim Lesen der
         * Konfiguration: ein schon gespeichertes bleibt in Betrieb, der Reiter Test meldet es. */
        $wp_fehler[] = sprintf(wp_t('HAUSBEREICH.FEHLER'), wp_e($wp_mt), wp_e(hb_bereich($wp_mt)));
    } else {
        $wp_mcfg['mqtt_topic'] = $wp_mt;
    }
    /* Bei einer Beanstandung wird auch der Haken NICHT uebernommen (Bauliste
     * O1; bis 0.9.26 "Das Gueltige speichern" - MQTT war danach aus). */
    if (count($wp_fehler) > $wp_f0) {
        wp_nichts_gespeichert($wp_fehler, $wp_f0, array('mqtt_topic'),
            array('mqtt_ein', 'befehle_mqtt_ein', 'befehle_mqtt_steuern'), array('mqtt_topic'));
    } elseif (wp_config_write($wp_mcfg)) {
        $wp_meldungen[] = wp_t('EINST.GESPEICHERT');
        // Das Abo wandert mit dem Praefix; der Rueckgabewert wird angesehen.
        if (!wp_abo_nachziehen(wp_config())) {
            $wp_fehler[] = wp_t('MQTT.ABO_SCHREIBFEHLER');
        }
        /* Gruppe 4 / MQTT (0.9.35): die Befehlsbruecke sofort schalten - der Waechter im Minutentakt startet
         * nach einem Start hoechstens alle 600 s neu (Stammfassung). */
        list($wp_bart, $wp_baus) = wp_bruecke_schalten();
        if ($wp_bart === 'ein') { $wp_meldungen[] = wp_t('BEFEHL.M_EIN'); }
        elseif ($wp_bart === 'aus') { $wp_meldungen[] = wp_t('BEFEHL.M_AUS'); }
        elseif ($wp_bart === 'start_fehl') { $wp_fehler[] = sprintf(wp_t('BEFEHL.M_START_FEHL'), wp_e($wp_baus)); }
        elseif ($wp_bart === 'stop_fehl') { $wp_fehler[] = sprintf(wp_t('BEFEHL.M_STOP_FEHL'), wp_e($wp_baus)); }
        /* Abraeumen beim Praefixwechsel und bei "MQTT aus", mit Nachlesen beim
         * Broker (Entscheidung Nr. 26, Bauliste M1). Das alte Praefix wird
         * VORHER vorgemerkt (neben dem Datenordner, uebersteht das Upgrade) und
         * erst gestrichen, wenn der Broker bestaetigt; die Deinstallation leert
         * alle vorgemerkten mit. Bis 0.9.26 standen nach einem Wechsel 7 Themen
         * des alten Praefixes weiter im Broker (waermepumpe_agenten/mqtt
         * Befund 5). */
        $wp_ap = (string) $wp_malt['mqtt_topic'];
        $wp_np = (string) $wp_mcfg['mqtt_topic'];
        $wp_liste = wp_mqtt_alte_praefixe();
        $wp_liste_neu = array_values(array_diff($wp_liste, array($wp_np)));
        if ($wp_ap !== $wp_np) {
            $wp_liste_neu[] = $wp_ap;
            wp_mqtt_alte_praefixe_setzen($wp_liste_neu);
            $wp_er = wp_mqtt_praefix_raeumen($wp_ap);
            $wp_meldungen[] = wp_mqtt_raeum_meldung($wp_er, $wp_ap);
            if ($wp_er['lage'] === 'ok') {
                wp_mqtt_alte_praefixe_setzen(array_diff($wp_liste_neu, array($wp_ap)));
            }
        } elseif ($wp_liste_neu !== $wp_liste) {
            wp_mqtt_alte_praefixe_setzen($wp_liste_neu);
        }
        if (!empty($wp_malt['mqtt_ein']) && empty($wp_mcfg['mqtt_ein'])) {
            $wp_er = wp_mqtt_praefix_raeumen($wp_np);
            $wp_meldungen[] = wp_mqtt_raeum_meldung($wp_er, $wp_np);
        }
    } else {
        $wp_fehler[] = sprintf(wp_t('EINST.FEHLER_SPEICHERN'), wp_e(wp_paths()['configdir']));
    }
    $wp_cfg = wp_config();
    $wp_tab = 'tab-mqtt';
}

/* ================= SG Ready speichern ================= */
if ($wp_post && isset($_POST['speichern_sg'])) {
    $wp_f0 = count($wp_fehler);
    $wp_ff = array();
    $wp_cfg['sg_ein']     = !empty($_POST['sg_ein']) ? 1 : 0;
    $wp_cfg['ww_boost_4'] = !empty($_POST['ww_boost_4']) ? 1 : 0;

    /* Ganze Zahlen werden GEPRUEFT, nicht mit (int) zurechtgebogen (Bauliste
     * O3; bis 0.9.26 wurde aus "3.9" eine 3 und aus "7.5" eine 7). */
    foreach (array('anhebung_3' => 15, 'anhebung_4' => 15) as $f => $max) {
        $v = trim(wp_g($f, (string) $wp_cfg[$f]));
        if (!preg_match('/^[0-9]+$/', $v) || (int) $v > $max) {
            $wp_fehler[] = sprintf(wp_t('EINST.FEHLER_BEREICH'), wp_e(wp_t('SG.L_' . strtoupper($f))), 0, $max);
            $wp_ff[] = $f;
        } else {
            $wp_cfg[$f] = (int) $v;
        }
    }
    foreach (array('sperre_max' => 'SG.L_SPERRE', 'anhebung_max' => 'SG.L_ANHEBUNG_MAX') as $f => $wp_lab) {
        $v = trim(wp_g($f, (string) $wp_cfg[$f]));
        if (!preg_match('/^[0-9]+$/', $v) || (int) $v < 5 || (int) $v > 720) {
            $wp_fehler[] = sprintf(wp_t('EINST.FEHLER_BEREICH'), wp_e(wp_t($wp_lab)), 5, 720);
            $wp_ff[] = $f;
        } else {
            $wp_cfg[$f] = (int) $v;
        }
    }
    /* Ein GELEERTES Feld heisst "selbst merken" (Bauliste O4): bis 0.9.26 blieb
     * dann der alte Wert stehen, und die Hilfe ("Leer lassen: dann merkt sich das
     * Plugin ... selbst") traf nach einmaligem Eintrag nicht mehr zu
     * (waermepumpe_agenten/oberflaeche Befund 4). Eine Eingabe wird als Zahl
     * geprueft, nicht mit (float) gelesen ("abc" wurde 0). */
    $bs = trim(wp_g('basis_soll', ''));
    if ($bs === '') {
        $wp_cfg['basis_soll'] = 0;
    } elseif (!wp_zahl_in($bs, 0, 90)) {
        $wp_fehler[] = sprintf(wp_t('EINST.FEHLER_BEREICH'), wp_e(wp_t('SG.L_BASIS')), 0, 90);
        $wp_ff[] = 'basis_soll';
    } else {
        $wp_cfg['basis_soll'] = (float) str_replace(',', '.', $bs);
    }

    if (count($wp_fehler) > $wp_f0) {
        wp_nichts_gespeichert($wp_fehler, $wp_f0,
            array('anhebung_3', 'anhebung_4', 'sperre_max', 'anhebung_max', 'basis_soll'),
            array('sg_ein', 'ww_boost_4'), $wp_ff);
    } elseif (wp_config_write($wp_cfg)) {
        $wp_meldungen[] = wp_t('SG.GESPEICHERT');
    } else {
        $wp_fehler[] = sprintf(wp_t('EINST.FEHLER_SPEICHERN'), wp_e($wp_p['configdir']));
    }
    $wp_cfg = wp_config();
    $wp_tab = 'tab-sgready';
}

/* ================= Feldzuordnung speichern ================= */
if ($wp_post && isset($_POST['speichern_zuordnung'])) {
    $wp_f0 = count($wp_fehler);
    $text = isset($_POST['zuordnung']) && !is_array($_POST['zuordnung']) ? (string) $_POST['zuordnung'] : '';
    /* Dieselbe Pruefung wie beim Zurueckspielen (wp_zuordnung_pruefen(),
     * Bauliste O5). Bis 0.9.26 wurden Steuerzeichen hier still entfernt, das
     * Zurueckspielen wies dagegen jeden Zeilenumbruch ab - die eigene Sicherung
     * mit mehrzeiliger Zuordnung liess sich nie zurueckspielen. */
    foreach (wp_zuordnung_pruefen($text) as $wp_m) { $wp_fehler[] = $wp_m; }
    if (count($wp_fehler) > $wp_f0) {
        wp_nichts_gespeichert($wp_fehler, $wp_f0, array('zuordnung'), array(), array('zuordnung'));
    } else {
        $wp_cfg['zuordnung'] = $text;
        if (wp_config_write($wp_cfg)) { $wp_meldungen[] = wp_t('TEST.ZUORDNUNG_GESPEICHERT'); }
        else { $wp_fehler[] = sprintf(wp_t('EINST.FEHLER_SPEICHERN'), wp_e($wp_p['configdir'])); }
    }
    $wp_cfg = wp_config();
    $wp_tab = 'tab-test';
}

/* ================= Ansagen speichern (Nr. 36 b, Stufe 2) =================
 * Der Formular-Baustein der gemeinsamen Sprachausgabe. Jede Beanstandung verhindert das Speichern
 * (Nr. 16); die Eingaben kommen markiert zurueck (X-2), die Sprechtoken nie. Ein leeres Tokenfeld
 * heisst "behalten", der Haken loescht, beides zugleich ist ein Widerspruch. */
if ($wp_post && isset($_POST['speichern_ansage'])) {
    $wp_f0 = count($wp_fehler);
    $wp_acfg = wp_config();
    $wp_tmangel = array();
    $wp_tbean = array();
    $wp_thinw = array();     // Welle Mehrfach-Ziele (Sprachmodul 1.2.1): Hinweise des Moduls, die das Speichern nicht verhindern
    $wp_acfg['tts'] = ansage_formular_lesen($_POST, wp_tts($wp_acfg), $wp_tmangel, $wp_tbean, wp_ansage_opt() + array(
                                            'ziele' => wp_mit_zielen(), 'token_vor_ort' => true, 'aus_gewinnt' => true), wp_ansage_k(), $wp_thinw);
    list($wp_acfg['ansage_regeln']) = ansage_regeln_formular($_POST, wp_ansage_regeln(wp_config()), array(), $wp_tmangel, $wp_tbean, wp_ansage_k());     // S2: Wann gesprochen wird (Stamm)
    // 0.9.53: der Block 'Meldungen an SignalBot' (eine Beanstandung haelt das Speichern an, wie die Ansage)
    $wp_acfg['meldung'] = meld_formular_lesen($_POST, isset($wp_acfg['meldung']) ? $wp_acfg['meldung'] : null, wp_meld_anlaesse(), $wp_tmangel, $wp_tbean, wp_meld_k(), wp_meld_haken_vorgabe());
    // 0.9.43: ein eingetipptes oder geloeschtes Sprechtoken ist nicht mehr vom Nachbarn; bis 0.9.42 ueberschrieb es der naechste Abgleich.
    $wp_acfg['ansage_token_herkunft'] = ansage_token_herkunft_formular($_POST, isset($wp_acfg['ansage_token_herkunft']) ? $wp_acfg['ansage_token_herkunft'] : array());
    foreach ($wp_tmangel as $wp_tm) { $wp_fehler[] = wp_e($wp_tm['text']); }
    foreach (wp_ansage_anlaesse() as $wp_ak) { $wp_acfg[$wp_ak] = !empty($_POST[$wp_ak]) ? 1 : 0; }
    if (count($wp_fehler) > $wp_f0) {
        $wp_ax = ansage_x2_felder(wp_ansage_opt());
        $wp_atext = array();
        $wp_ahaken = array_values(wp_ansage_anlaesse());
        $wp_ahaken[] = 'ansage_ruhe_ein';
        $wp_ahaken[] = 'ansage_tafel_ein';     // 0.9.43: Tafel und HomePod dazu
        $wp_ahaken[] = 'ansage_homepod_ein';
        foreach (array('ansage_ruhe_von', 'ansage_ruhe_bis', 'ansage_ruhe_bis_frei' /* 0.9.52, Stamm 1.5.0 */, 'ansage_sperre_min', 'ansage_tafel_namen', 'ansage_homepod_geraet') as $wp_an) { $wp_ax[] = $wp_an; }
        foreach ($wp_ax as $wp_an) {
            if (substr($wp_an, -9) === '_loeschen') { $wp_ahaken[] = $wp_an; } else { $wp_atext[] = $wp_an; }
        }
        wp_nichts_gespeichert($wp_fehler, $wp_f0, $wp_atext, $wp_ahaken, array_map('wp_ziele_x2_name', $wp_tbean));     // 0.9.37: name[N] -> name.N
        $GLOBALS['wp_eingaben'] += wp_ziele_x2_werte();     // Welle Mehrfach-Ziele (0.9.37): die Tabelle flach als name.N
    } elseif (wp_config_write($wp_acfg)) {
        $wp_meldungen[] = wp_t('EINST.GESPEICHERT');
        $wp_thl = array();     // Welle Mehrfach-Ziele (0.9.37): Hinweise des Moduls, maskiert in die Meldungen
        foreach ($wp_thinw as $wp_th) { $wp_thl[] = $wp_th['text']; }     // Welle Mehrfach-Ziele: erst nach dem Speichern
        foreach ($wp_thl as $wp_th1) { $wp_meldungen[] = wp_e($wp_th1); }
        wp_log('Ansagen gespeichert (Ausgabeart ' . (string) $wp_acfg['tts']['mode'] . ').');
    } else {
        $wp_fehler[] = sprintf(wp_t('EINST.FEHLER_SPEICHERN'), wp_e($wp_p['configdir']));
    }
    $wp_cfg = wp_config();
    $wp_tab = 'tab-settings';
}

/* ================= Testansage (Nr. 36 b): POST, Ergebnis als Einmalmeldung, dann 303 =================
 * Ins Protokoll nur die Kurzform ohne Text und Token. */
/* Welle Mehrfach-Ziele (Sprachmodul 1.2.1): die Knoepfe "Testansage an Ziel n" schicken ansage_test_ziel=n - es spricht
 * nur dieses Ziel; der bisherige Knopf spricht an alle Ziele gleichzeitig. Eine unbrauchbare Nummer spricht nichts. */
/* 0.9.53: Testmeldung an SignalBot (Knopf unter den Ansage-Regeln). */
if ($wp_post && isset($_POST['meld_test'])) {
    list($meld_ok, $meld_satz) = wp_meld_test();
    if ($meld_ok) { $wp_meldungen[] = wp_e($meld_satz); } else { $wp_fehler[] = wp_e($meld_satz); }
    $wp_tab = 'tab-test';
}
if ($wp_post && (isset($_POST['ansage_test']) || isset($_POST['ansage_test_ziel']))) {
    $wp_tk = wp_ansage_k();
    $wp_tnur = (isset($_POST['ansage_test_ziel']) && wp_mit_zielen()) ? ansage_test_ziel($_POST) : 0;
    if (isset($_POST['ansage_test_ziel']) && $wp_tnur === 0) {
        $wp_tr = array('stand' => 0, 'kennung' => 'ZIEL_UNBEKANNT|-', 'art' => '-', 'http' => 0, 'zeile' => '', 'zeichen' => 0);
    } elseif ($wp_tnur >= 1) {
        $wp_tr = ansage_testansage(wp_ansage_vor_ort(), $wp_tk, $wp_tnur);
    } else {
        $wp_tr = ansage_testansage(wp_ansage_vor_ort(), $wp_tk);
    }
    wp_log('Testansage' . ($wp_tnur >= 1 ? ' an Ziel ' . $wp_tnur : '') . ': ' . ansage_kurz($wp_tr));
    if ($wp_tr['stand'] === 1) {
        $wp_meldungen[] = wp_e(wp_t('DURCHSAGE.M_TEST_OK'));
    } elseif ($wp_tr['stand'] === -1) {
        $wp_meldungen[] = sprintf(wp_e(wp_t('DURCHSAGE.M_TEST_NICHTS')), wp_e(ansage_kennung_text($wp_tr['kennung'], $wp_tk)));
    } else {
        $wp_fehler[] = sprintf(wp_e(wp_t('DURCHSAGE.M_TEST_FEHL')), wp_e(ansage_kennung_text($wp_tr['kennung'], $wp_tk)));
    }
    $wp_tab = 'tab-test';
}

/* ================= Test-Aktionen ================= */
if ($wp_post && isset($_POST['test'])) {
    list($ok, $text) = wp_test_aktion((string) $_POST['test'], wp_g('zusatz'));
    $wp_testausgabe = $text;
    if (!$ok) { $wp_fehler[] = $text; $wp_testausgabe = ''; }
    $wp_cfg = wp_config();
    $wp_tab = 'tab-test';
}

/* ================= Protokoll leeren ================= */
if ($wp_post && isset($_POST['log_leeren'])) {
    /* Erfolg nur, wenn die Datei nachgelesen leer ist (Bauliste O7; bis 0.9.26
     * stand "Protokoll geleert." auch bei schreibgeschuetzter Datei mit 151 Byte,
     * waermepumpe_agenten/oberflaeche Befund 8). */
    $wp_ld = $wp_p['logdir'] . '/waermepumpe.log';
    $wp_lr = is_file($wp_ld) ? @file_put_contents($wp_ld, '') : 0;
    clearstatcache(true, $wp_ld);
    if (!is_file($wp_ld) || ($wp_lr === 0 && filesize($wp_ld) === 0)) {
        $wp_meldungen[] = wp_t('LOG.GELEERT');
    } else {
        $wp_fehler[] = sprintf(wp_t('LOG.LEEREN_FEHL'), (int) @filesize($wp_ld));
    }
    $wp_tab = 'tab-log';
}

$wp_stand = wp_stand();
$wp_info  = wp_hersteller_info($wp_cfg['hersteller']);


/* ---------------- Einstellungen sichern ----------------
 *
 * Ausgegeben wird die VOLLE Konfiguration - samt Aktionstoken und den
 * Zugangsdaten der Herstellercloud. Ohne sie waere die Datei nach dem
 * Zurueckspielen wertlos. Damit traegt sie Geheimnisse, und der Hinweis am
 * Knopf sagt das. Seit 0.9.48 baut das gemeinsame Sicherungsmodul Kopf und
 * Inhalt (wp_sicherung_bauen()); wuerde das eigene Zurueckspielen die Datei
 * abweisen, nennt der Kopf _warnung die Namen (X-3, nie Werte). */
if ($wp_post && isset($_POST['wp_sichern'])) {
    $wp_js = sicherung_json(wp_sicherung_bauen());
    if ($wp_js !== '') {
        while (ob_get_level() > 0) { @ob_end_clean(); }
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="waermepumpecloud_einstellungen_'
               . date('Ymd_His') . '.json"');
        echo $wp_js;
        exit;
    }
    $wp_fehler[] = wp_t('EINST.SICH_SCHREIBFEHLER');
}

/* ---------------- Einstellungen zurueckspielen ----------------
 *
 * 0.9.48: den Eingang prueft das gemeinsame Sicherungsmodul (sicherung_eingang()) - in jeder Linie gleich: zuerst
 * der Haken zurueck_ok (ohne ihn wird nichts gelesen und nichts geaendert), dann is_uploaded_file() (sonst liesse
 * sich jede Datei des Servers unterschieben) und die Groessengrenze des Moduls; erst danach wird die Datei gelesen.
 * Lesen, Pruefen und Speichern macht sicherung_zurueckspielen(): Unbekanntes wird verworfen und genannt, ein leerer
 * Wert laesst den bisherigen stehen, und bei einer Beanstandung wird GAR NICHTS geaendert (alle Beanstandungen). */
if ($wp_post && isset($_POST['wp_zurueck'])) {
    list($wp_roh, $wp_ab) = sicherung_eingang(wp_sicherung_beschreibung(), $_POST, $_FILES, 'wp_sicherung');
    if ($wp_ab !== null) {
        $wp_sm = sicherung_meldungen(wp_sicherung_beschreibung(), $wp_ab);
        foreach ($wp_sm['fehler'] as $wp_x) { $wp_fehler[] = $wp_x; }
    } else {
        $wp_b = wp_sicherung_beschreibung();
        $wp_spaet = array();
        $wp_geheim_anders = false;
        /* tts: Spaetliste der weiteren Ziele, mit dem geltenden Block vervollstaendigt, die geltenden Sprechtoken
         * bleiben (wie bis 0.9.47). */
        $wp_b['vorbereiten'] = function ($neu, $vorher, $r) use (&$wp_spaet) {
            return wp_sicherung_vorbereiten($neu, $vorher, $r, $wp_spaet);
        };
        /* Gespeichert wird genau der Stand, den das Modul liefert (Entscheidung des Hausherrn 15.11.2026), die
         * Zweitschrift zieht wp_config_write() mit. Die Zugangsdaten gehen nach geheim.json (samt Zweitschrift),
         * nur wenn die Sicherung sie traegt; Felder, die sie nicht traegt, hat das Modul mit dem geltenden Wert
         * gefuellt. Seit dem 18.11.2026 (Frage 19 der Nacht, Entscheidung des Hausherrn 18.11.2026; Bauart Govee,
         * gv_sicherung_speichern()) zuerst geheim.json, dann waermepumpe.json; scheitert die Konfiguration, wird
         * geheim.json auf den Stand davor zurueckgeschrieben, damit "nichts gespeichert" stimmt. Bis dahin kam die
         * Konfiguration zuerst, und scheiterte danach geheim.json, war sie schon geaendert. */
        $wp_b['speichern'] = function ($neu, $vorher, $r) use (&$wp_geheim_anders) {
            $wp_galt = null;
            if (isset($r['teile']['geheim']) && is_array($r['teile']['geheim'])) {
                $wp_galt = wp_geheim();
                $wp_gv = wp_sicherung_geheim_felder();
                if (!wp_geheim_write(array_merge($wp_galt, $r['teile']['geheim']))) { return false; }
                $wp_geheim_anders = ($wp_gv !== wp_sicherung_geheim_felder());
            }
            if (!wp_config_write($neu, false)) {     // 0.9.53: Werte einer Sicherung sind ausdruecklich (Regeln/05)
                if ($wp_galt !== null) {
                    wp_geheim_write($wp_galt);
                    $wp_geheim_anders = false;
                }
                return false;
            }
            return true;
        };
        $wp_b['zweitschrift'] = function () {
            $p = wp_paths();
            return array(array($p['config'], $p['sicherung']), array($p['geheim'], $p['sicherung_geheim']));
        };
        /* Regeln/05, Punkt 7: sagen, was mit dem Dienst geschah. Dieses Plugin hat keinen Dauerlaeufer - der
         * Minutentakt liest beim naechsten Lauf. Geaenderte Zugangsdaten verwerfen die zwischengespeicherten
         * Anmeldungen (sonst liefe der Abruf bis zu deren Ablauf mit dem alten Konto), die Abo-Datei des Gateways
         * folgt dem zurueckgespielten Thema. */
        $wp_b['nachziehen'] = function ($neu) use (&$wp_geheim_anders) {
            if ($wp_geheim_anders) { wp_anmeldungen_verwerfen(); }
            wp_abo_nachziehen(wp_config());
            return array(wp_t('EINST.SICH_DIENST'));
        };
        $wp_b['log'] = function ($z) { wp_log($z); };
        $wp_r = sicherung_zurueckspielen($wp_b, $wp_roh);
        $wp_sm = sicherung_meldungen($wp_b, $wp_r);
        foreach ($wp_sm['fehler'] as $wp_x) { $wp_fehler[] = $wp_x; }
        foreach ($wp_sm['hinweise'] as $wp_x) { $wp_meldungen[] = $wp_x; }
        if ($wp_r['gespeichert'] && $wp_spaet) {     // Welle Mehrfach-Ziele (0.9.37): Spaetliste (tts.ziele)
            $wp_meldungen[] = sprintf(wp_t('EINST.SICH_SPAET'), wp_e(implode(', ', $wp_spaet)));
        }
        if ($wp_r['gespeichert']) {
            $wp_cfg = wp_config();
            $wp_geh = wp_geheim();
        }
    }
}

/* ---------------- Lade-Beanstandungen: angezeigte Werte uebernehmen (0.9.53) ----------------
 * Nur mit gesetztem Haken (Entscheidung des Hausherrn 24.11.2026, "Haken im gelben Kasten"); ohne ihn bleibt die Datei
 * byte-gleich. Geschrieben ohne "Dateiwert behalten". */
if ($wp_post && sicherung_lade_eingang($_POST) !== '') {
    $wp_lb = wp_sicherung_beschreibung();
    if (sicherung_lade_eingang($_POST) !== 'ja') {
        $wp_fehler[] = wp_e(sicherung_t('K_LADE_HAKEN_FEHLT', $wp_lb));
    } else {
        $wp_ld = wp_lade_roh();
        $wp_lv = wp_lade_verwendet();
        $wp_un = array();
        if ($wp_ld !== null) {
            list($wp_lneu, $wp_un) = sicherung_lade_uebernehmen_stand($wp_ld, $wp_lv, sicherung_lade_beanstandungen($wp_lb, $wp_ld, $wp_lv));
            if ($wp_un && !wp_config_write($wp_lneu, false)) {
                $wp_fehler[] = sprintf(wp_t('EINST.FEHLER_SPEICHERN'), wp_e(wp_paths()['config']));
                $wp_un = array();
            }
        }
        if ($wp_un) {
            wp_log('Lade-Beanstandungen: angezeigte Werte uebernommen: ' . implode(', ', array_map('sicherung_name', $wp_un)));
            $wp_meldungen[] = sprintf(sicherung_t('K_LADE_UEBERNOMMEN', $wp_lb), wp_e(implode(', ', $wp_un)));
        }
    }
}

/* ---------------- Jeder POST endet hier mit einer Umleitung ----------------
 *
 * Die Downloads oben sind schon mit exit hinaus. Alles andere hinterlegt sein
 * Ergebnis und leitet mit 303 auf den Reiter um, auf dem es entstand. Die
 * Adresse ist relativ und traegt nur einen Namen aus der Positivliste. */
if ($wp_post) {
    $wp_ziel = substr($wp_tab, 4);
    if (!in_array($wp_ziel, $wp_reiter_ids, true)) { $wp_ziel = 'settings'; }
    wp_einmalmeldung_schreiben(array(
        'meldungen'   => array_values($wp_meldungen),
        'fehler'      => array_values($wp_fehler),
        'testausgabe' => substr((string) $wp_testausgabe, 0, 262144),
        'eingaben'    => $GLOBALS['wp_eingaben'],
        'falsch'      => $GLOBALS['wp_falsch'],
    ));
    header('Location: index.php?form=' . $wp_ziel, true, 303);
    exit;
}

if (class_exists('LBWeb', false)) {
    require_once __DIR__ . '/fassung.php';   // Fassung im Titel: gemeinsames Stueck fassung.php (21.11.2026)
    LBWeb::lbheader(plugin_kopftitel(wp_t('ALLG.TITEL'), __DIR__), 'https://wiki.loxberry.de/', 'help.html');
}

?>
<style>
/* Hausstandard: eigener Behaelter, kein Schattenwurf, Reiter im Fluss */
.sm-wrap { max-width: 980px; margin: 0 auto; font-family: -apple-system, 'Segoe UI', Roboto, sans-serif; color: #333; }
.sm-wrap, .sm-wrap *, .sm-tabs, .sm-tabs * { text-shadow: none !important; }
.sm-wrap h2 { color: #6dac20; margin: 24px 0 10px; font-size: 1.15em; border-bottom: 2px solid #e0e0e0; padding-bottom: 6px; }
.sm-wrap h3 { color: #4f7d17; font-size: 1.0em; font-weight: 700; margin: 16px 0 2px; }
.sm-tabs { display: flex; gap: 4px; margin: 14px 0 0; border-bottom: 2px solid #6dac20; flex-wrap: wrap; }
.sm-tab { background: #eee; border: 1px solid #ccc; border-bottom: 0; border-radius: 8px 8px 0 0;
          padding: 9px 18px; font-size: 0.95em; color: #444 !important; text-decoration: none; display: inline-block; }
.sm-tab.sm-active { background: #6dac20; color: #fff !important; border-color: #6dac20; font-weight: 600; }
.sm-feld { margin: 14px 0; }
.sm-feld > label { display: block; font-weight: 600; font-size: 0.9em; color: #555; margin: 0 0 4px; }
/* Bedienelemente werden von jQuery Mobile umgebaut und bekommen einen eigenen
   Behaelter. Begrenzt man das Feld selbst, bleibt der Behaelter breit - man
   sieht ein schmales Feld in einem breiten weissen Kasten. Und beim
   Auswahlfeld liegt das unsichtbare <select> ueber dem Knopf und faengt die
   Klicks ab; wer es gestaltet, schiebt es weg. Deshalb wird ausschliesslich
   der Behaelter begrenzt. */
.sm-feld .ui-input-text, .sm-feld .ui-select, .sm-feld .ui-textinput { max-width: 520px; }
.sm-feld .ui-input-text input, .sm-feld .ui-input-text textarea { font-size: 0.95em; }
.sm-hilfe { font-size: 0.85em; color: #555; margin: 4px 0 0; max-width: 640px; }
.sm-step { border: 1px solid #ddd; border-left: 4px solid #6dac20; background: #fafafa;
    border-radius: 6px; padding: 12px 14px; margin: 12px 0; font-size: 0.92em; line-height: 1.5; }
.sm-tbl { border-collapse: collapse; width: 100%; margin: 8px 0; font-size: 0.9em; }
.sm-tbl th, .sm-tbl td { border: 1px solid #ccc; padding: 5px 7px; text-align: left; vertical-align: top; }
.sm-tbl th { background: #eef3e6; font-weight: 600; }
/* Rollbehaelter fuer breite Tabellen. .sm-tbl hat width:100% und .sm-wrap
   eine Hoechstbreite ohne Ueberlauf - eine Tabelle, die nicht hineinpasst,
   waere ohne diese Regel nicht bloss unbequem, sondern in ihren rechten
   Spalten UNERREICHBAR. Regel des Hausstandards: jede Tabelle mit mehr als
   sechs Spalten oder mit Eingabefeldern kommt in <div class="sm-breit">.
   Hier braucht sie derzeit keine - die breiteste hat fuenf Spalten. Die
   Regel steht trotzdem da, damit die naechste nicht ohne sie entsteht. */
.sm-breit { overflow-x: auto; -webkit-overflow-scrolling: touch; margin: 10px 0; }
.sm-breit .sm-tbl { margin: 0; min-width: 760px; }
/* Ein Auswahlfeld muss man als Auswahlfeld erkennen. Ein <select> ueber die
   volle Breite mit data-role="none" sieht sonst aus wie ein Textfeld: der
   eingebaute Pfeil sitzt am rechten Rand und faellt dort nicht auf. Die
   Raute im SVG steht als %23 - eine rohe Raute beendet in einer
   CSS-Adresse den Wert. */
.sm-wrap select {
    appearance: none; -webkit-appearance: none; -moz-appearance: none;
    background-image: url("data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='9' viewBox='0 0 14 9'%3E%3Cpath d='M1 1l6 6 6-6' fill='none' stroke='%234f7d17' stroke-width='2'/%3E%3C/svg%3E");
    background-repeat: no-repeat; background-position: right 10px center;
    padding-right: 32px; cursor: pointer; }
.sm-tbl select { padding-right: 28px; background-position: right 7px center; }
.sm-mono { font-family: Consolas, "Courier New", monospace; background: #f0f0f0;
    padding: 1px 4px; border-radius: 3px; font-size: 0.94em; word-break: break-all; }
.sm-pre { background: #f4f4f4; border: 1px solid #ccc; padding: 10px; font-size: 0.85em;
    overflow: auto; margin: 8px 0; }
.sm-knopfreihe { display: flex; flex-wrap: wrap; gap: 10px; margin: 10px 0 4px; align-items: stretch; }
.sm-knopfreihe form { margin: 0; display: flex; flex-wrap: wrap; gap: 10px; max-width: 100%; }
.sm-knopfreihe form > label, .sm-knopfreihe form > input { align-self: center; }
@media (max-width: 640px) {
    .sm-wrap .sm-knopfreihe .sm-btn, .sm-wrap a.sm-btn, .sm-wrap button.sm-btn { min-width: 0; max-width: 100%; box-sizing: border-box; white-space: normal; flex-shrink: 1; }
    .sm-wrap select[data-role], .sm-wrap textarea[data-role], .sm-wrap input[data-role] { max-width: 100%; box-sizing: border-box; }
    .sm-wrap label { white-space: normal; }
    .sm-wrap code, .sm-wrap .sm-mono { overflow-wrap: anywhere; }
}
/* LoxBerry bringt jQuery Mobile mit. Das formatiert JEDES <button> mit eigenem
   Hintergrund UND eigenen Hover-Regeln. Ohne !important steht weisse Schrift
   auf hellgrauem Grund - und beim Ueberfahren weiss auf weiss. Die
   Hover-Farben unten sind kein Feinschliff, sondern Pflicht. */
.sm-wrap .sm-knopfreihe .sm-btn, .sm-wrap a.sm-btn, .sm-wrap button.sm-btn {
    flex: 0 0 auto; min-width: 250px; text-align: center; display: inline-flex;
    align-items: center; justify-content: center; line-height: 1.25;
    padding: 10px 14px !important; border-radius: 6px !important;
    color: #fff !important; text-decoration: none !important; font-size: 0.92em;
    border: 0 !important; cursor: pointer; font-weight: 600 !important;
    text-shadow: none !important; box-shadow: none !important;
    opacity: 1 !important; margin: 0 !important; width: auto !important; }
/* Statuskacheln - bewusst ein anderer Name als sm-knopfreihe. */
.sm-kacheln { display: flex; flex-wrap: wrap; gap: 10px; margin: 10px 0; }
.sm-kachel { border: 1px solid #ddd; border-radius: 10px; padding: 10px 14px; min-width: 130px; }
.sm-kachel b { display: block; font-size: 1.35em; color: #33691e; }

.sm-legende { display: flex; flex-wrap: wrap; gap: 14px; margin: 10px 0 2px; font-size: 0.86em; color: #555; }
.sm-legende span { display: inline-flex; align-items: center; gap: 6px; }
.sm-punkt { width: 13px; height: 13px; border-radius: 3px; display: inline-block; }
.sm-wrap .sm-btn.sm-b-lesen   { background: #6dac20 !important; }
.sm-wrap .sm-btn.sm-b-technik { background: #546e7a !important; }
.sm-wrap .sm-btn.sm-b-aktion  { background: #e0620d !important; }
/* Eigene Hover- und Fokusfarben je Gruppe - sonst uebernimmt der Rahmen. */
.sm-wrap .sm-btn.sm-b-lesen:hover,   .sm-wrap .sm-btn.sm-b-lesen:focus   { background: #5c9219 !important; color: #fff !important; }
.sm-wrap .sm-btn.sm-b-technik:hover, .sm-wrap .sm-btn.sm-b-technik:focus { background: #435962 !important; color: #fff !important; }
.sm-wrap .sm-btn.sm-b-aktion:hover,  .sm-wrap .sm-btn.sm-b-aktion:focus  { background: #b84f0a !important; color: #fff !important; }
.sm-punkt.sm-b-lesen   { background: #6dac20; }
.sm-punkt.sm-b-technik { background: #546e7a; }
.sm-punkt.sm-b-aktion  { background: #e0620d; }
/* Reiterinhalte: nur der aktive ist sichtbar. Ohne diese zwei Zeilen stehen
   alle sechs Reiter untereinander, sobald das Skript nicht laeuft. */
.sm-seite { display: none; padding-top: 4px; }
.sm-seite.sm-active { display: block; }
.sm-hinweis { border: 1px solid #cfe3b0; background: #f2f8ea; border-radius: 6px;
    padding: 10px 12px; margin: 12px 0; font-size: 0.9em; }
.sm-warnung { border: 1px solid #f0c9a0; background: #fdf4ec; border-radius: 6px;
    padding: 10px 12px; margin: 12px 0; font-size: 0.9em; }
.sm-fehler { border: 1px solid #e0a0a0; background: #fdecec; border-radius: 6px;
    padding: 10px 12px; margin: 12px 0; font-size: 0.9em; }
/* Nr. 36 b: Marke eines beanstandeten Felds im Formular-Baustein der Sprachausgabe; das Umschalt-Skript
   des Bausteins zeigt einen Block mit dieser Marke immer an. Die Farbe setzt wp_mark(). */
.sm-wrap .sm-beanstandet { outline: 2px solid #b00000; background: #fdecec; }
.sm-an  { color: #1a7f1a; font-weight: 700; }
.sm-aus { color: #b00000; font-weight: 700; }
.sm-stufe { display: inline-block; min-width: 26px; text-align: center; font-weight: 700;
    border-radius: 4px; padding: 1px 6px; background: #eef3e6; }
/* Ergaenzung (Welle Bild, Entscheidung 45): Bild der Bausteine aus dem gemeinsamen Musterprojekt. */
.sm-bild { margin: 12px 0; }
.sm-bild img { max-width: 100%; height: auto; border: 1px solid #ccc; border-radius: 4px; background: #fff; }
.sm-bild figcaption { font-size: .9em; color: #555; margin-top: 4px; }
/* Welle Bild 12 VOLL (0.9.31): Abschnitte, Schritte und Hinweise je Baustein-Liste. */
.sm-wrap h4.sm-h4 { color: #4f7d17; font-size: 0.98em; font-weight: 700; margin: 22px 0 4px;
    padding-top: 10px; border-top: 1px solid #e0e0e0; }
.sm-schritte { margin: 6px 0 0 18px; padding: 0; }
.sm-schritte li { margin: 3px 0; }
/* Gruppe 4 / MQTT (0.9.35): Kopierknopf der Namenstabelle, zugeklappte Abschnitte. */
button.sm-kopie { font-size: 0.8em; padding: 1px 6px; margin-left: 4px; border: 1px solid #ccc; border-radius: 4px; background: #f5f5f5; color: #333; cursor: pointer; }
details > summary { cursor: pointer; font-weight: 600; color: #4f7d17; margin: 8px 0 6px; }
</style>

<div class="sm-wrap">

<?php if ($wp_meldungen) { ?>
<div class="sm-hinweis"><ul style="margin:0;padding-left:18px;">
<?php foreach ($wp_meldungen as $wp_m) { ?><li><?= $wp_m ?></li><?php } ?></ul></div>
<?php } ?>
<?php if ($wp_fehler) { ?>
<div class="sm-fehler"><ul style="margin:0;padding-left:18px;">
<?php foreach ($wp_fehler as $wp_f) { ?><li><?= $wp_f ?></li><?php } ?></ul></div>
<?php } ?>
<?php /* 0.9.53: Lade-Beanstandungen (Regeln/05) - gelber Kasten; einmal je Aenderung ins Protokoll. */
$wp_lade = wp_lade_beanstandungen();
wp_lade_melden($wp_lade); ?>

<?= sicherung_lade_kasten(wp_sicherung_beschreibung(), isset($wp_lade) ? $wp_lade : wp_lade_beanstandungen(),
        wp_fmt() . '<input data-role="none" type="hidden" name="activetab" value="' . wp_e($wp_tab) . '">') ?>

<?php /* Kopf (Entscheidung Nr. 43, seit 0.9.28): Statusuebersicht ueber den
   Reitern, immer sichtbar. Bis 0.9.27 standen Hersteller, Alter der Daten,
   SG-Ready-Zustand und Budget als Kacheln oben im Reiter Einstellungen.
   Nur Werte, die oben schon gelesen sind - keine Netzabfrage. */ ?>
<table class="sm-tbl" style="max-width:620px">
<tr><th><?= wp_e(wp_t('KACHEL.EIGENSCHAFT')) ?></th><th><?= wp_e(wp_t('KACHEL.WERT')) ?></th></tr>
<tr><td><?= wp_e(wp_t('KACHEL.DIENST')) ?></td>
    <td><?= wp_e(sprintf(wp_t('KACHEL.OHNE_DIENST'), (int) $wp_cfg['takt'])) ?></td></tr>
<tr><td><?= wp_e(wp_t('KACHEL.HERSTELLER')) ?></td>
    <td><b><?= wp_e($wp_info ? $wp_info['name'] : wp_t('ALLG.KEINER')) ?></b></td></tr>
<tr><td><?= wp_e(wp_t('KACHEL.DATEN')) ?></td>
    <td class="<?= (int) $wp_stand['ok'] ? 'sm-an' : 'sm-aus' ?>"><?php
      echo (int) $wp_stand['zeit'] > 0 ? wp_e(wp_zeitspanne(time() - (int) $wp_stand['zeit']))
                                       : wp_e(wp_t('ALLG.NIE')); ?></td></tr>
<tr><td><?= wp_e(wp_t('KACHEL.STUFE')) ?></td>
    <td><b><?= wp_e(wp_stufe_gilt($wp_stand, $wp_cfg)) ?></b></td></tr>
<?php if ($wp_info && !empty($wp_info['budget'])) { ?>
<tr><td><?= wp_e(wp_t('KACHEL.BUDGET')) ?></td>
    <td><b><?= (int) wp_budget_rest($wp_cfg['hersteller']) ?> / <?= (int) $wp_info['budget'] ?></b></td></tr>
<?php } ?>
</table>

<!-- Reiterleiste: echte Links, JavaScript faengt den Klick ab. Der Link
     traegt die Adresse - jeder Reiter ist verlinkbar, die Zurueck-Taste tut
     das Erwartete, und faellt das Skript aus, bleibt die Seite bedienbar.

     AUSGESCHRIEBEN, nicht als Schleife (NEU 0.9.20, Hausregeln Abschnitt 9).
     Bis 0.9.19 entstand die Leiste in einer Schleife ueber die Positivliste;
     Werkzeuge/reiterlauf.py brach daran am 17.09.2026 mit "kein Reiter
     gefunden - nichts gemessen" ab, jeder Reiter blieb also ungeprueft. Die
     Uebereinstimmung mit Positivliste und Bereichen haelt die Pruefzeile im
     Reiter Test weiter nach - jetzt gegen die ausgeschriebene Leiste. -->
<div class="sm-tabs">
	<a class="sm-tab<?= $wp_tab === 'tab-settings' ? ' sm-active' : '' ?>" data-ziel="tab-settings"
	   href="index.php?form=settings"><?= wp_e(wp_t('REITER.EINSTELLUNGEN')) ?></a>
	<a class="sm-tab<?= $wp_tab === 'tab-schaubild' ? ' sm-active' : '' ?>" data-ziel="tab-schaubild"
	   href="index.php?form=schaubild"><?= wp_e(wp_t('SCHAUBILD.REITER')) ?></a>
	<a class="sm-tab<?= $wp_tab === 'tab-sgready' ? ' sm-active' : '' ?>" data-ziel="tab-sgready"
	   href="index.php?form=sgready"><?= wp_e(wp_t('REITER.SGREADY')) ?></a>
	<a class="sm-tab<?= $wp_tab === 'tab-mqtt' ? ' sm-active' : '' ?>" data-ziel="tab-mqtt"
	   href="index.php?form=mqtt"><?= wp_e(wp_t('REITER.MQTT')) ?></a>
	<a class="sm-tab<?= $wp_tab === 'tab-loxone' ? ' sm-active' : '' ?>" data-ziel="tab-loxone"
	   href="index.php?form=loxone"><?= wp_e(wp_t('REITER.LOXONE')) ?></a>
	<a class="sm-tab<?= $wp_tab === 'tab-test' ? ' sm-active' : '' ?>" data-ziel="tab-test"
	   href="index.php?form=test"><?= wp_e(wp_t('REITER.TEST')) ?></a>
	<a class="sm-tab<?= $wp_tab === 'tab-log' ? ' sm-active' : '' ?>" data-ziel="tab-log"
	   href="index.php?form=log"><?= wp_e(wp_t('REITER.LOG')) ?></a>
</div>

<!-- ================= Reiter: Einstellungen ================= -->
<div class="sm-seite<?= $wp_tab === 'tab-settings' ? ' sm-active' : '' ?>" id="tab-settings">
<div class="sm-hinweis"><?= wp_t('EINST.WAS_IST_DAS') ?></div>

<h2><?= wp_e(wp_t('EINST.H_HERSTELLER')) ?></h2>
<div class="sm-warnung"><?= wp_t('EINST.HERSTELLER_TEXT') ?></div>

<table class="sm-tbl">
<tr><th><?= wp_e(wp_t('EINST.T_HERSTELLER')) ?></th><th><?= wp_e(wp_t('EINST.T_ART')) ?></th>
    <th><?= wp_e(wp_t('EINST.T_SGREADY')) ?></th><th><?= wp_e(wp_t('EINST.T_GRENZE')) ?></th></tr>
<tr><td>myUplink (Nibe)</td><td><?= wp_e(wp_t('EINST.ART_OFFIZIELL')) ?></td>
    <td><span class="sm-an"><?= wp_e(wp_t('EINST.SG_ECHT')) ?></span></td>
    <td><?= wp_t('EINST.GRENZE_MYUPLINK') ?></td></tr>
<tr><td>Daikin Onecta</td><td><?= wp_e(wp_t('EINST.ART_OFFIZIELL')) ?></td>
    <td><?= wp_e(wp_t('EINST.SG_NACHGEBILDET')) ?></td>
    <td><?= wp_t('EINST.GRENZE_ONECTA') ?></td></tr>
<tr><td>MELCloud (Mitsubishi)</td><td><?= wp_e(wp_t('EINST.ART_INOFFIZIELL')) ?></td>
    <td><?= wp_e(wp_t('EINST.SG_NACHGEBILDET')) ?></td>
    <td><?= wp_t('EINST.GRENZE_MELCLOUD') ?></td></tr>
<tr><td>myVAILLANT (Vaillant u. a.)</td><td><?= wp_e(wp_t('EINST.ART_INOFFIZIELL')) ?></td>
    <td><?= wp_e(wp_t('EINST.SG_NACHGEBILDET')) ?></td>
    <td><?= wp_t('EINST.GRENZE_VAILLANT') ?></td></tr>
<tr><td>EMS-ESP (Bosch, Buderus u. a.)</td><td><?= wp_e(wp_t('EINST.ART_LOKAL')) ?></td>
    <td><?= wp_e(wp_t('EINST.SG_EMS')) ?></td>
    <td><?= wp_t('EINST.GRENZE_EMS') ?></td></tr>
</table>

<form action="index.php" method="post">
  <?php echo wp_fmt(); ?>
<input data-role="none" type="hidden" name="activetab" value="tab-settings">

<div class="sm-feld">
  <label for="wp_hersteller"><?= wp_e(wp_t('EINST.L_HERSTELLER')) ?></label>
  <select data-role="none" name="hersteller" id="wp_hersteller"<?= wp_mark('hersteller') ?>>
    <option value=""><?= wp_e(wp_t('EINST.O_BITTE_WAEHLEN')) ?></option>
<?php foreach (wp_hersteller() as $wp_k => $wp_h) { ?>
    <option value="<?= wp_e($wp_k) ?>"<?= wp_ein('hersteller', $wp_cfg['hersteller']) === $wp_k ? ' selected' : '' ?>><?= wp_e($wp_h['name']) ?></option>
<?php } ?>
  </select>
</div>

<?php if ($wp_cfg['hersteller'] === 'vaillant') { ?>
<div class="sm-feld">
  <label for="wp_marke"><?= wp_e(wp_t('EINST.L_MARKE')) ?></label>
  <select data-role="none" name="marke" id="wp_marke"<?= wp_mark('marke') ?>>
<?php foreach (wp_va_marken() as $wp_k => $wp_n) { ?>
    <option value="<?= wp_e($wp_k) ?>"<?= wp_ein('marke', $wp_cfg['marke']) === $wp_k ? ' selected' : '' ?>><?= wp_e($wp_n) ?></option>
<?php } ?>
  </select>
</div>
<?php $wp_laender = wp_va_laender($wp_cfg['marke']); if ($wp_laender) { ?>
<div class="sm-feld">
  <label for="wp_land"><?= wp_e(wp_t('EINST.L_LAND')) ?></label>
  <select data-role="none" name="land" id="wp_land"<?= wp_mark('land') ?>>
<?php foreach ($wp_laender as $wp_k => $wp_n) { ?>
    <option value="<?= wp_e($wp_k) ?>"<?= wp_ein('land', $wp_cfg['land']) === $wp_k ? ' selected' : '' ?>><?= wp_e($wp_n) ?></option>
<?php } ?>
  </select>
  <div class="sm-hilfe"><?= sprintf(wp_t('EINST.H_LAND'),
      wp_e(wp_va_realm($wp_cfg['marke'], $wp_cfg['land']))) ?></div>
</div>
<?php } ?>
<div class="sm-hinweis"><?= wp_t('EINST.VAILLANT_TEXT') ?></div>
<?php } ?>

<?php if ($wp_cfg['hersteller'] === 'melcloud' || $wp_cfg['hersteller'] === 'vaillant') { ?>
<div class="sm-feld">
  <label for="wp_benutzer"><?= wp_e(wp_t($wp_cfg['hersteller'] === 'vaillant'
      ? 'EINST.L_BENUTZER_VA' : 'EINST.L_BENUTZER')) ?></label>
  <input data-role="none" type="email" name="benutzer" id="wp_benutzer" value="<?= wp_e(wp_ein('benutzer', $wp_geh['benutzer'])) ?>"<?= wp_mark('benutzer') ?> size="40">
  <div class="sm-hilfe"><?= wp_t($wp_cfg['hersteller'] === 'vaillant'
      ? 'EINST.H_BENUTZER_VA' : 'EINST.H_BENUTZER') ?></div>
</div>
<div class="sm-feld">
  <label for="wp_passwort"><?= wp_e(wp_t($wp_cfg['hersteller'] === 'vaillant'
      ? 'EINST.L_PASSWORT_VA' : 'EINST.L_PASSWORT')) ?></label>
  <input data-role="none" type="password" name="passwort" id="wp_passwort" value="" size="40"
         placeholder="<?= wp_e($wp_geh['passwort'] !== '' ? wp_t('EINST.P_GESETZT') : wp_t('EINST.P_LEER')) ?>">
  <div class="sm-hilfe"><?= wp_t('EINST.H_PASSWORT') ?></div>
  <label style="font-weight:400;"><input data-role="none" type="checkbox" name="passwort_loeschen" value="1">
    <?= wp_e(wp_t('EINST.L_PW_LOESCHEN')) ?></label>
</div>
<?php } elseif ($wp_cfg['hersteller'] !== '' && $wp_cfg['hersteller'] !== 'emsesp') { ?>
<div class="sm-feld">
  <label for="wp_client_id"><?= wp_e(wp_t('EINST.L_CLIENTID')) ?></label>
  <input data-role="none" type="text" name="client_id" id="wp_client_id" value="<?= wp_e(wp_ein('client_id', $wp_geh['client_id'])) ?>"<?= wp_mark('client_id') ?> size="44">
  <div class="sm-hilfe"><?= sprintf(wp_t('EINST.H_CLIENTID'), wp_e($wp_info['portal'])) ?></div>
</div>
<div class="sm-feld">
  <label for="wp_client_secret"><?= wp_e(wp_t('EINST.L_SECRET')) ?></label>
  <input data-role="none" type="password" name="client_secret" id="wp_client_secret" value=""<?= wp_mark('client_secret') ?> size="44"
         placeholder="<?= wp_e($wp_geh['client_secret'] !== '' ? wp_t('EINST.P_GESETZT') : wp_t('EINST.P_LEER')) ?>">
  <div class="sm-hilfe"><?= wp_t('EINST.H_SECRET') ?></div>
  <label style="font-weight:400;"><input data-role="none" type="checkbox" name="secret_loeschen" value="1">
    <?= wp_e(wp_t('EINST.L_SECRET_LOESCHEN')) ?></label>
</div>
<?php } ?>

<?php if ($wp_cfg['hersteller'] === 'emsesp') { ?>
<div class="sm-hinweis"><?= wp_t('EINST.EMS_TEXT') ?></div>
<div class="sm-feld">
  <label for="wp_ems_url"><?= wp_e(wp_t('EINST.L_EMS_URL')) ?></label>
  <input data-role="none" type="text" name="ems_url" id="wp_ems_url" size="44"
         value="<?= wp_e(wp_ein('ems_url', $wp_cfg['ems_url'])) ?>" placeholder="http://ems-esp.local"<?= wp_mark('ems_url') ?>>
  <div class="sm-hilfe"><?= wp_t('EINST.H_EMS_URL') ?></div>
</div>
<div class="sm-feld">
  <label for="wp_ems_token"><?= wp_e(wp_t('EINST.L_EMS_TOKEN')) ?></label>
  <input data-role="none" type="password" name="ems_token" id="wp_ems_token" value=""<?= wp_mark('ems_token') ?> size="44"
         placeholder="<?= wp_e($wp_geh['ems_token'] !== '' ? wp_t('EINST.P_GESETZT') : wp_t('EINST.P_LEER')) ?>">
  <div class="sm-hilfe"><?= wp_t('EINST.H_EMS_TOKEN') ?></div>
  <label style="font-weight:400;"><input data-role="none" type="checkbox" name="ems_token_loeschen" value="1">
    <?= wp_e(wp_t('EINST.L_EMS_TOKEN_LOESCHEN')) ?></label>
</div>
<?php } ?>

<?php if ($wp_cfg['hersteller'] === 'onecta') { ?>
<div class="sm-feld">
  <label for="wp_redirect"><?= wp_e(wp_t('EINST.L_REDIRECT')) ?></label>
  <input data-role="none" type="text" name="redirect_uri" id="wp_redirect" size="52"
         value="<?= wp_e(wp_ein('redirect_uri', $wp_geh['redirect_uri'])) ?>"<?= wp_mark('redirect_uri') ?>>
  <div class="sm-hilfe"><?= wp_t('EINST.H_REDIRECT') ?></div>
</div>
<?php } ?>

<div class="sm-legende">
<span><i class="sm-punkt sm-b-aktion"></i><?= wp_t('LEGENDE.AKTION') ?></span>
<span><i class="sm-punkt sm-b-lesen"></i><?= wp_t('LEGENDE.LESEN') ?></span>
</div>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="speichern_zugang" value="1"><?= wp_e(wp_t('ALLG.SPEICHERN')) ?></button>
</div>
</form>

<?php if ($wp_cfg['hersteller'] === 'onecta') { ?>
<h2><?= wp_e(wp_t('EINST.H_ONECTA_ANMELDUNG')) ?></h2>
<div class="sm-step"><?= wp_t('EINST.ONECTA_TEXT') ?></div>
<?php if ($wp_geh['client_id'] !== '' && $wp_geh['redirect_uri'] !== '') { ?>
<div class="sm-hilfe"><?= wp_e(wp_t('EINST.ONECTA_ADRESSE')) ?></div>
<div class="sm-pre"><?= wp_e(wp_oc_anmeldeadresse()) ?></div>
<?php } else { ?>
<div class="sm-warnung"><?= wp_t('EINST.ONECTA_UNVOLLSTAENDIG') ?></div>
<?php } ?>
<form action="index.php" method="post">
  <?php echo wp_fmt(); ?>
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<div class="sm-feld">
  <label for="wp_code"><?= wp_e(wp_t('EINST.L_CODE')) ?></label>
  <input data-role="none" type="text" name="code" id="wp_code" size="52" value="">
  <div class="sm-hilfe"><?= wp_t('EINST.H_CODE') ?></div>
</div>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="onecta_code" value="1"><?= wp_e(wp_t('EINST.K_CODE')) ?></button>
</div>
</form>
<?php } ?>

<?php if ($wp_cfg['hersteller'] === 'vaillant') { $wp_vb = wp_va_browser_lage(); $wp_ve = wp_va_erneuerung_lage(); ?>
<h2><?= wp_e(wp_t('EINST.H_VA_BROWSER')) ?></h2>
<div class="sm-step"><?= wp_t('EINST.VA_BROWSER_TEXT') ?></div>
<?php if ($wp_geh['va_refresh'] !== '') { ?>
<div class="sm-hinweis"><?= $wp_ve && !empty($wp_ve['bis'])
    ? sprintf(wp_t('EINST.VA_BROWSER_STAND_BIS'), wp_e(date('d.m.Y H:i', (int) $wp_ve['bis'])))
    : wp_t('EINST.VA_BROWSER_STAND') ?></div>
<?php } ?>
<form action="index.php" method="post">
  <?php echo wp_fmt(); ?>
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="va_browser_start" value="1"><?= wp_e(wp_t($wp_vb ? 'EINST.K_VA_BROWSER_NEU' : 'EINST.K_VA_BROWSER')) ?></button>
</div>
</form>
<?php if ($wp_vb) { ?>
<div class="sm-hilfe"><?= wp_e(wp_t('EINST.VA_BROWSER_ADRESSE')) ?></div>
<div class="sm-pre"><a href="<?= wp_e($wp_vb['adresse']) ?>" target="_blank" rel="noopener noreferrer"><?= wp_e($wp_vb['adresse']) ?></a></div>
<div class="sm-step"><?= wp_t('EINST.VA_BROWSER_SCHRITTE') ?></div>
<form action="index.php" method="post">
  <?php echo wp_fmt(); ?>
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<div class="sm-feld">
  <label for="wp_va_code"><?= wp_e(wp_t('EINST.L_VA_CODE')) ?></label>
  <input data-role="none" type="text" name="va_code" id="wp_va_code" size="52" value="" autocomplete="off">
  <div class="sm-hilfe"><?= wp_t('EINST.H_VA_CODE') ?></div>
</div>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="va_browser_code" value="1"><?= wp_e(wp_t('EINST.K_CODE')) ?></button>
</div>
</form>
<?php } ?>
<?php } ?>

<?php if ($wp_cfg['hersteller'] !== '') { ?>
<h2><?= wp_e(wp_t('EINST.H_GERAET')) ?></h2>
<div class="sm-hilfe"><?= wp_t('EINST.GERAET_TEXT') ?></div>
<?php if (!empty($wp_stand['geraete'])) { ?>
<table class="sm-tbl">
<tr><th><?= wp_e(wp_t('EINST.T_NAME')) ?></th><th><?= wp_e(wp_t('EINST.T_KENNUNG')) ?></th><th><?= wp_e(wp_t('EINST.T_SYSTEM')) ?></th></tr>
<?php foreach ($wp_stand['geraete'] as $wp_d) { ?>
<tr><td><?= wp_e($wp_d['name']) ?></td><td><span class="sm-mono"><?= wp_e($wp_d['id']) ?></span></td>
    <td><span class="sm-mono"><?= wp_e($wp_d['system']) ?></span></td></tr>
<?php } ?>
</table>
<?php } ?>

<form action="index.php" method="post">
  <?php echo wp_fmt(); ?>
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<div class="sm-feld">
  <label for="wp_geraet"><?= wp_e(wp_t('EINST.L_GERAET')) ?></label>
  <input data-role="none" type="text" name="geraet" id="wp_geraet" value="<?= wp_e(wp_ein('geraet', $wp_cfg['geraet'])) ?>"<?= wp_mark('geraet') ?> size="44">
</div>
<?php if ($wp_cfg['hersteller'] === 'melcloud') { ?>
<div class="sm-feld">
  <label for="wp_gebaeude"><?= wp_e(wp_t('EINST.L_GEBAEUDE')) ?></label>
  <input data-role="none" type="text" name="gebaeude" id="wp_gebaeude" value="<?= wp_e(wp_ein('gebaeude', $wp_cfg['gebaeude'])) ?>"<?= wp_mark('gebaeude') ?> size="16">
  <div class="sm-hilfe"><?= wp_t('EINST.H_GEBAEUDE') ?></div>
</div>
<?php } ?>
<?php if ($wp_cfg['hersteller'] === 'myuplink' || $wp_cfg['hersteller'] === 'vaillant') { ?>
<div class="sm-feld">
  <label for="wp_system"><?= wp_e(wp_t('EINST.L_SYSTEM')) ?></label>
  <input data-role="none" type="text" name="system" id="wp_system" value="<?= wp_e(wp_ein('system', $wp_cfg['system'])) ?>"<?= wp_mark('system') ?> size="44">
  <div class="sm-hilfe"><?= wp_t($wp_cfg['hersteller'] === 'vaillant'
      ? 'EINST.H_SYSTEM_VA' : 'EINST.H_SYSTEM') ?></div>
</div>
<?php } ?>

<?php if ($wp_cfg['hersteller'] === 'vaillant') { ?>
<div class="sm-feld">
  <label for="wp_zone"><?= wp_e(wp_t('EINST.L_ZONE')) ?></label>
  <input data-role="none" type="number" name="zone" id="wp_zone" value="<?= wp_e(wp_ein('zone', (int) $wp_cfg['zone'])) ?>"<?= wp_mark('zone') ?> min="0" max="10">
  <div class="sm-hilfe"><?= wp_t('EINST.H_ZONE') ?></div>
</div>
<div class="sm-feld">
  <label for="wp_dhw"><?= wp_e(wp_t('EINST.L_DHW')) ?></label>
  <input data-role="none" type="number" name="dhw" id="wp_dhw" value="<?= wp_e(wp_ein('dhw', (int) $wp_cfg['dhw'])) ?>"<?= wp_mark('dhw') ?> min="0" max="255">
  <div class="sm-hilfe"><?= wp_t('EINST.H_DHW') ?></div>
</div>
<div class="sm-feld">
  <label for="wp_veto"><?= wp_e(wp_t('EINST.L_VETO_STUNDEN')) ?></label>
  <input data-role="none" type="number" name="veto_stunden" id="wp_veto"
         value="<?= wp_e(wp_ein('veto_stunden', $wp_cfg['veto_stunden'])) ?>" min="1" max="24" step="1"<?= wp_mark('veto_stunden') ?>>
  <div class="sm-hilfe"><?= wp_t('EINST.H_VETO') ?></div>
</div>
<div class="sm-feld">
  <label style="font-weight:400;"><input data-role="none" type="checkbox" name="cop_ein" value="1"<?= wp_an('cop_ein', $wp_cfg['cop_ein']) ? ' checked' : '' ?>>
    <?= wp_e(wp_t('EINST.L_COP')) ?></label>
  <div class="sm-hilfe"><?= wp_t('EINST.H_COP') ?></div>
</div>
<div class="sm-feld">
  <label for="wp_coptage"><?= wp_e(wp_t('EINST.L_COP_TAGE')) ?></label>
  <input data-role="none" type="number" name="cop_tage" id="wp_coptage"
         value="<?= wp_e(wp_ein('cop_tage', (int) $wp_cfg['cop_tage'])) ?>" min="1" max="365" step="1"<?= wp_mark('cop_tage') ?>>
  <div class="sm-hilfe"><?= wp_t('EINST.H_COP_TAGE') ?></div>
</div>
<?php if (!empty($wp_stand['cop_grund'])) { ?>
<div class="sm-warnung"><?= sprintf(wp_t('EINST.COP_GRUND'), wp_e(wp_t('COPGRUND.' . $wp_stand['cop_grund']))) ?></div>
<?php } ?>
<?php } ?>

<?php if ($wp_cfg['hersteller'] === 'emsesp') { ?>
<div class="sm-feld">
  <label for="wp_ems_hc"><?= wp_e(wp_t('EINST.L_EMS_HC')) ?></label>
  <input data-role="none" type="number" name="ems_hc" id="wp_ems_hc"
         value="<?= wp_e(wp_ein('ems_hc', (int) $wp_cfg['ems_hc'])) ?>" min="1" max="8" step="1"<?= wp_mark('ems_hc') ?>>
  <div class="sm-hilfe"><?= wp_t('EINST.H_EMS_HC') ?></div>
</div>
<div class="sm-feld">
  <label style="font-weight:400;"><input data-role="none" type="checkbox" name="ems_thermostat" value="1"<?= wp_an('ems_thermostat', $wp_cfg['ems_thermostat']) ? ' checked' : '' ?>>
    <?= wp_e(wp_t('EINST.L_EMS_THERMOSTAT')) ?></label>
  <div class="sm-hilfe"><?= wp_t('EINST.H_EMS_THERMOSTAT') ?></div>
</div>
<div class="sm-feld">
  <label for="wp_ems_sg_art"><?= wp_e(wp_t('EINST.L_EMS_SG_ART')) ?></label>
  <select data-role="none" name="ems_sg_art" id="wp_ems_sg_art"<?= wp_mark('ems_sg_art') ?>>
    <option value="nachbildung"<?= wp_ein('ems_sg_art', $wp_cfg['ems_sg_art']) === 'nachbildung' ? ' selected' : '' ?>><?= wp_e(wp_t('EINST.O_EMS_NACHBILDUNG')) ?></option>
    <option value="klemmen"<?= wp_ein('ems_sg_art', $wp_cfg['ems_sg_art']) === 'klemmen' ? ' selected' : '' ?>><?= wp_e(wp_t('EINST.O_EMS_KLEMMEN')) ?></option>
  </select>
  <div class="sm-hilfe"><?= wp_t('EINST.H_EMS_SG_ART') ?></div>
</div>
<?php if ($wp_cfg['ems_sg_art'] === 'klemmen') { ?>
<div class="sm-warnung"><?= wp_t('EINST.EMS_KLEMMEN_WARNUNG') ?></div>
<div class="sm-feld">
  <label for="wp_ems_gpio1"><?= wp_e(wp_t('EINST.L_EMS_GPIO1')) ?></label>
  <input data-role="none" type="number" name="ems_gpio1" id="wp_ems_gpio1"
         value="<?= wp_e(wp_ein('ems_gpio1', (int) $wp_cfg['ems_gpio1'])) ?>" min="0" max="48" step="1"<?= wp_mark('ems_gpio1') ?>>
</div>
<div class="sm-feld">
  <label for="wp_ems_gpio4"><?= wp_e(wp_t('EINST.L_EMS_GPIO4')) ?></label>
  <input data-role="none" type="number" name="ems_gpio4" id="wp_ems_gpio4"
         value="<?= wp_e(wp_ein('ems_gpio4', (int) $wp_cfg['ems_gpio4'])) ?>" min="0" max="48" step="1"<?= wp_mark('ems_gpio4') ?>>
  <div class="sm-hilfe"><?= wp_t('EINST.H_EMS_GPIO') ?></div>
</div>
<?php } ?>
<?php } ?>

<div class="sm-feld">
  <label for="wp_takt"><?= wp_e(wp_t('EINST.L_TAKT')) ?></label>
<?php /* Die Untergrenze ist dieselbe Rechnung wie beim Speichern - bei
   Daikin samt Budgettakt (Bauliste O3). */
   $wp_takt_unten = wp_takt_untergrenze($wp_cfg['hersteller'], (int) $wp_cfg['budget_schreiben']); ?>
  <input data-role="none" type="number" name="takt" id="wp_takt" value="<?= wp_e(wp_ein('takt', (int) $wp_cfg['takt'])) ?>"
         min="<?= (int) $wp_takt_unten ?>" max="3600" step="10"<?= wp_mark('takt') ?>>
  <div class="sm-hilfe"><?= sprintf(wp_t('EINST.H_TAKT'), (int) $wp_takt_unten, wp_e($wp_info['name'])) ?></div>
</div>

<?php if (!empty($wp_info['budget'])) { ?>
<div class="sm-feld">
  <label for="wp_reserve"><?= wp_e(wp_t('EINST.L_RESERVE')) ?></label>
  <input data-role="none" type="number" name="budget_schreiben" id="wp_reserve"
         value="<?= wp_e(wp_ein('budget_schreiben', (int) $wp_cfg['budget_schreiben'])) ?>" min="0" max="<?= (int) min(150, (int) $wp_info['budget'] - 10) ?>" step="5"<?= wp_mark('budget_schreiben') ?>>
  <div class="sm-hilfe"><?= sprintf(wp_t('EINST.H_RESERVE'), (int) $wp_info['budget'],
      (int) $wp_cfg['budget_schreiben'],
      (int) $wp_info['budget'] - (int) $wp_cfg['budget_schreiben'],
      wp_takt_aus_budget((int) $wp_info['budget'], (int) $wp_cfg['budget_schreiben'])) ?></div>
</div>
<?php } ?>

<?php /* MQTT stand hier bis zu dieser Fassung. Es wohnt jetzt
         vollstaendig im Reiter MQTT - eine Sache, eine Stelle. */ ?>

<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="speichern_geraet" value="1"><?= wp_e(wp_t('ALLG.SPEICHERN')) ?></button>
</div>
</form>
<?php } ?>

<?php /* Nr. 36 b (Stufe 2): Ansagen ueber die gemeinsame Sprachausgabe, ab Werk aus. Eigenes Formular,
   eigener Handler (speichern_ansage). Die Sprechtoken stehen nie in der Seite. */ ?>
<h2><?= wp_e(wp_t('DURCHSAGE.H')) ?></h2>
<div class="sm-hinweis"><?= wp_e(wp_t('DURCHSAGE.TEXT')) ?></div>
<form action="index.php" method="post">
  <?php echo wp_fmt(); ?>
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<div class="sm-feld">
  <label><?= wp_e(wp_t('DURCHSAGE.L_ANLAESSE')) ?></label>
  <label style="font-weight:400;"><input data-role="none" type="checkbox" name="ansage_anmeldung" value="1"<?= wp_an('ansage_anmeldung', $wp_cfg['ansage_anmeldung']) ? ' checked' : '' ?>>
    <?= wp_e(wp_t('DURCHSAGE.L_ANMELDUNG')) ?></label><br>
  <label style="font-weight:400;"><input data-role="none" type="checkbox" name="ansage_ausfall" value="1"<?= wp_an('ansage_ausfall', $wp_cfg['ansage_ausfall']) ? ' checked' : '' ?>>
    <?= wp_e(sprintf(wp_t('DURCHSAGE.L_AUSFALL'), (int) (wp_ansage_grenze($wp_cfg) / 60))) ?></label><br>
  <label style="font-weight:400;"><input data-role="none" type="checkbox" name="ansage_stoerung" value="1"<?= wp_an('ansage_stoerung', $wp_cfg['ansage_stoerung']) ? ' checked' : '' ?>>
    <?= wp_e(wp_t('DURCHSAGE.L_STOERUNG')) ?></label>
  <div class="sm-hilfe"><?= wp_e(wp_t('DURCHSAGE.H_ANLAESSE')) ?></div>
</div>
<?= ansage_formular_html(wp_tts($wp_cfg), array(
    'w' => function ($n, $g) { return wp_ein($n, $g); },
    'm' => function ($n) { $x = wp_mark(wp_ziele_x2_name($n)); return $x === '' ? '' : ' class="sm-beanstandet"' . $x; },     // 0.9.37: name[N] -> name.N
    'c' => function ($n, $g) { return wp_an($n, $g); },
    'modi' => wp_ansage_modi(),
    /* Welle Mehrfach-Ziele (Sprachmodul 1.2.1): Tabelle der weiteren Ausgabeziele; nach einer Beanstandung traegt sie das Eingetippte. */
    'ziele' => wp_mit_zielen(),
    'ziele_post' => wp_ziele_x2_post($GLOBALS['wp_eingaben'])), wp_ansage_k()); ?>
<?= ansage_regeln_html(wp_ansage_regeln($wp_cfg), array(), array(), array(
    'w' => function ($n, $g) { return wp_ein($n, $g); },
    'm' => function ($n) { $x = wp_mark($n); return $x === '' ? '' : ' class="sm-beanstandet"' . $x; },
    'c' => function ($n, $g) { return wp_an($n, $g); },
    'token_vor_ort' => true), wp_ansage_k()) ?>
<?= wp_meld_form_html($wp_cfg) ?>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="speichern_ansage" value="1"><?= wp_e(wp_t('ALLG.SPEICHERN')) ?></button>
</div>
</form>
<div class="sm-hilfe"><?= wp_e(sprintf(wp_t('DURCHSAGE.TEST_HINWEIS'), wp_t('REITER.TEST'))) ?></div>

<h2><?= wp_t('EINST.H_SICHERUNG') ?></h2>
<div class="sm-hinweis"><?= wp_t('EINST.SICH_ERKLAERUNG') ?></div>
<div class="sm-warnung"><?= wp_t('EINST.SICH_WARNUNG') ?></div>
<?php $wp_sw = wp_nicht_zurueckspielbar(); if ($wp_sw) { ?>
<div class="sm-warnung"><?= sprintf(wp_t('EINST.SICH_NICHT_ZURUECKSPIELBAR'), wp_e(implode(', ', $wp_sw))) ?></div>
<?php } ?>
<div class="sm-knopfreihe">
  <!-- ZWEI GETRENNTE Formulare. Das Sichern schickt einen Download und ruft
       exit auf; das Zurueckspielen braucht enctype="multipart/form-data".
       Wer beides in ein Formular legt, bekommt entweder keinen Upload oder
       einen Download, der das Speichern verschluckt. -->
  <form action="index.php" method="post">
    <?php echo wp_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="wp_sichern" value="1"><?= wp_t('EINST.K_SICHERN') ?></button>
  </form>
  <form action="index.php" method="post" enctype="multipart/form-data">
    <?php echo wp_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <input data-role="none" type="file" name="wp_sicherung" accept=".json">
    <?= sicherung_haken_zeile(wp_sicherung_beschreibung()) ?>
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="wp_zurueck" value="1"><?= wp_t('EINST.K_ZURUECK') ?></button>
  </form>
</div>
</div>

<!-- ================= Reiter: SG Ready ================= -->
<div class="sm-seite<?= $wp_tab === 'tab-schaubild' ? ' sm-active' : '' ?>" id="tab-schaubild">
<h2><?= wp_e(wp_t('SCHAUBILD.REITER')) ?></h2>
<?= schaubild_reiter_html($wp_sb, $wp_sb_felder) ?>
</div>

<div class="sm-seite<?= $wp_tab === 'tab-sgready' ? ' sm-active' : '' ?>" id="tab-sgready">
<h2><?= wp_e(wp_t('SG.H_TITEL')) ?></h2>
<div class="sm-step"><?= wp_t('SG.ERKLAERUNG') ?></div>

<table class="sm-tbl">
<tr><th><?= wp_e(wp_t('SG.T_STUFE')) ?></th><th><?= wp_e(wp_t('SG.T_KLEMMEN')) ?></th>
    <th><?= wp_e(wp_t('SG.T_BEDEUTUNG')) ?></th><th><?= wp_e(wp_t('SG.T_HIER')) ?></th></tr>
<?php for ($wp_s = 1; $wp_s <= WP_STUFEN; $wp_s++) {
    list($wp_k1, $wp_k2) = wp_sg_klemmen($wp_s); ?>
<tr>
  <td><span class="sm-stufe"><?= $wp_s ?></span></td>
  <td><span class="sm-mono"><?= $wp_k1 ?>:<?= $wp_k2 ?></span></td>
  <td><?= wp_e(wp_t('SG.STUFE' . $wp_s)) ?></td>
  <td><?= $wp_cfg['hersteller'] === '' ? '&mdash;'
        : wp_t('SG.WIRKUNG_' . strtoupper($wp_cfg['hersteller']) . '_' . $wp_s) ?></td>
</tr>
<?php } ?>
</table>

<?php if ($wp_cfg['hersteller'] !== '' && !wp_sg_echt($wp_cfg['hersteller'])) { ?>
<div class="sm-warnung"><?= sprintf(wp_t('SG.NACHBILDUNG_WARNUNG'), wp_e($wp_info['name'])) ?></div>
<?php } elseif ($wp_cfg['hersteller'] === 'myuplink') { ?>
<div class="sm-hinweis"><?= wp_t('SG.ECHT_HINWEIS') ?></div>
<?php } ?>

<form action="index.php" method="post">
  <?php echo wp_fmt(); ?>
<input data-role="none" type="hidden" name="activetab" value="tab-sgready">
<div class="sm-feld">
  <label style="font-weight:400;"><input data-role="none" type="checkbox" name="sg_ein" value="1"<?= wp_an('sg_ein', $wp_cfg['sg_ein']) ? ' checked' : '' ?>>
    <?= wp_e(wp_t('SG.L_EIN')) ?></label>
  <div class="sm-hilfe"><?= wp_t('SG.H_EIN') ?></div>
</div>

<div class="sm-feld">
  <label for="wp_sperre"><?= wp_e(wp_t('SG.L_SPERRE')) ?></label>
  <input data-role="none" type="number" name="sperre_max" id="wp_sperre" value="<?= wp_e(wp_ein('sperre_max', (int) $wp_cfg['sperre_max'])) ?>" min="5" max="720" step="5"<?= wp_mark('sperre_max') ?>>
  <div class="sm-hilfe"><?= wp_t('SG.H_SPERRE') ?></div>
</div>

<div class="sm-feld">
  <label for="wp_anhebung_max"><?= wp_e(wp_t('SG.L_ANHEBUNG_MAX')) ?></label>
  <input data-role="none" type="number" name="anhebung_max" id="wp_anhebung_max" value="<?= wp_e(wp_ein('anhebung_max', (int) $wp_cfg['anhebung_max'])) ?>" min="5" max="720" step="5"<?= wp_mark('anhebung_max') ?>>
  <div class="sm-hilfe"><?= wp_t('SG.H_ANHEBUNG_MAX') ?></div>
</div>

<h3><?= wp_e(wp_t('SG.H_NACHBILDUNG')) ?></h3>
<div class="sm-hilfe"><?= wp_t('SG.H_NACHBILDUNG_TEXT') ?></div>

<div class="sm-feld">
  <label for="wp_basis"><?= wp_e(wp_t('SG.L_BASIS')) ?></label>
  <input data-role="none" type="text" name="basis_soll" id="wp_basis" value="<?= wp_e(wp_ein('basis_soll', $wp_cfg['basis_soll'] > 0 ? $wp_cfg['basis_soll'] : '')) ?>"<?= wp_mark('basis_soll') ?> size="8">
  <div class="sm-hilfe"><?= wp_t('SG.H_BASIS') ?></div>
</div>
<div class="sm-feld">
  <label for="wp_anh3"><?= wp_e(wp_t('SG.L_ANHEBUNG_3')) ?></label>
  <input data-role="none" type="number" name="anhebung_3" id="wp_anh3" value="<?= wp_e(wp_ein('anhebung_3', (int) $wp_cfg['anhebung_3'])) ?>"<?= wp_mark('anhebung_3') ?> min="0" max="15">
</div>
<div class="sm-feld">
  <label for="wp_anh4"><?= wp_e(wp_t('SG.L_ANHEBUNG_4')) ?></label>
  <input data-role="none" type="number" name="anhebung_4" id="wp_anh4" value="<?= wp_e(wp_ein('anhebung_4', (int) $wp_cfg['anhebung_4'])) ?>"<?= wp_mark('anhebung_4') ?> min="0" max="15">
</div>
<div class="sm-feld">
  <label style="font-weight:400;"><input data-role="none" type="checkbox" name="ww_boost_4" value="1"<?= wp_an('ww_boost_4', $wp_cfg['ww_boost_4']) ? ' checked' : '' ?>>
    <?= wp_e(wp_t('SG.L_WWBOOST')) ?></label>
  <div class="sm-hilfe"><?= wp_t('SG.H_WWBOOST') ?></div>
</div>

<div class="sm-legende">
<span><i class="sm-punkt sm-b-aktion"></i><?= wp_t('LEGENDE.AKTION') ?></span>
</div>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="speichern_sg" value="1"><?= wp_e(wp_t('ALLG.SPEICHERN')) ?></button>
</div>
</form>

<?php if ($wp_stand['stufe_quittiert'] !== '') { ?>
<div class="sm-hinweis"><?= sprintf(wp_t('SG.ZULETZT'),
    (int) $wp_stand['stufe_gesetzt'],
    wp_e(date('d.m.Y H:i', (int) $wp_stand['stufe_zeit'])),
    '<span class="sm-mono">' . wp_e($wp_stand['stufe_quittiert']) . '</span>') ?></div>
<?php } ?>

<?php /* Wirksamkeitsnachweis. Die Tabelle behauptet nichts - sie stellt die
   Werte vor dem Wechsel neben die 15 Minuten danach und ueberlaesst das
   Urteil dem Bewohner. Bei vier von fuenf Herstellern ist SG Ready
   nachgebildet, und ob die Nachbildung an DIESER Anlage etwas bewirkt, kann
   von aussen niemand wissen. */ ?>
<h2><?= wp_e(wp_t('SG.H_WIRKUNG')) ?></h2>
<div class="sm-step"><?= sprintf(wp_t('SG.WIRKUNG_TEXT'), (int) round(WP_VERLAUF_NACH / 60)) ?></div>
<?php
$wp_verlauf = isset($wp_stand['sg_verlauf']) && is_array($wp_stand['sg_verlauf'])
    ? $wp_stand['sg_verlauf'] : array();
if (!$wp_verlauf) { ?>
<div class="sm-hinweis"><?= wp_t('SG.WIRKUNG_LEER') ?></div>
<?php } else { ?>
<table class="sm-tbl">
<tr><th><?= wp_e(wp_t('SG.W_ZEIT')) ?></th><th><?= wp_e(wp_t('SG.W_STUFE')) ?></th>
    <th><?= wp_e(wp_t('SG.W_GESCHRIEBEN')) ?></th>
    <th><?= wp_e(wp_t('SG.W_VORLAUF')) ?></th><th><?= wp_e(wp_t('SG.W_LEISTUNG')) ?></th></tr>
<?php foreach ($wp_verlauf as $wp_v) {
    $wp_paar = function ($feld, $einheit) use ($wp_v) {
        $v = isset($wp_v['vor_' . $feld]) ? $wp_v['vor_' . $feld] : null;
        $n = isset($wp_v['nach_' . $feld]) ? $wp_v['nach_' . $feld] : null;
        if ($v === null && $n === null) { return '&mdash;'; }
        $t = ($v === null ? '?' : $v . ' ' . $einheit);
        if ($n === null) {
            // Noch nicht nachgemessen oder ueberholt - beides ausdruecklich
            // sagen, statt eine leere Zelle stehen zu lassen.
            return wp_e($t) . ' <span class="sm-aus">&rarr; '
                 . wp_e(wp_t((int) $wp_v['nach'] === -1 ? 'SG.W_UEBERHOLT' : 'SG.W_LAEUFT')) . '</span>';
        }
        $d = $n - $v;
        $pfeil = $d > 0 ? '&uarr;' : ($d < 0 ? '&darr;' : '&rarr;');
        return wp_e($t) . ' ' . $pfeil . ' <b>' . wp_e($n . ' ' . $einheit) . '</b>'
             . ' <span class="sm-mono">(' . ($d > 0 ? '+' : '') . wp_e(round($d, 1)) . ')</span>';
    };
?>
<tr><td><?= wp_e(date('d.m. H:i', (int) $wp_v['zeit'])) ?></td>
    <td><b><?= (int) $wp_v['stufe'] ?></b> &mdash; <?= wp_e(wp_t('SG.STUFE' . (int) $wp_v['stufe'])) ?></td>
    <td><span class="sm-mono"><?= wp_e($wp_v['was'] !== '' ? $wp_v['was'] : '-') ?></span></td>
    <td><?= $wp_paar('VORLAUF', '&deg;C') ?></td>
    <td><?= $wp_paar('LEISTUNG', 'W') ?></td></tr>
<?php } ?>
</table>
<div class="sm-hilfe"><?= wp_t('SG.WIRKUNG_HILFE') ?></div>
<?php } ?>
</div>

<!-- ================= Reiter: MQTT ================= -->
<div class="sm-seite<?= $wp_tab === 'tab-mqtt' ? ' sm-active' : '' ?>" id="tab-mqtt">

<h2>MQTT</h2>
<form action="index.php" method="post">
  <?php echo wp_fmt(); ?>
<input data-role="none" type="hidden" name="save_mqtt" value="1">
<input data-role="none" type="hidden" name="activetab" value="tab-mqtt">
<div class="sm-feld">
  <label style="font-weight:400;"><input data-role="none" type="checkbox" name="mqtt_ein" value="1"<?= wp_an('mqtt_ein', $wp_cfg['mqtt_ein']) ? ' checked' : '' ?>>
    <?= wp_e(wp_t('EINST.L_MQTT_EIN')) ?></label>
</div>
<?php /* Gruppe 4 / MQTT (0.9.35, Entwurf wp 3.3): die beiden Haken der Befehlsbruecke, ab Werk aus. */ ?>
<div class="sm-feld">
  <label style="font-weight:400;"><input data-role="none" type="checkbox" name="befehle_mqtt_ein" value="1"<?= wp_an('befehle_mqtt_ein', $wp_cfg['befehle_mqtt_ein']) ? ' checked' : '' ?>>
    <?= wp_e(wp_t('BEFEHL.HAKEN_EIN')) ?></label>
  <div class="sm-hilfe"><?= wp_t('BEFEHL.HAKEN_HILFE') ?></div>
<?php if (empty($wp_cfg['mqtt_ein'])) { ?>
  <div class="sm-hilfe"><?= wp_t('BEFEHL.HAKEN_MQTT_AUS') ?></div>
<?php } ?>
</div>
<div class="sm-feld">
  <label style="font-weight:400;"><input data-role="none" type="checkbox" name="befehle_mqtt_steuern" value="1"<?= wp_an('befehle_mqtt_steuern', $wp_cfg['befehle_mqtt_steuern']) ? ' checked' : '' ?>>
    <?= wp_e(wp_t('BEFEHL.HAKEN_STEUERN')) ?></label>
  <div class="sm-hilfe"><?= wp_t('BEFEHL.HAKEN_STEUERN_HILFE') ?></div>
</div>
<div class="sm-feld">
  <label for="wp_topic"><?= wp_e(wp_t('EINST.L_MQTT_TOPIC')) ?></label>
  <input data-role="none" type="text" name="mqtt_topic" id="wp_topic" value="<?= wp_e(wp_ein('mqtt_topic', $wp_cfg['mqtt_topic'])) ?>"<?= wp_mark('mqtt_topic') ?> size="30">
</div>
<div class="sm-legende"><span><i class="sm-punkt sm-b-aktion"></i> <?= wp_t('LEGENDE.AKTION') ?></span></div>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit"><?= wp_e(wp_t('ALLG.SPEICHERN')) ?></button>
</div>
</form>
<h2><?= wp_e(wp_t('MQTT.H_TITEL')) ?></h2>
<?php /* Der frueher hier eingeschobene Zweitpruefblock (wp_hs_autostart) ist
   entfallen: wp_mqtt_zustand() prueft seit 0.9.6 den richtigen Schluessel
   Gatewayautostart - zwei wortgleiche Warnungen uebereinander waren die Folge. */ ?>
<?php $wp_m = wp_mqtt_zustand(); ?>
<?php if (!$wp_m['gefunden']) { ?>
<div class="sm-warnung"><?= wp_t('MQTT.KEIN_ABSCHNITT') ?></div>
<?php } elseif (!$wp_m['autostart']) { ?>
<div class="sm-warnung"><?= wp_t('MQTT.KEIN_AUTOSTART') ?></div>
<?php } else { ?>
<div class="sm-hinweis"><?= sprintf(wp_t('MQTT.OK'), (int) $wp_m['udpport']) ?></div>
<?php } ?>

<h3><?= wp_e(wp_t('MQTT.H_ABO')) ?></h3>
<div class="sm-hilfe"><?= wp_t('MQTT.ABO_TEXT') ?></div>
<div class="sm-pre"><?= wp_e($wp_cfg['mqtt_topic']) ?>/#</div>
<div class="sm-warnung"><?= wp_abo_text() ?></div>

<h3><?= wp_e(wp_t('MQTT.H_THEMEN')) ?></h3>
<table class="sm-tbl">
<tr><th><?= wp_e(wp_t('MQTT.T_THEMA')) ?></th><th><?= wp_e(wp_t('MQTT.T_BEDEUTUNG')) ?></th><th><?= wp_e(wp_t('MQTT.T_RETAIN')) ?></th><th><?= wp_e(wp_t('MQTT.T_WERT')) ?></th></tr>
<?php /* Die Werte aus wp_ausgabewerte(), nicht aus $wp_stand['werte']:
   OK, STUFE, ALTER, BUDGET und STOERUNG stehen nie dort, gehen aber bei
   jedem Durchlauf hinaus - bis 0.9.19 zeigte die Spalte fuer sie einen
   Strich, als sende das Plugin sie nicht. */
$wp_raus = wp_ausgabewerte($wp_stand, $wp_cfg);
$wp_ret = wp_retain_tabelle();
foreach (wp_statusfelder() as $wp_n => $wp_d) { ?>
<tr><td><span class="sm-mono"><?= wp_e($wp_cfg['mqtt_topic']) ?>/<?= wp_e($wp_n) ?></span></td>
    <td><?= wp_t($wp_d[3]) ?></td>
    <td><?= wp_e(wp_t(!empty($wp_ret[$wp_n]) ? 'MQTT.RETAIN_JA' : 'MQTT.RETAIN_NEIN')) ?></td>
    <td><?= isset($wp_raus[$wp_n]) ? wp_e($wp_raus[$wp_n]) : '&mdash;' ?></td></tr>
<?php } ?>
<?php /* Das Lebenszeichen (Bauliste M2): dieselbe Quelle wie der Sendecode,
   wp_lebenszeichen_themen(). Nie retained. */
foreach (wp_lebenszeichen_themen() as $wp_n => $wp_lt) { ?>
<tr><td><span class="sm-mono"><?= wp_e($wp_cfg['mqtt_topic']) ?>/<?= wp_e($wp_n) ?></span></td>
    <td><?= wp_t($wp_lt) ?></td>
    <td><?= wp_e(wp_t('MQTT.RETAIN_NEIN')) ?></td>
    <td><?= $wp_n === 'status/ts' ? wp_e((int) $wp_stand['zeit']) : ($wp_n === 'status/ok' ? wp_e((int) $wp_raus['OK']) : '&mdash;') ?></td></tr>
<?php } ?>
<?php /* Gruppe 4 / MQTT (0.9.35): das Lebenszeichen der Befehlsbruecke (bb_status_senden(), nie retained). */ ?>
<tr><td><span class="sm-mono"><?= wp_e($wp_cfg['mqtt_topic']) ?>/status/befehle</span></td>
    <td><?= wp_t('BEFEHL.TH_STATUS') ?></td>
    <td><?= wp_e(wp_t('MQTT.RETAIN_NEIN')) ?></td>
    <td>&mdash;</td></tr>
</table>
</div>

<!-- ================= Reiter: Einbindung in Loxone ================= -->
<div class="sm-seite<?= $wp_tab === 'tab-loxone' ? ' sm-active' : '' ?>" id="tab-loxone">
<h2><?= wp_e(wp_t('LOX.H_TITEL')) ?></h2>
<?php /* Gruppe 4 / MQTT (0.9.35; Entwurf wp 2.5 und 3.3, Bauvorschrift Gruppe 1 Nachtrag 2): MQTT ist der Weg des
   LoxBerry-Plugins Musterprojekts. Schritt 1 MQTT einschalten, Schritt 2 das Gateway nach seiner Fassung (V1: das Plugin
   bringt sein Abo selbst mit; V2 und "nicht feststellbar": Hakenliste aus wp_mqtt_hakenliste()), Schritt 3 die
   Namenstabelle (KEINE Importvorlage fuer Werte), Schritt 4 die Befehle aus der Befehlsbruecke (bb_liste(), EINE Quelle
   mit der Vorlage "Wärmepumpe Cloud MQTT-Befehle"), Schritt 5 die Ausfallerkennung am Lebenszeichen status/zaehler,
   Schritt 6 die Musterseiten, Schritt 7 die Gegenprobe. Der Weg ueber HTTP (bis 0.9.34 die Schritte 3 bis 5 dieses
   Reiters, die Vorlagen und die Gegenprobe) steht darunter, zugeklappt. Alle Namen aus wp_mqtt_gateway_name(). */
$wp_gpraefix = wp_mqtt_praefix();
$wp_gm = wp_mqtt_zustand();
$wp_gwf = (int) $wp_gm['fassung'];
$wp_namen = wp_mqtt_namen();
$wp_haken = wp_mqtt_hakenliste();
$wp_bliste = wp_befehle_liste(); ?>
<div class="sm-step"><b>1.</b> <?= wp_t('LOX.M_S1') ?>
<?php if (empty($wp_cfg['mqtt_ein'])) { ?>
<div class="sm-warnung"><?= wp_t('LOX.M_S1_AUS') ?></div>
<?php } ?>
</div>
<div class="sm-step"><b>2.</b> <?= wp_t('LOX.M_S2') ?>
  <div class="sm-pre"><?= wp_e($wp_gpraefix) ?>/#</div>
<?php if ($wp_gwf <= 1) { /* V1 oder nicht feststellbar: das Abo (wp_abo_text(), wie im Reiter MQTT) */ ?>
  <div class="sm-hilfe"><?= wp_abo_text() ?></div>
<?php } ?>
<?php if ($wp_gwf !== 1) { /* V2 oder nicht feststellbar: die Hakenliste, aufgeklappt */ ?>
<div class="sm-hinweis"><?= sprintf(wp_t('LOX.M_S2_V2'), '<span class="sm-mono">' . wp_e($wp_gpraefix) . '</span>') ?></div>
<details open><summary><?= wp_e(sprintf(wp_t('LOX.M_HAKEN_AUF'), count($wp_haken))) ?></summary>
<div class="sm-breit"><table class="sm-tbl">
<tr><th style="width:34px;">#</th><th><?= wp_e(wp_t('LOX.M_T_THEMA')) ?></th><th><?= wp_e(wp_t('LOX.M_T_NAME')) ?></th><th><?= wp_e(wp_t('LOX.M_T_BEDEUTUNG')) ?></th><th><?= wp_e(wp_t('LOX.M_T_NONCACHED')) ?></th></tr>
<?php foreach ($wp_haken as $wp_hi => $wp_hz) { ?>
<tr><td><?= (int) $wp_hi + 1 ?></td><td><span class="sm-mono"><?= wp_e($wp_hz[0]) ?></span></td><td><span class="sm-mono"><?= wp_e($wp_hz[1]) ?></span></td><td><?= wp_t($wp_hz[2]) ?></td><td><?= wp_e(wp_t($wp_hz[3] ? 'LOX.M_NC_JA' : 'LOX.M_NC_NEIN')) ?></td></tr>
<?php } ?>
</table></div>
</details>
<p class="sm-hilfe"><?= wp_t('LOX.M_NONCACHED') ?></p>
<?php } ?>
<p class="sm-hilfe"><?= wp_t('LOX.M_RECONNECT') ?></p>
<p class="sm-hilfe"><?= wp_t('LOX.M_V1_BEFEHLE') ?></p>
</div>

<div class="sm-step"><b>3.</b> <?= wp_t('LOX.M_S3') ?>
<div class="sm-breit"><table class="sm-tbl">
<tr><th style="width:34px;">#</th><th><?= wp_e(wp_t('LOX.M_T_NAME')) ?></th><th><?= wp_e(wp_t('LOX.M_T_THEMA')) ?></th><th><?= wp_e(wp_t('LOX.M_T_BEDEUTUNG')) ?></th><th><?= wp_e(wp_t('LOX.M_T_BEREICH')) ?></th><th><?= wp_e(wp_t('LOX.M_T_FEHLWERT')) ?></th><th><?= wp_e(wp_t('LOX.M_T_MUSTER')) ?></th></tr>
<?php foreach ($wp_namen as $wp_ni => $wp_nz) { ?>
<tr><td><?= (int) $wp_ni + 1 ?></td><td><span class="sm-mono"><?= wp_e($wp_nz['name']) ?></span> <button data-role="none" type="button" class="sm-kopie" data-kopie="<?= wp_e($wp_nz['name']) ?>"><?= wp_e(wp_t('LOX.M_KOPIEREN')) ?></button></td><td><span class="sm-mono"><?= wp_e($wp_gpraefix . '/' . $wp_nz['thema']) ?></span></td><td><?= wp_t($wp_nz['bedeutung']) ?></td><td><?= wp_e($wp_nz['bereich']) ?></td><td><?= $wp_nz['fehlwert'] === null ? '&ndash;' : wp_e($wp_nz['fehlwert']) ?></td><td><?= wp_e(wp_t($wp_nz['im_muster'] ? 'MQTT.RETAIN_JA' : 'MQTT.RETAIN_NEIN')) ?></td></tr>
<?php } ?>
</table></div>
<p class="sm-hilfe"><?= wp_t('LOX.M_S3_DIGITAL') ?></p>
<p class="sm-hilfe"><?= wp_t('LOX.M_S3_FEHLWERT') ?></p>
<p class="sm-hilfe"><?= wp_t('LOX.M_S3_RECHTE') ?></p>
<p class="sm-hilfe"><?= wp_t('LOX.M_S3_MUSTER') ?></p>
<p class="sm-hilfe"><?= wp_t('LOX.M_S3_PRAEFIX') ?></p>
<script>
(function () {
    document.querySelectorAll('.sm-kopie').forEach(function (k) {
        k.addEventListener('click', function () {
            var n = k.getAttribute('data-kopie');
            var fertig = function () { k.textContent = <?= json_encode(wp_t('LOX.M_KOPIERT')) ?>; };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(n).then(fertig);
            } else {
                var f = document.createElement('textarea');
                f.value = n; document.body.appendChild(f); f.select();
                try { document.execCommand('copy'); fertig(); } catch (e) {}
                document.body.removeChild(f);
            }
        });
    });
})();
</script>
</div>

<div class="sm-step"><b>4.</b> <?= wp_t('LOX.M_S4') ?>
<p class="sm-hilfe"><?= wp_t('LOX.M_S4_SG') ?></p>
<?php if ($wp_bliste === null) { ?>
<div class="sm-warnung"><?= wp_t('LOX.M_S4_KEINE') ?></div>
<?php } else { ?>
<div class="sm-breit"><table class="sm-tbl">
<tr><th><?= wp_e(wp_t('BEFEHL.T_BEDEUTUNG')) ?></th><th><?= wp_e(wp_t('BEFEHL.T_TITEL')) ?></th><th><?= wp_e(wp_t('BEFEHL.T_THEMA')) ?></th><th><?= wp_e(wp_t('BEFEHL.T_LOXONE')) ?></th><th><?= wp_e(wp_t('BEFEHL.T_EINGREIFEND')) ?></th><th><?= wp_e(wp_t('BEFEHL.T_SPERRE')) ?></th></tr>
<?php foreach ($wp_bliste['befehle'] as $wp_bb) {
    if ($wp_bb['muster']) { continue; }
    /* Auswahl (sgready): je Wert ein Befehl; Schalter (ww_boost): Ein- und Ausbefehl. */
    $wp_bl = isset($wp_bb['loxone']['je_wert']) ? array_values($wp_bb['loxone']['je_wert'])
           : array_values(array_filter(array($wp_bb['loxone']['ein'], $wp_bb['loxone']['aus']), 'strlen')); ?>
<tr><td><?= wp_e(wp_t($wp_bb['kachel'])) ?></td><td><?= wp_e($wp_bb['titel']) ?></td><td><span class="sm-mono"><?= wp_e($wp_bb['thema']) ?></span></td><td><span class="sm-mono"><?= implode('<br>', array_map('wp_e', $wp_bl)) ?></span></td><td><?= wp_e(wp_t($wp_bb['eingreifend'] ? 'MQTT.RETAIN_JA' : 'MQTT.RETAIN_NEIN')) ?></td><td><?= (int) $wp_bb['sperre_s'] ?> s</td></tr>
<?php } ?>
</table></div>
<p class="sm-hilfe"><?= wp_e(wp_t('BEFEHL.T_QUITTUNG')) ?>: <span class="sm-mono"><?= wp_e($wp_gpraefix) ?>/befehl/…/quittung</span> – <?= wp_e(wp_t('BEFEHL.Q_AUSGEFUEHRT')) ?></p>
<?php if (!wp_ww_moeglich($wp_cfg['hersteller']) && $wp_cfg['hersteller'] !== '') { ?>
<p class="sm-hilfe"><?= sprintf(wp_t('LOX.M_S4_NIBE'), wp_e($wp_info ? $wp_info['name'] : '?')) ?></p>
<?php } ?>
<p class="sm-hilfe"><?= wp_t('LOX.M_S4_SPERRE') ?></p>
<p class="sm-hilfe"><?= wp_t('LOX.M_S4_NICHTS') ?></p>
<div class="sm-legende"><span><i class="sm-punkt sm-b-technik"></i> <?= wp_t('LEGENDE.TECHNIK') ?></span></div>
<div class="sm-knopfreihe">
<form action="index.php" method="post" style="margin:0;">
  <?php echo wp_fmt(); ?>
  <input data-role="none" type="hidden" name="activetab" value="tab-loxone">
  <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="vorlage_bb" value="1"><?= wp_e(wp_t('BEFEHL.K_VORLAGE')) ?></button>
</form>
</div>
<p class="sm-hilfe"><?= wp_t('LOX.M_S4_VORLAGE') ?></p>
<?php } ?>
</div>

<div class="sm-step"><b>5.</b> <?= sprintf(wp_t('LOX.M_S5'), '<span class="sm-mono">' . wp_e(wp_mqtt_gateway_name('status/zaehler')) . '</span>',
                                 '<span class="sm-mono">' . wp_e(wp_mqtt_gateway_name('status/ok')) . '</span>') ?></div>

<div class="sm-step"><b>6.</b> <?= wp_t('LOX.M_S6') ?></div>

<h3><?= wp_e(wp_t('LOX.H_BAUSTEINE')) ?></h3>
<div class="sm-hilfe"><?= wp_t('LOX.BAUSTEINE_TEXT') ?></div>
<?php
/* Welle Bild 12 VOLL (0.9.31, Hausherr 11.10.2026: Vollausstattung, ein absoluter Laie soll das
 * Maximum leicht uebernehmen koennen): drei Seiten aus dem LoxBerry-Plugins Musterprojekt, dort in
 * Loxone Config gebaut und mit leitungen_setzen.py verbunden (Musterprojekt/baustein_listen.txt,
 * Abschnitte "WaermepumpeCloud", "WaermepumpeCloud Ausfall" (Nummern 3, 4, 43 der Hauptseite) und
 * "WaermepumpeCloud Werte"). Je Seite: Ueberschrift, Kasten "So uebernehmen Sie diese Seite", Tabelle,
 * Hinweise, Bild, Link - alle immer sichtbar.
 * Gruppe 4 / MQTT (0.9.35, Entwurf wp Abschnitt 9): die Eingaenge sind Virtuelle Eingaenge mit dem Namen, den
 * das MQTT-Gateway vergibt (wp_mqtt_gateway_name()), die fuenf Befehle haengen am gemeinsamen Ausgang
 * "LoxBerry MQTT-Gateway" des Musterprojekts (Befehl aus wp_befehl_loxone(), Praefix wie eingestellt); neu
 * #44/#45 (Sperre und Normalbetrieb auffrischen). Die Liste liest die HTTP-Vorlagen nicht mehr; sie bleiben fuer
 * bestehende Anlagen. Befehlsnamen wie im Musterprojekt, in beiden Sprachen gleich. Texte aus [BAUSTEIN]; jede
 * Zelle ist fertiges, maskiertes HTML. Zeile: array(Nr, Typ, Name, Parameter, Eingaenge). */
$wp_bs_typ_vi = wp_e(sprintf(wp_t('BAUSTEIN.TYP_VI_MQTT'), 'Wärmepumpe Cloud'));
$wp_bs_typ_vq = wp_e(sprintf(wp_t('BAUSTEIN.TYP_VQ_MQTT'), 'LoxBerry MQTT-Gateway'));
$wp_bs_mono = function ($s) { return '<span class="sm-mono">' . wp_e($s) . '</span>'; };
$wp_bs_gw = function ($thema) { return wp_mqtt_gateway_name($thema); };
$wp_bs_vi = function ($nr, $thema, $param) use ($wp_bs_typ_vi, $wp_bs_mono, $wp_bs_gw) {
    return array($nr, $wp_bs_typ_vi, $wp_bs_mono($wp_bs_gw($thema)), wp_e(wp_t('BAUSTEIN.' . $param)), '&mdash;');
};
$wp_bs_vq = function ($nr, $name, $param, $befehle, $ein) use ($wp_bs_typ_vq, $wp_bs_mono) {
    return array($nr, $wp_bs_typ_vq, $wp_bs_mono($name), wp_e(vsprintf(wp_t('BAUSTEIN.' . $param), $befehle)),
                 wp_e(wp_t('BAUSTEIN.E_EINGANG')) . ' = #' . (int) $ein);
};
$wp_bs_qneg = wp_e(sprintf(wp_t('BAUSTEIN.E_AUSGANG'), 'Q', 29)) . ' ' . wp_e(wp_t('BAUSTEIN.E_NEG'));
$wp_bs_m = '&mdash;';
$wp_bs_ww = 'Wärmepumpe Cloud: Warmwasser-Zwangsladung';
$wp_bs_seiten = array(
    array('kopf' => 'BL_STEUERN', 'seite' => 'WaermepumpeCloud', 'bild' => 'einbindung_loxone.png', 'zeilen' => array(
        $wp_bs_vi(1, 'STUFE', 'S1_01_PARAM'),
        array(2, wp_e(wp_t('BAUSTEIN.T_STATUS')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_02_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_02_PARAM')),
              'V1 = #1'),
        array(5, wp_e(wp_t('BAUSTEIN.T_EM')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_05_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_05_PARAM')),
              'Gpwr = #17, Ppwr = #19, Spwr = #21, Soc = #22'),
        array(6, wp_e(wp_t('BAUSTEIN.T_ODER')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_06_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_06_PARAM')),
              'I1 = ' . wp_e(sprintf(wp_t('BAUSTEIN.E_AUSGANG'), 'OL1', 5)) . ', I2 = #27'),
        $wp_bs_vq(7, 'Wärmepumpe Cloud: Anlaufbefehl (SG Ready 4)', 'S1_07_PARAM', array(wp_befehl_loxone('sgready', '4')), 30),
        array(8, wp_e(wp_t('BAUSTEIN.T_MONOFLOP')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_08_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_08_PARAM')),
              wp_e(wp_t('BAUSTEIN.E_EINGANG')) . ' = #14, Reset = #15'),
        $wp_bs_vq(9, 'Wärmepumpe Cloud: Sperre (SG Ready 1)', 'S1_09_PARAM', array(wp_befehl_loxone('sgready', '1')), 44),
        array(10, wp_e(wp_t('BAUSTEIN.T_UND')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_10_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_10_PARAM')),
              'I1 = #37 ' . wp_e(wp_t('BAUSTEIN.E_NEG')) . ', I2 = #8 ' . wp_e(wp_t('BAUSTEIN.E_NEG'))),
        $wp_bs_vq(11, 'Wärmepumpe Cloud: Normalbetrieb (SG Ready 2)', 'S1_11_PARAM', array(wp_befehl_loxone('sgready', '2')), 45),
        array(12, wp_e(wp_t('BAUSTEIN.T_VSCHALTER')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_12_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_12_PARAM')),
              $wp_bs_m),
        array(13, wp_e(wp_t('BAUSTEIN.T_VTASTE')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_13_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_13_PARAM')),
              $wp_bs_m),
        array(14, wp_e(wp_t('BAUSTEIN.T_ODER')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_14_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_14_PARAM')),
              'I1 = #12, I2 = #13'),
        array(15, wp_e(wp_t('BAUSTEIN.T_VTASTE')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_15_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_15_PARAM')),
              $wp_bs_m),
        array(16, wp_e(wp_t('BAUSTEIN.T_VEIN')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_16_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_16_PARAM')),
              $wp_bs_m),
        array(17, wp_e(wp_t('BAUSTEIN.T_FORMEL')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_17_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_17_PARAM')),
              'I1 = #16'),
        array(18, wp_e(wp_t('BAUSTEIN.T_VEIN')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_18_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_18_PARAM')),
              $wp_bs_m),
        array(19, wp_e(wp_t('BAUSTEIN.T_FORMEL')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_19_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_19_PARAM')),
              'I1 = #18'),
        array(20, wp_e(wp_t('BAUSTEIN.T_VEIN')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_20_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_20_PARAM')),
              $wp_bs_m),
        array(21, wp_e(wp_t('BAUSTEIN.T_FORMEL')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_21_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_21_PARAM')),
              'I1 = #20'),
        array(22, wp_e(wp_t('BAUSTEIN.T_VEIN')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_22_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_22_PARAM')),
              $wp_bs_m),
        array(23, wp_e(wp_t('BAUSTEIN.T_VSCHALTER')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_23_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_23_PARAM')),
              $wp_bs_m),
        array(24, wp_e(wp_t('BAUSTEIN.T_ODER')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_24_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_24_PARAM')),
              'I1 = ' . wp_e(sprintf(wp_t('BAUSTEIN.E_AUSGANG'), 'OL2', 5)) . ', I2 = #23'),
        $wp_bs_vq(25, $wp_bs_ww, 'S1_25_PARAM', array(wp_befehl_loxone('ww_boost', '1'), wp_befehl_loxone('ww_boost', '0')), 24),
        array(26, wp_e(wp_t('BAUSTEIN.T_VTASTE')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_26_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_26_PARAM')),
              $wp_bs_m),
        array(27, wp_e(wp_t('BAUSTEIN.T_MONOFLOP')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_27_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_27_PARAM')),
              wp_e(wp_t('BAUSTEIN.E_EINGANG')) . ' = #26'),
        array(28, wp_e(wp_t('BAUSTEIN.T_UND')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_28_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_28_PARAM')),
              'I1 = #6, I2 = #8 ' . wp_e(wp_t('BAUSTEIN.E_NEG'))),
        array(29, wp_e(wp_t('BAUSTEIN.T_IMPULS')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_29_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_29_PARAM')),
              $wp_bs_m),
        array(30, wp_e(wp_t('BAUSTEIN.T_UND')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_30_NAME')),
              $wp_bs_m,
              'I1 = #28, I2 = ' . $wp_bs_qneg),
        array(31, wp_e(wp_t('BAUSTEIN.T_SPOT')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_31_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_31_PARAM')),
              $wp_bs_m),
        array(32, wp_e(wp_t('BAUSTEIN.T_GROESSER')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_32_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_32_PARAM')),
              'I1 = #31'),
        array(33, wp_e(wp_t('BAUSTEIN.T_KLEINERGLEICH')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_33_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_33_PARAM')),
              'I1 = #31'),
        array(34, wp_e(wp_t('BAUSTEIN.T_UND')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_34_NAME')),
              $wp_bs_m,
              'I1 = #32, I2 = #33'),
        array(35, wp_e(wp_t('BAUSTEIN.T_VSCHALTER')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_35_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_35_PARAM')),
              $wp_bs_m),
        array(36, wp_e(wp_t('BAUSTEIN.T_UND')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_36_NAME')),
              $wp_bs_m,
              'I1 = #34, I2 = #35'),
        array(37, wp_e(wp_t('BAUSTEIN.T_ODER')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_37_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_37_PARAM')),
              'I1 = #6, I2 = #36'),
        array(38, wp_e(wp_t('BAUSTEIN.T_UND')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_38_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_38_PARAM')),
              'I1 = #36, I2 = #6 ' . wp_e(wp_t('BAUSTEIN.E_NEG'))),
        array(39, wp_e(wp_t('BAUSTEIN.T_UND')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_39_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_39_PARAM')),
              'I1 = #38, I2 = #8 ' . wp_e(wp_t('BAUSTEIN.E_NEG'))),
        array(40, wp_e(wp_t('BAUSTEIN.T_UND')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_40_NAME')),
              $wp_bs_m,
              'I1 = #39, I2 = ' . $wp_bs_qneg),
        $wp_bs_vq(41, 'Wärmepumpe Cloud: Einschaltempfehlung (SG Ready 3)', 'S1_41_PARAM', array(wp_befehl_loxone('sgready', '3')), 40),
        array(42, wp_e(wp_t('BAUSTEIN.T_STATUS')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_42_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_42_PARAM')),
              'V1 = #8, V2 = #28, V3 = #39, V4 = #1'),
        array(44, wp_e(wp_t('BAUSTEIN.T_UND')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_44_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_44_PARAM')),
              'I1 = #8, I2 = ' . $wp_bs_qneg),
        array(45, wp_e(wp_t('BAUSTEIN.T_UND')),
              $wp_bs_mono(wp_t('BAUSTEIN.S1_45_NAME')),
              wp_e(wp_t('BAUSTEIN.S1_45_PARAM')),
              'I1 = #10, I2 = ' . $wp_bs_qneg),
        ),
        'schritte' => array(
            wp_e(sprintf(wp_t('BAUSTEIN.S1_SCHRITT1'), wp_t('REITER.EINSTELLUNGEN'), wp_t('REITER.TEST'), wp_t('TEST.K_GERAETE'), wp_t('TEST.K_ABRUF'),
                         wp_t('REITER.MQTT'), wp_t('BEFEHL.HAKEN_EIN'), wp_t('BEFEHL.HAKEN_STEUERN_KURZ'))),
            wp_e(sprintf(wp_t('BAUSTEIN.S1_SCHRITT2'), wp_t('REITER.SGREADY'), wp_t('SG.L_EIN'))),
            wp_e(sprintf(wp_t('BAUSTEIN.S1_SCHRITT3'), wp_t('LOX.M_S3_KURZ'), $wp_bs_gw('STUFE'))),
            wp_e(sprintf(wp_t('BAUSTEIN.S1_SCHRITT4'), 'LoxBerry MQTT-Gateway', wp_t('BEFEHL.K_VORLAGE'))),
            wp_e(sprintf(wp_t('BAUSTEIN.S1_SCHRITT5'), $wp_bs_gw('STUFE'), 'LoxBerry MQTT-Gateway', wp_t('LOX.BL_AUSFALL'))),
            wp_e(wp_t('BAUSTEIN.S1_SCHRITT6')),
            wp_e(wp_t('BAUSTEIN.S1_SCHRITT7')),
            wp_e(sprintf(wp_t('BAUSTEIN.S1_SCHRITT8'), wp_t('LOX.T_VERBINDEN'))),
            wp_e(sprintf(wp_t('BAUSTEIN.S1_SCHRITT9'), wp_t('LOX.T_PARAMETER'))),
            wp_e(wp_t('BAUSTEIN.S1_SCHRITT10')),
            wp_e(wp_t('BAUSTEIN.S1_SCHRITT11')),
        ),
        'hinweise' => array(
            wp_e(wp_t('BAUSTEIN.S1_H1')),
            wp_e(sprintf(wp_t('BAUSTEIN.S1_H2'), wp_t('REITER.SGREADY'), wp_t('SG.L_SPERRE'), wp_t('SG.L_ANHEBUNG_MAX'))),
            wp_e(wp_t('BAUSTEIN.S1_H3')),
            wp_e(sprintf(wp_t('BAUSTEIN.S1_H4'), $wp_bs_ww)),
            wp_e(wp_t('BAUSTEIN.S1_H5')),
            wp_e(wp_t('BAUSTEIN.S1_H6')),
            wp_e(wp_t('BAUSTEIN.S1_H7')),
        )),
    array('kopf' => 'BL_AUSFALL', 'seite' => 'WaermepumpeCloud Ausfall', 'bild' => 'einbindung_loxone_ausfall.png', 'zeilen' => array(
        array(3, wp_e(wp_t('BAUSTEIN.T_SCHWELLE')),
              $wp_bs_mono(wp_t('BAUSTEIN.S3_03_NAME')),
              wp_e(wp_t('BAUSTEIN.S3_03_PARAM')),
              wp_e(wp_t('BAUSTEIN.E_EINGANG')) . ' = ' . wp_e($wp_bs_gw('status/ok'))),
        array(4, wp_e(wp_t('BAUSTEIN.T_BENACHR')),
              $wp_bs_mono(wp_t('BAUSTEIN.S3_04_NAME')),
              wp_e(wp_t('BAUSTEIN.S3_04_PARAM')),
              wp_e(wp_t('BAUSTEIN.E_EINGANG')) . ' = #43'),
        array(43, wp_e(wp_t('BAUSTEIN.T_EVZ')),
              $wp_bs_mono(wp_t('BAUSTEIN.S3_43_NAME')),
              wp_e(wp_t('BAUSTEIN.S3_43_PARAM')),
              wp_e(wp_t('BAUSTEIN.E_EINGANG')) . ' = #3'),
        ),
        'schritte' => array(
            wp_e(sprintf(wp_t('BAUSTEIN.S3_SCHRITT1'), $wp_bs_gw('status/ok'))),
            wp_e(sprintf(wp_t('BAUSTEIN.S3_SCHRITT2'), $wp_bs_gw('status/ok'))),
            wp_e(wp_t('BAUSTEIN.S3_SCHRITT3')),
            wp_e(sprintf(wp_t('BAUSTEIN.S3_SCHRITT4'), wp_t('LOX.T_VERBINDEN'))),
            wp_e(sprintf(wp_t('BAUSTEIN.S3_SCHRITT5'), wp_t('REITER.TEST'), wp_t('TEST.F_STOERUNG'))),
        ),
        'hinweise' => array(
            wp_e(wp_t('BAUSTEIN.S3_H1')),
            wp_e(wp_t('BAUSTEIN.S3_H2')),
            wp_e(wp_t('BAUSTEIN.S3_H3')),
            wp_e(wp_t('BAUSTEIN.S3_H4')),
        )),
    array('kopf' => 'BL_WERTE', 'seite' => 'WaermepumpeCloud Werte', 'bild' => 'einbindung_loxone_werte.png', 'zeilen' => array(
        $wp_bs_vi(1, 'status/ok', 'S2_01_PARAM'),
        $wp_bs_vi(2, 'status/zaehler', 'S2_02_PARAM'),
        $wp_bs_vi(3, 'STOERUNG', 'S2_03_PARAM'),
        $wp_bs_vi(4, 'BUDGET', 'S2_04_PARAM'),
        array(5, wp_e(wp_t('BAUSTEIN.T_STATUS')),
              $wp_bs_mono(wp_t('BAUSTEIN.S2_05_NAME')),
              wp_e(wp_t('BAUSTEIN.S2_05_PARAM')),
              'V1 = #1, V2 = ' . wp_e(sprintf(wp_t('BAUSTEIN.E_AUSGANG'), 'E', 7)) . ', V3 = #3, V4 = #4'),
        array(6, wp_e(wp_t('BAUSTEIN.T_KONSTANTE')),
              $wp_bs_mono(wp_t('BAUSTEIN.S2_06_NAME')),
              wp_e(wp_t('BAUSTEIN.S2_06_PARAM')),
              $wp_bs_m),
        array(7, wp_e(wp_t('BAUSTEIN.T_VALID')),
              $wp_bs_mono(wp_t('BAUSTEIN.S2_07_NAME')),
              wp_e(wp_t('BAUSTEIN.S2_07_PARAM')),
              'V = #2, En = #6'),
        array(8, wp_e(wp_t('BAUSTEIN.T_BENACHR')),
              $wp_bs_mono(wp_t('BAUSTEIN.S2_08_NAME')),
              wp_e(wp_t('BAUSTEIN.S2_08_PARAM')),
              wp_e(wp_t('BAUSTEIN.E_EINGANG')) . ' = #7'),
        $wp_bs_vi(9, 'AUSSEN', 'S2_09_PARAM'),
        $wp_bs_vi(10, 'VORLAUF', 'S2_10_PARAM'),
        $wp_bs_vi(11, 'VLSOLL', 'S2_11_PARAM'),
        $wp_bs_vi(12, 'RUECKLAUF', 'S2_12_PARAM'),
        $wp_bs_vi(13, 'SPREIZUNG', 'S2_13_PARAM'),
        $wp_bs_vi(14, 'HEIZKURVE', 'S2_14_PARAM'),
        array(15, wp_e(wp_t('BAUSTEIN.T_STATUS')),
              $wp_bs_mono(wp_t('BAUSTEIN.S2_15_NAME')),
              wp_e(wp_t('BAUSTEIN.S2_15_PARAM')),
              'V1 = #10, V2 = #11, V3 = #12, V4 = #9, V5 = #13, V6 = #14'),
        $wp_bs_vi(16, 'RAUM', 'S2_16_PARAM'),
        $wp_bs_vi(17, 'SOLL', 'S2_17_PARAM'),
        $wp_bs_vi(18, 'WW', 'S2_18_PARAM'),
        $wp_bs_vi(19, 'WWSOLL', 'S2_19_PARAM'),
        $wp_bs_vi(20, 'WWZWANG', 'S2_20_PARAM'),
        $wp_bs_vi(21, 'EIN', 'S2_21_PARAM'),
        array(22, wp_e(wp_t('BAUSTEIN.T_STATUS')),
              $wp_bs_mono(wp_t('BAUSTEIN.S2_22_NAME')),
              wp_e(wp_t('BAUSTEIN.S2_22_PARAM')),
              'V1 = #16, V2 = #17, V3 = #18, V4 = #19, V5 = #20'),
        $wp_bs_vi(23, 'LEISTUNG', 'S2_23_PARAM'),
        $wp_bs_vi(24, 'KOMPRESSOR', 'S2_24_PARAM'),
        $wp_bs_vi(25, 'TAKTE', 'S2_25_PARAM'),
        $wp_bs_vi(26, 'LAUFZEIT', 'S2_26_PARAM'),
        $wp_bs_vi(27, 'LAUFANTEIL', 'S2_27_PARAM'),
        array(28, wp_e(wp_t('BAUSTEIN.T_STATUS')),
              $wp_bs_mono(wp_t('BAUSTEIN.S2_28_NAME')),
              wp_e(wp_t('BAUSTEIN.S2_28_PARAM')),
              'V1 = #23, V2 = #24, V3 = #25, V4 = #26, V5 = #27'),
        array(29, wp_e(wp_t('BAUSTEIN.T_SCHWELLE')),
              $wp_bs_mono(wp_t('BAUSTEIN.S2_29_NAME')),
              wp_e(wp_t('BAUSTEIN.S2_29_PARAM')),
              wp_e(wp_t('BAUSTEIN.E_EINGANG')) . ' = #26'),
        array(30, wp_e(wp_t('BAUSTEIN.T_SCHWELLE')),
              $wp_bs_mono(wp_t('BAUSTEIN.S2_30_NAME')),
              wp_e(wp_t('BAUSTEIN.S2_30_PARAM')),
              wp_e(wp_t('BAUSTEIN.E_EINGANG')) . ' = #25'),
        array(31, wp_e(wp_t('BAUSTEIN.T_UND')),
              $wp_bs_mono(wp_t('BAUSTEIN.S2_31_NAME')),
              wp_e(wp_t('BAUSTEIN.S2_31_PARAM')),
              'I1 = #29, I2 = #30'),
        array(32, wp_e(wp_t('BAUSTEIN.T_EVZ')),
              $wp_bs_mono(wp_t('BAUSTEIN.S2_32_NAME')),
              wp_e(wp_t('BAUSTEIN.S2_32_PARAM')),
              wp_e(wp_t('BAUSTEIN.E_EINGANG')) . ' = #31'),
        array(33, wp_e(wp_t('BAUSTEIN.T_SCHWELLE')),
              $wp_bs_mono(wp_t('BAUSTEIN.S2_33_NAME')),
              wp_e(wp_t('BAUSTEIN.S2_33_PARAM')),
              wp_e(wp_t('BAUSTEIN.E_EINGANG')) . ' = #13'),
        array(34, wp_e(wp_t('BAUSTEIN.T_EVZ')),
              $wp_bs_mono(wp_t('BAUSTEIN.S2_34_NAME')),
              wp_e(wp_t('BAUSTEIN.S2_34_PARAM')),
              wp_e(wp_t('BAUSTEIN.E_EINGANG')) . ' = #33'),
        array(35, wp_e(wp_t('BAUSTEIN.T_ODER')),
              $wp_bs_mono(wp_t('BAUSTEIN.S2_35_NAME')),
              $wp_bs_m,
              'I1 = #32, I2 = #34'),
        array(36, wp_e(wp_t('BAUSTEIN.T_BENACHR')),
              $wp_bs_mono(wp_t('BAUSTEIN.S2_36_NAME')),
              wp_e(wp_t('BAUSTEIN.S2_36_PARAM')),
              wp_e(wp_t('BAUSTEIN.E_EINGANG')) . ' = #35'),
        $wp_bs_vi(37, 'COP', 'S2_37_PARAM'),
        $wp_bs_vi(38, 'STROM', 'S2_38_PARAM'),
        $wp_bs_vi(39, 'WAERME', 'S2_39_PARAM'),
        array(40, wp_e(wp_t('BAUSTEIN.T_STATUS')),
              $wp_bs_mono(wp_t('BAUSTEIN.S2_40_NAME')),
              wp_e(wp_t('BAUSTEIN.S2_40_PARAM')),
              'V1 = #37, V2 = #38, V3 = #39'),
        array(41, wp_e(wp_t('BAUSTEIN.T_SCHWELLE')),
              $wp_bs_mono(wp_t('BAUSTEIN.S2_41_NAME')),
              wp_e(wp_t('BAUSTEIN.S2_41_PARAM')),
              wp_e(wp_t('BAUSTEIN.E_EINGANG')) . ' = #37'),
        array(42, wp_e(wp_t('BAUSTEIN.T_GROESSER')),
              $wp_bs_mono(wp_t('BAUSTEIN.S2_42_NAME')),
              wp_e(wp_t('BAUSTEIN.S2_42_PARAM')),
              'I1 = #37'),
        array(43, wp_e(wp_t('BAUSTEIN.T_UND')),
              $wp_bs_mono(wp_t('BAUSTEIN.S2_43_NAME')),
              wp_e(wp_t('BAUSTEIN.S2_43_PARAM')),
              'I1 = #41, I2 = #42'),
        array(44, wp_e(wp_t('BAUSTEIN.T_EVZ')),
              $wp_bs_mono(wp_t('BAUSTEIN.S2_44_NAME')),
              wp_e(wp_t('BAUSTEIN.S2_44_PARAM')),
              wp_e(wp_t('BAUSTEIN.E_EINGANG')) . ' = #43'),
        array(45, wp_e(wp_t('BAUSTEIN.T_BENACHR')),
              $wp_bs_mono(wp_t('BAUSTEIN.S2_45_NAME')),
              wp_e(wp_t('BAUSTEIN.S2_45_PARAM')),
              wp_e(wp_t('BAUSTEIN.E_EINGANG')) . ' = #44'),
        $wp_bs_vi(46, 'BETRIEBSART', 'S2_46_PARAM'),
        ),
        'schritte' => array(
            wp_e(sprintf(wp_t('BAUSTEIN.S2_SCHRITT1'), wp_t('LOX.M_S3_KURZ'))),
            wp_e(sprintf(wp_t('BAUSTEIN.S2_SCHRITT2'), $wp_bs_gw('status/ok'))),
            wp_e(wp_t('BAUSTEIN.S2_SCHRITT3')),
            wp_e(sprintf(wp_t('BAUSTEIN.S2_SCHRITT4'), wp_t('LOX.T_VERBINDEN'))),
            wp_e(sprintf(wp_t('BAUSTEIN.S2_SCHRITT5'), wp_t('LOX.T_PARAMETER'))),
            wp_e(sprintf(wp_t('BAUSTEIN.S2_SCHRITT6'), $wp_bs_gw('LEISTUNG'))),
            wp_e(sprintf(wp_t('BAUSTEIN.S2_SCHRITT7'), wp_t('REITER.TEST'), wp_t('TEST.K_ZEILE'))),
        ),
        'hinweise' => array(
            wp_e(sprintf(wp_t('BAUSTEIN.S2_H1'), wp_t('REITER.TEST'), wp_t('TEST.K_WEGE'))),
            wp_e(wp_t('BAUSTEIN.S2_H2')),
            wp_e(wp_t('BAUSTEIN.S2_H3')),
            wp_e(wp_t('BAUSTEIN.S2_H3_EN')),
            wp_e(wp_t('BAUSTEIN.S2_H4')),
        )),
);
?>
<?php foreach ($wp_bs_seiten as $wp_bs_s) { ?>
<h4 class="sm-h4"><?= wp_e(wp_t('LOX.' . $wp_bs_s['kopf'])) ?></h4>
<div class="sm-hinweis"><b><?= wp_e(wp_t('BAUSTEIN.SCHRITTE_TITEL')) ?></b>
<ol class="sm-schritte">
<?php foreach ($wp_bs_s['schritte'] as $wp_bs_x) { ?>
<li><?= $wp_bs_x ?></li>
<?php } ?>
</ol></div>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th>#</th><th><?= wp_e(wp_t('LOX.T_BAUSTEIN')) ?></th><th><?= wp_e(wp_t('LOX.T_NAME')) ?></th>
    <th><?= wp_e(wp_t('LOX.T_PARAMETER')) ?></th><th><?= wp_e(wp_t('LOX.T_VERBINDEN')) ?></th></tr>
<?php foreach ($wp_bs_s['zeilen'] as $wp_bs_z) { ?>
<tr><td><?= (int) $wp_bs_z[0] ?></td><td><?= $wp_bs_z[1] ?></td><td><?= $wp_bs_z[2] ?></td>
    <td><?= $wp_bs_z[3] ?></td><td><?= $wp_bs_z[4] ?></td></tr>
<?php } ?>
</table>
</div>
<div class="sm-warnung"><b><?= wp_e(wp_t('BAUSTEIN.HINWEISE_TITEL')) ?></b>
<ul class="sm-schritte">
<?php foreach ($wp_bs_s['hinweise'] as $wp_bs_x) { ?>
<li><?= $wp_bs_x ?></li>
<?php } ?>
</ul></div>
<figure class="sm-bild">
<img src="<?= wp_e($wp_bs_s['bild']) ?>" alt="<?= wp_e(sprintf(wp_t('LOX.BILD_ALT'), $wp_bs_s['seite'])) ?>" loading="lazy">
<figcaption><?= wp_e(sprintf(wp_t('LOX.BILD_UNTERSCHRIFT'), $wp_bs_s['seite'])) ?></figcaption>
</figure>
<p class="sm-hilfe"><?= wp_t('LOX.MUSTERPROJEKT') ?></p>
<?php } ?>
<div class="sm-hilfe"><?= wp_e(wp_t('DURCHSAGE.BAUSTEIN')) ?></div>

<div class="sm-step"><b>7.</b> <?= sprintf(wp_t('LOX.M_S7'), '<span class="sm-mono">' . wp_e(wp_mqtt_gateway_name('status/zaehler')) . '</span>') ?></div>

<?php /* Gruppe 4 / MQTT (0.9.35): der Weg ueber HTTP (bis 0.9.34 der Weg dieses Plugins) fuer bestehende
         Anlagen, zugeklappt; Inhalt wie bis 0.9.34, die Schritte ohne Nummer, Ausfallerkennung nur noch fuer HTTP. */ ?>
<details class="sm-step"><summary><b><?= wp_e(wp_t('LOX.H_HTTP')) ?></b></summary>
<p class="sm-hilfe"><?= wp_t('LOX.HTTP_ERKLAERUNG') ?></p>
<div class="sm-step"><?= wp_t('LOX.S3') ?>
  <div class="sm-pre"><?= wp_e(wp_endpunkt('status')) ?></div>
  <?= wp_t('LOX.S3_HINWEIS') ?>
  <table class="sm-tbl">
  <tr><th><?= wp_e(wp_t('LOX.T_TITEL')) ?></th><th><?= wp_e(wp_t('LOX.T_ART')) ?></th><th><?= wp_e(wp_t('LOX.T_BEDEUTUNG')) ?></th></tr>
<?php foreach (wp_statusfelder() as $wp_n => $wp_d) { ?>
  <tr><td><span class="sm-mono">WP_<?= wp_e($wp_n) ?></span></td>
      <td><?= $wp_d[0] ? wp_e(wp_t('LOX.ANALOG')) : wp_e(wp_t('LOX.DIGITAL')) ?></td>
      <td><?= wp_t($wp_d[3]) ?></td></tr>
<?php } ?>
  </table>
</div>
<div class="sm-step"><?= wp_t('LOX.S4') ?>
  <div class="sm-pre"><?= wp_e(wp_endpunkt('sgready')) ?>&amp;stufe=1 .. 4</div>
  <?= wp_t('LOX.S4_KLEMMEN') ?>
  <div class="sm-pre"><?= wp_e(wp_endpunkt('sgready')) ?>&amp;k1=1&amp;k2=0</div>
<?php /* Die Warmwasser-Zwangsladung ist ein EIGENER Ausgang und haengt nicht
   an SG Ready. Sie steht nur da, wo der Hersteller sie kann - sonst stuende
   hier eine Adresse, die immer mit einer Absage antwortet. */
if (wp_ww_moeglich($wp_cfg['hersteller'])) { ?>
  <?= wp_t('LOX.S4_WW') ?>
  <div class="sm-pre"><?= wp_e(wp_endpunkt('ww_boost')) ?>&amp;ein=1<br><?= wp_e(wp_endpunkt('ww_boost')) ?>&amp;ein=0</div>
<?php } else { ?>
  <div class="sm-hilfe"><?= sprintf(wp_t('LOX.S4_WW_NICHT'), wp_e($wp_info ? $wp_info['name'] : '?')) ?></div>
<?php } ?>
  <?= wp_t('LOX.S4_SELFTEST') ?>
  <div class="sm-pre"><?= wp_e(wp_endpunkt('status')) ?>&amp;selftest=1</div>
</div>
<div class="sm-step"><?= wp_t('LOX.S5') ?></div>

<h3><?= wp_e(wp_t('LOX.H_VORLAGE')) ?></h3>
<div class="sm-hilfe"><?= wp_t('LOX.VORLAGE_TEXT') ?></div>
<div class="sm-legende">
<span><i class="sm-punkt sm-b-technik"></i> <?= wp_t('LEGENDE.TECHNIK') ?></span>
</div>
<div class="sm-knopfreihe">
<form action="index.php" method="post" style="margin:0;">
  <?php echo wp_fmt(); ?>
  <input data-role="none" type="hidden" name="download" value="xml_in">
  <input data-role="none" type="hidden" name="activetab" value="tab-loxone">
  <button data-role="none" class="sm-btn sm-b-technik" type="submit"><?= wp_e(wp_t('LOX.K_VORLAGE_EIN')) ?></button>
</form>
<form action="index.php" method="post" style="margin:0;">
  <?php echo wp_fmt(); ?>
  <input data-role="none" type="hidden" name="download" value="xml_out">
  <input data-role="none" type="hidden" name="activetab" value="tab-loxone">
  <button data-role="none" class="sm-btn sm-b-technik" type="submit"><?= wp_e(wp_t('LOX.K_VORLAGE_AUS')) ?></button>
</form>
</div>
<div class="sm-step"><b><?= wp_e(wp_t('LOX.H_GEGENPROBE')) ?></b><br><?= wp_t('LOX.GEGENPROBE') ?></div>
</details>
</div>

<!-- ================= Reiter: Test ================= -->
<div class="sm-seite<?= $wp_tab === 'tab-test' ? ' sm-active' : '' ?>" id="tab-test">
<h2><?= wp_e(wp_t('TEST.H_SELBSTTEST')) ?></h2>
<div class="sm-hilfe"><?= wp_t('TEST.SELBSTTEST_TEXT') ?></div>
<?php
/* Die Selbstpruefung geht ins Netz - Anmeldung, Geraeteliste, Werte. Bis
 * 0.9.16 lief sie bei JEDEM Seitenaufbau, weil alle Reiter im selben
 * Durchlauf gebaut werden und die Reiterleiste nur im Browser umschaltet.
 * Gemessen wurden dafuer 30,4 s, in denen die Oberflaeche stand - auch fuer
 * jeden, der nur den Reiter Einstellungen sehen wollte.
 *
 * Jetzt laeuft sie nur, wenn der Reiter Test wirklich der angezeigte ist.
 * Wer aus einem anderen Reiter herueberschaltet, bekommt einen Knopf; der
 * ist ein gewoehnliches Formular auf denselben Reiter und laedt die
 * Seite neu. POST und nicht GET, weil die Werkzeugkette jedes Formular
 * dieser Oberflaeche als Sendung an index.php mit method=post zaehlt -
 * ein GET-Formular haette dort ein Ziel ohne Formular ergeben. */
if ($wp_tab !== 'tab-test') { ?>
<div class="sm-hinweis"><?= wp_t('TEST.SELBSTTEST_SPAETER') ?></div>
<form action="index.php" method="post" style="margin:0;">
  <?php echo wp_fmt(); ?>
  <input data-role="none" type="hidden" name="activetab" value="tab-test">
  <div class="sm-legende"><span><i class="sm-punkt sm-b-lesen"></i> <?= wp_t('LEGENDE.LESEN') ?></span></div>
  <div class="sm-knopfreihe">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="selbsttest" value="1"><?= wp_e(wp_t('TEST.K_SELBSTTEST')) ?></button>
  </div>
</form>
<?php } else {
$wp_pr = wp_pruefungen();
list($wp_sb_ok, $wp_sb_satz) = schaubild_pruefzeile($wp_sb);
$wp_pr[] = array($wp_sb_ok ? 1 : 0, wp_e(wp_t('SCHAUBILD.PRUEFUNG')), wp_e($wp_sb_satz));
$wp_schlecht = 0;
$wp_offen    = 0;
foreach ($wp_pr as $wp_z) {
    if ($wp_z[0] === 0)      { $wp_schlecht++; }
    elseif ($wp_z[0] !== 1)  { $wp_offen++; }   // i = nicht pruefbar, kein Haken
}
?>
<div class="<?= $wp_schlecht ? 'sm-warnung' : 'sm-hinweis' ?>">
<?= sprintf(wp_t($wp_schlecht ? 'TEST.SELBSTTEST_FEHL' : 'TEST.SELBSTTEST_OK'),
            count($wp_pr) - $wp_schlecht - $wp_offen, count($wp_pr)) ?>
</div>
<table class="sm-tbl">
<tr><th style="width:34px;"></th><th style="width:34%;"><?= wp_e(wp_t('TEST.T_FRAGE')) ?></th><th><?= wp_e(wp_t('TEST.T_ANTWORT')) ?></th></tr>
<?php foreach ($wp_pr as $wp_z) { ?>
<tr><td style="text-align:center;"><?= isset($wp_z[3]) ? uhr_zeichen($wp_z[3]) : ($wp_z[0] === 1 ? '<span class="sm-an">&#10004;</span>'
        : ($wp_z[0] === 0 ? '<span class="sm-aus">&#10008;</span>' : '<b>i</b>')) ?></td>
    <td><?= $wp_z[1] ?></td><td><?= $wp_z[2] ?></td></tr>
<?php } ?>
</table>
<?php } ?>

<h2><?= wp_e(wp_t('TEST.H_KNOEPFE')) ?></h2>
<div class="sm-legende">
<span><i class="sm-punkt sm-b-lesen"></i><?= wp_t('LEGENDE.LESEN') ?></span>
<span><i class="sm-punkt sm-b-technik"></i><?= wp_t('LEGENDE.TECHNIK') ?></span>
<span><i class="sm-punkt sm-b-aktion"></i><?= wp_t('LEGENDE.AKTION') ?></span>
</div>

<div class="sm-knopfreihe">
<?php /* Klasse woertlich, nicht zusammengesetzt: alle sind Lese-Knoepfe,
   und hausstandard_pruefen.py kann zusammengesetzte Klassen nicht sehen. */
foreach (array('geraete', 'abruf', 'zeile') as $wp_a) { ?>
<form action="index.php" method="post" style="margin:0;"><input data-role="none" type="hidden" name="activetab" value="tab-test">
  <?php echo wp_fmt(); ?>
  <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="<?= $wp_a ?>"><?= wp_e(wp_t('TEST.K_' . strtoupper($wp_a))) ?></button>
</form>
<?php } ?>
</div>
<div class="sm-knopfreihe">
<?php
$wp_technik = array('wege', 'roh');
// Die Befehlsliste gibt es nur beim Gateway - es ist der einzige Weg in
// diesem Plugin, bei dem die Gegenstelle selbst sagen kann, was sie annimmt.
if ($wp_cfg['hersteller'] === 'emsesp') { $wp_technik[] = 'befehle'; }
foreach ($wp_technik as $wp_a) { ?>
<form action="index.php" method="post" style="margin:0;"><input data-role="none" type="hidden" name="activetab" value="tab-test">
  <?php echo wp_fmt(); ?>
  <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="test" value="<?= $wp_a ?>"><?= wp_e(wp_t('TEST.K_' . strtoupper($wp_a))) ?></button>
</form>
<?php } ?>
</div>

<?php /* Die Vorschau steht VOR dem Abschnitt "Schalten" und ist gruen: sie
   liest nur. Sie geht denselben Weg wie der Ernstfall, aber die acht
   Schreibstellen geben "PROBE" zurueck, statt zu senden - siehe wp_probe().
   Wer wissen will, was Stufe 3 an SEINER Anlage ausloest, muss sie damit nicht
   mehr umfahren. */ ?>
<h3><?= wp_e(wp_t('TEST.H_PROBE')) ?></h3>
<div class="sm-step"><?= wp_t('TEST.PROBE_TEXT') ?></div>
<div class="sm-knopfreihe">
<?php /* Zaehler heisst $wp_pv, NICHT $wp_p: $wp_p traegt die Pfade und wird im
   Reiter Logdateien weiter unten noch gebraucht. Der erste Entwurf hat ihn hier
   ueberschrieben - danach stand im Protokollpfad eine 5 statt eines Feldes.
   Dieselbe Klasse wie der $p-Fehler eine Etage darueber, gefunden am
   17.08.2026 von der geschaerften Attrappe. */ ?>
<?php for ($wp_pv = 1; $wp_pv <= WP_STUFEN; $wp_pv++) { ?>
<form action="index.php" method="post" style="margin:0;"><input data-role="none" type="hidden" name="activetab" value="tab-test">
  <?php echo wp_fmt(); ?>
  <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="probe<?= $wp_pv ?>"><?= sprintf(wp_e(wp_t('TEST.K_PROBE')), $wp_pv) ?></button>
</form>
<?php } ?>
</div>

<h3><?= wp_e(wp_t('TEST.H_SCHALTEN')) ?></h3>
<div class="sm-warnung"><?= wp_t('TEST.SCHALTEN_TEXT') ?></div>
<div class="sm-knopfreihe">
<?php for ($wp_s = 1; $wp_s <= WP_STUFEN; $wp_s++) { ?>
<form action="index.php" method="post" style="margin:0;"><input data-role="none" type="hidden" name="activetab" value="tab-test">
  <?php echo wp_fmt(); ?>
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="sg<?= $wp_s ?>"><?= $wp_s ?> &mdash; <?= wp_e(wp_t('SG.STUFE' . $wp_s)) ?></button>
</form>
<?php } ?>
</div>

<?php /* Warmwasser-Zwangsladung als eigene Reihe - sie ist NICHT an SG Ready
   gebunden und im Sommer der haeufigste Anwendungsfall: Speicher mit
   PV-Ueberschuss laden, Heizkreis in Ruhe lassen. Orange, weil sie sofort
   wirkt. Nur dort, wo der Hersteller es kann; bei myUplink gaebe es sonst
   einen Knopf, der nur absagt. */
if (wp_ww_moeglich($wp_cfg['hersteller'])) { ?>
<div class="sm-hilfe"><?= wp_t('TEST.WW_TEXT') ?></div>
<div class="sm-knopfreihe">
<?php foreach (array('ww_ein', 'ww_aus') as $wp_wa) { ?>
<form action="index.php" method="post" style="margin:0;"><input data-role="none" type="hidden" name="activetab" value="tab-test">
  <?php echo wp_fmt(); ?>
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="<?= $wp_wa ?>"><?= wp_e(wp_t('TEST.K_' . strtoupper($wp_wa))) ?></button>
</form>
<?php } ?>
</div>
<?php } ?>

<?php /* "Token neu erzeugen" steht BEWUSST hier und nicht in der grauen Reihe
   der technischen Auskuenfte. Er liest nicht: er macht jede Adresse
   ungueltig, die im Miniserver steht, und danach holt kein virtueller Eingang
   mehr einen Wert, bis der Nutzer alle Adressen in Loxone Config nachgezogen
   hat. Die Trennlinie zwischen Gruen und Orange ist nach der Hauslinie nicht
   "hat eine Wirkung", sondern "kann den Betrieb stoeren".
   Bis 0.9.10 war er grau und stand unter der Legende "Technische Auskunft -
   fuer die Fehlersuche"; derselbe Griff hat im Dashboard einmal jedes Tablet
   ausgesperrt. Und der Hinweis steht DANEBEN, nicht erst nach dem Klick. */ ?>
<div class="sm-warnung"><?= wp_t('TEST.WARNUNG_TOKEN') ?></div>
<div class="sm-knopfreihe">
<form action="index.php" method="post" style="margin:0;"><input data-role="none" type="hidden" name="activetab" value="tab-test">
  <?php echo wp_fmt(); ?>
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="token"><?= wp_e(wp_t('TEST.K_TOKEN')) ?></button>
</form>
</div>

<?php /* Nr. 36 b: die Testansage - orange, sie spricht. */ ?>
<h3><?= wp_e(wp_t('DURCHSAGE.H_TEST')) ?></h3>
<div class="sm-hilfe"><?= wp_e(wp_t('DURCHSAGE.TEST_TEXT')) ?></div>
<div class="sm-knopfreihe">
<form action="index.php" method="post" style="margin:0;"><input data-role="none" type="hidden" name="activetab" value="tab-test">
  <?php echo wp_fmt(); ?>
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="ansage_test" value="1"><?= wp_e(wp_t('DURCHSAGE.K_TEST')) ?></button>
  <?php /* Welle Mehrfach-Ziele (Sprachmodul 1.2.1): je weiteres Ziel ein Knopf "Testansage an Ziel n (Geraet (Plugin))";
     ohne weitere Ziele nichts. */
  if (wp_mit_zielen()) { echo ansage_testknoepfe_html(wp_tts($wp_cfg), wp_ansage_k(), array('klasse' => 'sm-btn sm-b-aktion')); } ?>
</form>
</div>
<?= wp_ansage_lage_html($wp_cfg) ?>

<?php if ($wp_testausgabe !== '') { ?>
<div class="sm-hinweis"><?= $wp_testausgabe ?></div>
<?php } ?>

<h2><?= wp_e(wp_t('TEST.H_ZUORDNUNG')) ?></h2>
<div class="sm-step"><?= wp_t('TEST.ZUORDNUNG_TEXT') ?></div>
<form action="index.php" method="post">
  <?php echo wp_fmt(); ?>
<input data-role="none" type="hidden" name="activetab" value="tab-test">
<div class="sm-feld">
  <label for="wp_zuordnung"><?= wp_e(wp_t('TEST.L_ZUORDNUNG')) ?></label>
  <textarea data-role="none" name="zuordnung" id="wp_zuordnung" rows="6" cols="60"<?= wp_mark('zuordnung') ?>><?= wp_e(wp_ein('zuordnung', $wp_cfg['zuordnung'])) ?></textarea>
  <div class="sm-hilfe"><?= sprintf(wp_t('TEST.HILFE_ZUORDNUNG'), wp_e(implode(', ', array_keys(wp_felder())))) ?></div>
</div>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="speichern_zuordnung" value="1"><?= wp_e(wp_t('ALLG.SPEICHERN')) ?></button>
</div>
</form>
</div>

<!-- ================= Reiter: Logdateien ================= -->
<div class="sm-seite<?= $wp_tab === 'tab-log' ? ' sm-active' : '' ?>" id="tab-log">
<h2><?= wp_e(wp_t('LOG.H_TITEL')) ?></h2>
<div class="sm-hilfe"><?= wp_t('LOG.MASKE_HINWEIS') ?></div>
<?php
$wp_logdatei = $wp_p['logdir'] . '/waermepumpe.log';
// Rueckwaerts lesen statt die ganze Datei einlesen - siehe wp_log_ende().
// array_reverse, weil die Anzeige hier aelteste zuerst erwartet.
$wp_zeilen = is_file($wp_logdatei) ? array_reverse(wp_log_ende($wp_logdatei, 200)) : array();
if (!$wp_zeilen) { ?>
<div class="sm-hinweis"><?= wp_e(wp_t('LOG.LEER')) ?></div>
<?php } else { ?>
<?php /* implode mit "\n", NICHT mit "" - wp_log_ende() gibt die Zeilen ueber
   array_map('rtrim', ...) OHNE Zeilenende zurueck. Bis 0.9.10 klebte hier das
   ganze Protokoll zu einer einzigen Zeile zusammen, und der Fehlercode
   verschmolz mit dem naechsten Zeitstempel zu "HTTP_4012026-08-16". */ ?>
<div class="sm-pre"><pre><?= wp_e(implode("\n", $wp_zeilen)) ?></pre></div>
<?php } ?>
<form action="index.php" method="post">
  <?php echo wp_fmt(); ?>
  <input data-role="none" type="hidden" name="activetab" value="tab-log">
  <div class="sm-legende"><span><i class="sm-punkt sm-b-aktion"></i> <?= wp_t('LEGENDE.AKTION') ?></span></div>
  <div class="sm-knopfreihe">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="log_leeren" value="1"><?= wp_e(wp_t('LOG.K_LEEREN')) ?></button>
  </div>
</form>
<?php if (class_exists('LBWeb', false) && method_exists('LBWeb', 'loglist_html')) { echo LBWeb::loglist_html(); } ?>
</div>

</div><!-- /sm-wrap -->

<script>
(function () {
	var reiter = document.querySelectorAll('.sm-tab');
	function zeige(id) {
		reiter.forEach(function (r) { r.classList.toggle('sm-active', r.dataset.ziel === id); });
		document.querySelectorAll('.sm-seite').forEach(function (s) { s.classList.toggle('sm-active', s.id === id); });
		document.querySelectorAll('input[name="activetab"]').forEach(function (f) { f.value = id; });
		if (history.replaceState) { history.replaceState(null, '', 'index.php?form=' + id.replace('tab-', '')); }
	}
	reiter.forEach(function (r) {
		r.addEventListener('click', function (e) { e.preventDefault(); zeige(r.dataset.ziel); });
	});
	zeige(<?= json_encode($wp_tab) ?>);
})();
/* WP-k1: die Pruefadresse samt Aktionstoken in die Zwischenablage (der Reiter Test zeigt sie maskiert).
   execCommand zuerst: navigator.clipboard gibt es nur in einem sicheren Kontext, der LoxBerry laeuft
   ueblicherweise mit http im Heimnetz. */
function wpAdresseKopieren(k) {
	var a = k.getAttribute('data-adresse'), ok = false;
	try {
		var t = document.createElement('textarea');
		t.value = a; t.setAttribute('readonly', ''); t.style.position = 'fixed'; t.style.left = '-9999px';
		document.body.appendChild(t); t.select(); ok = document.execCommand('copy'); document.body.removeChild(t);
	} catch (e) { ok = false; }
	if (!ok && navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(a); ok = true; }
	k.textContent = k.getAttribute(ok ? 'data-ok' : 'data-fehl');
	return false;
}
</script>
<script src="beschriftung.js?v=<?= (int) @filemtime(__DIR__ . '/beschriftung.js') ?>" defer></script>
<?php
if (class_exists('LBWeb', false)) { LBWeb::lbfooter(); }
