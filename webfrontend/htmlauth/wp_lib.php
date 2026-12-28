<?php
/**
 * Waermepumpe Cloud fuer LoxBerry - Pfade, Konfiguration, Hersteller, Vorlage
 *
 * Bindet die herstellereigenen Cloud-Schnittstellen moderner Waermepumpen an
 * und uebersetzt SG-Ready-Zustaende aus Loxone dorthin.
 *
 * DREI HERSTELLER, DREI SEHR UNTERSCHIEDLICHE SCHNITTSTELLEN. Das ist keine
 * Unaufgeraeumtheit, sondern der Sachstand - und er steht deshalb sichtbar in
 * wp_hersteller():
 *
 *   myUplink (Nibe)   offiziell, OAuth2 mit client_credentials, kein
 *                     Tagesbudget. ABER: Schreiben verlangt ein
 *                     kostenpflichtiges myUplink-Abo. Lesen ist frei.
 *   Daikin Onecta     offiziell, OAuth2 mit Autorisierungscode. ABER: 200
 *                     Aufrufe je Tag. Ein Fuenf-Minuten-Takt waeren 288 - das
 *                     Kontingent ist vor dem Abend leer. Deshalb rechnet
 *                     dieses Plugin den Takt aus dem Budget aus, statt ihn
 *                     den Nutzer raten zu lassen.
 *   MELCloud          inoffiziell, Anmeldung mit E-Mail und Passwort gegen
 *                     einen ContextKey. Mitsubishi hat Grenzen eingefuehrt;
 *                     unter 180 Sekunden Takt sperrt der Dienst fuer Stunden
 *                     aus. Diese Untergrenze ist hier hart, nicht als
 *                     Empfehlung.
 *
 * ECHTES SG READY GIBT ES NUR BEI NIBE. Neuere Firmware macht die beiden
 * SG-Ready-Register ueber die Schnittstelle erreichbar (3032 schaltet die
 * Bedienung per Schnittstelle frei, 6008 traegt den Zustand). Daikin und
 * Mitsubishi kennen SG Ready in ihrer Cloud nicht - dort wird es
 * NACHGEBILDET, und die Oberflaeche sagt das bei jedem Hersteller
 * ausdruecklich. Eine Nachbildung, die sich als das Original ausgibt, ist
 * schlimmer als keine.
 */

/* Die Fassung wird GELESEN, nicht eingetragen.
 *
 * Hier stand bis 0.9.16 eine feste Zeichenkette - und zwar '0.9.12', waehrend
 * die plugin.cfg laengst 0.9.16 fuehrte. Der Kommentar an dieser Stelle
 * beschrieb genau diesen Fehler als seit 0.9.10 behoben; er war es nicht,
 * nur um vier Fassungen verschoben. Der Wert geht als User-Agent an die
 * Herstellerclouds - wer dort ein Protokoll liest, ordnet Meldungen der
 * falschen Fassung zu.
 *
 * Eine Konstante hilft dagegen nicht: sie ist eine VIERTE Stelle mit der
 * Nummer, und fassung_setzen.py kennt nur die drei .cfg und die README. Was
 * an einer Stelle mehr steht, laeuft frueher oder spaeter auseinander -
 * dieser Fall ist der Beleg.
 *
 * Gelesen wird deshalb aus der Plugin-Datenbank des LoxBerry, und zwar ueber
 * den ORDNERNAMEN: der MD5-Schluessel darin entsteht aus Autorenname,
 * E-Mail und Plugin-Name und aendert sich, sobald einer davon angefasst wird.
 * Die plugin.cfg selbst taugt nicht - sie liegt im installierten Zustand gar
 * nicht im Webbaum, und PHPs INI-Zerleger scheitert ohnehin an ihren
 * '#'-Kommentaren.
 */
function wp_fassung()
{
    static $f = null;
    if ($f !== null) { return $f; }
    $f = 'unbekannt';
    $p = wp_paths();
    $db = $p['home'] . '/data/system/plugindatabase.json';
    if ($p['home'] !== '' && is_file($db)) {
        $d = json_decode((string) @file_get_contents($db), true);
        if (isset($d['plugins']) && is_array($d['plugins'])) {
            foreach ($d['plugins'] as $e) {
                if (is_array($e) && isset($e['folder']) && $e['folder'] === $p['plugin']
                    && isset($e['version']) && is_scalar($e['version'])) {
                    $f = (string) $e['version'];
                    break;
                }
            }
        }
    }
    /* NEU 0.9.19: bevor 'unbekannt' stehenbleibt, wird die plugin.cfg
     * gefragt. Am Pruefstand gemessen (07.09.2026): installiert stimmt die
     * Fassung, im AUSPACKORDNER stand 'unbekannt' - dort gibt es keine
     * Datenbank. Das betraf jeden Lauf im Arbeitsordner, also auch die
     * Sicherungsdatei und die Freigabenotiz.
     *
     * Die Reihenfolge bleibt: auf einer Installation gibt es die plugin.cfg
     * nicht, deshalb steht sie hinten. */
    if ($f === 'unbekannt') {
        foreach (array(dirname(dirname(__DIR__)) . '/plugin.cfg',
                       dirname(dirname(dirname(__DIR__))) . '/plugin.cfg') as $k) {
            if (!is_readable($k)) { continue; }
            $roh = (string) @file_get_contents($k);
            if (preg_match('/^\s*VERSION\s*=\s*([^\r\n]+)/mi', $roh, $m)) {
                $f = trim($m[1], " \t\"'");
                break;
            }
        }
    }
    /* 'unbekannt' bleibt die richtige Antwort, wenn beide Wege ausfallen -
     * eine geratene Nummer waere schlechter als gar keine. Sie steht dann so
     * im User-Agent, und das ist eine Auskunft. */
    return $f;
}
/* Gemeinsame Sprachausgabe (Abschrift von Werkzeuge/gemeinsam/sprachausgabe.php, Nr. 36 b; seit 0.9.37 Stamm 1.2.1
 * mit weiteren Ausgabezielen, wp_mit_zielen(), Welle Mehrfach-Ziele).
 * Liegt neben dieser Datei; die Datei schuetzt sich selbst gegen doppeltes Laden. Der
 * Abrufdienst bin/wp_abruf.php erreicht sie ueber diese Bibliothek. */
require_once __DIR__ . '/sprachausgabe.php';
require_once __DIR__ . '/meldung.php';     // Statusmeldungen an SignalBot (seit 0.9.53)
/* 0.9.48: Gemeinsames Sicherungsmodul (Abschrift von Werkzeuge/gemeinsam/sicherung.php, Auftrag des Hausherrn
 * 18.11.2026 "Ja, umbauen"; Regeln/05). Einstellungen sichern und zurueckspielen laufen darueber, die Beschreibung
 * dieser Linie steht in wp_sicherung_beschreibung(). Liegt neben dieser Datei und schuetzt sich gegen doppeltes Laden. */
require_once __DIR__ . '/sicherung.php';
require_once __DIR__ . '/schaubild.php';
require_once __DIR__ . '/haus_bereiche.php';     // gemeinsame Bereiche unter haus/ (seit 0.9.53, Regeln/07)
require_once __DIR__ . '/uhrabgleich.php';   // gemeinsames Uhrmodul (Frage 95), Abschrift von Werkzeuge/gemeinsam/uhrabgleich.php
require_once __DIR__ . '/gesund.php';
define('WP_STUFEN', 4);          // SG Ready kennt genau vier Zustaende
define('WP_SPERRE_MAX', 120);    // Minuten, danach faellt die Sperre von selbst
define('WP_ZUORDNUNG_MAX', 4000);

/* ==================================================================
 * Pfade
 * ================================================================== */


/* Den LoxBerry-Wurzelordner ohne festen Systempfad bestimmen.
 *
 * Vom eigenen Ablageort aufwaerts, bis ein Verzeichnis gefunden ist, das
 * config/plugins, data/plugins UND config/system/general.json traegt. Findet
 * die Suche nichts, kommt ein Leerstring zurueck, und jeder Aufrufer muss das
 * abfangen (wp_paths(): Archivmodus).
 *
 * general.json ist die entscheidende Bedingung (Regeln/06, Wurzelsuche). Bis
 * 0.9.22 genuegten config/plugins und webfrontend - genau diese Ordner
 * hinterlaesst ein Pruefstand auf einem Arbeitsrechner. In WSL gemessen
 * (Pruefung-WaermepumpeCloud-0.9.23, Faelle A1, K3): ein Archiv unter einer
 * Anlage nahm deren Wurzel, und die Deinstallation aus einem fremden Baum
 * ohne general.json loeschte dort eine Zweitschrift.
 *
 * Der Name traegt kein Plugin-Kuerzel und ist deshalb abgesichert: zwei
 * Bibliotheken landen nie im selben Prozess, aber die Pruefung kostet nichts.
 */
if (!function_exists('lb_wurzel_ermitteln')) {
    function lb_wurzel_ermitteln()
    {
        $d = __DIR__;
        for ($i = 0; $i < 8; $i++) {
            if (is_dir($d . '/config/plugins') && is_dir($d . '/data/plugins')
                && is_file($d . '/config/system/general.json')) {
                return $d;
            }
            $eltern = dirname($d);
            if ($eltern === $d) { break; }
            $d = $eltern;
        }
        return '';
    }
}

/* Die Wurzel in der Reihenfolge der Hausregel: erst die Umgebung, dann die
 * Suche - und danach NICHTS MEHR (kein fester Standardort).
 *
 * Ein gesetztes LBHOMEDIR gilt mit config/plugins UND data/plugins darunter;
 * general.json wird hier nicht verlangt, damit die Attrappen der
 * Pruefwerkzeuge (Werkzeuge/lb) weiter tragen. Bis 0.9.22 galt jede
 * Zeichenkette in LBHOMEDIR. Rueckgabe '' heisst "keine Wurzel". Bauart
 * tb_lbhome() aus Spotpreis-Tibber 0.9.19. */
function wp_lbhome()
{
    $h = rtrim((string) getenv('LBHOMEDIR'), '/');
    if ($h !== '' && is_dir($h . '/config/plugins') && is_dir($h . '/data/plugins')) {
        return $h;
    }
    return lb_wurzel_ermitteln();
}

/* Fuer bin/wp_abruf.php: ohne Wurzel nichts tun, eine Meldung auf stderr,
 * Rueckgabe 1. Steht dort VOR allem, was liest oder schreibt.
 *
 * Bis 0.9.22 lief der Abrufdienst auch dann los. In WSL gemessen
 * (Pruefung-WaermepumpeCloud-0.9.23): ohne Wurzel legte er
 * /config/plugins/waermepumpe/ ab der Laufwerkswurzel an (Fall T6); aus einem
 * Archiv mit nur LBHOMEDIR - so steht es am Geraet in /etc/environment -
 * holte er fuer die Anlage ab und schrieb deren Stand (Fall A5). */
function wp_keine_wurzel_abbruch($programm)
{
    $p = wp_paths();
    if ($p['home'] !== '') { return; }
    if ($p['archiv'] !== '') {
        fwrite(STDERR, $programm . ': Diese Datei liegt nicht in der Installation unter '
            . $p['archiv'] . "\n"
            . '(ausgepacktes Archiv oder Pruefordner). Damit nichts in die Anlage kommt,' . "\n"
            . 'wurde nichts abgerufen, nichts geschaltet, nichts gesendet und nichts geschrieben.' . "\n"
            . 'Abhilfe: das Programm aus ' . $p['archiv'] . '/bin/plugins/<ordner> aufrufen' . "\n"
            . 'oder LBHOMEDIR und LBPPLUGINDIR ausdruecklich setzen.' . "\n");
        exit(1);
    }
    fwrite(STDERR, $programm . ': Es wurde kein LoxBerry-Wurzelverzeichnis gefunden.' . "\n"
        . '$LBHOMEDIR ist nicht gesetzt, und oberhalb von ' . __DIR__ . ' traegt kein' . "\n"
        . 'Verzeichnis config/plugins, data/plugins und config/system/general.json.' . "\n"
        . 'Es wurde nichts abgerufen, nichts geschaltet, nichts gesendet und nichts geschrieben.' . "\n");
    exit(1);
}

function wp_paths()
{
    static $p = null;
    if ($p !== null) { return $p; }

    $home = wp_lbhome();
    /* LBPPLUGINDIR ist die Auskunft von LoxBerry selbst und hat Vorrang.
     * Fehlt sie, wird der Ordner aus dem Ablageort DIESER Datei genommen -
     * installiert liegt sie unter htmlauth/plugins/<ordner>/. Erst wenn auch
     * das nachweislich keinen Plugin-Ordner ergibt, greift der feste Name.
     *
     * Der feste Name allein waere zu wenig: Haengt LoxBerry bei einer
     * Zweitinstallation einen Zaehler an (waermepumpe_01), zeigten deren
     * Pfade sonst auf die erste - gemeinsame geheim.json mit den
     * Erneuerungsmerkmalen dreier Herstellerclouds.
     *
     * Von LBPPLUGINDIR zaehlt nur der letzte Pfadteil, und die Namen, die
     * nachweislich kein Pluginordner sind, gelten auch dort nicht (Bauart
     * VolkswagenID 0.9.24). */
    $lbp = basename(rtrim((string) getenv('LBPPLUGINDIR'), '/'));
    $lbp_gilt = ($lbp !== '' && !in_array($lbp, array('.', '/', 'htmlauth', 'html', 'bin', 'plugins'), true));
    $plugin = basename(dirname(__FILE__));
    if ($lbp_gilt) {
        $plugin = $lbp;
    } elseif ($plugin === '' || $plugin === '.' || $plugin === '/'
              || $plugin === 'htmlauth' || $plugin === 'plugins') {
        $plugin = 'waermepumpe';
    }

    /* Archivmodus. Die Pfade DER ANLAGE gelten nur, wenn diese Bibliothek
     * dort installiert liegt (<Wurzel>/webfrontend/htmlauth/plugins/<ordner>,
     * physisch verglichen) oder der Aufrufer Wurzel UND Ordner ausdruecklich
     * nennt ($LBHOMEDIR und $LBPPLUGINDIR - so arbeiten die Pruefwerkzeuge mit
     * ihrer Attrappe und die Deinstallation). Sonst ist das ein ausgepacktes
     * Archiv oder ein Pruefordner: alles bleibt in dessen eigenem Ordner, und
     * bin/wp_abruf.php steigt aus (wp_keine_wurzel_abbruch()).
     *
     * Bis 0.9.22 nahm ein Archiv unter oder neben einer Anlage deren Wurzel und
     * den festen Namen 'waermepumpe' - Konfiguration, Zugangsdaten und Stand
     * der Anlage (in WSL gemessen, Pruefung-WaermepumpeCloud-0.9.23, Faelle A1,
     * A2, A5); ohne jede Wurzel wurden die Pfade mit leerem home gebildet und
     * lauteten /config/plugins/..., /data/plugins/... (Faelle T2, T6).
     * Bauart tb_paths() aus Spotpreis-Tibber 0.9.19. */
    $gefunden = $home;
    if ($home !== '') {
        $soll = @realpath($home . '/webfrontend/htmlauth/plugins/' . basename(__DIR__));
        $ist = @realpath(__DIR__);
        $installiert = ($soll !== false && $ist !== false && $soll === $ist);
        $ausdruecklich = $lbp_gilt && $home === rtrim((string) getenv('LBHOMEDIR'), '/');
        if (!$installiert && !$ausdruecklich) { $home = ''; }
    }

    if ($home === '') {
        $basis = dirname(dirname(__DIR__));
        $p = array(
            'home'      => '',
            'plugin'    => $plugin,
            'configdir' => $basis . '/config',
            'datadir'   => $basis . '/data',
            'bestand'   => $basis . '/data.bestand',
            'logdir'    => $basis . '/log',
            'tmpdir'    => $basis . '/tmp',
            // Die gefundene Wurzel, wenn diese Datei NICHT darin installiert
            // liegt - fuer die Meldung in wp_keine_wurzel_abbruch().
            'archiv'    => $gefunden,
        );
        $p['config'] = $p['configdir'] . '/waermepumpe.json';
        $p['sicherung'] = $p['configdir'] . '/waermepumpe.backup.waermepumpe.json';
        $p['geheim'] = $p['configdir'] . '/geheim.json';
        $p['abo'] = $p['configdir'] . '/mqtt_subscriptions.cfg';
        $p['sicherung_geheim'] = $p['configdir'] . '/waermepumpe.backup.geheim.json';
        return $p;
    }

    $p = array(
        'home'      => $home,
        'plugin'    => $plugin,
        'configdir' => $home . '/config/plugins/' . $plugin,
        'datadir'   => $home . '/data/plugins/' . $plugin,
        /* Was ein Upgrade ueberleben muss, liegt NEBEN dem Datenordner:
         * plugininstall.pl ruft purge_installation auch im Upgrade-Zweig, und
         * das loescht data/plugins/<ordner>/ vollstaendig (Regeln/06). Der
         * Punkt im Namen haelt "rm -rf <ordner>/" fern. Bauart
         * ZendureSolarFlow/Govee (<ordner>.bestand). */
        'bestand'   => $home . '/data/plugins/' . $plugin . '.bestand',
        'logdir'    => $home . '/log/plugins/' . $plugin,
        /* Je Installation ein eigener Ordner auf der Ramdisk. Bis 0.9.22 fest
         * /run/shm/waermepumpe: eine Zweitinstallation (waermepumpe_01) und
         * jedes Archiv teilten sich damit die zwischengespeicherten
         * Zugriffsmerkmale der Herstellercloud und die Sperre des Abrufs
         * (gemessen, Pruefung-WaermepumpeCloud-0.9.23, Faelle A6, A7). Fuer die
         * Erstinstallation bleibt der Pfad derselbe. */
        'tmpdir'    => (is_dir('/run/shm') ? '/run/shm' : sys_get_temp_dir()) . '/' . $plugin,
        'archiv'    => '',
    );
    $p['config'] = $p['configdir'] . '/waermepumpe.json';
    // Zweitschrift NEBEN dem Ordner (Hausmuster Weissware/Kodi): beim Update
    // kopiert der Installer config/ aus dem Archiv darueber.
    $p['sicherung'] = $home . '/config/plugins/' . $plugin . '.backup.waermepumpe.json';
    $p['geheim'] = $p['configdir'] . '/geheim.json';
    // Die Abo-Datei, die das MQTT-Gateway selbst liest (NEU 0.9.20).
    $p['abo'] = $p['configdir'] . '/mqtt_subscriptions.cfg';
    /* NEU 0.9.20: auch die Zugangsdaten haben eine Zweitschrift neben dem
     * Ordner. Hausstandard seit 03.09.2026 (Regeln/05): beide Dateien gehoeren
     * in die Zweitschrift, mit denselben Rechten. Bis 0.9.19 hatte nur die
     * Konfiguration eine - am Geraet gemessen 17.09.2026: neben dem Ordner lag
     * allein waermepumpe.backup.waermepumpe.json. */
    $p['sicherung_geheim'] = $home . '/config/plugins/' . $plugin . '.backup.geheim.json';
    return $p;
}

/** true: in diesem Aufruf wird nichts angelegt, verschoben oder geheilt (Healthcheck). */
function wp_nur_lesen($setzen = null)
{
    static $an = false;
    if ($setzen !== null) { $an = (bool) $setzen; }
    return $an;
}

function wp_tmpdir()
{
    $d = wp_paths()['tmpdir'];
    if (!is_dir($d) && !wp_nur_lesen()) { @mkdir($d, 0700, true); }
    return $d;
}

function wp_datadir()
{
    $p = wp_paths();
    if (!is_dir($p['datadir']) && !wp_nur_lesen()) { @mkdir($p['datadir'], 0755, true); }
    return $p['datadir'];
}

/**
 * Protokoll.
 *
 * Schreibt NUR in die Datei, nie nach stdout: dieselbe Bibliothek wird vom
 * Endpunkt benutzt, dessen Ausgabe eine HTTP-Antwort ist.
 * Dazu eine Bremse - dieselbe Zeile fruehestens nach einer Stunde erneut.
 * Ohne sie schreibt ein Minutentakt eine unlesbare Logdatei voll.
 */
/**
 * Die eingestellte Ausfuehrlichkeit des Protokolls.
 *
 * CUSTOM_LOGLEVELS in der plugin.cfg blendet in der Plugin-Verwaltung einen
 * Waehler ein. Der wirkt aber nur, wenn das Plugin den gewaehlten Wert auch
 * LIEST - bis 0.9.3 tat es das nicht, und der Waehler war ein Bedienelement
 * ohne Wirkung. Das ist schlimmer als keines: der Anwender stellt etwas ein
 * und sucht dann, warum sich nichts aendert.
 *
 * Gebraucht wird der Wert an genau einer Stelle, siehe wp_log(): bei 7
 * (Debug) faellt die Bremse weg, die dieselbe Meldung nur einmal je Stunde
 * durchlaesst. Genau die steht bei der Fehlersuche im Weg.
 *
 * 6 ist die Vorgabe von LoxBerry (Notice) und gilt ueberall dort, wo es die
 * SDK-Klasse nicht gibt - etwa im Pruefaufbau.
 */
function wp_loglevel()
{
    static $stufe = null;
    if ($stufe === null) {
        $stufe = 6;
        if (class_exists('LBSystem', false) && method_exists('LBSystem', 'pluginloglevel')) {
            $v = LBSystem::pluginloglevel();
            if (is_numeric($v)) { $stufe = (int) $v; }
        }
    }
    return $stufe;
}

function wp_log($text, $einmalig = '')
{
    $p = wp_paths();
    if (!is_dir($p['logdir'])) { @mkdir($p['logdir'], 0755, true); }
    if ($einmalig !== '' && wp_loglevel() < 7) {
        $f = wp_tmpdir() . '/log_' . md5($einmalig) . '.stamp';
        if (is_file($f) && (time() - (int) @filemtime($f)) < 3600) { return; }
        @touch($f);
    }
    $datei = $p['logdir'] . '/waermepumpe.log';
    /* Kuerzen, bevor angehaengt wird.
     *
     * Bis 0.9.0 fehlte das ganz: die Datei wuchs unbegrenzt. Bei einem Lauf
     * je Minute und einer Zeile je Lauf sind das rund eine halbe Million
     * Zeilen im Jahr - und die Oberflaeche las sie im Reiter Protokoll
     * vollstaendig ein.
     *
     * Gekuerzt wird auf die letzten 300 Zeilen, sobald 512 kB ueberschritten
     * sind. clearstatcache, weil filesize() innerhalb eines Laufs sonst einen
     * gemerkten Wert liefert. */
    clearstatcache(true, $datei);
    if (is_file($datei) && filesize($datei) > 512000) {
        $rest = array_reverse(wp_log_ende($datei, 300));
        @file_put_contents($datei, implode("\n", $rest) . "\n", LOCK_EX);
    }
    $zeile = date('Y-m-d H:i:s') . ' ' . rtrim($text) . "\n";
    if (@file_put_contents($datei, $zeile, FILE_APPEND | LOCK_EX) === false) {
        /* Rueckfall nach STDERR nur, wo es die Konstante gibt (Kommandozeile).
         * Unter dem Webserver gibt es sie nicht: bis 0.9.26 schrieb PHP 7.4
         * dann eine Warnung in die Seite (die Umleitung nach dem Speichern
         * brach), PHP 8.x brach mit "Undefined constant" ab (gemessen,
         * Durchgangsbau vb_wp, Nebenbefund N1). Dort geht die Zeile in das
         * Fehlerprotokoll des Webservers. */
        if (defined('STDERR')) {
            fwrite(STDERR, $zeile);
        } else {
            @error_log('Waermepumpe: ' . rtrim($zeile));
        }
    }
}

/**
 * Die letzten $anzahl Zeilen einer Datei, neueste zuerst.
 *
 * Bis 0.9.0 las die Oberflaeche das Protokoll mit file() vollstaendig ein.
 * Der Hinweis auf den Speicher war berechtigt - der vorgeschlagene Weg ueber
 * exec("tail") ist aber der langsamste der drei. An einer Datei an der
 * Rotationsgrenze gemessen, PHP 7.4 und 8.1:
 *
 *   file() ganz einlesen     rund 0,3 ms   Spitze rund 1,4 MB
 *   exec("tail -n 300")      rund 1,9 ms   Spitze rund  75 kB
 *   rueckwaerts mit fseek    rund 0,05 ms  Spitze rund 125 kB
 *
 * Ein Prozessstart kostet mehr, als das Einlesen je gespart hat - und er
 * braucht eine Shell, die man wieder absichern muesste.
 */
function wp_log_ende($datei, $anzahl = 200, $block = 8192)
{
    $fp = @fopen($datei, 'rb');
    if ($fp === false) {
        return array();
    }
    fseek($fp, 0, SEEK_END);
    $pos = ftell($fp);
    $puffer = '';
    $zeilen = array();
    while ($pos > 0 && count($zeilen) <= $anzahl) {
        $lese = (int) min($block, $pos);
        $pos -= $lese;
        fseek($fp, $pos, SEEK_SET);
        $puffer = fread($fp, $lese) . $puffer;
        $zeilen = explode("\n", $puffer);
    }
    fclose($fp);
    $zeilen = array_values(array_filter(array_map('rtrim', $zeilen), 'strlen'));
    return array_slice(array_reverse($zeilen), 0, $anzahl);
}

function wp_e($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function wp_x($s) { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_XML1, 'UTF-8'); }

/**
 * Ein Geheimnis fuer Protokoll und Oberflaeche unkenntlich machen.
 * Laenge zeigen, Inhalt nicht - genau so steht es in den Hausregeln.
 */
function wp_maske($wert)
{
    /* BERICHTIGT im Durchgangsbau 02.10.2026 (Bauliste O6). Bis 0.9.26 standen
     * hier die ersten und die letzten vier Zeichen, und die Sternchen zaehlten
     * den Rest: von einem Kennwort mit zehn Zeichen blieben acht sichtbar
     * (gemessen, waermepumpe_agenten/oberflaeche Befund 7). Jetzt steht fuer
     * jedes Geheimnis dieselbe Sternchenreihe, dahinter nur die Laenge. */
    $n = strlen((string) $wert);
    if ($n === 0) { return ''; }
    return '******** (' . $n . ')';
}

/* ==================================================================
 * Hersteller
 * ================================================================== */

function wp_hersteller()
{
    return array(
        'myuplink' => array(
            'name'        => 'myUplink (Nibe)',
            'sg_echt'     => 1,     // echtes SG Ready ueber die Register
            'mindesttakt' => 60,    // Sekunden - myUplink nennt keine harte Grenze
            'budget'      => 0,     // kein Tagesbudget
            'basis'       => 'https://api.myuplink.com',
            'token_url'   => 'https://api.myuplink.com/oauth/token',
            'portal'      => 'https://dev.myuplink.com/apps',
        ),
        'onecta' => array(
            'name'        => 'Daikin Onecta',
            'sg_echt'     => 0,     // nachgebildet
            'mindesttakt' => 300,
            'budget'      => 200,   // Aufrufe je Tag, gleitendes Fenster
            'basis'       => 'https://api.onecta.daikineurope.com',
            'token_url'   => 'https://idp.onecta.daikineurope.com/v1/oidc/token',
            'auth_url'    => 'https://idp.onecta.daikineurope.com/v1/oidc/authorize',
            'portal'      => 'https://developer.cloud.daikineurope.com/',
        ),
        'melcloud' => array(
            'name'        => 'MELCloud (Mitsubishi Electric)',
            'sg_echt'     => 0,     // nachgebildet
            'mindesttakt' => 180,   // harte Untergrenze, nicht Empfehlung
            'budget'      => 0,
            'basis'       => 'https://app.melcloud.com/Mitsubishi.Wifi.Client',
            'portal'      => 'https://app.melcloud.com/',
        ),
        'emsesp' => array(
            'name'        => 'EMS-ESP (Bosch, Buderus, Junkers, Nefit, Worcester, Sieger)',
            // Nachgebildet - siehe die lange Begruendung ueber wp_ems_lesen().
            // Mit zwei Relais am Gateway waeren es echte Klemmen; das ist eine
            // Einstellung, keine Eigenschaft des Herstellers, und steht
            // deshalb nicht hier.
            'sg_echt'     => 0,
            // Das Gateway steht im eigenen Netz. Es gibt keinen fremden
            // Dienst, der aussperren koennte - die Untergrenze schuetzt nur
            // den EMS-Bus, der langsam ist und nichts davon hat, oefter
            // gefragt zu werden.
            'mindesttakt' => 60,
            'budget'      => 0,     // kein Tagesbudget, es ist das eigene Geraet
            'basis'       => '',    // die Adresse steht in der Konfiguration
            'portal'      => 'https://bbqkees-electronics.nl/',
        ),
        'vaillant' => array(
            'name'        => 'myVAILLANT (Vaillant, Saunier Duval, Bulex, Glow-worm, DemirDoekuem)',
            'sg_echt'     => 0,     // nachgebildet
            // 300 s ist keine Grenze des Anbieters, sondern eine des Geraets:
            // der sensoCOMFORT meldet Aenderungen ohnehin nur alle fuenf
            // Minuten. Ein schnellerer Takt liefert dieselben Zahlen und
            // kostet nur Anfragen.
            'mindesttakt' => 300,
            'budget'      => 0,     // keine veroeffentlichte Tagesgrenze
            'basis'       => 'https://api.vaillant-group.com/service-connected-control',
            'auth_basis'  => 'https://identity.vaillant-group.com/auth/realms',
            'portal'      => 'https://www.vaillant.de/heizung/produkte/app-myvaillant-1/',
        ),
    );
}

/* ==================================================================
 * myVAILLANT - Marken und Laender
 *
 * Der Anmeldebereich (Realm) heisst  <marke>-<land>-b2c , bei drei Marken
 * ohne Land nur  <marke>-b2c . Wer hier das falsche Land waehlt, bekommt
 * keine verstaendliche Fehlermeldung, sondern eine Anmeldeseite, auf der
 * sein Konto nicht existiert - deshalb steht die Liste vollstaendig hier
 * und wird nicht frei eingetippt.
 * ================================================================== */

function wp_va_marken()
{
    return array(
        'vaillant'    => 'Vaillant',
        'sdbg'        => 'Saunier Duval',
        'bulex'       => 'Bulex',
        'glow-worm'   => 'Glow-worm',
        'demirdokum'  => 'DemirDoekuem',
    );
}

/** Marken ohne Landesteil im Realm. */
function wp_va_marken_ohne_land()
{
    return array('bulex', 'glow-worm', 'demirdokum');
}

function wp_va_laender($marke = 'vaillant')
{
    $vaillant = array(
        'albania' => 'Albanien', 'austria' => 'Oesterreich', 'belgium' => 'Belgien',
        'bosnia' => 'Bosnien und Herzegowina', 'bulgaria' => 'Bulgarien',
        'croatia' => 'Kroatien', 'cyprus' => 'Zypern', 'czechrepublic' => 'Tschechien',
        'denmark' => 'Daenemark', 'estonia' => 'Estland', 'finland' => 'Finnland',
        'france' => 'Frankreich', 'georgia' => 'Georgien', 'germany' => 'Deutschland',
        'greece' => 'Griechenland', 'hungary' => 'Ungarn', 'ireland' => 'Irland',
        'italy' => 'Italien', 'kosovo' => 'Kosovo', 'latvia' => 'Lettland',
        'lithuania' => 'Litauen', 'luxembourg' => 'Luxemburg', 'moldavia' => 'Moldau',
        'netherlands' => 'Niederlande', 'new-zealand' => 'Neuseeland',
        'north-macedonia' => 'Nordmazedonien', 'norway' => 'Norwegen',
        'poland' => 'Polen', 'portugal' => 'Portugal', 'romania' => 'Rumaenien',
        'serbia' => 'Serbien', 'slovakia' => 'Slowakei', 'slovenia' => 'Slowenien',
        'spain' => 'Spanien', 'sweden' => 'Schweden', 'switzerland' => 'Schweiz',
        'turkiye' => 'Tuerkei', 'ukraine' => 'Ukraine',
        'unitedkingdom' => 'Vereinigtes Koenigreich', 'uzbekistan' => 'Usbekistan',
    );
    if ($marke === 'sdbg') {
        $nur = array('austria', 'czechrepublic', 'finland', 'france', 'greece',
                     'hungary', 'italy', 'lithuania', 'luxembourg', 'poland',
                     'portugal', 'romania', 'slovakia', 'spain');
        return array_intersect_key($vaillant, array_flip($nur));
    }
    if (in_array($marke, wp_va_marken_ohne_land(), true)) {
        return array();
    }
    return $vaillant;
}

function wp_hersteller_info($schluessel)
{
    $h = wp_hersteller();
    return isset($h[$schluessel]) ? $h[$schluessel] : null;
}

/* ==================================================================
 * Konfiguration
 * ================================================================== */

function wp_vorgaben()
{
    return array(
        'hersteller'   => '',        // myuplink | onecta | melcloud | vaillant
        'geraet'       => '',        // Geraete-Kennung beim Hersteller
        'gebaeude'     => '',        // nur MELCloud: BuildingID
        'geraetetyp'   => -1,        // nur MELCloud: 0=Luft/Luft, 1=Luft/Wasser, -1=unbekannt
        'system'       => '',        // myUplink: systemId, myVAILLANT: systemId
        // nur myVAILLANT
        'marke'        => 'vaillant',
        'land'         => 'germany',
        'regler'       => '',        // tli | vrc700, leer = beim Abruf selbst ermitteln
        'zone'         => 0,         // Index der Heizzone
        'dhw'          => 255,       // Index des Warmwasserkreises (Vaillant zaehlt ab 255)
        'veto_stunden' => 3,         // Laufzeit der Schnellabweichung, siehe wp_va_veto()
        // nur EMS-ESP
        'ems_url'      => '',        // http://ems-esp.local oder die IP
        'ems_hc'       => 1,         // Heizkreis, den das Plugin bedient
        'ems_thermostat' => 1,       // Thermostatwerte mitlesen
        'ems_sg_art'   => 'nachbildung',   // nachbildung | klemmen
        'ems_gpio1'    => 0,         // GPIO fuer Klemme 1, 0 = nicht benutzt
        'ems_gpio4'    => 0,         // GPIO fuer Klemme 4, 0 = nicht benutzt
        // COP
        'cop_ein'      => 1,
        'cop_tage'     => 30,        // Fenster fuer die mittlere Arbeitszahl
        'takt'         => 300,       // Sekunden zwischen zwei Abrufen
        'budget_schreiben' => 40,    // nur Onecta: Aufrufe, die fuers Schalten frei bleiben
        // SG Ready
        'sg_ein'       => 1,
        'sg_stufe'     => 2,         // zuletzt von Loxone gewuenschter Zustand
        // Solange dies 0 ist, hat noch NIEMAND einen Zustand angefordert -
        // und dann wird auch keiner gesetzt. Siehe wp_sg_durchsetzen().
        'sg_angefordert' => 0,
        'sperre_max'   => WP_SPERRE_MAX,
        // Hoechstdauer der Anhebung (Stufe 3/4) in Minuten, ab Werk wie die
        // Sperre (Entscheidung Nr. 31, Bauliste C6). Danach Rueckfall auf 2.
        'anhebung_max' => WP_SPERRE_MAX,
        'anhebung_3'   => 2,         // Kelvin bei Einschaltempfehlung
        'anhebung_4'   => 5,         // Kelvin bei Anlaufbefehl
        'ww_boost_4'   => 1,         // bei Anlaufbefehl Warmwasser mitziehen
        'basis_soll'   => 0,         // 0 = beim ersten Normalbetrieb selbst merken
        // Zuordnung Feld -> Pfad, eine Zeile je Feld, leer = automatisch
        'zuordnung'    => '',
        // MQTT
        'mqtt_ein'     => 1,
        'mqtt_topic'   => 'waermepumpe',
        /* Gruppe 4 / MQTT (0.9.35): die beiden Haken der Befehlsbruecke, ab Werk aus (Entwurf wp E3):
         * "Befehle ueber MQTT annehmen" und der zweite Haken "Waermepumpe ueber MQTT steuern" - ohne ihn
         * quittiert die Bruecke sgready und ww_boost mit "abgelehnt: zweiter Haken aus". */
        'befehle_mqtt_ein'     => 0,
        'befehle_mqtt_steuern' => 0,
        /* Nr. 36 b (Stufe 2): Ansagen ueber die gemeinsame Sprachausgabe. Ab Werk keine Ausgabe
         * ('aus'); die beiden Anlaesse sind an, wirken aber erst mit einer Ausgabeart. */
        'ansage_anmeldung' => 1,
        'ansage_ausfall'   => 1,
        'ansage_stoerung'  => 1,   // WP-Ansage-1: nur myVAILLANT (Diagnosecodes)
        'meldung'          => meld_vorgaben(wp_meld_anlaesse(), wp_meld_haken_vorgabe()),   // 0.9.53: Meldungen an SignalBot, ab Werk aus
        'schaubild'        => schaubild_vorgaben(),
        'tts'          => ansage_werk_block(),
        /* 0.9.48 (Frage 18 der Nacht 18.11.2026, Entscheidung des Hausherrn 18.11.2026): die beiden Schluessel, die
         * die gemeinsame Sprachausgabe in waermepumpe.json schreibt, stehen hier wie bei Spotpreis-Octopus und
         * -Tibber. Leer heisst bei ansage_regeln "die Vorgaben des Stamms" (wp_ansage_regeln()). */
        'ansage_regeln' => array(),
        'ansage_token_herkunft' => array(),     // Vermerk, nie in einer Sicherung
        // Endpunkt
        'aktionstoken' => '',
    );
}

/**
 * @param bool $token_anlegen  Nur wo geschrieben werden darf: die angemeldete
 *                             Oberflaeche und der Abrufdienst. Der Endpunkt
 *                             ruft mit false - er legt weder ein Token an noch
 *                             heilt er etwas, siehe unten.
 */
/**
 * Wie stand es um eine Datei, als dieser Prozess sie ZUERST gelesen hat?
 *
 * Regeln/05 (Robonect 1.1.0): eine Pruefzeile, die den Zustand meldet, muss
 * ihn sich merken, bevor die Selbstheilung ihn beseitigt - der zweite Aufruf
 * der Lesefunktion sieht sonst eine heile Datei, und niemand erfaehrt, dass
 * etwas war. Ein spaeteres 'ok' ueberschreibt einen fruehen Befund NICHT.
 *
 * Ausgaenge: ok, leer, geheilt, kaputt_geheilt, kaputt_ohne_zweitschrift.
 */
function wp_lage($datei, $neu = null)
{
    static $lage = array();
    if ($neu !== null) {
        if (!isset($lage[$datei]) || $lage[$datei] === 'ok') { $lage[$datei] = $neu; }
    }
    return isset($lage[$datei]) ? $lage[$datei] : '';
}

/**
 * Rechte einer Zweitschrift auf 0600 bringen, wenn sie weiter offen sind.
 *
 * Gemessen am Geraet (17.09.2026): waermepumpe.backup.waermepumpe.json lag
 * mit -rw-rw-r-- da, Stand 17.08.2026 - mit dem Aktionstoken darin, lesbar
 * fuer jeden Benutzer des LoxBerry. Die Schreibfunktion setzt seit 0.9.17
 * 0600, aber eine Zweitschrift, die seither niemand neu geschrieben hat,
 * behaelt ihre alten Rechte. Deshalb wird hier nachgezogen, einmal gemeldet.
 */
function wp_rechte_nachziehen($datei)
{
    clearstatcache(true, $datei);
    if (!is_file($datei)) { return; }
    $r = @fileperms($datei);
    if ($r === false || ($r & 0077) === 0) { return; }
    @chmod($datei, 0600);
    /* Gemeldet wird, was NACHGELESEN wurde, nicht der Rueckgabewert von
     * chmod(). Auf einem Dateisystem ohne Unix-Rechte meldet chmod() Erfolg
     * und aendert nichts - im Pruefstand unter Windows stand deshalb bei
     * jedem Seitenaufbau "sind jetzt 600" im Protokoll, gemessen 17.09.2026
     * mit Werkzeuge/reiterlauf.py (100 gleiche Zeilen). */
    clearstatcache(true, $datei);
    $n = @fileperms($datei);
    if ($n !== false && ($n & 0077) === 0) {
        wp_log(sprintf('Rechte von %s waren %o und sind jetzt %o.', basename($datei),
                       $r & 0777, $n & 0777), 'rechte_' . basename($datei));
    } else {
        wp_log(sprintf('Rechte von %s stehen auf %o und liessen sich nicht auf 600 setzen.',
                       basename($datei), ($n === false ? $r : $n) & 0777),
               'rechte_fest_' . basename($datei));
    }
}

/* ==================================================================
 * Einmalmeldung fuer POST -> 303 -> GET (NEU 0.9.20)
 *
 * Regeln/04 seit 06.09.2026: jeder POST-Handler endet mit einer Umleitung.
 * Bis 0.9.19 renderte diese Oberflaeche die Seite unmittelbar nach dem POST.
 * Neuladen wiederholte die Handlung - bei den orangen Knoepfen im Reiter
 * Test hiess das: noch ein Schaltbefehl an die Waermepumpe, bei "Token neu
 * erzeugen" ein weiteres neues Token.
 *
 * Das Ergebnis reist in einer Datei im Datenordner (0600: die Rohantwort
 * einer Cloud kann darin stehen), wird beim folgenden GET gelesen und dabei
 * geloescht. Aelter als zwei Minuten wird verworfen - sonst erschiene eine
 * liegengebliebene Meldung als Antwort auf eine Handlung, die niemand
 * ausgeloest hat. Gelesen wird NUR beim GET: beim POST ist die Fehlerliste
 * zugleich der Sammler der Handler, und eine alte Meldung darin verhinderte
 * lautlos das naechste Speichern (Befund Docker NG 1.3.5).
 * ================================================================== */
function wp_einmalmeldung_datei()
{
    return wp_datadir() . '/einmalmeldung.json';
}

function wp_einmalmeldung_schreiben($daten)
{
    $daten['zeit'] = time();
    return wp_json_schreiben(wp_einmalmeldung_datei(), $daten);
}

function wp_einmalmeldung_lesen()
{
    $f = wp_einmalmeldung_datei();
    if (!is_file($f)) { return array(); }
    $d = json_decode((string) @file_get_contents($f), true);
    @unlink($f);
    if (!is_array($d) || !isset($d['zeit']) || (time() - (int) $d['zeit']) > 120) { return array(); }
    return $d;
}

function wp_config($token_anlegen = true)
{
    $p = wp_paths();
    $roh = is_file($p['config']) ? trim((string) @file_get_contents($p['config']), " \t\r\n") : '';
    $leer = in_array($roh, array('', '{}', '[]'), true);

    /* DREI LAGEN, NICHT ZWEI - und das ist der Kern dieser Fassung.
     *
     * Bis 0.9.16 fragte die Selbstheilung nur nach "leer oder {}". Eine Datei,
     * die weder das eine noch das andere ist, aber kein gueltiges JSON - eine
     * abgebrochene Schreibung, eine von Hand verstellte Zeile -, fiel durch
     * beide Bedingungen. json_decode() ergab null, daraus wurde ein leeres
     * Feld, und array_merge() machte daraus die Werkseinstellung.
     *
     * Gemessen an 0.9.16 unter 7.4.33 und 8.4.24, ausgeloest durch nichts
     * weiter als das Oeffnen der Oberflaeche:
     *
     *     Hersteller     melcloud          ->  leer
     *     Themen-Praefix waermepumpe/eg    ->  waermepumpe
     *     Aktionstoken   AAAAbbbb...       ->  NEU GEWUERFELT
     *     Zweitschrift   heil              ->  MIT DER WERKSEINSTELLUNG
     *                                          UEBERSCHRIEBEN
     *     Protokoll      keine Zeile
     *
     * Damit war jede Adresse im Miniserver auf 403, die Einstellungen weg und
     * die letzte heile Sicherung dazu. Fehlerklasse EVCC/Govee/Matter2Lox.
     *
     * Die drei Lagen werden jetzt getrennt:
     *   Datei fehlt oder leer/{}/[]   ->  Neuinstallation oder Update, heilen
     *   Datei ist beschaedigt         ->  FEHLER: einmal beiseitelegen,
     *                                     einmal melden, dann heilen
     *   Datei ist lesbar              ->  nichts anfassen
     */
    $cfg    = null;
    $kaputt = false;
    if (!$leer) {
        $cfg = json_decode($roh, true);
        if (!is_array($cfg)) {
            $cfg    = null;
            $kaputt = true;
        }
    }

    /* Geheilt wird NUR, wo geschrieben werden darf.
     *
     * Bis 0.9.16 stand dieser Block vor jeder Tokenpruefung und war von
     * $token_anlegen nicht betroffen. Gemessen: ein einziger Aufruf des
     * unangemeldeten Endpunkts OHNE Token legte config/plugins/<ordner>/ und
     * waermepumpe.json an, sobald eine Zweitschrift danebenlag - also im
     * Regelfall jeder eingerichteten Anlage. Die Zusicherung zwei Zeilen
     * weiter oben im Endpunkt ("schreibt ueberhaupt nichts") galt nur fuer
     * das Token, nicht fuer die Heilung.
     *
     * Es geht dabei nichts verloren: der Abrufdienst laeuft im Minutentakt
     * und ruft wp_config() mit der Vorgabe true - er heilt also binnen einer
     * Minute, ebenso die Oberflaeche beim naechsten Oeffnen. Bis dahin weist
     * der Endpunkt mit GRUND=TOKEN ab, und das ist die richtige Antwort:
     * wer sich nicht ausweisen kann, loest auch nichts aus. */
    if ($cfg === null && $token_anlegen) {
        if ($kaputt) {
            /* Die beschaedigte Datei bleibt liegen, sie wird nicht
             * ueberschrieben - darin koennen Einstellungen stehen, die die
             * Zweitschrift noch nicht kennt. Nur EINMAL: ein zweiter Lauf
             * duerfte den ersten Beleg nicht zerstoeren. */
            if (!is_file($p['config'] . '.kaputt')) {
                @rename($p['config'], $p['config'] . '.kaputt');
            }
        }
        if (isset($p['sicherung']) && is_file($p['sicherung'])) {
            /* Die Zweitschrift wird GELESEN, nicht blind kopiert: eine
             * Sicherung, die selbst kein gueltiges JSON traegt, waere keine. */
            $z = json_decode(trim((string) @file_get_contents($p['sicherung'])), true);
            if (is_array($z) && $z) {
                if (!is_dir($p['configdir'])) { @mkdir($p['configdir'], 0775, true); }
                /* Unteilbar und mit 0600 schreiben, nicht copy(): eine Kopie
                 * entsteht mit den Rechten der umask (auf dem LoxBerry 0644),
                 * und die Konfiguration traegt das Aktionstoken. */
                if (wp_datei_schreiben($p['config'], (string) @file_get_contents($p['sicherung']))) {
                    $cfg = $z;
                    wp_lage('config', $kaputt ? 'kaputt_geheilt' : 'geheilt');
                    wp_log('Die Konfiguration wurde aus der Zweitschrift wiederhergestellt'
                         . ($kaputt ? ', die unlesbare Datei liegt als waermepumpe.json.kaputt daneben.' : '.'),
                           'cfg_geheilt');
                }
            }
        }
        if ($kaputt && $cfg === null) {
            wp_log('Die Konfiguration war unlesbar (kein gueltiges JSON) und liegt jetzt '
                 . 'als waermepumpe.json.kaputt daneben.', 'cfg_kaputt');
        }
    }

    if (!is_array($cfg)) {
        $cfg = array();
        wp_lage('config', $leer ? 'leer' : 'kaputt_ohne_zweitschrift');
    } else {
        wp_lage('config', 'ok');
    }
    /* Auch die beiden Originale: am Sandkasten des Geraets gemessen
     * (17.09.2026, umask 022), dass 0.9.19 eine aus der Zweitschrift geheilte
     * waermepumpe.json mit 644 anlegte - copy() nimmt die umask. Die Datei
     * traegt das Aktionstoken (Regeln/05, Ultraschall 1.2.6). */
    if ($token_anlegen && isset($p['sicherung'])) {
        wp_rechte_nachziehen($p['config']);
        wp_rechte_nachziehen($p['geheim']);
        wp_rechte_nachziehen($p['sicherung']);
        wp_rechte_nachziehen($p['sicherung_geheim']);
    }
    /* 0.9.53 (Lade-Beanstandungen, Regeln/05): ob die Datei ein Aktionstoken TRAEGT, vor dem Ergaenzen der Vorgaben. */
    $wp_token_da = array_key_exists('aktionstoken', $cfg);
    $cfg = array_merge(wp_vorgaben(), $cfg);

    $h = wp_hersteller();
    if (!isset($h[$cfg['hersteller']])) { $cfg['hersteller'] = ''; }

    $cfg['takt']             = max(60, min(3600, (int) $cfg['takt']));
    $cfg['budget_schreiben'] = max(0, min(150, (int) $cfg['budget_schreiben']));
    $cfg['sg_ein']           = empty($cfg['sg_ein']) ? 0 : 1;
    $cfg['sg_stufe']         = max(1, min(WP_STUFEN, (int) $cfg['sg_stufe']));
    $cfg['sg_angefordert']   = empty($cfg['sg_angefordert']) ? 0 : 1;
    $cfg['sperre_max']       = max(5, min(720, (int) $cfg['sperre_max']));
    $cfg['anhebung_max']     = max(5, min(720, (int) $cfg['anhebung_max']));
    $cfg['anhebung_3']       = max(0, min(15, (int) $cfg['anhebung_3']));
    $cfg['anhebung_4']       = max(0, min(15, (int) $cfg['anhebung_4']));
    $cfg['ww_boost_4']       = empty($cfg['ww_boost_4']) ? 0 : 1;
    $cfg['basis_soll']       = (float) $cfg['basis_soll'];
    $cfg['geraetetyp']       = (int) $cfg['geraetetyp'];
    $cfg['mqtt_ein']         = empty($cfg['mqtt_ein']) ? 0 : 1;
    $cfg['befehle_mqtt_ein']     = empty($cfg['befehle_mqtt_ein']) ? 0 : 1;
    $cfg['befehle_mqtt_steuern'] = empty($cfg['befehle_mqtt_steuern']) ? 0 : 1;
    $cfg['ansage_anmeldung'] = empty($cfg['ansage_anmeldung']) ? 0 : 1;
    $cfg['ansage_ausfall']   = empty($cfg['ansage_ausfall']) ? 0 : 1;
    $cfg['ansage_stoerung']  = empty($cfg['ansage_stoerung']) ? 0 : 1;
    /* Nicht kuerzen (Nebenbefund N2): substr() zaehlte Bytes und schnitt
     * mitten in ein UTF-8-Zeichen; die Grenze in Zeichen pruefen Formular und
     * Zurueckspielen (wp_zuordnung_pruefen()) und beanstanden statt zu kuerzen. */
    $cfg['zuordnung']        = is_array($cfg['zuordnung']) ? '' : (string) $cfg['zuordnung'];

    /* EMS-ESP. Die Adresse wird NICHT durch einen Zeichenfilter gedreht -
     * sie ist eine Adresse und keine Kennung. Geprueft wird stattdessen die
     * Form; was nicht passt, wird beim Speichern beanstandet und landet gar
     * nicht erst hier. */
    $cfg['ems_url'] = trim((string) $cfg['ems_url']);
    if ($cfg['ems_url'] !== '' && !preg_match('#^https?://#i', $cfg['ems_url'])) {
        $cfg['ems_url'] = '';
    }
    $cfg['ems_hc']         = max(1, min(8, (int) $cfg['ems_hc']));
    $cfg['ems_thermostat'] = empty($cfg['ems_thermostat']) ? 0 : 1;
    if (!in_array($cfg['ems_sg_art'], array('nachbildung', 'klemmen'), true)) {
        $cfg['ems_sg_art'] = 'nachbildung';
    }
    // 0 heisst "nicht benutzt". Negative oder unsinnig hohe Nummern gaebe es
    // an keinem ESP32 - sie wuerden am Gateway stillschweigend verpuffen.
    $cfg['ems_gpio1'] = max(0, min(48, (int) $cfg['ems_gpio1']));
    $cfg['ems_gpio4'] = max(0, min(48, (int) $cfg['ems_gpio4']));

    $cfg['mqtt_topic'] = preg_replace('#[^A-Za-z0-9_/\-]#', '', (string) $cfg['mqtt_topic']);
    if ($cfg['mqtt_topic'] === '') { $cfg['mqtt_topic'] = 'waermepumpe'; }

    // Geraetekennungen sind bei allen dreien harmlos geformt, aber sie landen
    // in einer URL - deshalb eng begrenzt.
    foreach (array('geraet', 'gebaeude', 'system') as $f) {
        $cfg[$f] = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $cfg[$f]);
    }

    // Der Takt darf den Mindesttakt des Herstellers nie unterschreiten. Das
    // ist keine Empfehlung: MELCloud sperrt bei zu haeufigen Anfragen fuer
    // Stunden aus, und die Sperre trifft das ganze Konto, nicht nur dieses
    // Plugin.
    $info = wp_hersteller_info($cfg['hersteller']);
    if ($info) {
        $cfg['takt'] = max($cfg['takt'], (int) $info['mindesttakt']);
        if (!empty($info['budget'])) {
            $cfg['takt'] = max($cfg['takt'], wp_takt_aus_budget($info['budget'], $cfg['budget_schreiben']));
        }
    }

    /* Das Aktionstoken wird nur aus der ANGEMELDETEN Oberflaeche heraus
     * angelegt, nie aus dem Endpunkt.
     *
     * Bis 0.9.10 stand hier keine Bedingung. Damit loeste ein Aufruf von
     * /plugins/<ordner>/index.php - ohne jede Anmeldung, ohne Token, ohne
     * gueltige Aktion - zwei Schreibvorgaenge auf der Karte aus und erzeugte
     * das Token, bevor der Betreiber die Oberflaeche je geoeffnet hatte.
     * Gemessen am 16.08.2026: leerer Konfigordner vorher, 736 Byte plus
     * Zweitschrift nachher. Fehlerklasse rk_token() (Raumklima, 10.08.2026).
     *
     * Fehlt das Token, bleibt es leer - und der Endpunkt weist ab. Das ist der
     * richtige Zustand: solange niemand die Oberflaeche geoeffnet hat, gibt es
     * auch keine Adresse, die in Loxone stehen koennte. */
    /* 0.9.53 (Lade-Beanstandungen, Regeln/05): ein vorhandenes Token wird nie ersetzt - auch ein formwidriges nicht
     * (gemeldet, wp_lade_beanstandungen()); ein neues entsteht nur, wenn der Schluessel fehlt. Bis 0.9.52 wuerfelte die
     * Oberflaeche ein neues, sobald das gespeicherte nicht ^[A-Za-z0-9]{24,}$ traf, und schrieb die ganze normierte
     * Konfiguration zurueck (Bauart SignalBot, dort gemessen 24.11.2026). */
    if (!$wp_token_da) {
        if ($token_anlegen) {
            $cfg['aktionstoken'] = wp_token();
            wp_config_write($cfg);
        } else {
            $cfg['aktionstoken'] = '';
        }
    } else {
        $cfg['aktionstoken'] = is_scalar($cfg['aktionstoken']) ? (string) $cfg['aktionstoken'] : '';
    }
    return $cfg;
}

/**
 * Eine JSON-Datei sicher schreiben.
 *
 * ZWEI FALLEN, die beide zum Totalverlust fuehren:
 *
 * 1. json_encode() liefert bei ungueltigem UTF-8 nicht etwa eine leere
 *    Zeichenkette, sondern false. Und file_put_contents($pfad, false)
 *    schreibt daraufhin eine Datei mit NULL Bytes und gibt 0 zurueck - nicht
 *    false. Eine Pruefung auf === false greift also nie, und die
 *    Konfiguration ist weg. Bei geheim.json waere das der Verlust des
 *    Erneuerungsmerkmals und damit eine neue Anmeldung im Browser.
 *    Ein einziges Zeichen aus einer Latin-1-Zwischenablage im Passwortfeld
 *    genuegt.
 *
 * 2. Wird direkt in die Zieldatei geschrieben und faellt dabei der Strom
 *    aus, liegt dort eine halbe Datei. Deshalb erst in eine Nebendatei,
 *    dann umbenennen - rename ist auf demselben Dateisystem unteilbar.
 *
 * Die Rechte werden auf der Nebendatei gesetzt, bevor sie an ihren Platz
 * rueckt: sonst gaebe es einen Augenblick, in dem die Zugangsdaten mit den
 * Vorgaberechten dastehen.
 */
function wp_json_schreiben($pfad, $daten)
{
    $js = json_encode($daten, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($js === false || $js === '' || $js === 'null') {
        wp_log('SCHWERWIEGEND - ' . basename($pfad) . ' NICHT geschrieben, die Daten liessen '
             . 'sich nicht in JSON wandeln (' . json_last_error_msg() . '). Die bisherige '
             . 'Datei bleibt unveraendert stehen.');
        return false;
    }
    return wp_datei_schreiben($pfad, $js);
}

/** Den Wortlaut unteilbar mit 0600 ablegen. */
function wp_datei_schreiben($pfad, $js)
{
    /* Die Nebendatei traegt die Prozessnummer.
     *
     * An diesem Plugin schreiben nachweislich DREI Prozesse dieselben Dateien:
     * der Minutencron, die Oberflaeche und der Endpunkt. Ohne PID heisst die
     * Nebendatei ueberall gleich - treffen zwei zusammen, ueberschreibt einer
     * die Nebendatei des anderen, und umbenannt wird eine Mischung. Betroffen
     * waere auch geheim.json. */
    $neben = $pfad . '.' . getmypid() . '.neu';
    /* Erst leer anlegen, dann die Rechte, dann fuellen.
     *
     * Bis 0.9.10 wurde in einem Zug geschrieben und erst danach chmod gesetzt.
     * Fuer die Dauer des Schreibens stand geheim.json damit mit den Rechten der
     * umask da - also Client Secret, Passwort und Erneuerungsmerkmal lesbar fuer
     * jeden. Die Reihenfolge kostet nichts und schliesst das Fenster. */
    // is_file() davor: sonst meldet unlink() beim ersten Schreiben eine Datei,
    // die es nie gab. Das @ verdeckt es im Betrieb, aber ein Pruefwerkzeug mit
    // eigenem Fehler-Aufnehmer sieht es trotzdem - und Rauschen macht die
    // naechste Durchsicht schwerer zu lesen.
    if (is_file($neben)) { @unlink($neben); }
    if (@touch($neben) === false) {
        wp_log('SCHWERWIEGEND - ' . basename($pfad) . ' NICHT geschrieben, die Nebendatei '
             . 'liess sich nicht anlegen. Schreibrechte auf ' . dirname($pfad) . ' pruefen.');
        return false;
    }
    @chmod($neben, 0600);
    if (@file_put_contents($neben, $js, LOCK_EX) !== strlen($js)) {
        @unlink($neben);
        wp_log('SCHWERWIEGEND - ' . basename($pfad) . ' NICHT geschrieben, die Nebendatei '
             . 'liess sich nicht fuellen. Platz auf der Karte pruefen.');
        return false;
    }
    if (!@rename($neben, $pfad)) {
        @unlink($neben);
        wp_log('SCHWERWIEGEND - ' . basename($pfad) . ' NICHT geschrieben, das Umbenennen '
             . 'ist fehlgeschlagen.');
        return false;
    }
    return true;
}

function wp_config_write($cfg, $lade_behalten = true)
{
    $p = wp_paths();
    /* 0.9.53 (Lade-Beanstandungen, Regeln/05, Entscheidung des Hausherrn "Dateiwert behalten"): ein beim Laden
     * beanstandetes Feld, das der neue Stand nicht geaendert hat, behaelt seinen gespeicherten Wert. Nicht beim
     * Zurueckspielen und nicht beim Knopf "Angezeigte Werte uebernehmen" ($lade_behalten = false). */
    if ($lade_behalten && is_array($cfg)) { $cfg = wp_lade_behalten($cfg); }
    /* Erst fragen, dann anlegen. Das @ unterdrueckt nur die Ausgabe, nicht
     * das Ereignis: unter PHP 7.4 sah jeder eingehaengte Fehleraufnehmer bei
     * jedem Speichern "mkdir(): File exists" (gemessen 17.09.2026 mit
     * Werkzeuge/installationslage_rendern.py, wp_lib.php:739). */
    if (!is_dir($p['configdir'])) { @mkdir($p['configdir'], 0775, true); }
    if (!wp_json_schreiben($p['config'], $cfg)) { return false; }

    /* DIE ZWEITSCHRIFT DARF NIE SCHLECHTER WERDEN ALS DAS, WAS SIE SICHERT.
     *
     * Bis 0.9.16 wurde hier bedingungslos kopiert. Zusammen mit der
     * Selbstheilung eine Etage darueber ergab das eine Kette, die genau das
     * vernichtete, wofuer es die Zweitschrift gibt: beschaedigte Datei ->
     * Werkseinstellung -> Token fehlt -> neues Token -> geschrieben -> und
     * die heile Zweitschrift mit der Werkseinstellung ueberbuegelt.
     *
     * Mitgezogen wird deshalb nur ein Stand, der das Aktionstoken wirklich
     * traegt. Es ist der Wert, an dem in Loxone jede Adresse haengt - und
     * damit das brauchbarste Merkmal dafuer, dass hier kein Werkszustand
     * gesichert wird. Fehlt es, bleibt die vorige Sicherung stehen.
     *
     * Und die Rechte: wp_json_schreiben() legt die Zieldatei mit 0600 an,
     * bevor sie gefuellt wird. Die Kopie erbte statt dessen die umask - auf
     * einem LoxBerry ueblich 0644 -, und sie enthaelt dasselbe Token. */
    $tok = isset($cfg['aktionstoken']) ? (string) $cfg['aktionstoken'] : '';
    if (isset($p['sicherung']) && preg_match('/^[A-Za-z0-9]{24,}$/', $tok)) {
        /* Seit 0.9.20 ueber wp_json_schreiben(): Rechte vor dem Inhalt,
         * dann umbenennen. copy() mit nachgezogenem chmod liess einen
         * Augenblick offen, und bei einem Abbruch dazwischen blieb die
         * Zweitschrift mit den Rechten der umask liegen. */
        wp_json_schreiben($p['sicherung'], $cfg);
    }
    return true;
}

/** Leere Objekte des Rohtextes ($o, json_decode ohne true) im Feld $a wieder als Objekt fuehren (11.11.2026, Muster
 *  bw_json_leere_objekte() aus Bewaesserung 0.9.56), damit json_encode() sie als {} und nicht als [] schreibt - oben,
 *  verschachtelt und unter fremden Schluesseln. Nur fuer wp_config_vervollstaendigen(); das Speichern im Formular
 *  bleibt, wie es ist. */
function wp_json_leere_objekte($a, $o)
{
    if (!is_array($a)) { return $a; }
    if (is_object($o)) {
        if (!get_object_vars($o) && $a === array()) { return new stdClass(); }
        foreach ($a as $k => $v) {
            $ks = (string) $k;
            if (is_array($v) && property_exists($o, $ks)) { $a[$k] = wp_json_leere_objekte($v, $o->$ks); }
        }
    } elseif (is_array($o)) {
        foreach ($a as $k => $v) {
            if (is_array($v) && array_key_exists($k, $o)) { $a[$k] = wp_json_leere_objekte($v, $o[$k]); }
        }
    }
    return $a;
}

/**
 * Fehlende Einstellungen EINMAL mit ihrer Vorgabe in waermepumpe.json schreiben
 * (seit 0.9.47; Regeln/05, Bauform Docker NG 1.3.7; Entscheidung des
 * Hausherrn vom 11.11.2026).
 *
 * Bis 0.9.46 ergaenzte wp_config() fehlende Schluessel nur im Speicher
 * (array_merge mit wp_vorgaben()); in die Datei kamen sie erst beim naechsten
 * Speichern im Formular - oder nie, solange niemand speicherte. Aufgerufen
 * vom Minutentakt (bin/wp_abruf.php), nach der Wurzelpruefung und VOR dem
 * ersten Lesen der Konfiguration.
 *
 *  - nur mit LoxBerry-Wurzel und nicht waehrend einer Aktualisierung (Marke
 *    data/plugins/<ordner>.upgrade_laeuft aus preupgrade.sh; eine unlesbare
 *    oder vorausdatierte Marke gilt, nur eine nachweislich aeltere als eine
 *    Stunde nicht - geschlossen ausfallen);
 *  - nur an einer heilen Datei: vorhanden, lesbar, ein JSON-Objekt mit einem
 *    Aktionstoken in der Form, die wp_config() annimmt. Eine fehlende, leere,
 *    kaputte oder tokenlose Datei ist Sache der Selbstheilung bzw. der
 *    Tokenanlage in wp_config();
 *  - geschrieben werden die WERTE AUS DER DATEI plus die fehlenden Vorgaben,
 *    nicht die normierten Werte aus wp_config() - sonst ersetzte das
 *    Vervollstaendigen still einen Wert, den die Lesefunktion nur in ihre
 *    Schranken stellt. Fremde Schluessel bleiben stehen;
 *  - eine Lese-Regel fuer Bestandsdateien hat wp_config() nicht (ein
 *    fehlender Schluessel gilt als Vorgabe), also wird die Vorgabe
 *    eingetragen; die Zugangsdaten bleiben in geheim.json;
 *  - geschrieben wird nur, wenn etwas fehlt, und ueber wp_config_write()
 *    (0600, Zweitschrift wie beim Speichern im Formular, das ebenfalls jeden
 *    Schluessel aus wp_vorgaben() schreibt). Eine Protokollzeile mit den
 *    Namen, nie mit Werten.
 *
 * Rueckgabe: die ergaenzten Schluessel; leer, wenn nichts geschrieben wurde.
 */
function wp_config_vervollstaendigen()
{
    $p = wp_paths();
    if ($p['home'] === '' || wp_upgrade_laeuft()) { return array(); }
    clearstatcache(true, $p['config']);
    if (!is_file($p['config']) || !is_readable($p['config'])) { return array(); }
    $roh = @file_get_contents($p['config']);
    if (!is_string($roh) || substr(ltrim($roh), 0, 1) !== '{') { return array(); }
    $datei = json_decode($roh, true);
    if (!is_array($datei) || !wp_lade_merkwort($datei)) {
        return array();
    }
    // Ein leeres Objekt der Datei ({}) bliebe nach json_decode(..., true) ein leeres Feld und kaeme beim Schreiben
    // als [] zurueck - die leeren Objekte des Rohtextes bleiben Objekte (11.11.2026).
    $datei = wp_json_leere_objekte($datei, json_decode($roh));
    $fehlend = array();
    foreach (wp_vorgaben() as $k => $w) {
        if (!array_key_exists($k, $datei)) {
            $datei[$k] = $w;
            $fehlend[] = (string) $k;
        }
    }
    if (!$fehlend) { return array(); }
    if (!wp_config_write($datei)) { return array(); }
    wp_log('Konfiguration vervollstaendigt: ' . count($fehlend) . ' fehlende Einstellung(en) mit der Vorgabe '
         . 'eingetragen (' . implode(', ', $fehlend) . ').');
    return $fehlend;
}

/** Laeuft eine Aktualisierung? Nur eine nachweislich mehr als eine Stunde alte Marke gilt nicht. */
function wp_upgrade_laeuft()
{
    $p = wp_paths();
    $marke = $p['home'] . '/data/plugins/' . $p['plugin'] . '.upgrade_laeuft';
    clearstatcache(true, $marke);
    if (!file_exists($marke)) { return false; }
    $t = trim((string) @file_get_contents($marke));
    return !(preg_match('/^[0-9]{1,12}\z/', $t) === 1 && (int) $t <= time() && time() - (int) $t >= 3600);
}

/** Eine Datei mit Zugangsdaten: array(Feld oder null, true = fehlt oder leer). */
function wp_geheim_datei($datei)
{
    $roh = is_file($datei) ? trim((string) @file_get_contents($datei), " \t\r\n") : '';
    if (in_array($roh, array('', '{}', '[]'), true)) { return array(null, true); }
    $d = json_decode($roh, true);
    return array(is_array($d) && $d ? $d : null, false);
}

/** Fehlende, leere oder unlesbare Zugangsdaten aus der Zweitschrift zurueckholen (Oberflaeche und Minutentakt). */
function wp_geheim_heilen()
{
    $p = wp_paths();
    if (wp_nur_lesen() || wp_upgrade_laeuft()) { return; }
    clearstatcache(true, $p['geheim']);
    list($g, $leer) = wp_geheim_datei($p['geheim']);
    if ($g !== null || (is_file($p['geheim']) && !is_readable($p['geheim']))) { return; }
    $weg = !$leer && @rename($p['geheim'], $p['geheim'] . '.kaputt');
    if ($weg) { @chmod($p['geheim'] . '.kaputt', 0600); }
    list($z) = wp_geheim_datei($p['sicherung_geheim']);
    if ($z !== null) {
        if (!is_dir($p['configdir'])) { @mkdir($p['configdir'], 0775, true); }
        if (wp_datei_schreiben($p['geheim'], (string) @file_get_contents($p['sicherung_geheim']))) {
            wp_lage('geheim', $leer ? 'geheilt' : 'kaputt_geheilt');
            wp_log('Die Zugangsdaten wurden aus der Zweitschrift wiederhergestellt'
                 . ($weg ? ', die unlesbare Datei liegt als geheim.json.kaputt daneben.' : '.'), 'geheim_geheilt');
        }
        return;
    }
    wp_lage('geheim', $leer ? 'leer' : 'kaputt_ohne_zweitschrift');
    if ($weg) {
        wp_log('geheim.json war unlesbar (kein gueltiges JSON) und liegt jetzt als '
             . 'geheim.json.kaputt daneben.', 'geheim_kaputt');
    }
}

/**
 * Zugangsdaten - EIGENE Datei mit 0600.
 *
 * Bewusst getrennt von der Konfiguration: die Oberflaeche zeigt die
 * Konfiguration an, und ein vergessenes echo eines Konfigurationsfeldes waere
 * dann sofort ein ausgeplaudertes Passwort. Was hier drin steht, verlaesst
 * diese Datei nur maskiert.
 *
 * Schreibt nichts; ohne brauchbare Datei gelten die Werte der Zweitschrift.
 */
function wp_geheim()
{
    $p = wp_paths();
    list($g, $leer) = wp_geheim_datei($p['geheim']);
    if ($g !== null) {
        wp_lage('geheim', 'ok');
    } else {
        list($g) = wp_geheim_datei($p['sicherung_geheim']);
    }
    if ($g === null) {
        $g = array();
        wp_lage('geheim', $leer ? 'leer' : 'kaputt_ohne_zweitschrift');
    }
    return array_merge(array(
        'client_id'     => '',
        'client_secret' => '',
        'benutzer'      => '',    // MELCloud und myVAILLANT: E-Mail
        'passwort'      => '',    // MELCloud und myVAILLANT
        'refresh_token' => '',    // Onecta
        'redirect_uri'  => '',    // Onecta
        'va_refresh'    => '',    // myVAILLANT: eigenes Erneuerungsmerkmal
        'ems_token'     => '',    // EMS-ESP: Zugriffsmerkmal (JWT) fuers Schreiben
    ), $g);
}

function wp_geheim_write($g)
{
    $p = wp_paths();
    if (!is_dir($p['configdir'])) { @mkdir($p['configdir'], 0775, true); }
    if (!wp_json_schreiben($p['geheim'], $g)) { return false; }
    /* Die Zweitschrift folgt IMMER - auch wenn Zugangsdaten bewusst geloescht
     * wurden. Sonst laege ein geloeschtes Passwort neben dem Ordner weiter,
     * und die Selbstheilung brachte es nach dem naechsten Update zurueck.
     * Geheilt wird aus ihr nur, wenn geheim.json fehlt, leer oder unlesbar ist
     * (siehe wp_geheim_heilen()) - ein bewusst geleertes Feld ist keines davon. */
    if (wp_lage('geheim') !== 'kaputt_ohne_zweitschrift') {
        wp_json_schreiben($p['sicherung_geheim'], $g);
    }
    return true;
}

/* ==================================================================
 * Lade-Beanstandungen (0.9.53; Regeln/05, Sicherungsmodul 1.3.0)
 *
 * wp_config() bringt eine von Hand verbogene Datei fuer den Betrieb in ihre Grenzen. Das bleibt - aber jede solche
 * Ersetzung wird gemeldet (Reiter Test rot, Seite gelb, einmal ins Protokoll) und nie in die Datei zurueckgeschrieben.
 * Gefunden wird sie vom Modul an den ROHEN Dateiwerten, mit denselben Regeln wie beim Zurueckspielen.
 * ================================================================== */

/** Traegt die Datei ein Aktionstoken (einen nicht leeren Text)? Das Merkwort fuer das Vervollstaendigen. */
function wp_lade_merkwort($d)
{
    return is_array($d) && isset($d['aktionstoken']) && is_string($d['aktionstoken']) && $d['aktionstoken'] !== '';
}

/** Die rohen Werte der Konfigurationsdatei (ohne jede Normierung), null = keine lesbare Datei. Schreibt nichts. */
function wp_lade_roh()
{
    $p = wp_paths();
    clearstatcache(true, $p['config']);
    $roh = is_file($p['config']) ? trim((string) @file_get_contents($p['config'])) : '';
    $d = ($roh !== '' && $roh[0] === '{') ? json_decode($roh, true) : null;
    return is_array($d) ? $d : null;
}

/** Der verwendete Stand mit dem Sprachblock, wie er im Betrieb gilt (ein ungueltiger als 'aus'). */
function wp_lade_verwendet($cfg = null)
{
    if (!is_array($cfg)) { $cfg = wp_config(false); }
    if (is_array($cfg) && array_key_exists('tts', $cfg)) { $cfg['tts'] = wp_tts($cfg); }
    return $cfg;
}

/** Die Lade-Beanstandungen: rohe Dateiwerte gegen den verwendeten Stand ($cfg, sonst wp_config(false)). */
function wp_lade_beanstandungen($cfg = null)
{
    $d = wp_lade_roh();
    if ($d === null) { return array(); }
    return sicherung_lade_beanstandungen(wp_sicherung_beschreibung(), $d, wp_lade_verwendet($cfg));
}

/** Vor dem Schreiben: jedes beanstandete Feld, das $cfg nicht geaendert hat, bekommt seinen Dateiwert zurueck. */
function wp_lade_behalten(array $cfg)
{
    $d = wp_lade_roh();
    if ($d === null) { return $cfg; }
    $v = wp_lade_verwendet();
    list($cfg, ) = sicherung_lade_behalten($cfg, $d, $v, sicherung_lade_beanstandungen(wp_sicherung_beschreibung(), $d, $v));
    return $cfg;
}

/** Abruf (bin/wp_abruf.php): fehlende Einstellungen eintragen, dann die Lade-Beanstandungen einmal melden. */
function wp_dienst_pflege()
{
    $r = wp_config_vervollstaendigen();
    wp_lade_melden(wp_lade_beanstandungen());     // Kennung D
    return $r;
}

/** Einmal je Aenderung ins Protokoll (nur Namen und Gruende, nie Werte). */
function wp_lade_melden(array $beanst)
{
    $t = wp_tmpdir();
    if ($t === '' || !is_dir($t)) { return; }
    if (sicherung_lade_melden_faellig($beanst, $t . '/lade_beanstandungen.merk')) {
        wp_log(sicherung_lade_protokollzeile($beanst));
    }
}

function wp_token($laenge = 32)
{
    $z = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $roh = random_bytes($laenge);
    $out = '';
    for ($i = 0; $i < $laenge; $i++) { $out .= $z[ord($roh[$i]) % strlen($z)]; }
    return $out;
}

/* ==================================================================
 * HTTP
 * ================================================================== */

/**
 * Eine Anfrage an eine fremde Cloud.
 *
 * Setzt immer einen eigenen User-Agent: ein Dienst, der Anfragen ohne
 * Kennung abweist, tut das mit einer Fehlermeldung, die nach etwas anderem
 * aussieht. Rueckgabe: array('code'=>int, 'text'=>string, 'fehler'=>string).
 */
function wp_http($methode, $url, $kopf = array(), $koerper = null, $zeit = 20)
{
    $kopf[] = 'User-Agent: LoxBerry-Waermepumpe/' . wp_fassung();
    $kopf[] = 'Accept: application/json';
    // Vier Kopfzeilen, nicht zwei: vor mancher Schnittstelle sitzt ein
    // Waechter, der eine unvollstaendige Kennung abweist - und die Meldung
    // sieht dann nach einem Anmeldefehler aus.
    $kopf[] = 'Accept-Language: de-DE,de;q=0.9,en;q=0.8';
    $kopf[] = 'Accept-Encoding: identity';

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $methode);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $kopf);
        curl_setopt($ch, CURLOPT_TIMEOUT, $zeit);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, min(10, $zeit));
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        if ($koerper !== null) { curl_setopt($ch, CURLOPT_POSTFIELDS, $koerper); }
        $uhr_datum = 0;   // Uhrmodul (Frage 95)
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, uhr_kopf_rueckruf($uhr_datum));
        $text = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $fehler = curl_error($ch);
        if (PHP_VERSION_ID < 80000) { curl_close($ch); }
        return array('code' => $code, 'text' => (string) $text, 'fehler' => $fehler);
        uhr_merken(wp_paths()['datadir'], $uhr_datum, (int) round(1000 * (float) curl_getinfo($ch, CURLINFO_TOTAL_TIME)), (string) parse_url($url, PHP_URL_HOST));
    }

    /* follow_location AUSDRUECKLICH aus - der curl-Zweig oben setzt
     * CURLOPT_FOLLOWLOCATION ebenfalls auf false, und beide Wege muessen sich
     * gleich verhalten.
     *
     * Bis 0.9.10 fehlten die beiden Zeilen. Gemessen am 16.08.2026 gegen einen
     * Server, der /a auf /b umleitet: der Ersatzweg folgte der Umleitung UND
     * schickte "Authorization: Bearer ..." erneut mit, also an ein Ziel, das
     * die Gegenstelle bestimmt. Bei EMS-ESP ist diese Adresse eine
     * Nutzereingabe ins eigene Netz.
     *
     * Der Fall ist selten (php-curl steht in dpkg/apt), aber ein apt-Lauf kann
     * scheitern - und dann griffe stillschweigend der unsichere Weg. */
    $ctx = stream_context_create(array('http' => array(
        'method' => $methode, 'header' => implode("\r\n", $kopf),
        'content' => $koerper, 'timeout' => $zeit, 'ignore_errors' => true,
        'follow_location' => 0, 'max_redirects' => 1,
    )));
    /* Die Kopfzeilen kommen aus den Metadaten des Stroms, nicht aus der
     * vordefinierten Variable des Datenstroms: PHP 8.5 meldet diese als
     * ueberholt (gemessen, waermepumpe_agenten/code Befund 11; Bauliste C11).
     * Bauart tb_http_abruf() aus dem Durchgangsbau Spotpreis Tibber. Gewertet
     * wird wie bisher die LETZTE Statuszeile. */
    $text = false;
    $kopfzeilen = array();
    $fp = @fopen($url, 'r', false, $ctx);
    if ($fp !== false) {
        $meta = @stream_get_meta_data($fp);
        $text = @stream_get_contents($fp);
        @fclose($fp);
        if (is_array($meta) && isset($meta['wrapper_data']) && is_array($meta['wrapper_data'])) {
            $kopfzeilen = $meta['wrapper_data'];
        }
    }
    $code = 0;
    foreach ($kopfzeilen as $z) {
        if (is_string($z) && preg_match('#^HTTP/\S+\s+(\d{3})#', $z, $m)) { $code = (int) $m[1]; }
    }
    return array('code' => $code, 'text' => (string) $text,
                 'fehler' => $text === false ? 'Verbindung fehlgeschlagen' : '');
}

function wp_json($antwort)
{
    $d = json_decode($antwort['text'], true);
    return is_array($d) ? $d : null;
}

/* ==================================================================
 * Aufrufbuchhaltung
 *
 * Daikin erlaubt 200 Aufrufe je Tag in einem GLEITENDEN Fenster. Ein
 * Zaehler, der um Mitternacht auf null springt, wuerde das falsch
 * abbilden - deshalb wird eine Liste der Zeitstempel gefuehrt und alles
 * aelter als 24 Stunden faellt heraus.
 * ================================================================== */

/* Die Liste liegt seit 0.9.23 NEBEN dem Datenordner (wp_paths()['bestand']).
 *
 * Bis 0.9.22 lag sie in data/plugins/<ordner>/, und purge_installation
 * loescht diesen Ordner bei JEDEM Upgrade. Danach zaehlte das Tagesbudget
 * wieder bei null, obwohl die Aufrufe des Tages beim Hersteller verbraucht
 * waren - Knopf "Jetzt abrufen" und Schaltbefehle konnten das Kontingent
 * ueberziehen (in WSL gemessen, Pruefung-WaermepumpeCloud-0.9.23, Fall B1).
 * Eine Liste am alten Ort wird einmal hinuebergezogen; uninstall raeumt den
 * Ordner mit ab. */
function wp_budget_datei($h)
{
    $p = wp_paths();
    $name = 'budget_' . preg_replace('/[^a-z]/', '', $h) . '.json';
    if (!is_dir($p['bestand'])) { @mkdir($p['bestand'], 0755, true); }
    $neu = $p['bestand'] . '/' . $name;
    $alt = $p['datadir'] . '/' . $name;
    if (!is_file($neu) && is_file($alt)) {
        if (@rename($alt, $neu)) {
            wp_log('Tagesbudget-Liste ' . $name . ' neben den Datenordner gezogen ('
                 . $p['bestand'] . ').', 'budget_umzug_' . $name);
        }
    }
    return $neu;
}

function wp_budget_liste($h)
{
    $f = wp_budget_datei($h);
    $l = is_file($f) ? json_decode((string) @file_get_contents($f), true) : array();
    if (!is_array($l)) { $l = array(); }
    $grenze = time() - 86400;
    return array_values(array_filter($l, function ($t) use ($grenze) { return (int) $t > $grenze; }));
}

function wp_budget_rest($h)
{
    $info = wp_hersteller_info($h);
    if (!$info || empty($info['budget'])) { return -1; }   // -1 = kein Budget
    return max(0, (int) $info['budget'] - count(wp_budget_liste($h)));
}

function wp_budget_frei($h, $wieviel = 1)
{
    $rest = wp_budget_rest($h);
    return $rest < 0 || $rest >= $wieviel;
}

function wp_budget_buchen($h, $wieviel = 1)
{
    $info = wp_hersteller_info($h);
    if (!$info || empty($info['budget'])) { return; }
    $l = wp_budget_liste($h);
    for ($i = 0; $i < $wieviel; $i++) { $l[] = time(); }
    // Auch hier temp + rename: in dieser Liste steht, wie viele Abrufe des
    // Tagesbudgets schon verbraucht sind. Eine halb geschriebene Datei laesst
    // den Zaehler auf null zurueckfallen - und dann wird munter weiter
    // abgerufen, bis der Hersteller sperrt.
    wp_json_schreiben(wp_budget_datei($h), $l);
}

/**
 * Aus Tagesbudget und Schreibreserve den kleinstmoeglichen Abruftakt rechnen.
 * Das ist der Kern der Daikin-Anbindung: nicht der Nutzer raet ein Intervall,
 * sondern das Budget gibt es vor.
 */
function wp_takt_aus_budget($budget, $reserve)
{
    $lesen = (int) $budget - (int) $reserve;
    if ($lesen < 1) { $lesen = 1; }
    return (int) ceil(86400 / $lesen);
}

/* ==================================================================
 * Pfadaufloesung
 *
 * Die drei Antworten sind vollkommen verschieden gebaut. Statt drei
 * Auswertungen gibt es einen kleinen Pfadleser, der alle drei Formen kennt:
 *
 *   a.b.c                      verschachtelte Objekte
 *   a.0.b                      Feld eines Feldes
 *   a[embeddedId=climateControl].b   Element eines Feldes ueber ein Merkmal
 *   #40004                     myUplink: der Punkt mit dieser parameterId
 *   ~aussen|outdoor            myUplink: der erste Punkt, dessen Name passt
 *
 * Dahinter darf ein  |faktor  stehen:  #40004|0.1
 * ================================================================== */

function wp_pfad($daten, $pfad)
{
    // Der Faktor wird am LETZTEN senkrechten Strich abgetrennt, und nur dann,
    // wenn dahinter wirklich eine Zahl steht.
    //
    // Ein Trennen am ersten Strich waere falsch: in der Namenssuche ist der
    // Strich die Oder-Verknuepfung. Aus "~vorlauf|supply line|BT2" wuerde
    // sonst still "~vorlauf" - und genau die englischen und die
    // Kurzbezeichnungen, fuer die die Alternativen da sind, gingen verloren.
    // Das faellt niemandem auf, weil trotzdem etwas gefunden wird, nur eben
    // nicht bei einem Geraet mit englischen Punktnamen.
    $faktor = null;
    $strich = strrpos($pfad, '|');
    if ($strich !== false) {
        $f = substr($pfad, $strich + 1);
        if (is_numeric($f)) {
            $faktor = (float) $f;
            $pfad = substr($pfad, 0, $strich);
        }
    }
    $pfad = trim($pfad);
    /* NEU 0.9.39: ein vorangestelltes "!" kehrt einen Ja/Nein-Wert um. myVAILLANT meldet
     * state.system.systemOff ("System aus"), das Feld EIN fragt das Gegenteil. Umgekehrt
     * werden nur Zahlen (groesser 0 = ja) und true/false; alles andere ist keine Aussage
     * (null, der Reiter Test meldet das Feld dann ohne Treffer) - nie geraten. */
    $umkehren = false;
    if ($pfad !== '' && $pfad[0] === '!') {
        $umkehren = true;
        $pfad = trim(substr($pfad, 1));
    }
    if ($pfad === '' || !is_array($daten)) { return null; }

    $wert = null;
    if ($pfad[0] === '#' || $pfad[0] === '~') {
        $wert = wp_punkt_suchen($daten, $pfad);
    } else {
        $wert = $daten;
        foreach (wp_pfad_teile($pfad) as $t) {
            if (!is_array($wert)) { return null; }
            if (is_array($t)) {
                // Auswahl ueber ein Merkmal
                $treffer = null;
                foreach ($wert as $e) {
                    if (is_array($e) && isset($e[$t[0]]) && (string) $e[$t[0]] === $t[1]) { $treffer = $e; break; }
                }
                if ($treffer === null) { return null; }
                $wert = $treffer;
            } else {
                if (!array_key_exists($t, $wert)) { return null; }
                $wert = $wert[$t];
            }
        }
    }
    // Ein Zweig, der in einen Teilbaum zeigt statt auf einen Wert, gilt als
    // nicht gefunden - der Reiter Test meldet das Feld dann als ohne Treffer.
    if ($wert === null || is_array($wert)) { return null; }
    if (is_bool($wert)) { $wert = $wert ? 1 : 0; }
    if ($umkehren) {
        $t = strtoupper(trim((string) $wert));
        if ($t === 'TRUE') { $wert = 1; } elseif ($t === 'FALSE') { $wert = 0; }
        if (!is_numeric($wert)) { return null; }
        $wert = ((float) $wert > 0) ? 0 : 1;
    }
    if ($faktor !== null && is_numeric($wert)) { $wert = (float) $wert * $faktor; }
    return $wert;
}

function wp_pfad_teile($pfad)
{
    $out = array();
    foreach (explode('.', $pfad) as $t) {
        if (preg_match('/^([A-Za-z0-9_]+)\[([A-Za-z0-9_]+)=([^\]]+)\]$/', $t, $m)) {
            $out[] = $m[1];
            $out[] = array($m[2], $m[3]);
        } else {
            $out[] = $t;
        }
    }
    return $out;
}

/**
 * myUplink liefert eine flache Liste von Punkten. Gesucht wird entweder ueber
 * die parameterId (#40004) oder ueber den Namen (~aussen|outdoor).
 */
function wp_punkt_suchen($punkte, $pfad)
{
    if (!is_array($punkte)) { return null; }
    $art = $pfad[0];
    $such = substr($pfad, 1);
    foreach ($punkte as $pkt) {
        if (!is_array($pkt)) { continue; }
        if ($art === '#') {
            if (isset($pkt['parameterId']) && (string) $pkt['parameterId'] === $such) {
                return isset($pkt['value']) ? $pkt['value'] : null;
            }
        } else {
            $name = isset($pkt['parameterName']) ? (string) $pkt['parameterName'] : '';
            // Das Suchmuster kommt aus der Zuordnung des Nutzers. Ein
            // unvollstaendiges Muster - eine offene Klammer genuegt - laesst
            // preg_match false zurueckgeben; das @ haelt die Warnung aus der
            // Antwort heraus, und der Reiter Test meldet das Feld dann
            // schlicht als nicht gefunden.
            if ($name !== '' && @preg_match('/(' . str_replace('/', '\/', $such) . ')/i', $name) === 1) {
                return isset($pkt['value']) ? $pkt['value'] : null;
            }
        }
    }
    return null;
}

/* ==================================================================
 * Die Feldtabelle - eine Quelle fuer Statuszeile, MQTT und Vorlage
 *
 * Je Feld mehrere Kandidatenpfade JE HERSTELLER, der erste Treffer gewinnt.
 * Grund: die genaue Gestalt der Antwort haengt am Geraetemodell. Gemessen ist
 * bisher die Anmeldung am echten myVAILLANT-Konto einer aroTHERM plus, nicht
 * die Antwort einer Anlage (Stand 02.10.2026). Statt einen Pfad zu raten und
 * still zu scheitern, werden mehrere versucht - und der Reiter Test sagt fuer JEDES
 * Feld, welcher Kandidat gegriffen hat oder dass keiner gegriffen hat.
 * ================================================================== */

function wp_felder()
{
    return array(
        // name => array(analog, min, max, Sprachschluessel, Kandidaten je Hersteller)
        'AUSSEN' => array(1, -50, 50, 'FELD.AUSSEN', array(
            'myuplink' => array('#40004', '~aussentemp|outdoor temp|BT1'),
            'onecta'   => array('managementPoints[embeddedId=climateControl].sensoryData.value.outdoorTemperature.value',
                                'managementPoints[embeddedId=climateControl].sensoryData.value.outdoorTemperature'),
            'melcloud' => array('OutdoorTemperature'),
            'vaillant' => array('state.system.outdoorTemperature'),
            // dampedoutdoortemp ist die getraegte Kurve des Thermostats -
            // als Rueckfall brauchbar, als erster Kandidat nicht: sie
            // hinkt der Wirklichkeit um Stunden hinterher.
            'emsesp'   => array('boiler.outdoortemp', 'thermostat.dampedoutdoortemp'),
        )),
        'VORLAUF' => array(1, -20, 100, 'FELD.VORLAUF', array(
            'myuplink' => array('#40008', '~vorlauf|supply line|BT2'),
            'onecta'   => array('managementPoints[embeddedId=climateControl].sensoryData.value.leavingWaterTemperature.value'),
            'melcloud' => array('FlowTemperature', 'SetHeatFlowTemperatureZone1'),
            // Der Kreis zuerst, die Anlage als Rueckfall: bei mehreren Kreisen
            // ist der Kreiswert der aussagekraeftige.
            'vaillant' => array('state.circuits.0.currentCircuitFlowTemperature',
                                'state.system.systemFlowTemperature'),
            'emsesp'   => array('boiler.curflowtemp'),
        )),
        'VLSOLL' => array(1, -20, 100, 'FELD.VLSOLL', array(
            'myuplink' => array(),
            'onecta'   => array(),
            'melcloud' => array('SetHeatFlowTemperatureZone1'),
            'vaillant' => array('state.circuits.0.heatingCircuitFlowSetpoint'),
            'emsesp'   => array('thermostat.hc.targetflowtemp', 'boiler.selflowtemp'),
        )),
        'HEIZKURVE' => array(1, 0, 5, 'FELD.HEIZKURVE', array(
            'myuplink' => array(),
            'onecta'   => array(),
            'melcloud' => array(),
            // Die Heizkurve steht in der Einstellung, nicht im Zustand.
            'vaillant' => array('configuration.circuits.0.heatingCurve',
                                'state.circuits.0.heatingCurve'),
            // Bosch fuehrt keine Heizkurvenzahl. Es gibt Auslegungs- und
            // Normaussentemperatur, aus denen sich die Kurve ergibt - aber
            // keinen Wert, der "die Heizkurve" waere. Bewusst leer: ein
            // naheliegender falscher Pfad ist schlimmer als kein Wert.
            'emsesp'   => array(),
        )),
        'RUECKLAUF' => array(1, -20, 100, 'FELD.RUECKLAUF', array(
            'myuplink' => array('#40012', '~ruecklauf|return line|BT3'),
            'onecta'   => array('managementPoints[embeddedId=climateControl].sensoryData.value.leavingWaterTemperature.value'),
            'melcloud' => array('ReturnTemperature'),
            // myVAILLANT gibt keine Ruecklauftemperatur heraus. Bewusst leer -
            // ein naheliegender, aber falscher Pfad waere schlimmer als nichts.
            'vaillant' => array(),
            'emsesp'   => array('boiler.rettemp', 'boiler.hptc0'),
        )),
        'RAUM' => array(1, -20, 60, 'FELD.RAUM', array(
            'myuplink' => array('#40033', '~raumtemp|room temp|BT50'),
            'onecta'   => array('managementPoints[embeddedId=climateControl].sensoryData.value.roomTemperature.value'),
            'melcloud' => array('RoomTemperatureZone1'),
            'vaillant' => array('state.zones.0.currentRoomTemperature'),
            'emsesp'   => array('thermostat.hc.currtemp', 'thermostat.currtemp'),
        )),
        'SOLL' => array(1, -20, 60, 'FELD.SOLL', array(
            'myuplink' => array('#47398', '~raum soll|room setpoint'),
            'onecta'   => array('managementPoints[embeddedId=climateControl].temperatureControl.value.operationModes.heating.setpoints.roomTemperature.value'),
            'melcloud' => array('SetTemperatureZone1'),
            'vaillant' => array('state.zones.0.desiredRoomTemperatureSetpoint',
                                'configuration.zones.0.heating.manualModeSetpointHeating'),
            'emsesp'   => array('thermostat.hc.seltemp', 'thermostat.seltemp'),
        )),
        'WW' => array(1, 0, 100, 'FELD.WW', array(
            'myuplink' => array('#40014', '~warmwasser|hot water|BT7'),
            'onecta'   => array('managementPoints[embeddedId=domesticHotWaterTank].sensoryData.value.tankTemperature.value'),
            'melcloud' => array('TankWaterTemperature'),
            'vaillant' => array('state.dhw.0.currentDhwTemperature',
                                'state.system.cylinderTemperatureSensorTopDHW'),
            // Der Zweig dhw zuerst, die flache Form als Rueckfall: welche
            // von beiden kommt, haengt an der Fassung der Firmware.
            'emsesp'   => array('boiler.dhw.curtemp', 'boiler.curtemp',
                                'boiler.dhw.curtemp2', 'boiler.hptw1'),
        )),
        'WWSOLL' => array(1, 0, 100, 'FELD.WWSOLL', array(
            'myuplink' => array('#47041', '~warmwasser soll|hot water setpoint'),
            'onecta'   => array('managementPoints[embeddedId=domesticHotWaterTank].temperatureControl.value.operationModes.heating.setpoints.domesticHotWaterTemperature.value'),
            'melcloud' => array('SetTankWaterTemperature'),
            'vaillant' => array('configuration.dhw.0.tappingSetpoint'),
            'emsesp'   => array('boiler.dhw.seltemp', 'boiler.dhw.settemp',
                                'boiler.settemp'),
        )),
        'LEISTUNG' => array(1, 0, 30000, 'FELD.LEISTUNG', array(
            'myuplink' => array('#2305', '~leistungsaufnahme|power consumption'),
            'onecta'   => array(),   // Onecta liefert keine Momentanleistung
            'melcloud' => array(),   // MELCloud auch nicht
            // Nur, wenn die Anlage einen Energiemanager meldet. Fehlt der
            // Zweig, bleibt das Feld leer - das ist der Normalfall.
            'vaillant' => array('_currentSystem.primaryHeatGenerator.mpc.currentPower'),
            // hpcurrpower ist die AUFGENOMMENE elektrische Leistung in W -
            // das ist die Groesse, die dieses Feld meint. hppower waere die
            // abgegebene thermische Leistung in kW und damit dieselbe Zahl
            // in einer anderen Bedeutung; sie gehoert nicht hierher.
            'emsesp'   => array('boiler.hpcurrpower'),
        )),
        /* Kleinigkeiten (0.9.36): KOMPRESSOR, WWZWANG und EIN sind in der HTTP-Vorlage analog (Kennung 1) - sie
         * tragen -1 = keine Aussage, und ein Digitaleingang laese -1 als 1. MinVal -1 kommt aus wp_fehlwert(). */
        'KOMPRESSOR' => array(1, 0, 1, 'FELD.KOMPRESSOR', array(
            'myuplink' => array('#44064', '~verdichter|compressor'),
            'onecta'   => array(),
            'melcloud' => array(),
            'vaillant' => array(),
            'emsesp'   => array('boiler.hpcompon'),
        )),
        'WWZWANG' => array(1, 0, 1, 'FELD.WWZWANG', array(
            'myuplink' => array(),
            'onecta'   => array('managementPoints[embeddedId=domesticHotWaterTank].powerfulMode.value'),
            'melcloud' => array('ForcedHotWaterMode'),
            // Ein Text, keine Eins: CYLINDER_BOOST heisst "laeuft gerade".
            // wp_umrechnen reicht Texte unveraendert durch.
            'vaillant' => array('state.dhw.0.currentSpecialFunction'),
            'emsesp'   => array('boiler.dhw.charging', 'boiler.charging'),
        )),
        'EIN' => array(1, 0, 1, 'FELD.EIN', array(
            'myuplink' => array(),
            'onecta'   => array('managementPoints[embeddedId=climateControl].onOffMode.value'),
            'melcloud' => array('Power'),
            // NEU 0.9.39: myVAILLANT meldet "System aus" (state.system.systemOff; am Geraet
            // gelesen 01.11.2026: false). Das "!" kehrt es um, siehe wp_pfad().
            'vaillant' => array('!state.system.systemOff'),
            'emsesp'   => array('boiler.heatingactivated'),
        )),
        /* NEU 0.9.39 (Musterprojekt/BEFUND_WP_BETRIEBSART_2026-11-01.md): die Betriebsart Heizen
         * der ersten Zone als Zahl. Hinten angehaengt, damit die bestehenden Felder ihre
         * Reihenfolge behalten. Der Text wird in wp_betriebsart() ueber eine feste Tabelle zur
         * Zahl (0 aus, 1 manuell, 2 Zeitprogramm); Unbekanntes wird "-" (-1), nie geraten.
         * Gemessen ist nur TIME_CONTROLLED; OFF und MANUAL sind die uebrigen Werte der
         * myVAILLANT-Schnittstelle (abgeleitet, nicht gemessen). */
        'BETRIEBSART' => array(1, 0, 2, 'FELD.BETRIEBSART', array(
            'myuplink' => array(),
            'onecta'   => array(),
            'melcloud' => array(),
            'vaillant' => array('configuration.zones.0.heating.operationModeHeating'),
            'emsesp'   => array(),
        )),
    );
}

/**
 * Abgeleitete Werte - die Anlage liefert sie nicht, sie ergeben sich.
 *
 * Bewusst NICHT in wp_felder(): dort steht, was ein Hersteller herausgibt, und
 * jeder Eintrag traegt seine Kandidatenpfade. Was hier entsteht, hat keinen
 * Pfad und keine Zuordnung - es wird gerechnet.
 *
 * Es gilt dieselbe Linie wie bei der Arbeitszahl: fehlt eine Zutat, entsteht
 * KEIN Wert. Eine Null waere schlimmer als nichts, denn sie stuende in Loxone
 * und saehe richtig aus.
 */
function wp_abgeleitete_felder()
{
    return array(
        // name => array(analog, min, max, Sprachschluessel)
        'SPREIZUNG'  => array(1, -20, 30,   'FELD.SPREIZUNG'),
        'TAKTE'      => array(1,   0, 200,  'FELD.TAKTE'),
        'LAUFZEIT'   => array(1,   0, 1440, 'FELD.LAUFZEIT'),
        'LAUFANTEIL' => array(1,   0, 100,  'FELD.LAUFANTEIL'),
    );
}

/**
 * Spreizung und Verdichtertakt fortschreiben.
 *
 * SPREIZUNG = Vorlauf minus Ruecklauf. Zwei vorhandene Messwerte, eine
 * Subtraktion - und die aussagekraeftigste Zahl ueberhaupt, wenn es um
 * Volumenstrom und Pumpe geht. Liefert die Anlage nur einen der beiden Werte,
 * entsteht nichts (myVAILLANT gibt keinen Ruecklauf heraus).
 *
 * TAKTE, LAUFZEIT und LAUFANTEIL kommen aus den FLANKEN von KOMPRESSOR.
 * Haeufiges Takten ist der teuerste Betriebsfehler einer Waermepumpe und in
 * keiner Hersteller-App zu sehen. Gezaehlt wird seit Mitternacht; der Zaehler
 * kostet keinen einzigen zusaetzlichen Abruf, weil KOMPRESSOR ohnehin gelesen
 * wird.
 *
 * ZWEI EHRLICHE GRENZEN, die auch in der Oberflaeche stehen:
 *
 * 1. Gezaehlt wird im Abruftakt. Ein Verdichterlauf, der kuerzer ist als der
 *    Takt, faellt zwischen zwei Abrufe und wird nicht gesehen. TAKTE ist
 *    deshalb eine UNTERGRENZE, keine genaue Zahl - bei 300 s Takt (Vorgabe)
 *    entgeht alles, was schneller ist. Wer genau zaehlen will, braucht den
 *    Verdichterkontakt an einem Digitaleingang des Miniservers.
 * 2. Nach einem Neustart des LoxBerry oder einer Stoerung fehlen die Flanken
 *    der Ausfallzeit. Der Zaehler laeuft weiter, statt bei null zu beginnen -
 *    aber er behauptet nicht, vollstaendig zu sein.
 *
 * Beides ist der Grund, warum die Werte TAKTE und nicht "Starts" heissen und
 * warum im Reiter Test eine eigene Zeile sagt, wie fein gezaehlt wird.
 */
function wp_abgeleitete_werte($stand, $cfg)
{
    $w = isset($stand['werte']) && is_array($stand['werte']) ? $stand['werte'] : array();

    /* --- Spreizung --- */
    if (isset($w['VORLAUF']) && isset($w['RUECKLAUF'])
        && is_numeric($w['VORLAUF']) && is_numeric($w['RUECKLAUF'])) {
        $stand['werte']['SPREIZUNG'] = round((float) $w['VORLAUF'] - (float) $w['RUECKLAUF'], 1);
    } else {
        unset($stand['werte']['SPREIZUNG']);
    }

    /* --- Verdichtertakt --- */
    if (!isset($w['KOMPRESSOR']) || !is_numeric($w['KOMPRESSOR'])) {
        // Der Hersteller liefert den Verdichterzustand nicht. Dann gibt es
        // keinen Takt zu zaehlen - und es wird auch nichts gesendet.
        foreach (array('TAKTE', 'LAUFZEIT', 'LAUFANTEIL') as $f) {
            unset($stand['werte'][$f]);
        }
        return $stand;
    }

    $jetzt = time();
    $heute = date('Y-m-d', $jetzt);
    $t = isset($stand['takt_zaehler']) && is_array($stand['takt_zaehler'])
        ? $stand['takt_zaehler'] : array();
    $t = array_merge(array(
        'tag'      => $heute,
        'letzter'  => -1,    // -1 = noch nie gesehen, dann zaehlt die erste Flanke nicht
        'starts'   => 0,
        'fertig'   => 0,     // abgeschlossene Laeufe - nur die ergeben eine mittlere Laufzeit
        'summe'    => 0,     // Sekunden der abgeschlossenen Laeufe
        'beginn'   => 0,     // Zeitpunkt des laufenden Laufs, 0 = laeuft nicht
    ), $t);

    if ($t['tag'] !== $heute) {
        /* Tageswechsel. Laeuft der Verdichter gerade, beginnt sein Lauf fuer
         * die neue Zaehlung jetzt - sonst schriebe man ihm die Stunden des
         * Vortages gut. */
        $t = array('tag' => $heute, 'letzter' => (int) $t['letzter'], 'starts' => 0,
                   'fertig' => 0, 'summe' => 0,
                   'beginn' => ((int) $t['letzter'] === 1 ? $jetzt : 0));
    }

    $ist = ((float) $w['KOMPRESSOR']) > 0 ? 1 : 0;
    if ($t['letzter'] === -1) {
        // Erster Abruf ueberhaupt: den Zustand nur merken, keine Flanke werten.
        $t['beginn'] = $ist ? $jetzt : 0;
    } elseif ($ist === 1 && (int) $t['letzter'] === 0) {
        $t['starts'] = (int) $t['starts'] + 1;
        $t['beginn'] = $jetzt;
    } elseif ($ist === 0 && (int) $t['letzter'] === 1) {
        if ((int) $t['beginn'] > 0) {
            $t['summe']  = (int) $t['summe'] + max(0, $jetzt - (int) $t['beginn']);
            $t['fertig'] = (int) $t['fertig'] + 1;
        }
        $t['beginn'] = 0;
    }
    $t['letzter'] = $ist;
    $stand['takt_zaehler'] = $t;

    $stand['werte']['TAKTE'] = (int) $t['starts'];

    /* Mittlere Laufzeit NUR aus abgeschlossenen Laeufen.
     *
     * Der erste Entwurf rechnete den gerade laufenden Lauf mit. Direkt nach
     * einem Anlauf stand dann LAUFZEIT=0 - eine Zahl, die richtig aussieht und
     * das Gegenteil dessen behauptet, was gemeint ist ("die Laeufe sind null
     * Minuten lang" statt "es ist noch nichts zu Ende gemessen"). Gemessen und
     * verworfen am 16.08.2026.
     *
     * Solange kein Lauf zu Ende ist, entsteht deshalb kein Wert. */
    if ((int) $t['fertig'] > 0) {
        $stand['werte']['LAUFZEIT'] = round((int) $t['summe'] / (int) $t['fertig'] / 60, 1);
    } else {
        unset($stand['werte']['LAUFZEIT']);
    }

    /* Beim Laufanteil zaehlt der gerade laufende Lauf dagegen MIT - er ist
     * verstrichene Zeit, und die Frage lautet "wie viel vom Tag lief er",
     * nicht "wie lang war ein Lauf". Ohne ihn faellt der Anteil waehrend jedes
     * Laufs zurueck und springt beim Abschalten nach oben. */
    $summe = (int) $t['summe'];
    if ((int) $t['beginn'] > 0) { $summe += max(0, $jetzt - (int) $t['beginn']); }
    $seit_mitternacht = $jetzt - strtotime($heute . ' 00:00:00');
    if ($seit_mitternacht > 0) {
        $stand['werte']['LAUFANTEIL'] = round(min(100, $summe * 100 / $seit_mitternacht), 1);
    }
    return $stand;
}

/** Kandidatenliste eines Feldes fuer den eingestellten Hersteller, inklusive Nutzer-Zuordnung. */
function wp_kandidaten($feld, $cfg)
{
    $f = wp_felder();
    if (!isset($f[$feld])) { return array(); }
    $eigen = wp_zuordnung_lesen($cfg['zuordnung']);
    if (isset($eigen[$feld]) && $eigen[$feld] !== '') {
        // Eine eigene Zuordnung ersetzt die Kandidaten, sie ergaenzt sie nicht.
        // Sonst greift bei einem Tippfehler still wieder der Vorgabepfad, und
        // der Nutzer sucht den Fehler an der falschen Stelle.
        return array($eigen[$feld]);
    }
    $k = $f[$feld][4];
    return isset($k[$cfg['hersteller']]) ? $k[$cfg['hersteller']] : array();
}

/** Die Textzuordnung "FELD=pfad" je Zeile einlesen. */
function wp_zuordnung_lesen($text)
{
    $out = array();
    foreach (preg_split('/\r?\n/', (string) $text) as $z) {
        $z = trim($z);
        if ($z === '' || $z[0] === '#') { continue; }
        if (strpos($z, '=') === false) { continue; }
        list($n, $p) = explode('=', $z, 2);
        $n = strtoupper(trim($n));
        $p = trim($p);
        if ($n !== '' && $p !== '') { $out[$n] = $p; }
    }
    return $out;
}

/**
 * Die drei Digitalfelder EIN, KOMPRESSOR und WWZWANG je Hersteller fest auf 1/0
 * abbilden (Bauliste C13, waermepumpe_agenten/mqtt Befund 7).
 *
 * Bis 0.9.26 ging der Rohtext durch: Onecta liefert onOffMode und powerfulMode
 * als "on"/"off", myVAILLANT die Sonderfunktion als Text (CYLINDER_BOOST). Die
 * Vorlage legt diese Felder als digitale Eingaenge mit \v an - in "on" findet
 * \v keine Zahl, "Geraet eingeschaltet" wurde ueber HTTP nie 1.
 *
 * Zahlen (auch die Wahrheitswerte, die wp_pfad() zu 1/0 macht) bleiben bei
 * der bisherigen Lesart: groesser 0 ist 1. Texte nur nach der festen Tabelle;
 * was dort nicht steht, wird "-" (keine Aussage, Entscheidung Nr. 5) - nie
 * geraten. Die Tabelle nennt nur Werte, die das Plugin selbst schreibt
 * (Onecta on/off) oder die die Feldtabelle ausdruecklich nennt (CYLINDER_BOOST).
 *
 * NEU 0.9.39: REGULAR ist bei myVAILLANT 0 - Warmwasser ohne Sonderfunktion, am Geraet
 * gelesen am 01.11.2026 (state.dhw.0.currentSpecialFunction). Bis 0.9.38 stand WWZWANG
 * bei Vaillant im Normalbetrieb deshalb immer auf "-" (-1).
 */
function wp_digital($wert, $hersteller)
{
    if (is_int($wert) || is_float($wert)) {
        return ((float) $wert) > 0 ? 1 : 0;
    }
    $t = strtoupper(trim((string) $wert));
    $tabelle = array(
        'onecta'   => array('ON' => 1, 'OFF' => 0),
        'emsesp'   => array('ON' => 1, 'OFF' => 0, 'TRUE' => 1, 'FALSE' => 0),
        'melcloud' => array('TRUE' => 1, 'FALSE' => 0),
        'vaillant' => array('CYLINDER_BOOST' => 1, 'NONE' => 0, 'REGULAR' => 0),
        'myuplink' => array(),
    );
    $h = isset($tabelle[$hersteller]) ? $tabelle[$hersteller] : array();
    return isset($h[$t]) ? $h[$t] : '-';
}

/**
 * Die Betriebsart Heizen (NEU 0.9.39) je Hersteller fest auf eine Zahl abbilden:
 * 0 = aus, 1 = manuell, 2 = Zeitprogramm. Alle Werte dieser Linie sind Zahlen
 * (wp_mqtt_namen()); was nicht in der Tabelle steht, wird "-" (keine Aussage,
 * Entscheidung Nr. 5) - nie geraten. Bisher liefert nur myVAILLANT das Feld.
 */
function wp_betriebsart($wert, $hersteller)
{
    $t = strtoupper(trim((string) $wert));
    $tabelle = array(
        'vaillant' => array('OFF' => 0, 'MANUAL' => 1, 'TIME_CONTROLLED' => 2),
    );
    $h = isset($tabelle[$hersteller]) ? $tabelle[$hersteller] : array();
    return isset($h[$t]) ? $h[$t] : '-';
}

/**
 * Rohdaten in die Felder uebersetzen.
 * Rueckgabe: array('werte' => array(FELD=>Wert), 'wege' => array(FELD=>Pfad|''))
 */
function wp_umrechnen($roh, $cfg)
{
    $werte = array();
    $wege = array();
    $digital = array('EIN' => 1, 'KOMPRESSOR' => 1, 'WWZWANG' => 1);
    foreach (wp_felder() as $name => $d) {
        $treffer = null;
        $weg = '';
        foreach (wp_kandidaten($name, $cfg) as $k) {
            $v = wp_pfad($roh, $k);
            if ($v !== null && $v !== '') { $treffer = $v; $weg = $k; break; }
        }
        if ($treffer !== null) {
            $werte[$name] = is_numeric($treffer) ? round((float) $treffer, 2) : $treffer;
            if (isset($digital[$name])) { $werte[$name] = wp_digital($werte[$name], $cfg['hersteller']); }
            if ($name === 'BETRIEBSART') { $werte[$name] = wp_betriebsart($werte[$name], $cfg['hersteller']); }
        }
        $wege[$name] = $weg;
    }
    return array('werte' => $werte, 'wege' => $wege);
}

/* ==================================================================
 * Zwischenstand
 * ================================================================== */

function wp_stand_datei() { return wp_datadir() . '/stand.json'; }

/** Gelesen wird ohne meld_merker_lesen(): das schreibt zurueck, und der Endpunkt darf nichts schreiben. */
function wp_stand()
{
    clearstatcache();
    $d = null;
    foreach (array(meld_merker_ersatz(wp_stand_datei()), wp_stand_datei()) as $f) {
        if (!is_array($d) && is_file($f)) { $d = json_decode((string) @file_get_contents($f), true); }
    }
    if (!is_array($d)) { $d = array(); }
    return array_merge(array(
        'zeit' => 0, 'ok' => 0, 'werte' => array(), 'wege' => array(),
        'roh' => null, 'fehler' => '', 'geraete' => array(),
        'stufe_gesetzt' => 0, 'stufe_zeit' => 0, 'stufe_quittiert' => '',
        // Verdichtertakt: Tag, letzter Zustand, Starts, Laufsekunden, laufender Lauf
        'takt_zaehler' => array(),
        // Stoerungen in Folge, letzter Grund und wann
        'fehler_folge' => 0, 'fehler_letzt' => '', 'fehler_zeit' => 0,
        // Seit wann die Folge laeuft (NEU 0.9.20) - die Pruefzeile rechnete
        // die Dauer bis 0.9.19 als Folge mal Takt, und das ist keine Messung.
        'fehler_seit' => 0,
        // Hersteller des letzten Versuchs; letzter Versuch mit unvollstaendiger Einrichtung
        'hersteller' => '', 'offen_zeit' => 0,
        // Wirksamkeitsnachweis: Ringspeicher der SG-Ready-Wechsel
        'sg_verlauf' => array(),
    ), $d);
}

/** Laesst sich der Datenordner nicht beschreiben, fuehrt der Ersatz von meld_merker_schreiben(), ohne die Rohantwort des Herstellers. */
function wp_stand_write($s)
{
    $f = wp_stand_datei();
    if (wp_json_schreiben($f, $s)) {
        if (is_file(meld_merker_ersatz($f))) { @unlink(meld_merker_ersatz($f)); }
        return true;
    }
    $s['roh'] = null;
    $js = json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return $js !== false && meld_merker_schreiben($f, $js, 0600) !== '';
}

/* ==================================================================
 * myUplink
 *
 * OAuth2 mit client_credentials - deshalb braucht dieses Plugin keine
 * Rueckleitung ueber den Browser: Kennung und Geheimnis aus
 * dev.myuplink.com/apps genuegen. Das ist der bequemste der drei Wege.
 * ================================================================== */

function wp_mu_token()
{
    $g = wp_geheim();
    if ($g['client_id'] === '' || $g['client_secret'] === '') { return ''; }

    $f = wp_tmpdir() . '/token_myuplink.json';
    $t = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    if (is_array($t) && isset($t['token'], $t['bis']) && $t['bis'] > time() + 60) { return $t['token']; }

    $info = wp_hersteller_info('myuplink');
    $a = wp_http('POST', $info['token_url'],
        array('Content-Type: application/x-www-form-urlencoded'),
        http_build_query(array(
            'grant_type'    => 'client_credentials',
            'client_id'     => $g['client_id'],
            'client_secret' => $g['client_secret'],
            'scope'         => 'READSYSTEM WRITESYSTEM offline_access',
        )), 20);
    $d = wp_json($a);
    if ($a['code'] !== 200 || !isset($d['access_token'])) {
        /* Der Einmal-Schluessel traegt den Grund (Regeln/05, "Ein
         * Einmal-Schluessel im Protokoll muss den Grund tragen"): ein neuer
         * HTTP-Code kommt sofort ins Protokoll, nicht erst nach einer Stunde.
         * Dasselbe an den fuenf gleichartigen Stellen dieser Datei. */
        if ((int) $a['code'] === 400 || (int) $a['code'] === 401) {
            wp_anmeldung_abgewiesen('MYUPLINK_HTTP_' . (int) $a['code']);   // Nr. 36 b: Ansageanlass
        }
        wp_log('myUplink: Token abgelehnt (HTTP ' . $a['code'] . ')', 'mu_token_' . (int) $a['code']);
        return '';
    }
    $gueltig = isset($d['expires_in']) ? (int) $d['expires_in'] : 3600;
    // Ueber wp_json_schreiben(): temp + rename, sonst kann der Minutencron
    // waehrend eines Lesezugriffs eine halbe Datei hinterlassen - und ein
    // json_decode, das dabei scheitert, verwirft die noch gueltige Marke.
    wp_json_schreiben($f, array('token' => $d['access_token'], 'bis' => time() + $gueltig));
    @chmod($f, 0600);
    return (string) $d['access_token'];
}

function wp_mu_kopf()
{
    $t = wp_mu_token();
    return $t === '' ? null : array('Authorization: Bearer ' . $t);
}

function wp_mu_geraete()
{
    $k = wp_mu_kopf();
    if ($k === null) { return array(); }
    $info = wp_hersteller_info('myuplink');
    $a = wp_http('GET', $info['basis'] . '/v2/systems/me', $k, null, 20);
    $d = wp_json($a);
    $out = array();
    if (isset($d['systems']) && is_array($d['systems'])) {
        foreach ($d['systems'] as $sys) {
            $sid = isset($sys['systemId']) ? (string) $sys['systemId'] : '';
            if (!isset($sys['devices']) || !is_array($sys['devices'])) { continue; }
            foreach ($sys['devices'] as $dev) {
                $out[] = array(
                    'id'     => isset($dev['id']) ? (string) $dev['id'] : '',
                    'name'   => isset($sys['name']) ? (string) $sys['name'] : 'myUplink',
                    'system' => $sid,
                );
            }
        }
    }
    return $out;
}

function wp_mu_lesen($cfg)
{
    $k = wp_mu_kopf();
    if ($k === null) { return array('ok' => 0, 'fehler' => 'KEIN_TOKEN', 'roh' => null); }
    if ($cfg['geraet'] === '') { return array('ok' => 0, 'fehler' => 'KEIN_GERAET', 'roh' => null); }
    $info = wp_hersteller_info('myuplink');
    $a = wp_http('GET', $info['basis'] . '/v2/devices/' . rawurlencode($cfg['geraet']) . '/points', $k, null, 25);
    $d = wp_json($a);
    if ($a['code'] !== 200 || !is_array($d)) {
        return array('ok' => 0, 'fehler' => 'HTTP_' . $a['code'], 'roh' => null);
    }
    return array('ok' => 1, 'fehler' => '', 'roh' => $d);
}

/**
 * SG Ready bei Nibe - der einzige echte Fall.
 *
 * 3032 schaltet die Bedienung ueber die Schnittstelle frei und muss auf 1
 * stehen, 6008 traegt den Zustand: 0 Sperre, 1 normal, 2 guenstiger Strom,
 * 3 Ueberschuss. Das entspricht den vier SG-Ready-Zustaenden eins zu eins.
 *
 * ACHTUNG: Diese beiden Nummern sind als Modbus-Register belegt. Bei den
 * S-Serien traegt ein Punkt in myUplink dieselbe Nummer als parameterId -
 * das Plugin PRUEFT das aber, statt es anzunehmen: wp_mu_sg_moeglich() sieht
 * in der Punkteliste nach, ob es beide gibt. Fehlen sie, sagt der Reiter Test
 * das ausdruecklich, und geschaltet wird nicht.
 */
function wp_mu_sg_register()
{
    return array('frei' => '3032', 'zustand' => '6008');
}

function wp_mu_sg_moeglich($roh)
{
    if (!is_array($roh)) { return false; }
    $r = wp_mu_sg_register();
    $gefunden = array();
    foreach ($roh as $pkt) {
        if (is_array($pkt) && isset($pkt['parameterId'])) { $gefunden[(string) $pkt['parameterId']] = 1; }
    }
    return isset($gefunden[$r['frei']]) && isset($gefunden[$r['zustand']]);
}

function wp_mu_schreiben($cfg, $stufe)
{
    // Probemodus: nicht schreiben, nur melden. Siehe wp_probe().
    if (wp_probe()) { return array(1, 'PROBE'); }
    $k = wp_mu_kopf();
    if ($k === null) { return array(0, 'KEIN_TOKEN'); }
    $r = wp_mu_sg_register();
    // SG-Ready-Zustand 1..4  ->  Register 6008 mit 0..3
    $wert = max(0, min(3, (int) $stufe - 1));
    $k[] = 'Content-Type: application/json';
    $info = wp_hersteller_info('myuplink');
    $a = wp_http('PATCH', $info['basis'] . '/v2/devices/' . rawurlencode($cfg['geraet']) . '/points', $k,
        json_encode(array($r['frei'] => 1, $r['zustand'] => $wert)), 25);
    if ($a['code'] >= 200 && $a['code'] < 300) { return array(1, ''); }
    // 403 heisst hier fast immer: kein myUplink-Abo. Das ist eine eigene
    // Meldung wert, sonst sucht der Nutzer den Fehler bei seinen Zugangsdaten.
    return array(0, $a['code'] === 403 ? 'KEIN_ABO' : 'HTTP_' . $a['code']);
}

/* ==================================================================
 * Daikin Onecta
 *
 * OAuth2 mit Autorisierungscode - eine Rueckleitung ueber den Browser ist
 * unvermeidlich. Das Plugin bietet beide Wege an: die Rueckleitung direkt
 * auf den LoxBerry, und - falls das Portal eine unverschluesselte Adresse
 * nicht annimmt - das Einfuegen des Codes von Hand.
 * ================================================================== */

function wp_oc_token()
{
    $g = wp_geheim();
    if ($g['client_id'] === '' || $g['client_secret'] === '') { return ''; }

    $f = wp_tmpdir() . '/token_onecta.json';
    $t = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    if (is_array($t) && isset($t['token'], $t['bis']) && $t['bis'] > time() + 60) { return $t['token']; }
    if ($g['refresh_token'] === '') { return ''; }

    /* Nur einer erneuert gleichzeitig.
     *
     * Daikin gibt bei jedem Erneuern ein NEUES Erneuerungsmerkmal aus und
     * entwertet das alte. Erneuern zwei Laeufe gleichzeitig - der Cron und
     * die Selbstpruefung in der Oberflaeche, die beim Oeffnen der Seite
     * ebenfalls einen Zugang braucht -, dann gewinnt einer, und der andere
     * schreibt hinterher ein bereits entwertetes Merkmal in die Datei. Das
     * Ergebnis ist eine dauerhaft tote Anbindung, die sich nur durch eine
     * neue Anmeldung im Browser wiederbeleben laesst. Deshalb die Sperre.
     */
    $sperrdatei = wp_tmpdir() . '/token_onecta.lock';
    $sp = @fopen($sperrdatei, 'c');
    if ($sp !== false) {
        if (!flock($sp, LOCK_EX)) { fclose($sp); $sp = false; }
    }
    if ($sp !== false) {
        // Waehrend des Wartens hat der andere Lauf vermutlich schon erneuert.
        clearstatcache(true, $f);
        $t = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
        if (is_array($t) && isset($t['token'], $t['bis']) && $t['bis'] > time() + 60) {
            flock($sp, LOCK_UN);
            fclose($sp);
            return $t['token'];
        }
        $g = wp_geheim();   // koennte inzwischen ein neues Merkmal tragen
    }

    $info = wp_hersteller_info('onecta');
    $a = wp_http('POST', $info['token_url'],
        array('Content-Type: application/x-www-form-urlencoded'),
        http_build_query(array(
            'grant_type'    => 'refresh_token',
            'refresh_token' => $g['refresh_token'],
            'client_id'     => $g['client_id'],
            'client_secret' => $g['client_secret'],
        )), 20);
    $d = wp_json($a);
    if ($a['code'] !== 200 || !isset($d['access_token'])) {
        // 400 heisst hier fast immer: das Erneuerungsmerkmal ist abgelaufen
        // oder wurde zurueckgezogen. Dagegen hilft kein Wiederholen - es
        // braucht die einmalige Anmeldung im Browser noch einmal. Das wird
        // eigens vermerkt, damit die Selbstpruefung nicht auf die
        // Zugangsdaten zeigt, an denen nichts falsch ist.
        if ($a['code'] === 400 || $a['code'] === 401) {
            wp_anmeldung_abgewiesen('ONECTA_HTTP_' . (int) $a['code']);     // Nr. 36 b: Ansageanlass
            @file_put_contents(wp_tmpdir() . '/onecta_abgelaufen.stamp', (string) time());
        }
        wp_log('Onecta: Erneuern des Zugangs abgelehnt (HTTP ' . $a['code'] . ')', 'oc_token_' . (int) $a['code']);
        if ($sp !== false) { flock($sp, LOCK_UN); fclose($sp); }
        return '';
    }
    @unlink(wp_tmpdir() . '/onecta_abgelaufen.stamp');

    // Das neue Erneuerungsmerkmal MUSS ankommen. Daikin hat das alte in
    // diesem Augenblick bereits entwertet - geht das Schreiben schief, ist
    // die Anbindung beim naechsten Lauf tot, und zwar lautlos. Deshalb wird
    // der Rueckgabewert geprueft und der Fehler ohne Bremse protokolliert.
    if (isset($d['refresh_token']) && $d['refresh_token'] !== '') {
        $g['refresh_token'] = (string) $d['refresh_token'];
        if (!wp_geheim_write($g)) {
            wp_log('SCHWERWIEGEND - Onecta: das neue Erneuerungsmerkmal konnte nicht '
                 . 'gespeichert werden. Das alte ist bereits entwertet. Nach Ablauf des '
                 . 'Zugangs ist eine neue Anmeldung im Browser noetig. Schreibrechte auf '
                 . wp_paths()['geheim'] . ' pruefen.');
        }
    }
    $gueltig = isset($d['expires_in']) ? (int) $d['expires_in'] : 3600;
    // Ueber wp_json_schreiben(): temp + rename, sonst kann der Minutencron
    // waehrend eines Lesezugriffs eine halbe Datei hinterlassen - und ein
    // json_decode, das dabei scheitert, verwirft die noch gueltige Marke.
    wp_json_schreiben($f, array('token' => $d['access_token'], 'bis' => time() + $gueltig));
    @chmod($f, 0600);
    if ($sp !== false) { flock($sp, LOCK_UN); fclose($sp); }
    return (string) $d['access_token'];
}

/** Ist die Onecta-Anmeldung abgelaufen (statt nur momentan gestoert)? */
function wp_oc_abgelaufen()
{
    return is_file(wp_tmpdir() . '/onecta_abgelaufen.stamp');
}

/** Aus dem einmaligen Code das dauerhafte Erneuerungsmerkmal holen. */
function wp_oc_code_einloesen($code)
{
    $g = wp_geheim();
    if ($g['client_id'] === '' || $g['client_secret'] === '' || $g['redirect_uri'] === '') {
        return array(0, 'UNVOLLSTAENDIG');
    }
    $info = wp_hersteller_info('onecta');
    $a = wp_http('POST', $info['token_url'],
        array('Content-Type: application/x-www-form-urlencoded'),
        http_build_query(array(
            'grant_type'    => 'authorization_code',
            'code'          => $code,
            'redirect_uri'  => $g['redirect_uri'],
            'client_id'     => $g['client_id'],
            'client_secret' => $g['client_secret'],
        )), 20);
    $d = wp_json($a);
    if ($a['code'] !== 200 || !isset($d['refresh_token'])) {
        return array(0, 'HTTP_' . $a['code']);
    }
    $g['refresh_token'] = (string) $d['refresh_token'];
    /* Erfolg nur, wenn das Erneuerungsmerkmal wirklich auf der Karte steht
     * (Bauliste C8, waermepumpe_agenten/code Befund 7): bis 0.9.26 kam hier
     * array(1, '') auch bei schreibgeschuetztem Konfigordner, die Oberflaeche
     * zeigte "Anmeldung abgeschlossen", und der Einmal-Code war verbraucht.
     * wp_json_schreiben() vergleicht die geschriebene Laenge. */
    if (!wp_geheim_write($g)) {
        wp_log('SCHWERWIEGEND - Onecta: das Erneuerungsmerkmal aus der Anmeldung konnte nicht '
             . 'gespeichert werden. Die Anmeldung ist NICHT abgeschlossen. Schreibrechte auf '
             . wp_paths()['geheim'] . ' pruefen und die Anmeldung im Browser wiederholen.');
        return array(0, 'ERNEUERUNG_NICHT_GESPEICHERT');
    }
    if (isset($d['access_token'])) {
        $gueltig = isset($d['expires_in']) ? (int) $d['expires_in'] : 3600;
        $f = wp_tmpdir() . '/token_onecta.json';
        // Ueber wp_json_schreiben(): temp + rename, sonst kann der Minutencron
    // waehrend eines Lesezugriffs eine halbe Datei hinterlassen - und ein
    // json_decode, das dabei scheitert, verwirft die noch gueltige Marke.
    wp_json_schreiben($f, array('token' => $d['access_token'], 'bis' => time() + $gueltig));
        @chmod($f, 0600);
    }
    return array(1, '');
}

function wp_oc_anmeldeadresse()
{
    $g = wp_geheim();
    $info = wp_hersteller_info('onecta');
    return $info['auth_url'] . '?' . http_build_query(array(
        'response_type' => 'code',
        'client_id'     => $g['client_id'],
        'redirect_uri'  => $g['redirect_uri'],
        'scope'         => 'openid onecta:basic.integration',
        'state'         => substr(md5((string) $g['client_id'] . wp_paths()['plugin']), 0, 16),
    ));
}

function wp_oc_geraete()
{
    $t = wp_oc_token();
    if ($t === '') { return array(); }
    if (!wp_budget_frei('onecta')) { return array(); }
    $info = wp_hersteller_info('onecta');
    $a = wp_http('GET', $info['basis'] . '/v1/gateway-devices', array('Authorization: Bearer ' . $t), null, 25);
    wp_budget_buchen('onecta');
    /* Der Statuscode entscheidet, nicht das blosse Ankommen von Bytes.
     * wp_oc_lesen() macht das richtig vor; hier fehlte es. Gemessen: auf eine
     * Fehler-LISTE wie [{"code":401,"message":"no"}] entstand eine Geisterzeile
     * {"id":"","name":"Daikin"} in der Geraeteliste - ein Geraet, das es nicht
     * gibt, sieht dort aus wie eines, das es gibt. */
    if ((int) $a['code'] !== 200) { return array(); }
    $d = wp_json($a);
    if (!is_array($d)) { return array(); }
    $out = array();
    foreach ($d as $dev) {
        if (!is_array($dev)) { continue; }
        // Ein Eintrag ohne Kennung ist keiner - er waere in jeder Auswahl ein
        // leerer Posten, den man anklicken kann.
        if (!isset($dev['id']) || (string) $dev['id'] === '') { continue; }
        $out[] = array(
            'id'     => isset($dev['id']) ? (string) $dev['id'] : '',
            'name'   => isset($dev['deviceModel']) ? (string) $dev['deviceModel'] : 'Daikin',
            'system' => '',
        );
    }
    return $out;
}

function wp_oc_lesen($cfg)
{
    $t = wp_oc_token();
    if ($t === '') { return array('ok' => 0, 'fehler' => 'KEIN_TOKEN', 'roh' => null); }
    if ($cfg['geraet'] === '') { return array('ok' => 0, 'fehler' => 'KEIN_GERAET', 'roh' => null); }
    if (!wp_budget_frei('onecta')) {
        return array('ok' => 0, 'fehler' => 'BUDGET_LEER', 'roh' => null);
    }
    $info = wp_hersteller_info('onecta');
    $a = wp_http('GET', $info['basis'] . '/v1/gateway-devices/' . rawurlencode($cfg['geraet']),
        array('Authorization: Bearer ' . $t), null, 25);
    wp_budget_buchen('onecta');
    $d = wp_json($a);
    if ($a['code'] === 429) { return array('ok' => 0, 'fehler' => 'BUDGET_LEER', 'roh' => null); }
    if ($a['code'] !== 200 || !is_array($d)) {
        return array('ok' => 0, 'fehler' => 'HTTP_' . $a['code'], 'roh' => null);
    }
    return array('ok' => 1, 'fehler' => '', 'roh' => $d);
}

/** Ein Merkmal setzen. $pfad ist optional (verschachtelte Merkmale wie temperatureControl). */
function wp_oc_setzen($cfg, $punkt, $merkmal, $wert, $pfad = '')
{
    // Probemodus: nicht schreiben, nur melden. Siehe wp_probe().
    if (wp_probe()) { return array(1, 'PROBE'); }
    $t = wp_oc_token();
    if ($t === '') { return array(0, 'KEIN_TOKEN'); }
    if (!wp_budget_frei('onecta')) { return array(0, 'BUDGET_LEER'); }
    $info = wp_hersteller_info('onecta');
    $koerper = array('value' => $wert);
    if ($pfad !== '') { $koerper['path'] = $pfad; }
    $a = wp_http('PATCH',
        $info['basis'] . '/v1/gateway-devices/' . rawurlencode($cfg['geraet'])
        . '/management-points/' . rawurlencode($punkt) . '/characteristics/' . rawurlencode($merkmal),
        array('Authorization: Bearer ' . $t, 'Content-Type: application/json'),
        json_encode($koerper), 25);
    wp_budget_buchen('onecta');
    if ($a['code'] >= 200 && $a['code'] < 300) { return array(1, ''); }
    return array(0, $a['code'] === 429 ? 'BUDGET_LEER' : 'HTTP_' . $a['code']);
}

/* ==================================================================
 * MELCloud
 *
 * Inoffiziell. Anmeldung mit E-Mail und Passwort gegen einen ContextKey,
 * der als Kopfzeile X-MitsContextKey mitgeht. Der Schluessel wird
 * zwischengespeichert - eine Anmeldung je Abruf waere die doppelte Last auf
 * einem Dienst, der ohnehin Grenzen zieht.
 * ================================================================== */

function wp_ml_schluessel($erzwingen = false)
{
    $f = wp_tmpdir() . '/token_melcloud.json';
    if (!$erzwingen) {
        $t = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
        if (is_array($t) && isset($t['key'], $t['bis']) && $t['bis'] > time()) { return (string) $t['key']; }
    }
    $g = wp_geheim();
    if ($g['benutzer'] === '' || $g['passwort'] === '') { return ''; }

    $info = wp_hersteller_info('melcloud');
    $a = wp_http('POST', $info['basis'] . '/Login/ClientLogin',
        array('Content-Type: application/json; charset=UTF-8'),
        json_encode(array(
            'Email' => $g['benutzer'], 'Password' => $g['passwort'],
            'Language' => 4, 'AppVersion' => '1.19.1.1',
            'Persist' => true, 'CaptchaResponse' => null,
        )), 25);
    $d = wp_json($a);
    if (!is_array($d) || !isset($d['LoginData']['ContextKey'])) {
        // ErrorId 1 heisst: Zugangsdaten falsch. Das gehoert eigens gemeldet.
        $grund = (isset($d['ErrorId']) && (int) $d['ErrorId'] === 1) ? 'Zugangsdaten abgelehnt' : 'HTTP ' . $a['code'];
        if (isset($d['ErrorId']) && (int) $d['ErrorId'] === 1) {
            wp_anmeldung_abgewiesen('MELCLOUD_ZUGANGSDATEN');                 // Nr. 36 b: Ansageanlass
        }
        wp_log('MELCloud: Anmeldung fehlgeschlagen (' . $grund . ')',
               'ml_login_' . preg_replace('/[^A-Z0-9_]/', '', strtoupper($grund)));
        return '';
    }
    $key = (string) $d['LoginData']['ContextKey'];
    wp_json_schreiben($f, array('key' => $key, 'bis' => time() + 12 * 3600));
    @chmod($f, 0600);
    return $key;
}

function wp_ml_kopf($key)
{
    return array('X-MitsContextKey: ' . $key, 'X-Requested-With: XMLHttpRequest');
}

function wp_ml_geraete()
{
    $key = wp_ml_schluessel();
    if ($key === '') { return array(); }
    $info = wp_hersteller_info('melcloud');
    $a = wp_http('GET', $info['basis'] . '/User/ListDevices', wp_ml_kopf($key), null, 25);
    $d = wp_json($a);
    if (!is_array($d)) { return array(); }
    $out = array();
    // ListDevices liefert Gebaeude, darin Etagen/Bereiche, darin Geraete. Die
    // Verschachtelung schwankt je Konto - deshalb wird rekursiv nach allem
    // gesucht, was eine DeviceID traegt.
    $sammeln = function ($knoten, $gebaeude) use (&$sammeln, &$out) {
        if (!is_array($knoten)) { return; }
        if (isset($knoten['DeviceID'])) {
            $out[] = array(
                'id'     => (string) $knoten['DeviceID'],
                'name'   => isset($knoten['DeviceName']) ? (string) $knoten['DeviceName'] : 'MELCloud',
                'system' => (string) $gebaeude,
                'typ'    => isset($knoten['Device']['DeviceType']) ? (int) $knoten['Device']['DeviceType'] : -1,
            );
            return;
        }
        $g = isset($knoten['ID']) && isset($knoten['Structure']) ? $knoten['ID'] : $gebaeude;
        foreach ($knoten as $k => $v) { if (is_array($v)) { $sammeln($v, $g); } }
    };
    $sammeln($d, '');
    return $out;
}

function wp_ml_lesen($cfg)
{
    $key = wp_ml_schluessel();
    if ($key === '') { return array('ok' => 0, 'fehler' => 'KEIN_TOKEN', 'roh' => null); }
    if ($cfg['geraet'] === '') { return array('ok' => 0, 'fehler' => 'KEIN_GERAET', 'roh' => null); }
    $info = wp_hersteller_info('melcloud');
    $a = wp_http('GET', $info['basis'] . '/Device/Get?id=' . rawurlencode($cfg['geraet'])
        . '&buildingID=' . rawurlencode($cfg['gebaeude']), wp_ml_kopf($key), null, 25);
    if ($a['code'] === 401) {
        // Schluessel abgelaufen - einmal neu anmelden, dann aufgeben.
        $key = wp_ml_schluessel(true);
        if ($key === '') { return array('ok' => 0, 'fehler' => 'KEIN_TOKEN', 'roh' => null); }
        $a = wp_http('GET', $info['basis'] . '/Device/Get?id=' . rawurlencode($cfg['geraet'])
            . '&buildingID=' . rawurlencode($cfg['gebaeude']), wp_ml_kopf($key), null, 25);
    }
    $d = wp_json($a);
    if ($a['code'] !== 200 || !is_array($d)) {
        return array('ok' => 0, 'fehler' => 'HTTP_' . $a['code'], 'roh' => null);
    }
    return array('ok' => 1, 'fehler' => '', 'roh' => $d);
}

/**
 * EffectiveFlags - die Bitmaske, die MELCloud sagt, WELCHE der mitgesendeten
 * Felder es uebernehmen soll. Ohne das passende Bit wird ein Feld
 * stillschweigend ignoriert.
 *
 * Hier stehen nur Werte, die aus einer laufenden Anbindung belegt sind. Fuer
 * ProhibitZone1 und ProhibitHotWater - die einer Sperre am naechsten kaemen -
 * ist das Bit NICHT belegt, deshalb werden sie hier nur gelesen und nie
 * geschrieben. Ein geratenes Bit waere ein Schreibbefehl, von dem niemand
 * weiss, was er trifft.
 */
function wp_ml_flags()
{
    return array(
        'Power'                => 1,
        'OperationMode'        => 8,
        'ForcedHotWaterMode'   => 65536,
        'SetTemperatureZone1'  => 8589934592,
        'SetTankWaterTemperature' => 281474976710688,
    );
}

/**
 * MELCloud-Geraetetypen. Nur der Luft/Wasser-Typ wird bedient.
 *
 * WARUM NICHT EINFACH DEN TYP DURCHREICHEN: Der Endpunkt /Device/SetAtw ist
 * fuer Luft/Wasser gebaut. Eine Klimaanlage (Typ 0) verlangt /Device/SetAta
 * mit voellig anderen Feldern UND anderen EffectiveFlags-Bits. Diese Bits
 * sind hier nicht belegt, und ein geratenes Bit ist ein Schreibbefehl, von
 * dem niemand weiss, was er trifft. Deshalb wird abgewiesen statt geraten.
 */
function wp_ml_typen()
{
    return array(0 => 'Luft/Luft (Klimageraet)', 1 => 'Luft/Wasser (Ecodan)',
                 3 => 'Lueftung (Lossnay)');
}

function wp_ml_setzen($cfg, $felder)
{
    // Probemodus: nicht schreiben, nur melden. Siehe wp_probe().
    if (wp_probe()) { return array(1, 'PROBE'); }
    // Typ -1 heisst: noch nicht gesucht. Dann wird Luft/Wasser angenommen,
    // denn das ist der Fall, fuer den dieses Plugin gebaut ist - und der
    // Reiter Test sagt ausdruecklich, dass es eine Annahme ist.
    $typ = (int) $cfg['geraetetyp'];
    if ($typ !== 1 && $typ !== -1) {
        return array(0, 'GERAETETYP_' . $typ);
    }
    $key = wp_ml_schluessel();
    if ($key === '') { return array(0, 'KEIN_TOKEN'); }
    $flags = wp_ml_flags();
    $maske = 0;
    foreach (array_keys($felder) as $f) {
        if (!isset($flags[$f])) { return array(0, 'UNBEKANNTES_FELD_' . $f); }
        $maske |= $flags[$f];
    }
    $koerper = array_merge($felder, array(
        'EffectiveFlags'    => $maske,
        'DeviceID'          => (int) $cfg['geraet'],
        'DeviceType'        => 1,          // 1 = Luft/Wasser (Ecodan)
        'HasPendingCommand' => true,
        'Offline'           => false,
    ));
    $info = wp_hersteller_info('melcloud');
    $kopf = wp_ml_kopf($key);
    $kopf[] = 'Content-Type: application/json; charset=UTF-8';
    $a = wp_http('POST', $info['basis'] . '/Device/SetAtw', $kopf, json_encode($koerper), 25);
    if ($a['code'] >= 200 && $a['code'] < 300) { return array(1, ''); }
    return array(0, 'HTTP_' . $a['code']);
}

/* ==================================================================
 * myVAILLANT
 *
 * Die Schnittstelle hinter der myVAILLANT-App ist nicht veroeffentlicht.
 * Alles hier ist der Python-Bibliothek myPyllant entnommen
 * (github.com/signalkraft/myPyllant, MIT) - Anmeldefluss, Adressen,
 * Kopfzeilen und Feldnamen. Nichts davon ist geraten; wo etwas geraten
 * waere, steht es nicht drin.
 *
 * Die Anmeldung ist ein OpenID-Connect-Fluss mit PKCE gegen einen
 * Keycloak, aber ohne Browser - deshalb in drei Schritten:
 *
 *   1. GET  .../protocol/openid-connect/auth?...     liefert die
 *      Anmeldeseite als HTML. Darin steht die Adresse des Formulars.
 *   2. POST auf genau diese Adresse mit Benutzer und Passwort. Die
 *      Antwort ist eine Umleitung, in deren Adresse der Code steht.
 *   3. POST .../protocol/openid-connect/token mit Code und Pruefwort.
 *
 * ZWEI DINGE, DIE DABEI LEICHT SCHIEFGEHEN und deshalb hier stehen:
 *
 *   Kekse.  Schritt 1 setzt Sitzungskekse, und Schritt 2 gelingt nur mit
 *   ihnen. Ohne Keksglas antwortet der Keycloak mit einer neuen
 *   Anmeldeseite statt mit einer Umleitung - was von aussen wie ein
 *   falsches Passwort aussieht. Deshalb braucht dieser Weg curl: die
 *   Rueckfallebene ueber Datenstroeme in wp_http() fuehrt keine Kekse.
 *
 *   Umleitungen. Der Code steht in der Kopfzeile Location. Wer curl
 *   folgen laesst, sieht ihn nie - CURLOPT_FOLLOWLOCATION bleibt aus.
 * ================================================================== */

/** Der Anmeldebereich: <marke>-<land>-b2c, bei drei Marken ohne Land. */
function wp_va_realm($marke, $land)
{
    $marke = (string) $marke;
    if (in_array($marke, wp_va_marken_ohne_land(), true) || (string) $land === '') {
        return $marke . '-b2c';
    }
    return $marke . '-' . $land . '-b2c';
}

/**
 * Pruefwort und Pruefwert fuer PKCE.
 * 128 Zeichen, dann SHA-256, dann Base64 in der URL-Schreibweise ohne
 * Fuellzeichen - genau so, wie es myPyllant erzeugt.
 */
function wp_va_pkce()
{
    $zeichen = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $roh = random_bytes(128);
    $verifier = '';
    for ($i = 0; $i < 128; $i++) {
        $verifier .= $zeichen[ord($roh[$i]) % strlen($zeichen)];
    }
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    return array($verifier, $challenge);
}

/** Das Keksglas der laufenden Anmeldung. Liegt im fluechtigen Ordner. */
function wp_va_keksglas()
{
    return wp_tmpdir() . '/va_kekse.txt';
}

/**
 * Eine Anfrage mit Keksglas und ohne Umleitungsverfolgung.
 *
 * Rueckgabe: array('code'=>int, 'text'=>string, 'ort'=>string, 'fehler'=>string).
 * 'ort' ist der Inhalt der Kopfzeile Location - dort steht in Schritt 2 der Code.
 */
function wp_va_http($methode, $url, $kopf = array(), $koerper = null, $zeit = 25)
{
    if (!function_exists('curl_init')) {
        return array('code' => 0, 'text' => '', 'ort' => '',
                     'fehler' => 'Die PHP-Erweiterung curl fehlt. Der myVAILLANT-Anmeldefluss '
                               . 'braucht ein Keksglas; der Rueckfallweg ueber Datenstroeme kann das nicht.');
    }
    $kopf[] = 'User-Agent: okhttp/4.9.2';
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $methode);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $kopf);
    curl_setopt($ch, CURLOPT_TIMEOUT, $zeit);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, min(10, $zeit));
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_COOKIEJAR, wp_va_keksglas());
    curl_setopt($ch, CURLOPT_COOKIEFILE, wp_va_keksglas());
    if ($koerper !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $koerper);
    }
    $ort = '';
    curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($unused, $zeile) use (&$ort) {
        if (stripos($zeile, 'Location:') === 0) {
            $ort = trim(substr($zeile, 9));
        }
        return strlen($zeile);
    });
    $text = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $fehler = curl_error($ch);
    if (PHP_VERSION_ID < 80000) { curl_close($ch); }
    @chmod(wp_va_keksglas(), 0600);
    return array('code' => $code, 'text' => (string) $text, 'ort' => $ort, 'fehler' => $fehler);
}

/**
 * Vollstaendige Anmeldung. Rueckgabe: array(ok, Grund).
 * Bei Erfolg liegen Zugriffsmerkmal und Ablaufzeit im fluechtigen Ordner,
 * das Erneuerungsmerkmal in der Geheimnisdatei.
 */
function wp_va_anmelden()
{
    $g = wp_geheim();
    $cfg = wp_config();
    if ($g['benutzer'] === '' || $g['passwort'] === '') {
        return array(0, 'KEINE_ZUGANGSDATEN');
    }
    $info = wp_hersteller_info('vaillant');
    $realm = wp_va_realm($cfg['marke'], $cfg['land']);
    $basis = $info['auth_basis'] . '/' . rawurlencode($realm);

    @unlink(wp_va_keksglas());   // jede Anmeldung faengt mit leerem Glas an
    list($verifier, $challenge) = wp_va_pkce();

    /* Schritt 1: die Anmeldeseite holen. */
    $frage = http_build_query(array(
        'response_type'         => 'code',
        'client_id'             => 'myvaillant',
        'code'                  => 'code_challenge',
        'redirect_uri'          => 'enduservaillant.page.link://login',
        'code_challenge_method' => 'S256',
        'code_challenge'        => $challenge,
    ));
    $a = wp_va_http('GET', $basis . '/protocol/openid-connect/auth?' . $frage);
    if ($a['fehler'] !== '') { return array(0, 'NETZ: ' . $a['fehler']); }
    if ($a['code'] === 404) {
        // Der haeufigste Einrichtungsfehler: falsches Land oder falsche Marke.
        return array(0, 'REALM_UNBEKANNT_' . $realm);
    }

    $code = '';
    if ($a['ort'] !== '') {
        // Eine bestehende Sitzung - dann kommt der Code sofort.
        $code = wp_va_code_aus_adresse($a['ort']);
    }

    if ($code === '') {
        /* Schritt 2: die Adresse des Anmeldeformulars aus dem HTML holen.
         *
         * Gesucht wird die Adresse von login-actions/authenticate samt ihrer
         * Parameter. Sie steht im action-Attribut und ist dort HTML-maskiert
         * (&amp; statt &) - ohne das Aufloesen laeuft der POST ins Leere. */
        $muster = '#' . preg_quote($basis . '/login-actions/authenticate', '#') . '\?[^"\']*#';
        if (!preg_match($muster, $a['text'], $m)) {
            return array(0, 'KEINE_ANMELDEADRESSE');
        }
        $adresse = html_entity_decode($m[0], ENT_QUOTES, 'UTF-8');

        /* Bot-Pruefung auf der Anmeldeseite.
         *
         * Seit 2026 traegt die myVAILLANT-Anmeldeseite ein ALTCHA-Feld
         * (altcha-widget, /api/altcha/challenge). Ohne dessen Loesung schickt
         * der Keycloak die Seite nur erneut - bis 0.9.20 meldete das Plugin
         * das als ZUGANGSDATEN_ABGELEHNT, obwohl die Daten stimmten (am Geraet
         * gemessen 17.09.2026). Das Plugin loest diese Pruefung nicht; es sagt
         * es und schickt das Passwort dann gar nicht erst ab. */
        if (stripos($a['text'], 'altcha') !== false) {
            return array(0, 'BOTPRUEFUNG');
        }

        $b = wp_va_http('POST', $adresse,
            array('Content-Type: application/x-www-form-urlencoded'),
            http_build_query(array(
                'username'     => $g['benutzer'],
                'password'     => $g['passwort'],
                'credentialId' => '',
            )));
        if ($b['fehler'] !== '') { return array(0, 'NETZ: ' . $b['fehler']); }
        if ($b['ort'] === '') {
            /* Keine Umleitung heisst: der Keycloak hat die Anmeldeseite noch
             * einmal geschickt. Das ist so gut wie immer ein falsches Passwort
             * - und genau das gehoert gemeldet, statt eines nackten HTTP 200. */
            return array(0, 'ZUGANGSDATEN_ABGELEHNT');
        }
        $code = wp_va_code_aus_adresse($b['ort']);
        if ($code === '') { return array(0, 'KEIN_CODE'); }
    }

    /* Schritt 3: Code gegen die Merkmale tauschen. */
    $c = wp_va_http('POST', $basis . '/protocol/openid-connect/token',
        array('Content-Type: application/x-www-form-urlencoded'),
        http_build_query(array(
            'grant_type'    => 'authorization_code',
            'client_id'     => 'myvaillant',
            'code'          => $code,
            'code_verifier' => $verifier,
            'redirect_uri'  => 'enduservaillant.page.link://login',
        )));
    return wp_va_merkmale_ablegen($c);
}

/** Den Parameter code aus einer Umleitungsadresse holen. */
function wp_va_code_aus_adresse($ort)
{
    $teil = parse_url($ort, PHP_URL_QUERY);
    if (!$teil) { return ''; }
    $p = array();
    parse_str($teil, $p);
    return isset($p['code']) ? (string) $p['code'] : '';
}

/** Die Antwort des Token-Endpunkts auswerten und ablegen. */
function wp_va_merkmale_ablegen($antwort)
{
    $d = json_decode($antwort['text'], true);
    if (!is_array($d) || !isset($d['access_token'])) {
        $grund = isset($d['error']) ? (string) $d['error'] : ('HTTP_' . $antwort['code']);
        return array(0, 'TOKEN_ABGELEHNT_' . $grund);
    }
    $gueltig = isset($d['expires_in']) ? (int) $d['expires_in'] : 300;
    $access = (string) $d['access_token'];
    // Eine Minute Sicherheitsabstand: ein Merkmal, das waehrend des Abrufs
    // ablaeuft, erzeugt einen 401 mitten in der Runde.
    $ablage = wp_tmpdir() . '/token_vaillant.json';
    $ablage_ok = wp_json_schreiben($ablage, array(
        'access' => $access,
        'bis'    => time() + max(60, $gueltig - 60),
    ));
    @chmod($ablage, 0600);
    if (!$ablage_ok) {
        /* Das frische Merkmal gilt trotzdem - es geht als drittes Feld an den
         * Aufrufer zurueck (Bauliste C9). Gemeldet wird einmal je Stunde. */
        wp_log('myVAILLANT: das Zugriffsmerkmal liess sich nicht zwischenspeichern ('
             . dirname($ablage) . '). Es gilt nur fuer diesen Lauf.', 'va_ablage_fehlt');
    }

    if (isset($d['refresh_token'])) {
        $g = wp_geheim();
        $g['va_refresh'] = (string) $d['refresh_token'];
        /* Erfolg nur mit geschriebenem Erneuerungsmerkmal (Bauliste C8,
         * waermepumpe_agenten/code Befund 7): bis 0.9.26 meldete die
         * Browser-Anmeldung "abgeschlossen", obwohl geheim.json nicht
         * geschrieben war - nach fuenf Minuten verlangte das Plugin wieder die
         * Anmeldung mit Bot-Pruefung. */
        if (!wp_geheim_write($g)) {
            wp_log('SCHWERWIEGEND - myVAILLANT: das Erneuerungsmerkmal konnte nicht gespeichert '
                 . 'werden. Schreibrechte auf ' . wp_paths()['geheim'] . ' pruefen.');
            return array(0, 'ERNEUERUNG_NICHT_GESPEICHERT', $access);
        }
        wp_va_erneuerung_merken((string) $d['refresh_token'], $d);
    }
    return array(1, '', $access);
}

/**
 * Wo die Angaben zur Laufzeit der Anmeldung liegen (Bauliste I3).
 *
 * Bis 0.9.26 lag va_erneuerung.json in data/plugins/<ordner>/, und
 * purge_installation loescht diesen Ordner bei JEDEM Upgrade. Danach zeigte
 * der Reiter Test "Ein Ablauf ist nicht bekannt", und nach der ersten
 * Erneuerung stand als Anmeldezeitpunkt das Update (in WSL gemessen,
 * waermepumpe_agenten/installer Befund 3). Jetzt liegt die Datei neben dem
 * Datenordner (wp_paths()['bestand']) wie die Tagesbudget-Listen; eine Datei
 * am alten Ort wird einmal hinuebergezogen. uninstall raeumt .bestand ab.
 */
function wp_va_erneuerung_datei()
{
    $p = wp_paths();
    if (!wp_nur_lesen() && !is_dir($p['bestand'])) { @mkdir($p['bestand'], 0755, true); }
    $neu = $p['bestand'] . '/va_erneuerung.json';
    $alt = $p['datadir'] . '/va_erneuerung.json';
    if (!wp_nur_lesen() && !is_file($neu) && is_file($alt)) {
        if (@rename($alt, $neu)) {
            wp_log('va_erneuerung.json neben den Datenordner gezogen (' . $p['bestand'] . ').',
                   'va_erneuerung_umzug');
        }
    }
    return $neu;
}

/**
 * Wie lange traegt das Erneuerungsmerkmal? (NEU 0.9.22)
 *
 * Mit der Browser-Anmeldung haengt alles daran: laeuft es nach Stunden ab,
 * muesste man sich dauernd neu anmelden. Das Merkmal ist ein JWT; gelesen
 * werden NUR exp und typ aus dem Mittelteil, dazu refresh_expires_in aus der
 * Antwort. Das Merkmal selbst steht nicht in dieser Datei.
 */
function wp_va_erneuerung_merken($merkmal, $antwort)
{
    $teile = explode('.', $merkmal);
    $inhalt = count($teile) === 3
        ? json_decode((string) base64_decode(strtr($teile[1], '-_', '+/')), true) : null;
    $alt = wp_va_erneuerung_lage();
    wp_json_schreiben(wp_va_erneuerung_datei(), array(
        'typ'        => is_array($inhalt) && isset($inhalt['typ']) ? (string) $inhalt['typ'] : '',
        'bis'        => is_array($inhalt) && isset($inhalt['exp']) ? (int) $inhalt['exp'] : 0,
        'sekunden'   => isset($antwort['refresh_expires_in']) ? (int) $antwort['refresh_expires_in'] : -1,
        'angemeldet' => $alt && !empty($alt['angemeldet']) ? (int) $alt['angemeldet'] : time(),
        'erneuert'   => time(),
    ));
}

/** Gemerkte Laufzeit oder null. */
function wp_va_erneuerung_lage()
{
    $f = wp_va_erneuerung_datei();
    $l = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    return is_array($l) ? $l : null;
}

/* ------------------------------------------------------------------
 * Browser-Anmeldung (NEU 0.9.22)
 *
 * Seit 2026 verlangt die myVAILLANT-Anmeldeseite eine Bot-Pruefung (ALTCHA,
 * Kontrollkaestchen, auto="off"). Das Plugin loest sie nicht. Stattdessen
 * meldet sich der Mensch im eigenen Browser an und kreuzt selbst an; das
 * Plugin tauscht danach nur den Code gegen die Merkmale und erneuert sie von
 * da an ueber den Token-Endpunkt - der verlangt keine Bot-Pruefung.
 *
 * Gemessen am 17.09.2026 (ohne Zugangsdaten): der Client myvaillant nimmt
 * NUR die App-Adresse enduservaillant.page.link://login als Ziel; http://
 * localhost, eine https-Adresse und oob lehnt er mit HTTP 400 ab. Der Code
 * muss deshalb von Hand aus dem Browser geholt werden.
 * ------------------------------------------------------------------ */

function wp_va_browser_datei()
{
    return wp_tmpdir() . '/va_browser.json';
}

/** Neue Anmeldeadresse mit frischem PKCE-Paar und state. */
function wp_va_browser_starten()
{
    $cfg = wp_config();
    $info = wp_hersteller_info('vaillant');
    $realm = wp_va_realm($cfg['marke'], $cfg['land']);
    list($verifier, $challenge) = wp_va_pkce();
    $state = bin2hex(random_bytes(12));
    $adresse = $info['auth_basis'] . '/' . rawurlencode($realm) . '/protocol/openid-connect/auth?'
        . http_build_query(array(
            'response_type'         => 'code',
            'client_id'             => 'myvaillant',
            'code'                  => 'code_challenge',
            'redirect_uri'          => 'enduservaillant.page.link://login',
            'code_challenge_method' => 'S256',
            'code_challenge'        => $challenge,
            'state'                 => $state,
        ));
    $f = wp_va_browser_datei();
    $ok = wp_json_schreiben($f, array('verifier' => $verifier, 'state' => $state, 'realm' => $realm,
                                      'adresse' => $adresse, 'seit' => time()));
    @chmod($f, 0600);
    /* Ohne abgelegtes Pruefwort laesst sich der Code spaeter nicht einloesen -
     * dann gibt es keine Adresse, und die Oberflaeche sagt es (Bauliste C8,
     * waermepumpe_agenten/oberflaeche Befund 15). */
    if (!$ok) { return ''; }
    return $adresse;
}

/** Laufende Browser-Anmeldung (hoechstens 30 Minuten alt) oder null. */
function wp_va_browser_lage()
{
    $f = wp_va_browser_datei();
    $l = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    if (!is_array($l) || !isset($l['verifier'], $l['state'], $l['adresse'], $l['seit'])) { return null; }
    if (time() - (int) $l['seit'] > 1800) { return null; }
    return $l;
}

/**
 * Den eingefuegten Text einloesen. Angenommen wird die ganze Umleitungsadresse,
 * ein Stueck davon mit code=..., oder der nackte Code.
 * Rueckgabe: array(ok, Grund).
 */
function wp_va_browser_einloesen($eingabe)
{
    $l = wp_va_browser_lage();
    if (!$l) { return array(0, 'KEINE_ANMELDEADRESSE_OFFEN'); }
    $eingabe = trim((string) $eingabe);
    $code = '';
    if (preg_match('/[?&#]code=([^&\s"\'<>]+)/', $eingabe, $m)) {
        $code = urldecode($m[1]);
    } elseif (preg_match('/^[A-Za-z0-9._\-]{10,}$/', $eingabe)) {
        $code = $eingabe;
    }
    if ($code === '') { return array(0, 'KEIN_CODE_ERKANNT'); }
    // Ein state aus einer aelteren Adresse gehoert zu einem anderen Pruefwort -
    // der Tausch scheiterte dann mit einer nichtssagenden Meldung des Dienstes.
    if (preg_match('/[?&#]state=([^&\s"\'<>]+)/', $eingabe, $m) &&urldecode($m[1]) !== $l['state']) {
        return array(0, 'ALTE_ANMELDEADRESSE');
    }
    $cfg = wp_config();
    if (wp_va_realm($cfg['marke'], $cfg['land']) !== $l['realm']) {
        return array(0, 'MARKE_ODER_LAND_GEAENDERT');
    }
    $info = wp_hersteller_info('vaillant');
    $c = wp_va_http('POST', $info['auth_basis'] . '/' . rawurlencode($l['realm']) . '/protocol/openid-connect/token',
        array('Content-Type: application/x-www-form-urlencoded'),
        http_build_query(array(
            'grant_type'    => 'authorization_code',
            'client_id'     => 'myvaillant',
            'code'          => $code,
            'code_verifier' => $l['verifier'],
            'redirect_uri'  => 'enduservaillant.page.link://login',
        )));
    if ($c['fehler'] !== '') { return array(0, 'NETZ: ' . $c['fehler']); }
    list($ok, $grund) = wp_va_merkmale_ablegen($c);
    if ($ok) {
        @unlink(wp_va_browser_datei());
        // Neue Anmeldung, neue Zaehlung - erst nach Erfolg, sonst ginge die
        // Angabe zur noch gueltigen alten Anmeldung verloren.
        $ve = wp_va_erneuerung_lage();
        if ($ve) { $ve['angemeldet'] = time(); wp_json_schreiben(wp_va_erneuerung_datei(), $ve); }
    }
    return array($ok, $grund);
}

/** Nur das Erneuerungsmerkmal einloesen. Rueckgabe: array(ok, Grund). */
function wp_va_erneuern()
{
    $g = wp_geheim();
    if ($g['va_refresh'] === '') { return array(0, 'KEIN_REFRESH'); }
    $cfg = wp_config();
    $info = wp_hersteller_info('vaillant');
    $basis = $info['auth_basis'] . '/' . rawurlencode(wp_va_realm($cfg['marke'], $cfg['land']));
    $a = wp_va_http('POST', $basis . '/protocol/openid-connect/token',
        array('Content-Type: application/x-www-form-urlencoded'),
        http_build_query(array(
            'grant_type'    => 'refresh_token',
            'client_id'     => 'myvaillant',
            'refresh_token' => $g['va_refresh'],
        )));
    return wp_va_merkmale_ablegen($a);
}

/** Grund der letzten gescheiterten myVAILLANT-Anmeldung in diesem Lauf
 *  ('' = keine gescheitert). Fuer die Selbstpruefung. */
function wp_va_letzter_grund($neu = null)
{
    static $grund = '';
    if ($neu !== null) { $grund = (string) $neu; }
    return $grund;
}

/**
 * Ein gueltiges Zugriffsmerkmal besorgen.
 *
 * Reihenfolge: gemerktes Merkmal, sonst erneuern, sonst voll anmelden. Die
 * volle Anmeldung ist der teuerste Weg und steht deshalb hinten - sie holt
 * eine HTML-Seite und schickt das Passwort.
 */
function wp_va_token($erzwingen = false)
{
    $f = wp_tmpdir() . '/token_vaillant.json';
    if (!$erzwingen) {
        $t = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
        if (is_array($t) && isset($t['access'], $t['bis']) && $t['bis'] > time()) {
            return (string) $t['access'];
        }
    }
    /* Das frisch gelieferte Merkmal wird DIREKT benutzt, nicht aus der Datei
     * gelesen (Bauliste C9, waermepumpe_agenten/code Befund 8): bis 0.9.26 kam
     * bei nicht beschreibbarer Ramdisk das abgelaufene Merkmal zurueck, und
     * jeder Anfrage folgte ein 401. */
    list($ok, $grund, $neu) = array_pad(wp_va_erneuern(), 3, '');
    if ($neu !== '') { return (string) $neu; }
    if (!$ok) {
        $wp_erneuern_grund = (string) $grund;
        list($ok, $grund, $neu) = array_pad(wp_va_anmelden(), 3, '');
        wp_va_letzter_grund($ok ? '' : $grund);
        /* Nr. 36 b: hat der Anmeldedienst abgelehnt (nicht: keine Verbindung), ist es ein Ansageanlass. */
        if (!$ok && $neu === '' && (wp_va_grund_abgewiesen($wp_erneuern_grund) || wp_va_grund_abgewiesen($grund))) {
            wp_anmeldung_abgewiesen('MYVAILLANT');
        }
        if ($neu !== '') { return (string) $neu; }
        if (!$ok) {
            /* Der Schluessel fuer die Einmal-Sperre traegt den Grund: bis
             * 0.9.20 hiess er nur 'va_login', ein neuer Grund blieb eine
             * Stunde lang unsichtbar hinter dem alten. */
            wp_log('myVAILLANT: Anmeldung fehlgeschlagen (' . $grund . ')'
                . ($grund === 'BOTPRUEFUNG' ? ' - die Anmeldeseite verlangt eine Bot-Pruefung (ALTCHA), die das Plugin nicht loest; '
                  . 'im Reiter Einstellungen einmalig im Browser anmelden' : ''),
                'va_login_' . preg_replace('/[^A-Z0-9_]/', '', strtoupper($grund)));
            return '';
        }
    }
    // Ein abgelaufenes Merkmal wird nie benutzt (Bauliste C9).
    $t = json_decode((string) @file_get_contents($f), true);
    return is_array($t) && isset($t['access'], $t['bis']) && (int) $t['bis'] > time()
        ? (string) $t['access'] : '';
}

/**
 * Die Kopfzeilen der Datenanfragen.
 *
 * Der Abonnementschluessel ist kein Geheimnis des Nutzers, sondern der der
 * App - er steht so in myPyllant und ist fuer alle gleich. Er gehoert
 * deshalb NICHT in die Geheimnisdatei.
 */
function wp_va_kopf($token)
{
    return array(
        'Authorization: Bearer ' . $token,
        'x-app-identifier: VAILLANT',
        'x-idm-identifier: KEYCLOAK',
        'x-client-locale: de-DE',
        'Accept-Language: de-DE',
        'Accept: application/json, text/plain, */*',
        'ocp-apim-subscription-key: 1e0a2f3511fb4c5bbb1c7f9fedd20b1c',
    );
}

/** Die Grundadresse je Reglerart. */
function wp_va_api($regler)
{
    $info = wp_hersteller_info('vaillant');
    return $info['basis'] . (((string) $regler === 'vrc700')
        ? '/vrc700/v1' : '/end-user-app-api/v1');
}

/** Die Adresse eines Systems - bei tli haengt ein /tli hinten dran. */
function wp_va_systembasis($system, $regler)
{
    $b = wp_va_api($regler) . '/systems/' . rawurlencode($system);
    return ((string) $regler === 'vrc700') ? $b : ($b . '/tli');
}

/**
 * Eine Datenanfrage. Bei 401 wird genau einmal neu angemeldet.
 * Rueckgabe: array(code, daten|null, fehler).
 */
function wp_va_abfrage($methode, $url, $koerper = null)
{
    $token = wp_va_token();
    if ($token === '') { return array(0, null, 'KEIN_TOKEN'); }
    $kopf = wp_va_kopf($token);
    if ($koerper !== null) { $kopf[] = 'Content-Type: application/json'; }
    $a = wp_va_http($methode, $url, $kopf, $koerper);
    if ($a['code'] === 401) {
        $token = wp_va_token(true);
        if ($token === '') { return array(401, null, 'KEIN_TOKEN'); }
        $kopf = wp_va_kopf($token);
        if ($koerper !== null) { $kopf[] = 'Content-Type: application/json'; }
        $a = wp_va_http($methode, $url, $kopf, $koerper);
    }
    if ($a['fehler'] !== '') { return array(0, null, 'NETZ: ' . $a['fehler']); }
    $d = json_decode($a['text'], true);
    return array($a['code'], is_array($d) ? $d : null, '');
}

/** Welche Reglerart hat dieses System? Rueckgabe: 'tli', 'vrc700' oder ''. */
function wp_va_regler_ermitteln($system)
{
    list($code, $d) = wp_va_abfrage('GET', wp_va_api('tli') . '/systems/'
        . rawurlencode($system) . '/meta-info/control-identifier');
    if ($code === 200 && isset($d['controlIdentifier'])) {
        return (string) $d['controlIdentifier'];
    }
    return '';
}

/** Die Anlagen des Kontos. Gleiche Form wie bei den anderen Herstellern. */
function wp_va_geraete()
{
    list($code, $d, $fehler) = wp_va_abfrage('GET', wp_va_api('tli') . '/homes');
    if ($code !== 200 || !is_array($d)) {
        $wp_grund = $fehler !== '' ? $fehler : 'HTTP ' . $code;
        wp_log('myVAILLANT: Anlagenliste fehlgeschlagen (' . $wp_grund . ')',
               'va_homes_' . preg_replace('/[^A-Z0-9_]/', '', strtoupper($wp_grund)));
        return array();
    }
    $out = array();
    foreach ($d as $h) {
        if (!is_array($h) || empty($h['systemId'])) { continue; }
        $name = '';
        if (!empty($h['homeName'])) { $name = (string) $h['homeName']; }
        if (!empty($h['nomenclature'])) {
            $name = trim($name . ' ' . (string) $h['nomenclature']);
        }
        $out[] = array(
            'id'     => (string) $h['systemId'],
            'name'   => $name !== '' ? $name : 'myVAILLANT',
            'system' => (string) $h['systemId'],
            'typ'    => -1,
        );
    }
    return $out;
}

/**
 * Den Zustand lesen.
 *
 * Geliefert wird die Antwort des Systemendpunkts, ergaenzt um currentSystem
 * unter dem Schluessel _currentSystem. Beides in einem Objekt, damit die
 * Feldzuordnung wie bei den anderen Herstellern mit einem Pfad auskommt.
 */
function wp_va_lesen($cfg)
{
    if ($cfg['system'] === '') {
        return array('ok' => 0, 'fehler' => 'KEIN_GERAET', 'roh' => null);
    }
    $regler = (string) $cfg['regler'];
    if ($regler === '') {
        $regler = wp_va_regler_ermitteln($cfg['system']);
        if ($regler !== '') {
            $neu = wp_config();
            $neu['regler'] = $regler;
            wp_config_write($neu);
            wp_log('myVAILLANT: Reglerart ermittelt: ' . $regler);
        } else {
            // Nicht raten. tli ist zwar der haeufige Fall, aber ein falsch
            // geratener Zweig liefert 404 und sieht aus wie ein Netzfehler.
            return array('ok' => 0, 'fehler' => 'REGLERART_UNBEKANNT', 'roh' => null);
        }
    }

    list($code, $d, $fehler) = wp_va_abfrage('GET', wp_va_systembasis($cfg['system'], $regler));
    if ($code !== 200 || !is_array($d)) {
        return array('ok' => 0,
                     'fehler' => $fehler !== '' ? $fehler : ('HTTP_' . $code),
                     'roh' => null);
    }

    /* VRC700 nennt den Warmwasserkreis domesticHotWater, tli nennt ihn dhw.
     * Damit eine einzige Feldzuordnung fuer beide reicht, wird der laengere
     * Name zusaetzlich unter dem kuerzeren abgelegt. Kopiert, nicht
     * umbenannt - wer den Originalnamen sucht, findet ihn weiterhin. */
    foreach (array('state', 'configuration', 'properties') as $teil) {
        if (isset($d[$teil]['domesticHotWater']) && !isset($d[$teil]['dhw'])) {
            $d[$teil]['dhw'] = $d[$teil]['domesticHotWater'];
        }
    }

    // currentSystem bringt die Geraete samt Kennungen - die braucht die
    // Arbeitszahl. Ein Fehlschlag hier macht den Abruf nicht ungueltig.
    list($c2, $d2) = wp_va_abfrage('GET', wp_va_api($regler) . '/emf/v2/'
        . rawurlencode($cfg['system']) . '/currentSystem');
    if ($c2 === 200 && is_array($d2)) {
        $d['_currentSystem'] = $d2;
    }
    return array('ok' => 1, 'fehler' => '', 'roh' => $d);
}

/* ---------------- Arbeitszahl ----------------
 *
 * Die Energiewerte kommen nicht aus dem Zustand, sondern aus eigenen
 * Endpunkten: currentSystem nennt die Geraete und je Geraet, welche
 * Zaehlreihen es ueberhaupt gibt (operationMode und energyType). Zu jeder
 * Reihe laesst sich dann ein Zeitraum abrufen.
 *
 * Die Arbeitszahl ist der Quotient aus abgegebener Waerme und aufgenommenem
 * Strom:  HEAT_GENERATED / CONSUMED_ELECTRICAL_ENERGY. Genauso rechnet die
 * offizielle Home-Assistant-Anbindung (EfficiencySensor in sensor.py).
 *
 * WICHTIG UND UNGEPRUEFT: ob die eigene Anlage BEIDE Reihen liefert, sagt
 * erst das Geraet. Liefert sie nur den Stromverbrauch, gibt es keine
 * Arbeitszahl - dann wird nichts gerechnet und nichts gesendet, statt eine
 * Zahl zu erfinden. Der Reiter Test fuehrt das als eigene Zeile.
 * ---------------------------------------------------------------- */

/** Die Zaehlreihen aus currentSystem: Liste aus Geraet, Modus, Energieart. */
function wp_va_reihen($roh)
{
    $out = array();
    $cs = isset($roh['_currentSystem']) && is_array($roh['_currentSystem'])
        ? $roh['_currentSystem'] : array();
    $sammeln = function ($knoten) use (&$sammeln, &$out) {
        if (!is_array($knoten)) { return; }
        if (isset($knoten['deviceUuid']) && isset($knoten['data']) && is_array($knoten['data'])) {
            foreach ($knoten['data'] as $r) {
                if (!is_array($r) || empty($r['operationMode'])) { continue; }
                $out[] = array(
                    'geraet' => (string) $knoten['deviceUuid'],
                    'name'   => isset($knoten['productName']) ? (string) $knoten['productName'] : '',
                    'modus'  => (string) $r['operationMode'],
                    'art'    => isset($r['valueType']) ? (string) $r['valueType']
                              : (isset($r['energyType']) ? (string) $r['energyType'] : ''),
                );
            }
            return;
        }
        foreach ($knoten as $v) { if (is_array($v)) { $sammeln($v); } }
    };
    $sammeln($cs);
    return $out;
}

/** Eine Zaehlreihe ueber einen Zeitraum summieren. Rueckgabe: float|null. */
function wp_va_reihe_summe($cfg, $reihe, $von, $bis)
{
    $frage = http_build_query(array(
        'resolution'    => 'DAY',
        'operationMode' => $reihe['modus'],
        'energyType'    => $reihe['art'],
        'startDate'     => gmdate('Y-m-d\TH:i:s.000\Z', $von),
        'endDate'       => gmdate('Y-m-d\TH:i:s.000\Z', $bis),
    ));
    list($code, $d) = wp_va_abfrage('GET', wp_va_api($cfg['regler']) . '/emf/v2/'
        . rawurlencode($cfg['system']) . '/devices/' . rawurlencode($reihe['geraet'])
        . '/buckets?' . $frage);
    if ($code !== 200 || !is_array($d) || !isset($d['data']) || !is_array($d['data'])) {
        return null;
    }
    $summe = 0.0;
    $hatte = false;
    foreach ($d['data'] as $eimer) {
        if (is_array($eimer) && isset($eimer['value']) && is_numeric($eimer['value'])) {
            $summe += (float) $eimer['value'];
            $hatte = true;
        }
    }
    return $hatte ? $summe : null;
}

/**
 * Arbeitszahl fuer einen Zeitraum.
 * Rueckgabe: array('strom'=>Wh|null, 'waerme'=>Wh|null, 'cop'=>float|null, 'grund'=>string)
 */
function wp_va_cop($cfg, $roh, $tage)
{
    $leer = array('strom' => null, 'waerme' => null, 'cop' => null, 'grund' => '');
    $reihen = wp_va_reihen($roh);
    if (!$reihen) {
        $leer['grund'] = 'KEINE_ZAEHLREIHEN';
        return $leer;
    }
    $bis = time();
    $von = $bis - max(1, (int) $tage) * 86400;

    $strom = null;
    $waerme = null;
    $abgefragt = 0;
    foreach ($reihen as $r) {
        if ($r['art'] !== 'CONSUMED_ELECTRICAL_ENERGY' && $r['art'] !== 'HEAT_GENERATED') {
            continue;
        }
        if (++$abgefragt > 12) {
            // Harte Obergrenze: eine Anlage mit vielen Geraeten und Modi
            // koennte sonst Dutzende Anfragen je Durchlauf ausloesen.
            wp_log('myVAILLANT: mehr als 12 Zaehlreihen - der Rest bleibt fuer '
                 . 'die Arbeitszahl unberuecksichtigt.', 'va_reihen_viele');
            break;
        }
        $s = wp_va_reihe_summe($cfg, $r, $von, $bis);
        if ($s === null) { continue; }
        if ($r['art'] === 'CONSUMED_ELECTRICAL_ENERGY') {
            $strom = ($strom === null ? 0.0 : $strom) + $s;
        } else {
            $waerme = ($waerme === null ? 0.0 : $waerme) + $s;
        }
    }

    $erg = array('strom' => $strom, 'waerme' => $waerme, 'cop' => null, 'grund' => '');
    if ($strom === null || $waerme === null) {
        // Eine der beiden Reihen fehlt. Kein Quotient - und der Grund dazu.
        $erg['grund'] = ($strom === null && $waerme === null) ? 'KEINE_WERTE'
                      : ($strom === null ? 'KEIN_STROM' : 'KEINE_WAERME');
        return $erg;
    }
    if ($strom <= 0) {
        $erg['grund'] = 'STROM_NULL';
        return $erg;
    }
    $erg['cop'] = round($waerme / $strom, 2);
    return $erg;
}

/* ---------------- Schreiben ---------------- */

/**
 * Schnellabweichung fuer die Heizzone (Quick Veto).
 *
 * Bewusst NICHT der Handbetriebs-Sollwert: die Schnellabweichung laeuft von
 * selbst ab. Bleibt der Miniserver haengen, waehrend gerade angehoben ist,
 * faellt die Anlage nach der eingestellten Laufzeit von allein zurueck - die
 * Heizung ueberheizt das Haus also nicht unbegrenzt weiter. Genau dieselbe
 * Ueberlegung steht hinter wp_sg_sperre_abgelaufen().
 *
 * Erster Aufruf ist ein POST, ein bereits laufender Veto wird per PATCH
 * geaendert - deshalb wird bei 409 einmal auf PATCH gewechselt.
 */
function wp_va_veto($cfg, $temperatur, $stunden)
{
    // Probemodus: nicht schreiben, nur melden. Siehe wp_probe().
    if (wp_probe()) { return array(1, 'PROBE'); }
    $url = wp_va_systembasis($cfg['system'], $cfg['regler'])
         . '/zones/' . (int) $cfg['zone'] . '/quick-veto';
    $koerper = json_encode(array(
        'desiredRoomTemperatureSetpoint' => round((float) $temperatur, 1),
        'duration' => max(0.5, min(24, (float) $stunden)),
    ));
    list($code, $unused, $fehler) = wp_va_abfrage('POST', $url, $koerper);
    if ($code === 409 || $code === 400) {
        list($code, $unused, $fehler) = wp_va_abfrage('PATCH', $url, $koerper);
    }
    if ($code >= 200 && $code < 300) { return array(1, ''); }
    return array(0, $fehler !== '' ? $fehler : ('HTTP_' . $code));
}

/** Eine laufende Schnellabweichung beenden. */
function wp_va_veto_ende($cfg)
{
    // Probemodus: nicht schreiben, nur melden. Siehe wp_probe().
    if (wp_probe()) { return array(1, 'PROBE'); }
    list($code, $unused, $fehler) = wp_va_abfrage('DELETE',
        wp_va_systembasis($cfg['system'], $cfg['regler'])
        . '/zones/' . (int) $cfg['zone'] . '/quick-veto');
    // 404 heisst: es lief gar keine Abweichung. Das ist kein Fehler.
    if (($code >= 200 && $code < 300) || $code === 404) { return array(1, ''); }
    return array(0, $fehler !== '' ? $fehler : ('HTTP_' . $code));
}

/** Warmwasser-Schnellaufheizung ein oder aus. */
function wp_va_ww_boost($cfg, $ein)
{
    // Probemodus: nicht schreiben, nur melden. Siehe wp_probe().
    if (wp_probe()) { return array(1, 'PROBE'); }
    $url = wp_va_systembasis($cfg['system'], $cfg['regler'])
         . '/domestic-hot-water/' . (int) $cfg['dhw'] . '/boost';
    if ($ein) {
        list($code, $unused, $fehler) = wp_va_abfrage('POST', $url, '{}');
    } else {
        list($code, $unused, $fehler) = wp_va_abfrage('DELETE', $url);
    }
    if (($code >= 200 && $code < 300) || (!$ein && $code === 404)) { return array(1, ''); }
    return array(0, $fehler !== '' ? $fehler : ('HTTP_' . $code));
}

/* ==================================================================
 * EMS-ESP (Bosch, Buderus, Junkers, Nefit, Worcester, Sieger)
 *
 * DER EINZIGE HERSTELLER IN DIESEM PLUGIN, DER NICHT IN DER WOLKE STEHT.
 * Zwischen Plugin und Waermepumpe haengt ein Gateway am EMS-Bus - meist
 * eines von BBQKees mit der freien Firmware EMS-ESP. Es spricht HTTP und
 * liefert JSON, und zwar im eigenen Netz.
 *
 * Was daraus folgt, und warum es hier anders aussieht als bei den anderen:
 *
 *   - Keine Anmeldung fuers Lesen. GET braucht kein Merkmal.
 *   - Kein Tagesbudget. Es ist das eigene Geraet; die Untergrenze von 60
 *     Sekunden schuetzt den EMS-Bus, nicht einen fremden Dienst.
 *   - Schreiben braucht ein Zugriffsmerkmal (JWT) im Kopf
 *     "Authorization: Bearer ...". Das ist Absicht der Firmware: GET darf
 *     jeder, POST nur mit Merkmal. Zu holen in der Weboberflaeche des
 *     Gateways unter Settings, Security, Manage Users, Schluesselsymbol
 *     beim Benutzer mit Verwalterrecht. Es verfaellt nicht.
 *
 * Die Adressen:
 *
 *   GET  /api/<geraet>/values      alle Werte, Kurznamen (gelesen wird hier)
 *   GET  /api/<geraet>/info        alle Werte, ausfuehrlich (Rueckfall)
 *   GET  /api/<geraet>/commands    was sich schreiben laesst
 *   GET  /api/<geraet>/entities    alle vorhandenen Groessen
 *   POST /api/<geraet>/<groesse>   schreiben, Rumpf {"value": ...}
 *   POST /api/<geraet>/hc<n>/<g>   dasselbe fuer einen Heizkreis
 *
 * <geraet> ist die Kurzform: boiler, thermostat, heatpump, mixer, solar,
 * system und weitere. EINE BESONDERHEIT, die zwei Stunden Suche kostet,
 * wenn man sie nicht weiss: eine Bosch-WAERMEPUMPE meldet sich als
 * "boiler", nicht als "heatpump". Unter "heatpump" laeuft ein kleines
 * Zusatzmodul. Deshalb wird hier boiler gelesen und heatpump nicht.
 *
 * ------------------------------------------------------------------
 * SG READY - was das Gateway kann und was nicht
 * ------------------------------------------------------------------
 *
 * Eine Bosch-Waermepumpe hat vier Klemmeneingaenge. Eingang 1 und 4 sind
 * die SG-Ready-Klemmen:
 *
 *     E1  E4
 *     an  aus   EVU-Sperre
 *     aus aus   Normalbetrieb
 *     aus an    verstaerkter Betrieb        (Einschaltempfehlung)
 *     an  an    erzwungener verstaerkter Betrieb (Anlaufbefehl)
 *
 * Das ist genau die Belegung, die wp_sg_klemmen() ohnehin liefert.
 *
 * ABER: hpin1 bis hpin4 sind in EMS-ESP nur LESBAR. Sie zeigen, was an der
 * Klemme anliegt - sie legen dort nichts an. Ueber den EMS-Bus laesst sich
 * SG Ready nicht setzen, weil es nicht ueber den Bus laeuft, sondern ueber
 * Draehte. Wer etwas anderes behauptet, hat es nicht ausprobiert.
 *
 * Deshalb zwei Wege, und der Nutzer waehlt:
 *
 *   nachbildung  (Vorgabe)  ueber die schreibbaren Groessen des Gateways.
 *                Braucht keine zusaetzliche Hardware und tut ungefaehr das
 *                Richtige - aber es ist eine Nachbildung, und die
 *                Oberflaeche sagt das.
 *
 *   klemmen      zwei GPIO des Gateways als Digitalausgang, ueber je ein
 *                Relais oder einen Optokoppler an E1 und E4. Dann ist es
 *                echtes SG Ready, mit allem, was die Waermepumpe selbst
 *                daraus macht.
 *
 *                DAZU EINE WARNUNG, DIE NICHT VON MIR STAMMT, SONDERN VOM
 *                HERSTELLER DES GATEWAYS: die Platinen sind dafuer nicht
 *                gebaut, ein Anbau an die GPIO bricht die EMV-Erklaerung,
 *                und ein Relais gehoert nie unmittelbar an den Pin,
 *                sondern hinter eine Trennstufe. Deshalb steht dieser Weg
 *                auf "aus", bis ihn jemand ausdruecklich einschaltet.
 * ================================================================== */

/** Die Basisadresse ohne Schraegstrich am Ende. Leer, wenn nichts gesetzt. */
/**
 * Ein Meldekuerzel in Klartext - oder das Kuerzel selbst, wenn es dafuer
 * keinen Text gibt. Die HTTP-Kuerzel (HTTP_500 und Verwandte) entstehen zur
 * Laufzeit und koennen in keiner Sprachdatei stehen; ohne diesen Umweg
 * stuende dann woertlich "MELD.HTTP_500" auf dem Bildschirm.
 */
function wp_meld($kuerzel)
{
    $t = wp_t('MELD.' . $kuerzel);
    return $t === 'MELD.' . $kuerzel ? $kuerzel : $t;
}

function wp_ems_basis($cfg)
{
    $u = trim((string) $cfg['ems_url']);
    if ($u === '' || !preg_match('#^https?://#i', $u)) { return ''; }
    return rtrim($u, '/');
}

/**
 * Eine Auskunft holen. Rueckgabe: array(Feld|null, Grund).
 *
 * Der Grund ist ein Kuerzel und wird in der Oberflaeche uebersetzt. Ein
 * leeres Feld waere hier falsch: "keine Antwort" und "Antwort ohne Inhalt"
 * sind zwei verschiedene Lagen, und nur eine davon ist ein Netzproblem.
 */
function wp_ems_holen($cfg, $pfad)
{
    $basis = wp_ems_basis($cfg);
    if ($basis === '') { return array(null, 'KEINE_ADRESSE'); }
    /* 429 heisst bei EMS-ESP 3.8 "gerade beschaeftigt", nicht "Kontingent
     * erschoepft": kommen Abfragen an VERSCHIEDENE Geraete dicht
     * hintereinander, weist das Gateway einzelne davon ab (gemessen von
     * Markus-Ende an 3.8.6, PR #2, Geraetesuche: mixer und ventilation 429,
     * die Nachbarn 200). Eine Sekunde
     * spaeter geht dieselbe Abfrage durch - also bis zu zweimal nachfassen,
     * statt "nichts da" zu melden. */
    for ($versuch = 0; ; $versuch++) {
        $a = wp_http('GET', $basis . '/api/' . ltrim($pfad, '/'), array(), null, 15);
        if ($a['code'] !== 429 || $versuch >= 2) { break; }
        sleep(1);
    }
    if ($a['fehler'] !== '') { return array(null, 'NICHT_ERREICHBAR'); }
    if ($a['code'] === 404) { return array(null, 'NICHT_VORHANDEN'); }
    if ($a['code'] < 200 || $a['code'] >= 300) { return array(null, 'HTTP_' . $a['code']); }
    $d = wp_json($a);
    if ($d === null) {
        /* Kommt HTML zurueck, hat nicht das Gateway geantwortet, sondern ein
         * Router, ein Anmeldeportal oder ein anderes Geraet unter derselben
         * Adresse. Das gehoert unterschieden - sonst sucht man den Fehler an
         * der Firmware. */
        $anfang = ltrim(substr($a['text'], 0, 40));
        if ($anfang !== '' && $anfang[0] === '<') { return array(null, 'HTML_STATT_JSON'); }
        return array(null, 'KEIN_JSON');
    }
    return array($d, '');
}

/**
 * Die Werte eines Geraets mit Kurznamen. Rueckgabe: array(Feld|null, Grund).
 *
 * Zuerst /values, weil es die Kurznamen und die Unterzweige (hc1, dhw)
 * liefert. Kennt die Firmware /values nicht (404), wird /info gelesen.
 *
 * WARUM NICHT EINFACH /info: bis 0.9.44 las der Regelabruf nur /info. Ab
 * EMS-ESP 3.8 stehen dort ausgeschriebene Schluessel wie
 * "outside temperature (outdoortemp)", und am thermostat fehlt der Zweig
 * hc1 - kein einziger Pfad aus wp_felder() griff mehr (gemessen von
 * Markus-Ende an 3.8.6, PR #2: 0 von 12, mit /values 11 von 12). Fuer den
 * Rueckfall auf /info werden ausgeschriebene Schluessel auf ihren Kurznamen
 * in Klammern zurueckgefuehrt. An Firmware bis 3.7 ist der Rueckfall nicht
 * gemessen, und er greift nur bei 404.
 *
 * Die Geraetesuche (wp_ems_geraete) nimmt diesen Weg bewusst NICHT: sie
 * bleibt bei /values, sonst kaeme fuer jedes fehlende Geraet eine zweite
 * Abfrage hinzu - gerade die dichte Folge, die das Gateway mit 429 abweist.
 */
function wp_ems_werte($cfg, $geraet)
{
    list($d, $grund) = wp_ems_holen($cfg, $geraet . '/values');
    if ($d === null && $grund === 'NICHT_VORHANDEN') {
        list($d, $grund) = wp_ems_holen($cfg, $geraet . '/info');
    }
    return array(is_array($d) ? wp_ems_kurznamen($d) : null, $grund);
}

/**
 * "outside temperature (outdoortemp)" -> "outdoortemp", rekursiv. Schluessel
 * ohne Klammer bleiben, wie sie sind.
 *
 * Gekuerzt wird nur, wenn der Kurzname noch frei ist - frei im Original UND
 * im schon Gebauten. Sonst bleibt der Schluessel ungekuerzt stehen:
 *
 *   - Steht der Kurzname schon im Original, gewinnt er.
 *   - Tragen zwei Langnamen denselben Kern (etwa ein flaches thermostat/info
 *     mit "hc1 ... (seltemp)" und "hc2 ... (seltemp)"), bekommt der ERSTE den
 *     Kurznamen, der zweite behaelt seinen Langnamen. In der Fassung aus
 *     PR #2 haette der zweite den ersten still ueberschrieben.
 *
 * Warum ungekuerzt lassen und nicht melden: eine Meldung braeuchte einen
 * Rueckkanal durch wp_ems_werte() und wp_ems_lesen() bis zum Reiter Test,
 * fuer einen Fall, den an einem Geraet noch niemand gemessen hat. Der
 * ungekuerzte Schluessel geht dagegen nicht verloren, aendert keinen anderen
 * Wert und steht sichtbar in der Rohantwort (Reiter Test, Knopf
 * "Rohantwort zeigen") - das ist die Meldung. Ein Feld aus wp_felder()
 * greift auf ihn nicht zu.
 */
function wp_ems_kurznamen($d)
{
    $out = array();
    foreach ($d as $k => $v) {
        if (is_array($v)) { $v = wp_ems_kurznamen($v); }
        if (is_string($k) && preg_match('/\(([A-Za-z0-9_]+)\)\s*$/', $k, $m)
            && !array_key_exists($m[1], $d) && !array_key_exists($m[1], $out)) {
            $out[$m[1]] = $v;
            continue;
        }
        $out[$k] = $v;
    }
    return $out;
}

/** Die Firmwarefassung aus system/info. Bis 3.7 stand sie oben als "version",
 *  ab 3.8 unter "system". '?' wenn keine von beiden da ist. */
function wp_ems_fassung($info)
{
    if (isset($info['system']['version'])) { return (string) $info['system']['version']; }
    if (isset($info['version']) && !is_array($info['version'])) { return (string) $info['version']; }
    return '?';
}

/**
 * Alles lesen, was gebraucht wird.
 *
 * Zusammengesetzt wird EIN Dokument mit den Zweigen boiler, thermostat und
 * system - so bleiben die Pfade in wp_felder() eindeutig. Das ist noetig,
 * weil EMS-ESP Kurznamen benutzt und mehrere davon doppelt vergeben sind:
 * "seltemp" ist am thermostat die Raumtemperatur und am boiler die
 * Warmwassertemperatur. Ohne den Zweig davor waere nicht zu erkennen, welche
 * gemeint ist.
 *
 * Zusaetzlich wird der eingestellte Heizkreis unter thermostat.hc gespiegelt.
 * Damit kommen die Kandidatenpfade ohne Kreisnummer aus und gelten fuer alle
 * acht Kreise.
 */
function wp_ems_lesen($cfg)
{
    $basis = wp_ems_basis($cfg);
    if ($basis === '') { return array('ok' => 0, 'fehler' => 'KEINE_ADRESSE', 'roh' => null); }

    $roh = array();
    list($b, $grund) = wp_ems_werte($cfg, 'boiler');
    if ($b === null) { return array('ok' => 0, 'fehler' => $grund, 'roh' => null); }
    $roh['boiler'] = $b;

    if (!empty($cfg['ems_thermostat'])) {
        list($t, $tg) = wp_ems_werte($cfg, 'thermostat');
        if (is_array($t)) {
            $hc = 'hc' . (int) $cfg['ems_hc'];
            if (isset($t[$hc]) && is_array($t[$hc])) { $t['hc'] = $t[$hc]; }
            $roh['thermostat'] = $t;
        } else {
            /* Kein Thermostat ist kein Fehler: es gibt Anlagen, die ohne
             * Raumgeraet laufen. Der Grund wird trotzdem festgehalten, damit
             * der Reiter Test ihn zeigen kann. */
            $roh['thermostat_grund'] = $tg;
        }
    }
    return array('ok' => 1, 'fehler' => '', 'roh' => $roh);
}

/**
 * Welche Geraete haengen am Bus?
 *
 * Es gibt keinen Endpunkt "gib mir alle Geraete" in der Form, die dieses
 * Plugin braucht - also wird gefragt, wer antwortet. Sieben GET auf ein
 * Geraet im eigenen Netz sind guenstiger als eine Auswertung von
 * system/info, deren Aufbau sich zwischen den Fassungen geaendert hat.
 *
 * Gefragt wird nur /values, ohne Rueckfall auf /info (anders als
 * wp_ems_werte): ein fehlendes Geraet kostete sonst zwei Abfragen statt
 * einer, und eine dichte Folge weist EMS-ESP 3.8 mit 429 ab. Ein 429
 * fasst wp_ems_holen() auch hier nach.
 */
function wp_ems_geraete()
{
    $cfg = wp_config();
    if (wp_ems_basis($cfg) === '') { return array(); }
    $out = array();
    foreach (array('boiler', 'thermostat', 'heatpump', 'mixer', 'solar',
                   'ventilation', 'heatsource') as $g) {
        list($d, $grund) = wp_ems_holen($cfg, $g . '/values');
        if (!is_array($d) || !$d) { continue; }
        $out[] = array(
            'id'     => $g,
            'name'   => $g . ' (' . count($d) . ' ' . wp_t('EMS.WERTE') . ')',
            'system' => '',
        );
    }
    return $out;
}

/** Die schreibbaren Groessen eines Geraets. Rueckgabe: array(Namen), Grund. */
function wp_ems_befehle($cfg, $geraet = 'boiler')
{
    list($d, $grund) = wp_ems_holen($cfg, $geraet . '/commands');
    if (!is_array($d)) { return array(array(), $grund); }
    $out = array();
    foreach ($d as $k => $v) {
        // Je nach Fassung ist es eine Zuordnung Name => Beschreibung oder
        // eine schlichte Liste. Beide Formen kommen vor.
        $out[] = is_string($k) ? $k : (string) $v;
    }
    sort($out);
    return array($out, '');
}

/**
 * Eine Groesse schreiben. Rueckgabe: array(ok, Grund).
 *
 * $geraet darf einen Heizkreis enthalten: 'thermostat/hc1'.
 */
function wp_ems_schreiben($cfg, $geraet, $groesse, $wert)
{
    // Probemodus: nicht schreiben, nur melden. Siehe wp_probe().
    if (wp_probe()) { return array(1, 'PROBE'); }
    $basis = wp_ems_basis($cfg);
    if ($basis === '') { return array(0, 'KEINE_ADRESSE'); }
    $g = wp_geheim();
    if (trim((string) $g['ems_token']) === '') { return array(0, 'KEIN_TOKEN'); }

    $rumpf = json_encode(array('value' => $wert));
    $a = wp_http('POST', $basis . '/api/' . trim($geraet, '/') . '/' . $groesse,
        array('Content-Type: application/json',
              'Authorization: Bearer ' . trim((string) $g['ems_token'])),
        $rumpf, 15);

    if ($a['fehler'] !== '') { return array(0, 'NICHT_ERREICHBAR'); }
    /* 401 heisst hier fast immer: Merkmal fehlt oder ist von einem Benutzer
     * ohne Verwalterrecht. Das ist etwas anderes als "Groesse gibt es nicht"
     * (404) - und beides sieht in einer Sammelmeldung gleich aus. */
    if ($a['code'] === 401 || $a['code'] === 403) { return array(0, 'TOKEN_ABGELEHNT'); }
    if ($a['code'] === 404) { return array(0, 'GROESSE_UNBEKANNT'); }
    if ($a['code'] < 200 || $a['code'] >= 300) { return array(0, 'HTTP_' . $a['code']); }

    /* Das Gateway antwortet mit 200 auch dann, wenn es den Befehl abgelehnt
     * hat - der eigentliche Bescheid steht im Rumpf. Ohne diese Pruefung
     * meldete das Plugin Erfolg, waehrend nichts geschehen ist. */
    $d = wp_json($a);
    if (is_array($d) && isset($d['message']) && strtolower((string) $d['message']) !== 'ok') {
        return array(0, 'ABGELEHNT_' . strtoupper(preg_replace('/[^A-Za-z0-9]+/', '_',
            substr((string) $d['message'], 0, 40))));
    }
    return array(1, '');
}

/**
 * Einen GPIO des Gateways schalten.
 *
 * EMS-ESP fuehrt Ausgangspins als "analogsensor" - auch die digitalen. Der
 * Pin muss in der Weboberflaeche des Gateways vorher als Digital out
 * angelegt sein; ist er das nicht, antwortet das Gateway mit einem Fehler,
 * und der wird hier durchgereicht statt geschluckt.
 */
function wp_ems_gpio($cfg, $pin, $an)
{
    // Probemodus: nicht schreiben, nur melden. Siehe wp_probe().
    if (wp_probe()) { return array(1, 'PROBE'); }
    $pin = (int) $pin;
    if ($pin <= 0) { return array(1, 'GPIO_UNBENUTZT'); }
    $basis = wp_ems_basis($cfg);
    if ($basis === '') { return array(0, 'KEINE_ADRESSE'); }
    $g = wp_geheim();
    if (trim((string) $g['ems_token']) === '') { return array(0, 'KEIN_TOKEN'); }

    $a = wp_http('POST', $basis . '/api/analogsensor/setvalue',
        array('Content-Type: application/json',
              'Authorization: Bearer ' . trim((string) $g['ems_token'])),
        json_encode(array('value' => $an ? 1 : 0, 'id' => $pin)), 15);

    if ($a['fehler'] !== '') { return array(0, 'NICHT_ERREICHBAR'); }
    if ($a['code'] === 401 || $a['code'] === 403) { return array(0, 'TOKEN_ABGELEHNT'); }
    if ($a['code'] < 200 || $a['code'] >= 300) { return array(0, 'HTTP_' . $a['code']); }
    return array(1, '');
}

/**
 * Die Arbeitszahl aus den Energiezaehlern.
 *
 * Die CS5800i, CS6800i und die Buderus WLW176/186i fuehren beide Reihen als
 * Gesamtzaehler seit Inbetriebnahme:
 *
 *   nrgtotal    erzeugte Waerme in kWh   (Heizen, Kuehlen, Warmwasser)
 *   metertotal  eingesetzter Strom in kWh
 *
 * Aus zwei Gesamtstaenden wird eine Arbeitszahl fuer den Zeitraum dazwischen:
 *
 *   COP = (Waerme_neu - Waerme_alt) / (Strom_neu - Strom_alt)
 *
 * Der Quotient der GESAMTSTAENDE waere die Arbeitszahl seit Inbetriebnahme -
 * eine Zahl, die sich kaum noch bewegt und im Februar so aussieht wie im
 * Juli. Gefragt ist die der letzten Wochen.
 *
 * Deshalb wird stuendlich ein Zaehlerstand fortgeschrieben und der aelteste
 * innerhalb des Fensters als Vergleich genommen. Aeltere Staende fliegen
 * raus, sonst waechst die Datei unbegrenzt.
 *
 * Zwei Faelle geben BEWUSST nichts zurueck statt einer Zahl:
 *   - es liegt erst ein Stand vor (frisch eingerichtet),
 *   - im Fenster wurde weniger als eine Kilowattstunde Strom verbraucht.
 * Im zweiten Fall waere der Quotient aus zwei fast gleichen Zahlen ein
 * Zufallswert - im Sommer kaeme eine Arbeitszahl von 40 heraus.
 */
function wp_ems_cop($cfg, $roh, $tage)
{
    $leer = array('cop' => null, 'strom' => null, 'waerme' => null, 'grund' => '');

    $waerme = wp_pfad($roh, 'boiler.nrgtotal');
    if ($waerme === null) { $waerme = wp_pfad($roh, 'boiler.nrgsupptotal'); }
    $strom  = wp_pfad($roh, 'boiler.metertotal');
    if ($strom === null)  { $strom = wp_pfad($roh, 'boiler.nrgconstotal'); }

    if (!is_numeric($waerme) || !is_numeric($strom)) {
        $leer['grund'] = 'ZAEHLER_FEHLEN';
        return $leer;
    }
    $waerme = (float) $waerme;
    $strom  = (float) $strom;

    $datei = wp_datadir() . '/ems_zaehler.json';
    $reihe = is_file($datei) ? json_decode((string) @file_get_contents($datei), true) : array();
    if (!is_array($reihe)) { $reihe = array(); }

    $jetzt = time();
    $fenster = max(1, min(365, (int) $tage)) * 86400;

    // Nur behalten, was ins Fenster faellt - plus den einen Stand davor, denn
    // der ist der Vergleichspunkt fuer den Fensteranfang.
    $behalten = array();
    foreach ($reihe as $e) {
        if (!is_array($e) || !isset($e[0], $e[1], $e[2])) { continue; }
        if ($jetzt - (int) $e[0] <= $fenster) { $behalten[] = $e; }
    }
    // Harte Obergrenze - eine Schleife ohne Grenze ist eine Zeitbombe, und
    // ein Fenster von 365 Tagen ergaebe sonst 8760 Eintraege.
    if (count($behalten) > 1000) { $behalten = array_slice($behalten, -1000); }

    $letzter = $behalten ? $behalten[count($behalten) - 1] : null;
    if ($letzter === null || ($jetzt - (int) $letzter[0]) >= 3540) {
        $behalten[] = array($jetzt, round($waerme, 3), round($strom, 3));
        wp_json_schreiben($datei, $behalten);
    }

    if (count($behalten) < 2) {
        $leer['grund'] = 'ZU_WENIG_DATEN';
        return $leer;
    }
    $alt = $behalten[0];
    $d_waerme = $waerme - (float) $alt[1];
    $d_strom  = $strom  - (float) $alt[2];

    /* Ein Zaehler, der rueckwaerts laeuft, hat einen Neustart oder einen
     * Austausch hinter sich. Dann ist die alte Reihe wertlos - sie wird
     * verworfen statt eine negative Arbeitszahl zu melden. */
    if ($d_waerme < 0 || $d_strom < 0) {
        wp_json_schreiben($datei, array(array($jetzt, round($waerme, 3), round($strom, 3))));
        $leer['grund'] = 'ZAEHLER_ZURUECKGESETZT';
        return $leer;
    }
    if ($d_strom < 1.0) {
        $leer['grund'] = 'ZU_WENIG_ENERGIE';
        $leer['strom'] = round($d_strom, 1);
        $leer['waerme'] = round($d_waerme, 1);
        return $leer;
    }
    return array(
        'cop'    => round($d_waerme / $d_strom, 2),
        'strom'  => round($d_strom, 1),
        'waerme' => round($d_waerme, 1),
        'grund'  => '',
    );
}

/**
 * SG Ready bei EMS-ESP.
 *
 * Rueckgabe wie bei den anderen: array(ok, grund, beschreibung).
 */
function wp_ems_sg($cfg, $stufe, $stand)
{
    $stufe = max(1, min(WP_STUFEN, (int) $stufe));
    $getan = array();

    /* ---------------- Der echte Weg: zwei Klemmen ---------------- */
    if ($cfg['ems_sg_art'] === 'klemmen') {
        if ((int) $cfg['ems_gpio1'] <= 0 || (int) $cfg['ems_gpio4'] <= 0) {
            return array(0, 'KEINE_GPIO', '');
        }
        list($k1, $k4) = wp_sg_klemmen($stufe);
        list($ok1, $g1) = wp_ems_gpio($cfg, $cfg['ems_gpio1'], $k1);
        $getan[] = 'GPIO' . (int) $cfg['ems_gpio1'] . '=' . (int) $k1;
        if (!$ok1) { return array(0, $g1, implode(' ', $getan)); }
        list($ok4, $g4) = wp_ems_gpio($cfg, $cfg['ems_gpio4'], $k4);
        $getan[] = 'GPIO' . (int) $cfg['ems_gpio4'] . '=' . (int) $k4;
        return array($ok4, $g4, implode(' ', $getan));
    }

    /* ---------------- Die Nachbildung ----------------
     *
     * Stufe 1 schaltet den Heizbetrieb ab. Das ist NICHT dasselbe wie eine
     * EVU-Sperre: die Waermepumpe kennt bei einer echten Sperre ihre
     * Hoechstdauer und faengt danach von selbst wieder an. Hier haengt das
     * an wp_sg_sperre_abgelaufen() und damit am Plugin. Faellt der LoxBerry
     * aus, waehrend gesperrt ist, bleibt es aus - deshalb gibt es die
     * Hoechstdauer und deshalb steht sie in der Oberflaeche.
     *
     * Stufe 3 und 4 heben die RAUMTEMPERATUR an, nicht die Vorlauf-
     * temperatur. Zwei Gruende: es ist der Weg, den Bosch selbst fuer den
     * PV-Ueberschuss vorsieht (pvraiseheat wirkt genau dort), und die
     * Anlage rechnet die Vorlauftemperatur daraus mit ihrer eigenen
     * Heizkurve. Wer stattdessen selflowtemp beschreibt, uebergeht die
     * Kurve - und die naechste Berechnung der Anlage macht es wieder
     * rueckgaengig.
     */
    $basis = (float) $cfg['basis_soll'];
    $kreis = 'thermostat/hc' . (int) $cfg['ems_hc'];

    if ($stufe === 1) {
        list($ok, $grund) = wp_ems_schreiben($cfg, 'boiler', 'heatingactivated', false);
        $getan[] = 'boiler.heatingactivated=aus';
        return array($ok, $grund, implode(' ', $getan));
    }

    list($ok, $grund) = wp_ems_schreiben($cfg, 'boiler', 'heatingactivated', true);
    $getan[] = 'boiler.heatingactivated=ein';
    if (!$ok) { return array(0, $grund, implode(' ', $getan)); }

    if ($stufe === 2) {
        // Zurueck auf den gemerkten Grundsollwert. Ohne ihn wird nichts
        // geschrieben - sonst stellte das Plugin auf eine Zahl, die es sich
        // ausgedacht hat.
        if ($basis > 0) {
            list($ok, $grund) = wp_ems_schreiben($cfg, $kreis, 'seltemp', $basis);
            $getan[] = 'hc' . (int) $cfg['ems_hc'] . '.seltemp=' . $basis;
        }
        return array($ok, $grund, implode(' ', $getan));
    }

    if ($basis <= 0) { return array(0, 'KEIN_GRUNDSOLLWERT', implode(' ', $getan)); }
    $soll = $basis + ($stufe === 3 ? (float) $cfg['anhebung_3'] : (float) $cfg['anhebung_4']);
    list($ok, $grund) = wp_ems_schreiben($cfg, $kreis, 'seltemp', $soll);
    $getan[] = 'hc' . (int) $cfg['ems_hc'] . '.seltemp=' . $soll;
    if (!$ok) { return array(0, $grund, implode(' ', $getan)); }

    if ($stufe === 4 && !empty($cfg['ww_boost_4'])) {
        /* Einmalladung Warmwasser. Sie laeuft von selbst aus, sobald die
         * Stopptemperatur erreicht ist - deshalb wird sie bei Stufe 3 und 2
         * NICHT abgeschaltet. Ein Abschalten mittendrin liesse den Speicher
         * halb geladen zurueck. */
        list($ok, $grund) = wp_ems_schreiben($cfg, 'boiler', 'onetime', true);
        $getan[] = 'boiler.onetime=ein';
    }
    return array($ok, $grund, implode(' ', $getan));
}

/* ==================================================================
 * Gemeinsame Klammer
 * ================================================================== */

function wp_geraete_suchen($hersteller)
{
    switch ($hersteller) {
        case 'myuplink': return wp_mu_geraete();
        case 'onecta':   return wp_oc_geraete();
        case 'melcloud': return wp_ml_geraete();
        case 'vaillant': return wp_va_geraete();
        case 'emsesp':   return wp_ems_geraete();
    }
    return array();
}

function wp_lesen($cfg)
{
    switch ($cfg['hersteller']) {
        case 'myuplink': return wp_mu_lesen($cfg);
        case 'onecta':   return wp_oc_lesen($cfg);
        case 'melcloud': return wp_ml_lesen($cfg);
        case 'vaillant': return wp_va_lesen($cfg);
        case 'emsesp':   return wp_ems_lesen($cfg);
    }
    return array('ok' => 0, 'fehler' => 'KEIN_HERSTELLER', 'roh' => null);
}

/* ==================================================================
 * SG Ready
 *
 * Die vier Zustaende der Norm, so wie sie an den beiden Klemmen anliegen:
 *
 *   1  1:0  Sperre            EVU-Sperre, hoechstens zwei Stunden
 *   2  0:0  Normalbetrieb
 *   3  0:1  Einschaltempfehlung
 *   4  1:1  Anlaufbefehl      Zwang, z. B. bei PV-Ueberschuss
 * ================================================================== */

function wp_sg_klemmen($stufe)
{
    switch ((int) $stufe) {
        case 1: return array(1, 0);
        case 2: return array(0, 0);
        case 3: return array(0, 1);
        case 4: return array(1, 1);
    }
    return array(0, 0);
}

function wp_sg_stufe_aus_klemmen($k1, $k2)
{
    $k1 = $k1 ? 1 : 0;
    $k2 = $k2 ? 1 : 0;
    if ($k1 && !$k2) { return 1; }
    if (!$k1 && !$k2) { return 2; }
    if (!$k1 && $k2) { return 3; }
    return 4;
}

/**
 * Probemodus - zeigen, was geschrieben WUERDE, ohne zu schreiben.
 *
 * Dieses Plugin bedient fuenf Hersteller auf fuenf verschiedene Arten, und bei
 * vieren davon ist SG Ready nachgebildet. Was "Stufe 3" an DIESER Anlage
 * tatsaechlich ausloest, konnte man bisher nur herausfinden, indem man es
 * absetzt - also die Waermepumpe umfaehrt. Das ist eine schlechte Art, eine
 * Einrichtung zu pruefen.
 *
 * Der Schalter steht bewusst an den ACHT Schreibstellen und nicht in einer
 * zweiten Beschreibungsfunktion: eine zweite Stelle, die dasselbe erzeugt,
 * laeuft frueher oder spaeter auseinander - dann zeigte die Vorschau etwas
 * anderes an, als der Ernstfall tut, und das waere schlimmer als keine
 * Vorschau. So bleibt wp_sg_anwenden() die einzige Quelle: sie baut ihre
 * Beschreibung wie immer, nur die Schreibaufrufe geben "PROBE" zurueck.
 *
 * ACHTUNG bei Erweiterungen: wer eine neue Schreibfunktion aufnimmt, setzt
 * diese Zeile mit hinein. Der Reiter Test zaehlt die abgesicherten Stellen,
 * damit ein Vergessen auffaellt.
 */
function wp_probe($setzen = null)
{
    static $an = false;
    if ($setzen !== null) { $an = (bool) $setzen; }
    return $an;
}

/** Bildet dieser Hersteller SG Ready echt ab oder nur nach? */
function wp_sg_echt($hersteller)
{
    $i = wp_hersteller_info($hersteller);
    return $i ? (int) $i['sg_echt'] : 0;
}

/**
 * Den gewuenschten Zustand an die Waermepumpe bringen.
 *
 * Rueckgabe: array(ok, grund, beschreibung) - die Beschreibung sagt in
 * Klartext, WAS getan wurde. Bei einer Nachbildung ist das der wichtigste
 * Teil der Antwort: der Nutzer muss sehen, dass "Sperre" bei Daikin
 * "Heizkreis aus" heisst und nicht mehr.
 */
function wp_sg_anwenden($cfg, $stufe, $stand = null)
{
    $stufe = max(1, min(WP_STUFEN, (int) $stufe));
    if ($stand === null) { $stand = wp_stand(); }
    $basis = (float) $cfg['basis_soll'];

    switch ($cfg['hersteller']) {

        case 'myuplink':
            list($ok, $grund) = wp_mu_schreiben($cfg, $stufe);
            return array($ok, $grund, 'SGREADY=' . $stufe);

        case 'emsesp':
            return wp_ems_sg($cfg, $stufe, $stand);

        case 'onecta':
            // Nachgebildet. Es gibt bei Onecta keinen SG-Ready-Eingang.
            $getan = array();
            if ($stufe === 1) {
                list($ok, $grund) = wp_oc_setzen($cfg, 'climateControl', 'onOffMode', 'off');
                $getan[] = 'climateControl.onOffMode=off';
                return array($ok, $grund, implode(' ', $getan));
            }
            list($ok, $grund) = wp_oc_setzen($cfg, 'climateControl', 'onOffMode', 'on');
            $getan[] = 'climateControl.onOffMode=on';
            if (!$ok) { return array(0, $grund, implode(' ', $getan)); }

            /* OHNE GEMERKTEN GRUNDSOLLWERT WIRD ABGESAGT, NICHT GEMELDET.
             *
             * Bis 0.9.16 stand hier nur "if ($basis > 0)". Fehlte der
             * Grundsollwert, wurde die Anhebung stillschweigend uebersprungen
             * und der $ok des Einschaltbefehls zurueckgegeben - also ok=1.
             * myVAILLANT und EMS-ESP sagen an derselben Stelle korrekt
             * KEIN_GRUNDSOLLWERT ab; Onecta und MELCloud taten es nicht.
             *
             * Die Folge war nicht nur eine falsche Erfolgsmeldung, sondern
             * eine Sackgasse: wp_sg_durchsetzen() merkt sich daraufhin
             * stufe_gesetzt=3, und die Lernbedingung weiter unten in
             * wp_abrufen() verlangt ausdruecklich stufe_gesetzt===2. Der
             * Grundsollwert konnte danach NIE mehr gelernt werden, und weil
             * stufe_gesetzt bereits dem Wunsch entsprach, wurde auch nie
             * wieder geschaltet. In Loxone stand "Stufe 3", angehoben hat nie
             * jemand etwas. */
            /* STUFE 2 BRAUCHT KEINEN GRUNDSOLLWERT (Durchgangsbau 02.10.2026,
             * Bauliste C1, waermepumpe_agenten/code Befund 1). Normalbetrieb
             * heisst: einschalten und eine eigene Anhebung zuruecknehmen. Ohne
             * gemerkten Grundsollwert gibt es keine eigene Anhebung - dann wird
             * eingeschaltet und KEIN Sollwert geschrieben, wie bei EMS-ESP. Bis
             * 0.9.26 sagte auch Stufe 2 hier ab: nach dem Rueckfall aus der
             * Sperre ging jede Minute onOffMode=on hinaus, STUFE blieb 1, und das
             * Tagesbudget schmolz. Nur Stufe 3 und 4 sagen ab. */
            if ($basis <= 0 && $stufe !== 2) {
                return array(0, 'KEIN_GRUNDSOLLWERT', implode(' ', $getan));
            }
            if ($basis > 0) {
                $soll = $basis + ($stufe === 3 ? $cfg['anhebung_3'] : ($stufe === 4 ? $cfg['anhebung_4'] : 0));
                list($ok, $grund) = wp_oc_setzen($cfg, 'climateControl', 'temperatureControl', $soll,
                    '/operationModes/heating/setpoints/roomTemperature');
                $getan[] = 'Sollwert=' . $soll;
                if (!$ok) { return array(0, $grund, implode(' ', $getan)); }
            }
            if ($stufe === 4 && $cfg['ww_boost_4']) {
                list($ok, $grund) = wp_oc_setzen($cfg, 'domesticHotWaterTank', 'powerfulMode', 'on');
                $getan[] = 'Warmwasser-Zwang=on';
                if (!$ok) { return array(0, $grund, implode(' ', $getan)); }
            } elseif ($cfg['ww_boost_4']) {
                list($ok, $grund) = wp_oc_setzen($cfg, 'domesticHotWaterTank', 'powerfulMode', 'off');
                $getan[] = 'Warmwasser-Zwang=off';
            }
            return array($ok, $grund, implode(' ', $getan));

        case 'melcloud':
            // Nachgebildet. MELCloud kennt kein SG Ready.
            $felder = array();
            if ($stufe === 1) {
                $felder['Power'] = false;
                list($ok, $grund) = wp_ml_setzen($cfg, $felder);
                return array($ok, $grund, 'Power=false');
            }
            $felder['Power'] = true;
            /* Dieselbe Absage wie bei Onecta, myVAILLANT und EMS-ESP - siehe
             * die ausfuehrliche Begruendung im Onecta-Zweig. Ohne
             * Grundsollwert gaebe es hier nur Power=true, und das waere die
             * Meldung "Stufe 3 gesetzt" fuer einen Vorgang, bei dem nichts
             * angehoben wurde. */
            /* Stufe 2 ohne Grundsollwert: nur Power=true (Bauliste C1). Bis
             * 0.9.26 sagte auch Stufe 2 ab - nach dem Rueckfall aus der Sperre
             * blieb die Heizung bei MELCloud unbegrenzt aus (gemessen,
             * waermepumpe_agenten/code Befund 1). */
            if ($basis <= 0 && $stufe !== 2) {
                return array(0, 'KEIN_GRUNDSOLLWERT', 'Power=true');
            }
            if ($basis > 0) {
                $felder['SetTemperatureZone1'] = $basis
                    + ($stufe === 3 ? $cfg['anhebung_3'] : ($stufe === 4 ? $cfg['anhebung_4'] : 0));
            }
            if ($cfg['ww_boost_4']) {
                $felder['ForcedHotWaterMode'] = ($stufe === 4);
            }
            list($ok, $grund) = wp_ml_setzen($cfg, $felder);
            $t = array();
            foreach ($felder as $k => $v) { $t[] = $k . '=' . (is_bool($v) ? ($v ? 'true' : 'false') : $v); }
            return array($ok, $grund, implode(' ', $t));

        case 'vaillant':
            /* Nachgebildet. myVAILLANT kennt keinen SG-Ready-Eingang.
             *
             * Bewusst OHNE Ausschalten: die Anlage laesst sich ueber diese
             * Schnittstelle zwar in den Betriebsmodus OFF bringen, aber das
             * ist keine EVU-Sperre. Der Frostschutz und die Legionellen-
             * schaltung laufen dann nicht in gleicher Weise weiter, und im
             * Januar ist das kein Schoenheitsfehler. Die Sperre beendet
             * deshalb nur, was dieses Plugin selbst angehoben hat, und
             * schreibt sonst nichts.
             *
             * WER WIRKLICH SPERREN WILL, nimmt die beiden Klemmen am Geraet.
             * Bei dieser Anlage ist ohnehin der Multifunktionseingang der
             * vorgesehene Weg (Klemme S21 an der Hydraulikstation, im
             * sensoCOMFORT auf "Photovoltaik" gestellt).
             */
            $getan = array();
            if ($stufe === 1 || $stufe === 2) {
                list($ok, $grund) = wp_va_veto_ende($cfg);
                $getan[] = 'Schnellabweichung beendet';
                if ($ok && $cfg['ww_boost_4']) {
                    list($ok2, $grund2) = wp_va_ww_boost($cfg, false);
                    $getan[] = 'Warmwasser-Aufheizung aus';
                    if (!$ok2) { return array(0, $grund2, implode(' ', $getan)); }
                }
                if ($stufe === 1) {
                    $getan[] = 'KEINE Sperre gesendet - dafuer die Klemme';
                }
                return array($ok, $grund, implode(' ', $getan));
            }

            // Stufe 3 und 4: anheben. Ohne gemerkten Grundsollwert wird nicht
            // angehoben - sonst addiert sich die Anhebung bei jedem Durchlauf.
            if ($basis <= 0) {
                return array(0, 'KEIN_GRUNDSOLLWERT', '');
            }
            $soll = $basis + ($stufe === 3 ? $cfg['anhebung_3'] : $cfg['anhebung_4']);
            list($ok, $grund) = wp_va_veto($cfg, $soll, $cfg['veto_stunden']);
            $getan[] = 'Schnellabweichung ' . $soll . ' Grad fuer '
                     . (float) $cfg['veto_stunden'] . ' h';
            if (!$ok) { return array(0, $grund, implode(' ', $getan)); }

            if ($cfg['ww_boost_4']) {
                list($ok, $grund) = wp_va_ww_boost($cfg, $stufe === 4);
                $getan[] = 'Warmwasser-Aufheizung ' . ($stufe === 4 ? 'ein' : 'aus');
            }
            return array($ok, $grund, implode(' ', $getan));
    }
    return array(0, 'KEIN_HERSTELLER', '');
}

/**
 * Ist die Sperre zu lange her?
 *
 * SG Ready sieht fuer den Sperrzustand hoechstens zwei Stunden vor. Bleibt
 * Loxone haengen oder faellt der Miniserver aus, waehrend gerade gesperrt
 * ist, stuende die Heizung sonst unbegrenzt still - im Januar ist das kein
 * Schoenheitsfehler. Deshalb faellt die Sperre nach der eingestellten Zeit
 * von selbst auf Normalbetrieb zurueck.
 */
function wp_sg_sperre_abgelaufen($cfg, $stand)
{
    if ((int) $stand['stufe_gesetzt'] !== 1) { return false; }
    if ((int) $stand['stufe_zeit'] <= 0) { return false; }
    return (time() - (int) $stand['stufe_zeit']) > ((int) $cfg['sperre_max'] * 60);
}

/**
 * Ist die Anhebung (Stufe 3 oder 4) zu lange her? (Entscheidung Nr. 31, Bauliste C6)
 *
 * Bis 0.9.26 hatte nur die Sperre eine Hoechstdauer. Fiel Loxone waehrend
 * Stufe 4 aus, blieben Onecta, MELCloud und EMS-ESP dauerhaft angehoben
 * (+5 K und Warmwasser-Zwang; gemessen an EMS-ESP, waermepumpe_agenten/code
 * Befund 10). Die Grenze ist eine eigene Einstellung, ab Werk wie die Sperre.
 */
function wp_sg_anhebung_abgelaufen($cfg, $stand)
{
    $s = (int) $stand['stufe_gesetzt'];
    if ($s !== 3 && $s !== 4) { return false; }
    if ((int) $stand['stufe_zeit'] <= 0) { return false; }
    return (time() - (int) $stand['stufe_zeit']) > ((int) $cfg['anhebung_max'] * 60);
}

/** Laufzeit der myVAILLANT-Schnellabweichung in Sekunden - dieselbe Grenze wie
 *  beim Senden in wp_va_veto(). */
function wp_va_veto_sekunden($cfg)
{
    return (int) round(max(0.5, min(24, (float) $cfg['veto_stunden'])) * 3600);
}

/**
 * Hat die Cloud die Schnellabweichung schon selbst beendet? (Nr. 31, Bauliste C6)
 *
 * myVAILLANT stellt die Anhebung nach veto_stunden von allein zurueck. Bis
 * 0.9.26 meldete das Plugin danach weiter STUFE=4 (retained), obwohl nichts
 * mehr angehoben war.
 */
function wp_va_veto_abgelaufen($cfg, $stand)
{
    $s = (int) $stand['stufe_gesetzt'];
    if ($s !== 3 && $s !== 4) { return false; }
    if ((int) $stand['stufe_zeit'] <= 0) { return false; }
    return (time() - (int) $stand['stufe_zeit']) >= wp_va_veto_sekunden($cfg);
}

/**
 * Die Stufe, die WIRKLICH gilt (Entscheidung Nr. 5 und 31, Bauliste C5).
 *
 * Bis 0.9.26 stand hier stufe_gesetzt ?: sg_stufe - vor dem ersten Schalten
 * also die gewuenschte Stufe, und nach einem gescheiterten Schalten die
 * angeforderte: "STUFE=4" retained, obwohl die Waermepumpe nie geschaltet
 * wurde (gemessen, waermepumpe_agenten/mqtt Befund 1, code Befund 5). Jetzt:
 * "-", solange nichts gesetzt ist; bei myVAILLANT nach Ablauf der
 * Schnellabweichung 2.
 */
function wp_stufe_gilt($stand, $cfg)
{
    $s = (int) $stand['stufe_gesetzt'];
    if ($s <= 0) { return '-'; }
    if ($cfg['hersteller'] === 'vaillant' && wp_va_veto_abgelaufen($cfg, $stand)) { return 2; }
    return $s;
}

/* Gleichwert-Fenster der Befehlsbremse in Sekunden (X-7, Entscheidung Nr. 19). */
define('WP_GLEICHWERT_SEKUNDEN', 60);

/** Kleinster Abstand zwischen zwei Versuchen desselben gescheiterten
 *  Schreibbefehls: max(takt, mindesttakt) (Bauliste C2). */
function wp_wiederholabstand($cfg)
{
    $info = wp_hersteller_info($cfg['hersteller']);
    return max((int) $cfg['takt'], $info ? (int) $info['mindesttakt'] : 60);
}

/**
 * Darf ein gescheiterter Schreibbefehl jetzt wiederholt werden? (Bauliste C2)
 *
 * Bis 0.9.26 ging derselbe gescheiterte SG-Befehl in JEDEM Cron-Lauf erneut
 * hinaus - bei Onecta war das Tagesbudget nach rund drei Stunden leer, danach
 * wurde 24 h lang auch nicht mehr gelesen (gemessen, waermepumpe_agenten/code
 * Befund 2).
 *
 * Zwei Grenzen: der Abstand max(takt, mindesttakt) seit dem letzten
 * Fehlschlag, und bei einem Hersteller mit Tagesbudget hoechstens
 * budget_schreiben Wiederholungen in 24 h (gleitend) - die Wiederholungen
 * leben von der Reserve fuers Schalten, nie vom Lesen.
 *
 * Rueckgabe '' = darf, sonst der Grund. Eine erlaubte Wiederholung wird in
 * $stand['wdh_liste'] vermerkt; der Aufrufer schreibt den Stand VOR dem
 * Senden.
 */
function wp_wiederholung_pruefen($cfg, $fehl_zeit, &$stand)
{
    if ((int) $fehl_zeit > 0 && (time() - (int) $fehl_zeit) < wp_wiederholabstand($cfg)) {
        return 'WIEDERHOLUNG_GEBREMST';
    }
    $info = wp_hersteller_info($cfg['hersteller']);
    if ($info && !empty($info['budget'])) {
        $grenze = time() - 86400;
        $l = isset($stand['wdh_liste']) && is_array($stand['wdh_liste']) ? $stand['wdh_liste'] : array();
        $l = array_values(array_filter($l, function ($t) use ($grenze) { return (int) $t > $grenze; }));
        $stand['wdh_liste'] = $l;
        if (count($l) >= (int) $cfg['budget_schreiben']) {
            return 'WIEDERHOLUNG_RESERVE_AUFGEBRAUCHT';
        }
        $stand['wdh_liste'][] = time();
    }
    return '';
}

/* ==================================================================
 * MQTT
 * ================================================================== */

function wp_mqtt_zustand()
{
    $p = wp_paths();
    $aus = array('gefunden' => false, 'udpport' => 0, 'autostart' => false, 'fassung' => 0,
                 'broker' => '', 'brokerport' => 0, 'user' => '', 'pw' => '');
    /* Ohne Wurzel gibt es keine general.json. Bis 0.9.22 wurde der Pfad mit
     * leerem home gebildet und lautete /config/system/general.json ab der
     * Laufwerkswurzel - was dort lag, bestimmte den UDP-Port (in WSL gemessen,
     * Pruefung-WaermepumpeCloud-0.9.23, Fall T3). */
    if ($p['home'] === '') { return $aus; }
    $f = $p['home'] . '/config/system/general.json';
    if (!is_file($f)) { return $aus; }
    $d = json_decode((string) @file_get_contents($f), true);
    if (!isset($d['Mqtt']) || !is_array($d['Mqtt'])) { return $aus; }
    $aus['gefunden'] = true;
    $aus['udpport'] = isset($d['Mqtt']['Udpinport']) ? (int) $d['Mqtt']['Udpinport'] : 0;
    $aus['autostart'] = gesund_autostart(isset($d['Mqtt']['Gatewayautostart']) ? $d['Mqtt']['Gatewayautostart'] : null); // NICHT 'Autostart' - den Schluessel gibt es nicht (Fehlerklasse ACTiKamera 1.9.2)
    /* Broker und Anmeldung - NUR fuer die Rueckfrage, ob ein Altwert noch
     * zurueckbehalten steht (wp_mqtt_behalten_fragen()). Gesendet wird
     * weiterhin ueber den UDP-Eingang des Gateways. Das Kennwort steht nie in
     * einem Protokoll, einer Ausgabe oder auf einer Kommandozeile - nur im
     * CONNECT-Paket. Schluessel wie bm_mqtt_zustand() (BatterieBMS 0.9.28). */
    foreach (array('broker' => 'Brokerhost', 'user' => 'Brokeruser', 'pw' => 'Brokerpass') as $wp_k => $wp_s) {
        $aus[$wp_k] = isset($d['Mqtt'][$wp_s]) && is_scalar($d['Mqtt'][$wp_s]) ? (string) $d['Mqtt'][$wp_s] : '';
    }
    $aus['brokerport'] = isset($d['Mqtt']['Brokerport']) && is_scalar($d['Mqtt']['Brokerport'])
        ? (int) $d['Mqtt']['Brokerport'] : 0;
    /* Die FASSUNG des MQTT-Gateways, ab Werk 1. Sie entscheidet, was der
     * Anwender eintragen muss: unter V1 jedes Thema von Hand, ab V2
     * erscheint die Themengruppe von selbst in den Subscriptions.
     * 0 heisst "nicht feststellbar" - dann wird nichts behauptet,
     * sondern es werden beide Faelle genannt. */
    $aus['fassung'] = isset($d['Mqtt']['Gatewayversion'])
        ? (int) $d['Mqtt']['Gatewayversion'] : 0;
    return $aus;
}

/**
 * Die Abo-Datei fuer das MQTT-Gateway (NEU 0.9.20).
 *
 * Das Gateway liest `config/plugins/<Ordner>/mqtt_subscriptions.cfg` und
 * abonniert jede Zeile - belegt im Quelltext des Geraets
 * (`sbin/mqttgateway.pl`: get_plugins -> watch -> read_file -> subscribe)
 * und am laufenden Gateway V1 an Midea2Lox (Regeln/07, 13.09.2026). Bis
 * 0.9.19 musste der Anwender das Abo von Hand eintragen; am Geraet stand es
 * am 17.09.2026 nicht, es kam also nichts am Miniserver an.
 *
 * Das Archiv liefert die Datei mit dem Vorgabepraefix aus. Wer das Praefix
 * aendert, bekaeme nach jedem Update wieder `waermepumpe/#` - deshalb zieht
 * der Minutentakt sie nach, und zwar nur, wenn der Inhalt abweicht.
 *
 * KEIN Kommentar in die Datei: eine Zeile, die mit '#' beginnt, waere ein
 * Abonnement auf saemtliche Themen des Brokers. Ist MQTT ausgeschaltet,
 * bleibt die Datei leer - dann abonniert das Gateway nichts von hier.
 *
 * Rueckgabe: array(ok|fehlt|abweichend, Ist, Soll).
 */
function wp_abo_datei($cfg = null)
{
    if ($cfg === null) { $cfg = wp_config(); }
    $soll = empty($cfg['mqtt_ein']) ? '' : $cfg['mqtt_topic'] . '/#';
    $datei = wp_paths()['abo'];
    if (!is_file($datei)) { return array('fehlt', '', $soll); }
    $ist = trim((string) @file_get_contents($datei));
    return array($ist === $soll ? 'ok' : 'abweichend', $ist, $soll);
}

/** Datei auf den Sollinhalt bringen, wenn sie abweicht. Rueckgabe: ok. */
function wp_abo_nachziehen($cfg = null)
{
    if ($cfg === null) { $cfg = wp_config(); }
    list($lage, $ist, $soll) = wp_abo_datei($cfg);
    if ($lage === 'ok') { return true; }
    $datei = wp_paths()['abo'];
    if (!is_dir(dirname($datei))) { @mkdir(dirname($datei), 0775, true); }
    $tmp = $datei . '.' . getmypid() . '.neu';
    if (@file_put_contents($tmp, $soll) === strlen($soll) && @rename($tmp, $datei)) {
        @chmod($datei, 0644);
        wp_log('mqtt_subscriptions.cfg nachgezogen: "' . $ist . '" -> "' . $soll . '"', 'abo_' . md5($soll));
        return true;
    }
    if (is_file($tmp)) { @unlink($tmp); }
    wp_log('mqtt_subscriptions.cfg liess sich nicht schreiben (' . $datei . ').', 'abo_fehler_' . md5($datei));
    return false;
}

/**
 * Der Hinweis zum MQTT-Abo - in der Fassung, die zum GATEWAY passt.
 *
 * Bis hierher stand an den Ausgabestellen unbedingt "Ohne diesen Eintrag
 * kommt am Miniserver nichts an". Das gilt fuer Gateway V1, wo jedes Thema
 * von Hand einzutragen ist. Ab V2 erscheint die Themengruppe von selbst in
 * den Subscriptions - der Satz schickte jeden V2-Anwender zu einem
 * Eingabeplatz, den es nicht gibt.
 *
 * Drei Ausgaenge, nicht zwei: ist die Fassung nicht feststellbar, werden
 * BEIDE Faelle genannt statt einer behauptet.
 */
function wp_abo_text()
{
    $m = wp_mqtt_zustand();
    $f = isset($m['fassung']) ? (int) $m['fassung'] : 0;
    if ($f <= 0) {
        return wp_t('MQTT.ABO_UNBEKANNT');
    }
    $gemessen = ' <span class="sm-mono">'
              . sprintf(wp_t('MQTT.ABO_GEMESSEN'), $f) . '</span>';
    if ($f < 2) {
        /* Gateway V1: die Abo-Datei traegt das Abo. Steht sie richtig, ist
         * von Hand nichts einzutragen; sonst gilt der alte Hinweis. */
        list($lage) = wp_abo_datei();
        if ($lage === 'ok') { return wp_t('MQTT.ABO_V1_DATEI') . $gemessen; }
    }
    return wp_t($f >= 2 ? 'MQTT.ABO_V2' : 'MQTT.ABO_WARNUNG') . $gemessen;
}


/**
 * Einen Wert fuer den UDP-Eingang des MQTT-Gateways unschaedlich machen.
 *
 * Das Gateway liest ZEILENWEISE. Ein Zeilenumbruch im Wert - aus einer
 * Fehlermeldung, einem Geraetenamen oder der Ausgabe eines Systembefehls -
 * zerlegt die Uebertragung, und aus den Bruchstuecken bildet das Gateway
 * erfundene Themen. Ein Tabulator schadet ebenso, weil Leerzeichen Thema und
 * Wert trennt.
 */
function wp_mqtt_wert_saeubern($v)
{
    $wert = str_replace(array("\r\n", "\r", "\n", "\t"), ' ', (string) $v);
    return trim(preg_replace('/ {2,}/', ' ', $wert));
}

/**
 * Retain je Thema - Hausstandard seit 03.09.2026 (Regeln/07).
 *
 * Zustaende retained, damit Loxone nach einem Neustart des Miniservers oder
 * des Gateways sofort den Stand hat; Messwerte mit Zeitbezug nicht, damit
 * nach einem Ausfall kein alter Wert als aktuell erscheint; das Lebenszeichen
 * nie. Bis 0.9.19 ging alles mit 'publish' hinaus - am Geraet gemessen
 * 17.09.2026: fuenf Themen je Durchlauf, "--retained-only" auf waermepumpe/#
 * lieferte null (Kontrollfall beschattung/#: zehn).
 *
 * Entschieden wird hier, je Thema, nicht am Aufruf (Regeln/07, ACTiKamera).
 * Ein Thema ohne Eintrag geht 'publish' hinaus - ein unbekanntes Thema soll
 * nicht auf Dauer im Broker stehenbleiben. Die Pruefzeile im Reiter Test
 * haelt diese Tabelle in beide Richtungen gegen wp_statusfelder().
 *
 * Die Abwaegungen - Pruefrage je Thema (Regeln/07, Abschnitt 3): WER stellt
 * das fest, die Waermepumpe oder der Dienst ueber sich selbst?
 *   ALTER               waechst von selbst, ist das Lebenszeichen -> nie
 *   OK                  Erfolg des EIGENEN Abrufs (wp_abrufen)     -> nie
 *   STOERUNG            eigene Fehlabrufe in Folge (fehler_folge)  -> nie
 *   BUDGET              gilt nur fuer den heutigen Tag            -> nicht
 *   TAKTE, LAUFZEIT,    zaehlen seit Mitternacht bzw. am
 *   LAUFANTEIL          bisherigen Tag                            -> nicht
 *   COP, STROM, WAERME  Summen ueber die letzten cop_tage Tage bis
 *                       jetzt - allein durch die Uhr falsch       -> nicht
 *   SOLL, VLSOLL,       zuletzt gueltiger Sollwert bzw. Einstellung
 *   WWSOLL, HEIZKURVE   der Anlage                                -> retained
 *   BETRIEBSART         Einstellung der Anlage (NEU 0.9.39)       -> retained
 *   KOMPRESSOR, EIN,    Zustaende, die die Anlage meldet          -> retained
 *   WWZWANG
 *   STUFE               zuletzt gesetzter SG-Ready-Sollzustand    -> retained
 *
 * BERICHTIGT in 0.9.23. Von 0.9.20 bis 0.9.22 gingen OK, STOERUNG, COP, STROM
 * und WAERME retained hinaus (Bestandsliste
 * Bestand-2026-09-18/klasse-E/Dienstzustand-retained_2026-09-19.md). OK und
 * STOERUNG stellt der Dienst aus seinem EIGENEN Fehlschlag fest; stirbt er
 * nach der Erholung, stuende "0 Fehler, alles in Ordnung" fuer immer im
 * Broker (Entscheidungen des Hausherrn vom 18./19.09.2026). Eine Stoerung,
 * die die Waermepumpe SELBST meldet, liest diese Linie nicht (wp_felder()
 * kennt kein solches Feld) - es gibt also nichts, das als Geraetezustand
 * retained daneben stehen muesste. Der Zeitraum von COP, STROM und WAERME
 * wandert mit der Uhr; ein zurueckbehaltener Wert beschreibt nach einem Tag
 * einen anderen Zeitraum, als er vorgibt (Hausanwendung "Werte, die allein
 * durch die Uhr falsch werden", Spotpreis-Tibber 0.9.19). Die Altwerte raeumt
 * wp_mqtt_altlast_pruefen() einmal ab. Gemessen am empfangenen Datagramm,
 * Pruefung-WaermepumpeCloud-0.9.23, Faelle R1-R5.
 */
function wp_retain_tabelle()
{
    return array(
        'OK' => 0, 'STUFE' => 1, 'ALTER' => 0, 'BUDGET' => 0, 'STOERUNG' => 0,
        'AUSSEN' => 0, 'VORLAUF' => 0, 'VLSOLL' => 1, 'HEIZKURVE' => 1,
        'RUECKLAUF' => 0, 'RAUM' => 0, 'SOLL' => 1, 'WW' => 0, 'WWSOLL' => 1,
        'LEISTUNG' => 0, 'KOMPRESSOR' => 1, 'WWZWANG' => 1, 'EIN' => 1, 'BETRIEBSART' => 1,
        'COP' => 0, 'STROM' => 0, 'WAERME' => 0,
        'SPREIZUNG' => 0, 'TAKTE' => 0, 'LAUFZEIT' => 0, 'LAUFANTEIL' => 0,
    );
}

/** Themen, die NIE retained sein duerfen (Lebenszeichen, Aussagen des Dienstes
 *  ueber sich selbst, Werte mit Zeitbezug). Die Pruefzeile im Reiter Test haelt
 *  wp_retain_tabelle() dagegen. */
function wp_nie_retained()
{
    return array_merge(array('OK', 'ALTER', 'STOERUNG', 'BUDGET', 'COP', 'STROM', 'WAERME',
                 'TAKTE', 'LAUFZEIT', 'LAUFANTEIL'), array_keys(wp_lebenszeichen_themen()));
}

/**
 * Das Lebenszeichen ueber MQTT (Regeln/07, Abschnitt 3; Bauliste M2,
 * waermepumpe_agenten/mqtt Befund 6). Fluechtig, nie retained, bei JEDEM
 * Cron-Lauf - auch wenn kein Abruf faellig ist.
 *   status/ts       Unix-Sekunden des letzten erfolgreichen Abrufs, 0 = noch nie
 *   status/zaehler  zaehlt je Cron-Lauf 0 bis 999 und beginnt dann von vorn
 * Bis 0.9.26 gab es keines: ALTER ist im Gesundbetrieb ueber MQTT immer 0, und
 * ein toter Dienst war von einem gesunden nicht zu unterscheiden. ALTER behaelt
 * seine Bedeutung. Eine Quelle fuer Sendecode und Themenliste der Oberflaeche.
 */
function wp_lebenszeichen_themen()
{
    /* Gruppe 4 / MQTT (0.9.35, Entwurf wp 2.2 a, E5): dazu status/ok in JEDEM Cron-Lauf - dieselbe Rechnung wie
     * OK (wp_ausgabewerte()). Nur so kommt "keine frischen Werte" auch bei leerem Tagesbudget oder ohne
     * Abrufversuch an; OK selbst geht nur mit einem Abruf hinaus. Nie retained (wp_nie_retained()). */
    return array('status/ts' => 'MQTT.LZ_TS', 'status/zaehler' => 'MQTT.LZ_ZAEHLER', 'status/ok' => 'MQTT.LZ_OK');
}

/** Themen, die eine veroeffentlichte Fassung (0.9.20 bis 0.9.22) retained
 *  gesendet hat und die heute fluechtig gehen: ihre Altwerte stehen noch im
 *  Broker und werden abgeraeumt. */
function wp_mqtt_frueher_retained()
{
    return array('OK', 'STOERUNG', 'COP', 'STROM', 'WAERME');
}

/** Ging dieses Thema in irgendeiner veroeffentlichten Fassung retained hinaus? */
function wp_mqtt_je_retained($name)
{
    $t = wp_retain_tabelle();
    return !empty($t[$name]) || in_array((string) $name, wp_mqtt_frueher_retained(), true);
}

/** Was bei einem FEHLGESCHLAGENEN Abruf ueber MQTT hinausgeht: nur das Signal. */
function wp_mqtt_signalfelder()
{
    return array('OK', 'STUFE', 'ALTER', 'BUDGET', 'STOERUNG');
}

/** 'retain' oder 'publish' fuer genau diesen Wert. Ein leerer Wert geht nie
 *  retained hinaus: eine leere Nutzlast LOESCHT ein zurueckbehaltenes Thema. */
function wp_mqtt_befehl($name, $wert)
{
    $t = wp_retain_tabelle();
    if (!isset($t[$name]) || !$t[$name]) { return 'publish'; }
    return wp_mqtt_wert_saeubern($wert) === '' ? 'publish' : 'retain';
}

/**
 * Den Broker der Anlage fragen, welche dieser Themen zurueckbehalten stehen.
 *
 * Rueckgabe: array('lage' => 'ok'|'unbekannt', 'belegt' => array(thema => wert))
 *   ok         der Broker hat das Abonnement bestaetigt; was nicht unter
 *              'belegt' steht, steht nicht zurueckbehalten da
 *   unbekannt  keine Wurzel, kein Mqtt-Abschnitt, keine Verbindung,
 *              Anmeldung abgewiesen oder keine Bestaetigung
 *
 * Warum fragen: gesendet wird ueber den UDP-Eingang des Gateways, und dort
 * meldet der Absender auch fuer ein verworfenes Datagramm Erfolg (Regeln/07,
 * "Ein Absender merkt nichts davon"; am Geraet verwarf der Eingang 7 von 10).
 * Ein Merker "abgeraeumt" nach einem einzigen Senden luegt dann.
 *
 * MQTT 3.1.1 von Hand - CONNECT, SUBSCRIBE (QoS 0), DISCONNECT -, ohne fremde
 * Bibliothek; uebernommen aus BatterieBMS 0.9.28 (bm_mqtt_behalten_fragen),
 * dort aus ZendureSolarFlow 0.9.26. Die Anmeldung nimmt Brokeruser/Brokerpass
 * aus der general.json; das Kennwort steht nur im CONNECT-Paket.
 */
function wp_mqtt_behalten_fragen(array $themen)
{
    $aus = array('lage' => 'unbekannt', 'belegt' => array());
    $soll = array();
    foreach ($themen as $t) {
        if ((string) $t !== '') { $soll[(string) $t] = true; }
    }
    if (!$soll) {
        $aus['lage'] = 'ok';
        return $aus;
    }
    $m = wp_mqtt_zustand();
    if (!$m['gefunden']) { return $aus; }
    $host = trim((string) $m['broker']);
    if ($host === '' || $host === 'localhost') { $host = '127.0.0.1'; }
    $port = (int) $m['brokerport'];
    if ($port <= 0 || $port > 65535) { $port = 1883; }
    $s = @stream_socket_client('tcp://' . $host . ':' . $port, $errno, $errstr, 2);
    if (!$s) { return $aus; }
    stream_set_timeout($s, 1);

    $zk = function ($t) { return pack('n', strlen($t)) . $t; };
    $laenge = function ($n) {
        $o = '';
        do {
            $b = $n % 128;
            $n = intdiv($n, 128);
            if ($n > 0) { $b |= 128; }
            $o .= chr($b);
        } while ($n > 0);
        return $o;
    };
    /* Genau $n Bytes lesen oder null - bei Zeitablauf und Verbindungsende. */
    $lies = function ($n) use ($s) {
        $d = '';
        /* bis 0.9.39 ohne Frist: ein Broker, der ein Paket ankuendigt und nur tropfenweise liefert, hielt den Leser fest. Schweigt er ganz, greift schon stream_set_timeout(). */
        $lies_bis = microtime(true) + 5.0;
        while (strlen($d) < $n) {
            if (microtime(true) >= $lies_bis) { return null; }
            $t = @fread($s, $n - strlen($d));
            if ($t === false || $t === '') {
                $meta = stream_get_meta_data($s);
                if (!empty($meta['timed_out']) || !empty($meta['eof']) || feof($s)) { return null; }
                continue;
            }
            $d .= $t;
        }
        return $d;
    };
    $paket = function () use ($lies) {
        $k = $lies(1);
        if ($k === null) { return null; }
        $n = 0; $mult = 1;
        for ($i = 0; $i < 4; $i++) {
            $b = $lies(1);
            if ($b === null) { return null; }
            $n += (ord($b) & 127) * $mult;
            $mult *= 128;
            if (!(ord($b) & 128)) { break; }
        }
        $r = ($n > 0) ? $lies($n) : '';
        return ($r === null) ? null : array(ord($k), $r);
    };

    $benutzer = (string) $m['user'];
    $kennwort = (string) $m['pw'];
    $flags = 0x02;                                  // saubere Sitzung
    $nutz = $zk('wprueck' . getmypid());
    if ($benutzer !== '') {
        $flags |= 0x80;
        // Ein Kennwort ohne Benutzer laesst MQTT 3.1.1 nicht zu.
        if ($kennwort !== '') { $flags |= 0x40; }
        $nutz .= $zk($benutzer);
        if ($kennwort !== '') { $nutz .= $zk($kennwort); }
    }
    $kopf = $zk('MQTT') . chr(4) . chr($flags) . pack('n', 10);
    // Erfolg heisst: das ganze Paket ging hinaus (Bauart B, Regeln/03).
    $verbinden = chr(0x10) . $laenge(strlen($kopf . $nutz)) . $kopf . $nutz;
    if (@fwrite($s, $verbinden) === strlen($verbinden)) {
        $ack = $paket();
        if ($ack !== null && ($ack[0] >> 4) === 2 && strlen($ack[1]) >= 2 && ord($ack[1][1]) === 0) {
            $sub = pack('n', 1);
            foreach (array_keys($soll) as $t) {
                $sub .= $zk($t) . chr(0);
            }
            @fwrite($s, chr(0x82) . $laenge(strlen($sub)) . $sub);
            $bestaetigt = false;
            $ende = microtime(true) + 3.0;
            while (microtime(true) < $ende) {
                $pk = $paket();
                if ($pk === null) { break; }           // Zeitablauf: nichts mehr gekommen
                $art = $pk[0] >> 4;
                if ($art === 9) {
                    /* Je Filter ein Rueckgabebyte hinter der Paketkennung, in der
                       Reihenfolge des SUBSCRIBE; ab 0x80 heisst abgelehnt (etwa
                       durch eine ACL). Danach schickt der Broker nichts - ungeprueft
                       hiesse das "nichts belegt", und der Merker laege auf einer
                       Antwort, die keine war (in WSL gemessen, Pruefung-WaermepumpeCloud-0.9.24,
                       Faelle S3, S4, S7, S9, S11). Bauart bw_mqtt_behalten_liste(),
                       Beschattungswaechter 0.9.21. */
                    $rc = (string) substr($pk[1], 2);
                    if (strlen($rc) !== count($soll)) { break; }
                    $abgelehnt = false;
                    for ($i = 0; $i < strlen($rc); $i++) {
                        if (ord($rc[$i]) >= 0x80) { $abgelehnt = true; }
                    }
                    if ($abgelehnt) { break; }
                    $bestaetigt = true;
                    // Zurueckbehaltenes kommt unmittelbar nach dem SUBACK.
                    $ende = min($ende, microtime(true) + 1.0);
                } elseif ($art === 3 && strlen($pk[1]) >= 2) {
                    $tl = unpack('n', substr($pk[1], 0, 2));
                    $t = substr($pk[1], 2, $tl[1]);
                    $versatz = 2 + $tl[1] + ((($pk[0] >> 1) & 3) > 0 ? 2 : 0);
                    $wert = (string) substr($pk[1], $versatz);
                    if (isset($soll[$t]) && ($pk[0] & 1) && $wert !== '') {
                        $aus['belegt'][$t] = $wert;
                    }
                }
            }
            if ($bestaetigt) { $aus['lage'] = 'ok'; }
        }
        @fwrite($s, chr(0xE0) . chr(0));
    }
    fclose($s);
    return $aus;
}

/**
 * Welche Altwerte muessen in DIESEM Senden noch abgeraeumt werden?
 *
 * $namen: Themen ohne Praefix, die gleich fluechtig gesendet werden und in
 * einer Vorfassung retained hinausgingen (wp_mqtt_frueher_retained()).
 * Rueckgabe: array(name => true) - fuer diese geht unmittelbar vor dem
 * gueltigen Wert die leere retain-Nutzlast hinaus (wp_mqtt_senden()).
 *
 * Je Thema, bis der Merker es fuehrt:
 *   Broker sagt "steht nicht da"  -> Merker, nichts abraeumen
 *   Broker sagt "steht da"        -> abraeumen, KEIN Merker - beim naechsten
 *                                    Senden wird wieder gefragt
 *   Broker nicht zu fragen        -> abraeumen, kein Merker
 * Der Merker liegt im Datenordner, eine Zeile "leer-bestaetigt <praefix>/
 * <name>" je Thema. Ein anderes Praefix traegt andere Zeilen, und keine
 * Vorfassung dieser Linie hat je einen Merker dieser Form geschrieben - ein
 * fremder zaehlt also nicht als erledigt (gemessen, Fall R12).
 * purge_installation raeumt den Merker bei jedem Upgrade mit ab; dann wird
 * genau einmal nachgefragt. Bauart BatterieBMS 0.9.28.
 */
function wp_mqtt_altlast_pruefen($praefix, array $namen)
{
    $datei = wp_datadir() . '/.mqtt_altlast_geraeumt';
    $kennung = 'leer-bestaetigt ';
    $zeilen = is_file($datei) ? preg_split('/\r?\n/', (string) @file_get_contents($datei)) : array();
    $bestaetigt = array_flip(array_map('trim', $zeilen));
    $offen = array();
    foreach ($namen as $n) {
        $voll = $praefix . '/' . $n;
        if (isset($bestaetigt[$kennung . $voll])) { continue; }
        $offen[(string) $n] = $voll;
    }
    if (!$offen) { return array(); }
    $f = wp_mqtt_behalten_fragen(array_values($offen));
    if ($f['lage'] !== 'ok') {
        wp_log('MQTT: der Broker liess sich nicht befragen, ob unter ' . implode(', ', $offen)
             . ' noch ein zurueckbehaltener Wert einer Vorfassung steht. Er wird deshalb bei '
             . 'jedem Senden geloescht, bis der Broker antwortet.',
               'mqtt_rueckfrage_' . md5(implode(',', $offen)));
        return array_fill_keys(array_keys($offen), true);
    }
    $raeumen = array();
    $neu = array();
    foreach ($offen as $n => $voll) {
        if (isset($f['belegt'][$voll])) {
            $raeumen[$n] = true;
            continue;
        }
        $neu[] = $kennung . $voll;
    }
    if ($neu) {
        $alt = array();
        foreach ($zeilen as $z) {
            $z = trim((string) $z);
            if (strpos($z, $kennung) === 0) { $alt[] = $z; }
        }
        $alle = array_values(array_unique(array_merge($alt, $neu)));
        if (@file_put_contents($datei, implode("\n", $alle) . "\n", LOCK_EX) === false) {
            wp_log('MQTT: der Merker ' . $datei . ' liess sich nicht schreiben - der Broker wird '
                 . 'beim naechsten Senden wieder gefragt.', 'mqtt_merker_' . md5($datei));
        } else {
            wp_log('MQTT: vom Broker bestaetigt, kein zurueckbehaltener Altwert mehr unter '
                 . implode(', ', array_map(function ($z) use ($kennung) {
                     return substr($z, strlen($kennung));
                 }, $neu)) . '. Diese Themen gehen fluechtig hinaus.');
        }
    }
    return $raeumen;
}

function wp_mqtt_senden($werte)
{
    $cfg = wp_config();
    if (empty($cfg['mqtt_ein'])) { return false; }
    $m = wp_mqtt_zustand();
    if (!$m['gefunden'] || !$m['udpport']) { return false; }
    wp_praefix_haus_melden($cfg);   // 0.9.53: Praefix im gemeinsamen Bereich? melden, nicht anhalten
    $sock = @fsockopen('udp://127.0.0.1', (int) $m['udpport'], $en, $es, 2);
    if (!$sock) { return false; }
    /* Altwerte der Vorfassungen: fuer jedes Thema, das heute fluechtig geht
     * und frueher retained ging, erst den Broker fragen; steht dort noch
     * etwas, geht die leere retain-Nutzlast unmittelbar vor dem gueltigen
     * Wert hinaus (Regeln/07, Abschnitt 3; wp_mqtt_altlast_pruefen()). */
    $alt = array();
    foreach ($werte as $name => $wert) {
        if (wp_mqtt_befehl($name, $wert) === 'publish' && wp_mqtt_je_retained($name)
            && wp_mqtt_wert_saeubern($wert) !== '') {
            $alt[] = (string) $name;
        }
    }
    $raeumen = $alt ? wp_mqtt_altlast_pruefen($cfg['mqtt_topic'], $alt) : array();
    // UDP ist verbindungslos: dass das Gateway die Zeile bekommt, laesst sich
    // von hier aus nicht feststellen. Was sich feststellen laesst, ist ob sie
    // ueberhaupt den Rechner verlassen hat - und genau das wurde bisher
    // weggeworfen. Geht gar nichts hinaus, ist das eine Meldung wert.
    $raus = 0;
    $alle = 0;
    foreach ($werte as $name => $wert) {
        /* Eine Pause von 5 ms zwischen den Datagrammen (NEU 0.9.20).
         *
         * Der UDP-Eingang des Gateways verwirft unter Last, und ein Stoss
         * trifft ihn haerter als ein Strom. Am Geraet gemessen (Regeln/07,
         * 13.09.2026): 90 Datagramme ohne Pause kamen zu 0, 0 und 6 an, mit
         * 5 ms Abstand zu 90. Bei hoechstens 25 Themen kostet das 0,12 s je
         * Durchlauf. Die Ankunft laesst sich von hier aus trotzdem nicht
         * feststellen - gezaehlt wird, was hinausging, nicht was ankam. */
        if (isset($raeumen[(string) $name])) {
            // Die eine gewollte leere Nutzlast: sie loescht den Altwert, und
            // der gueltige Wert folgt unmittelbar. Die Form "retain <thema> "
            // ohne Zeilenende ist die am Geraet belegte (Regeln/07,
            // Wechselprobe 19.09.2026).
            if ($alle > 0) { usleep(5000); }
            @fwrite($sock, 'retain ' . $cfg['mqtt_topic'] . '/' . $name . ' ');
            $alle++;
        }
        if ($alle > 0) { usleep(5000); }
        $zeile = wp_mqtt_befehl($name, $wert) . ' ' . $cfg['mqtt_topic'] . '/' . $name . ' '
               . wp_mqtt_wert_saeubern($wert) . "\n";
        $alle++;
        if (@fwrite($sock, $zeile) === strlen($zeile)) { $raus++; }
    }
    @fclose($sock);
    if ($alle > 0 && $raus === 0) {
        wp_log('MQTT: keine einzige Zeile liess sich absenden (UDP-Eingang '
             . (int) $m['udpport'] . '). Laeuft das Gateway?', 'mqtt_tot_' . (int) $m['udpport']);
        return false;
    }
    return true;
}

/** Das Lebenszeichen eines Cron-Laufs senden (Bauliste M2, siehe
 *  wp_lebenszeichen_themen()). Der Zaehler liegt auf der Ramdisk. */
function wp_mqtt_lebenszeichen()
{
    $cfg = wp_config();
    if (empty($cfg['mqtt_ein'])) { return false; }
    $f = wp_tmpdir() . '/mqtt_zaehler';
    $n = is_file($f) ? (int) trim((string) @file_get_contents($f)) : -1;
    $n = ($n + 1) % 1000;
    @file_put_contents($f, (string) $n, LOCK_EX);
    $s = wp_stand();
    $wp_aw = wp_ausgabewerte($s, $cfg);
    return wp_mqtt_senden(array('status/ts' => (int) $s['zeit'], 'status/zaehler' => $n,
                                'status/ok' => (int) $wp_aw['OK']));
}

/**
 * Aus der Deinstallation: alle zurueckbehaltenen Themen der Linie leeren.
 *
 * Bis 0.9.22 blieben sie nach dem Entfernen im Broker stehen, und nach jedem
 * Neustart von Broker oder Gateway bekam der Miniserver sie wieder (in WSL
 * gemessen, Pruefung-WaermepumpeCloud-0.9.23, Fall U1: 13 von 13 standen
 * noch). Der Weg ist derselbe wie beim Senden - der UDP-Eingang des Gateways,
 * "retain <thema> " mit leerer Nutzlast. Nach jeder Runde wird der Broker
 * gefragt (wp_mqtt_behalten_fragen()); nur was dort noch steht, geht in der
 * naechsten Runde wieder hinaus. Hoechstens $runden Runden. Ist der Broker
 * nicht zu fragen, gehen alle Runden hinaus, und die Ausgabe sagt, dass
 * nicht nachgelesen wurde.
 *
 * Geleert wird auch bei ausgeschaltetem MQTT: ein Anwender, der es irgendwann
 * abgeschaltet hat, hat trotzdem zurueckbehaltene Themen im Broker.
 * Schreibt kein Protokoll und legt nichts an. Rueckgabe 0 geleert oder nicht
 * nachpruefbar, 1 es steht noch etwas bzw. Senden gescheitert, 2 nicht
 * moeglich. Bauart BatterieBMS 0.9.28 (bm_mqtt_leeren()).
 */
function wp_mqtt_leeren($runden = 3, $pause = 1.0)
{
    if (wp_paths()['home'] === '') {
        echo "<INFO> MQTT: keine LoxBerry-Wurzel - zurueckbehaltene Themen wurden nicht geleert.\n";
        return 2;
    }
    $cfg = wp_config(false);
    /* Das eingestellte Praefix UND die vorgemerkten frueheren (Bauliste M1,
     * Entscheidung Nr. 26). Bis 0.9.26 nannte das <OK> der Deinstallation nur
     * das aktuelle Praefix; nach einem Praefixwechsel standen 7 Themen des
     * alten weiter im Broker (gemessen, waermepumpe_agenten/mqtt Befund 5). */
    $praefixe = array_values(array_unique(array_merge(array((string) $cfg['mqtt_topic']),
                                                      wp_mqtt_alte_praefixe())));
    $rc = 0;
    foreach ($praefixe as $i => $praefix) {
        $e = wp_mqtt_praefix_raeumen($praefix, $runden, $pause);
        $art = $i > 0 ? ' (frueheres Praefix)' : '';
        if ($e['lage'] === 'kein_port') {
            echo "<INFO> MQTT: in general.json steht kein UDP-Eingangsport des Gateways - "
               . "zurueckbehaltene Themen unter " . $praefix . "/" . $art . " wurden nicht geleert.\n";
            $rc = max($rc, 2);
            continue;
        }
        if ($e['lage'] === 'nicht_erreichbar') {
            echo "<WARNING> MQTT: der UDP-Eingang des Gateways war nicht erreichbar - "
               . "zurueckbehaltene Themen unter " . $praefix . "/" . $art . " wurden nicht geleert.\n";
            $rc = max($rc, 1);
            continue;
        }
        echo "<INFO> MQTT: " . $e['anzahl'] . " zurueckbehaltene Themen unter " . $praefix . "/" . $art
           . " mit leerer Nutzlast an den UDP-Eingang " . $e['port'] . " des Gateways gesendet ("
           . $e['datagramme'] . " Datagramme).\n";
        if ($e['lage'] === 'ok') {
            echo "<OK> MQTT: der Broker bestaetigt: keines der " . $e['anzahl'] . " Themen unter "
               . $praefix . "/ steht mehr zurueckbehalten.\n";
        } elseif ($e['lage'] === 'offen') {
            echo "<WARNING> MQTT: " . count($e['offen']) . " Themen stehen noch zurueckbehalten im Broker ("
               . implode(', ', array_slice($e['offen'], 0, 5)) . (count($e['offen']) > 5 ? ', ...' : '')
               . "). Von Hand: mosquitto_pub -r -n -t <thema>\n";
            $rc = max($rc, 1);
        } else {
            echo "<INFO> MQTT: der Broker liess sich nicht befragen - unter " . $praefix . "/ nicht "
               . "nachgelesen. Der UDP-Eingang verwirft unter Last Datagramme; was stehen bleibt, laesst "
               . "sich mit mosquitto_pub -r -n -t <thema> von Hand loeschen.\n";
        }
    }
    return $rc;
}

/**
 * Vorgemerkte fruehere Praefixe (Bauliste M1, Entscheidung Nr. 26).
 *
 * Die Liste liegt neben dem Datenordner (wp_paths()['bestand']) und uebersteht
 * damit ein Upgrade; die Deinstallation leert erst alle Praefixe darin und
 * raeumt dann .bestand ab. Ein Praefix wird vorgemerkt, BEVOR abgeraeumt wird,
 * und erst gestrichen, wenn der Broker bestaetigt, dass nichts mehr steht.
 */
function wp_mqtt_alt_datei()
{
    return wp_paths()['bestand'] . '/mqtt_praefixe_alt.json';
}

function wp_mqtt_alte_praefixe()
{
    $f = wp_mqtt_alt_datei();
    $l = is_file($f) ? json_decode((string) @file_get_contents($f), true) : array();
    if (!is_array($l)) { return array(); }
    $aus = array();
    foreach ($l as $x) {
        if (is_string($x) && preg_match('#^[A-Za-z0-9_\-]+(/[A-Za-z0-9_\-]+)*\z#', $x)) { $aus[] = $x; }
    }
    return array_values(array_unique($aus));
}

function wp_mqtt_alte_praefixe_setzen($liste)
{
    $p = wp_paths();
    if (!is_dir($p['bestand'])) { @mkdir($p['bestand'], 0755, true); }
    return wp_json_schreiben(wp_mqtt_alt_datei(), array_values(array_unique(array_map('strval', $liste))));
}

/**
 * Die zurueckbehaltenen Themen EINES Praefixes leeren, mit Nachlesen beim
 * Broker (Weg wie bis 0.9.26 in wp_mqtt_leeren(): UDP-Eingang des Gateways,
 * "retain <thema> " mit leerer Nutzlast, hoechstens $runden Runden).
 * Rueckgabe: array(lage, anzahl, offen, datagramme, port); lage ist
 *   ok                der Broker bestaetigt: nichts steht mehr
 *   offen             der Broker meldet noch Themen (in 'offen')
 *   unbekannt         gesendet, aber der Broker liess sich nicht befragen
 *   kein_port         kein UDP-Eingangsport in general.json
 *   nicht_erreichbar  der UDP-Eingang liess sich nicht oeffnen
 *   keine_wurzel      keine LoxBerry-Wurzel
 */
function wp_mqtt_praefix_raeumen($praefix, $runden = 3, $pause = 1.0)
{
    $aus = array('lage' => 'keine_wurzel', 'anzahl' => 0, 'offen' => array(), 'datagramme' => 0, 'port' => 0);
    if (wp_paths()['home'] === '') { return $aus; }
    $z = wp_mqtt_zustand();
    $aus['port'] = (int) $z['udpport'];
    if (!$z['udpport']) { $aus['lage'] = 'kein_port'; return $aus; }
    $offen = array();
    foreach (array_keys(wp_retain_tabelle()) as $n) {
        if (wp_mqtt_je_retained($n)) { $offen[] = $praefix . '/' . $n; }
    }
    $aus['anzahl'] = count($offen);
    // Eine gesperrte Funktion gibt es ab PHP 8 nicht - dann ist der Eingang
    // nicht erreichbar, statt dass die Oberflaeche mit einem Fehler stehenbleibt.
    if (!function_exists('stream_socket_client')) { $aus['lage'] = 'nicht_erreichbar'; return $aus; }
    $strom = @stream_socket_client('udp://127.0.0.1:' . (int) $z['udpport'], $errno, $errstr, 2);
    if (!$strom) { $aus['lage'] = 'nicht_erreichbar'; return $aus; }
    $nachgelesen = false;
    for ($r = 1; $r <= max(1, (int) $runden) && $offen; $r++) {
        if ($r > 1) { usleep((int) ($pause * 1000000)); }
        foreach ($offen as $t) {
            @fwrite($strom, 'retain ' . $t . ' ');
            $aus['datagramme']++;
            usleep(5000);
        }
        usleep(300000);     // dem Gateway Zeit bis zum Broker lassen
        $f = wp_mqtt_behalten_fragen($offen);
        if ($f['lage'] === 'ok') {
            $nachgelesen = true;
            $offen = array_keys($f['belegt']);
        } else {
            $nachgelesen = false;
        }
    }
    fclose($strom);
    $aus['offen'] = $offen;
    $aus['lage'] = $nachgelesen ? ($offen ? 'offen' : 'ok') : 'unbekannt';
    return $aus;
}

/** Die Meldung der Oberflaeche zu wp_mqtt_praefix_raeumen() (HTML). */
function wp_mqtt_raeum_meldung($e, $praefix)
{
    $p = '<span class="sm-mono">' . wp_e($praefix) . '/</span>';
    switch ($e['lage']) {
        case 'ok':               return sprintf(wp_t('MQTT.RAEUMEN_OK'), $p, (int) $e['anzahl']);
        case 'offen':            return sprintf(wp_t('MQTT.RAEUMEN_OFFEN'), $p, count($e['offen']),
                                                wp_e(implode(', ', array_slice($e['offen'], 0, 5))));
        case 'unbekannt':        return sprintf(wp_t('MQTT.RAEUMEN_UNBEKANNT'), $p, (int) $e['anzahl']);
        case 'kein_port':        return sprintf(wp_t('MQTT.RAEUMEN_KEIN_PORT'), $p);
        case 'nicht_erreichbar': return sprintf(wp_t('MQTT.RAEUMEN_NICHT_ERREICHBAR'), $p);
    }
    return sprintf(wp_t('MQTT.RAEUMEN_KEIN_PORT'), $p);
}

/* ==================================================================
 * Loxone-Vorlage
 *
 * Geprueefter PHP-Nachbau des LoxoneTemplateBuilder - Attributreihenfolge,
 * CRLF und der Tabulator vor den Kindelementen entsprechen dem Original.
 * Uebernommen aus LoxBerry-Plugin-APC-UPS, nur das Kuerzel getauscht.
 * ================================================================== */

function wp_endpunkt($aktion = 'status')
{
    $p = wp_paths();
    $cfg = wp_config();
    $host = isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== ''
        ? preg_replace('/[^A-Za-z0-9\.\-:]/', '', (string) $_SERVER['HTTP_HOST'])
        : (gethostname() ?: 'loxberry');
    return 'http://' . $host . '/plugins/' . $p['plugin'] . '/index.php'
         . '?token=' . $cfg['aktionstoken'] . '&aktion=' . $aktion;
}

/** Die Felder der Statuszeile - Zustandsfelder zuerst, dann die Messwerte. */
function wp_statusfelder()
{
    $out = array(
        'OK'       => array(0, 0, 1, 'FELD.OK'),
        'STUFE'    => array(1, 1, 4, 'FELD.STUFE'),
        'ALTER'    => array(1, 0, 86400, 'FELD.ALTER'),
        'BUDGET'   => array(1, -1, 1000, 'FELD.BUDGET'),
        'STOERUNG' => array(1, 0, 9999, 'FELD.STOERUNG'),
    );
    foreach (wp_felder() as $name => $d) {
        $out[$name] = array($d[0], $d[1], $d[2], $d[3]);
    }
    /* Die Arbeitszahl steht hinten, weil sie nicht aus dem Zustand kommt,
     * sondern aus den Energiezaehlern - und nur bei Herstellern, die beide
     * Reihen liefern. Wo sie fehlt, wird nichts gesendet statt einer Null. */
    $out['COP']    = array(1, 0, 10, 'FELD.COP');
    $out['STROM']  = array(1, 0, 100000, 'FELD.STROM');
    $out['WAERME'] = array(1, 0, 400000, 'FELD.WAERME');
    /* Zuletzt die abgeleiteten Werte. Sie kommen von keinem Hersteller,
     * sondern werden gerechnet - und auch sie entstehen nur, wenn die Zutaten
     * da sind. Siehe wp_abgeleitete_felder(). */
    foreach (wp_abgeleitete_felder() as $name => $d) { $out[$name] = $d; }
    return $out;
}

function wp_xml_virtual_in_http($kopf, $cmds)
{
    $crlf = "\r\n";
    $o = '<?xml version="1.0" encoding="utf-8"?>' . $crlf;
    $o .= '<VirtualInHttp ';
    $o .= 'Title="' . wp_x($kopf['title']) . '" ';
    $o .= 'Comment="' . wp_x(isset($kopf['comment']) ? $kopf['comment'] : '') . '" ';
    $o .= 'Address="' . wp_x(isset($kopf['address']) ? $kopf['address'] : '') . '" ';
    $o .= 'PollingTime="' . wp_x(isset($kopf['polling']) ? $kopf['polling'] : '60') . '"';
    $o .= '>' . $crlf;
    foreach ($cmds as $c) {
        $o .= "\t" . '<VirtualInHttpCmd ';
        $o .= 'Title="' . wp_x($c['title']) . '" ';
        $o .= 'Comment="' . wp_x($c['comment']) . '" ';
        $o .= 'Check="' . wp_x($c['check']) . '" ';
        $o .= 'Signed="' . ($c['min'] < 0 ? 'true' : 'false') . '" ';
        $o .= 'Analog="' . (!empty($c['analog']) ? 'true' : 'false') . '" ';
        $o .= 'SourceValLow="0" ';
        $o .= 'DestValLow="0" ';
        $o .= 'SourceValHigh="1" ';
        $o .= 'DestValHigh="1" ';
        $o .= 'DefVal="0" ';
        $o .= 'MinVal="' . (int) $c['min'] . '" ';
        $o .= 'MaxVal="' . (int) $c['max'] . '" ';
        /* Unit und HintText an dieser Stelle - so fuehrt es die massgebliche
         * Ausfuhr aus Loxone Config (XML_Vorlagen_0.9.10/VI_weissware_*.xml). */
        $o .= 'Unit="' . wp_x(isset($c['unit']) ? $c['unit'] : '<v>') . '" ';
        $o .= 'HintText=""';
        $o .= '/>' . $crlf;
    }
    $o .= '</VirtualInHttp>' . $crlf;
    return $o;
}

function wp_xml_virtual_out($kopf, $cmds)
{
    $crlf = "\r\n";
    $o = '<?xml version="1.0" encoding="utf-8"?>' . $crlf;
    $o .= '<VirtualOut ';
    $o .= 'Title="' . wp_x($kopf['title']) . '" ';
    $o .= 'Comment="' . wp_x(isset($kopf['comment']) ? $kopf['comment'] : '') . '" ';
    $o .= 'Address="' . wp_x($kopf['address']) . '" ';
    $o .= 'CloseAfterSend="' . (!empty($kopf['close']) ? 'true' : 'false') . '" ';
    $o .= 'CmdSep="' . wp_x(isset($kopf['cmdsep']) ? $kopf['cmdsep'] : '') . '"';
    $o .= '>' . $crlf;
    foreach ($cmds as $c) {
        $o .= "\t" . '<VirtualOutCmd ';
        $o .= 'Title="' . wp_x($c['title']) . '" ';
        $o .= 'Comment="' . wp_x(isset($c['comment']) ? $c['comment'] : '') . '" ';
        /* CmdOffMethod und CmdOff gehoeren dazu, und zwar an DIESER Stelle.
         *
         * Nicht aus der Erinnerung, sondern gegen die echten Ausfuhren aus der
         * laufenden Anlage gemessen: VQ_KEBA_P30_UDP.xml fuehrt CmdOff
         * unmittelbar hinter CmdOn, und die von Loxone Config selbst erzeugte
         * VO_Rasenmaeher...xml fuehrt die Reihenfolge
         *     CmdOnMethod, CmdOffMethod, CmdOn, ..., CmdOff, ...
         * Leer bleiben sie, wo es keinen Ausbefehl gibt - genauso wie dort. */
        $o .= 'CmdOnMethod="' . wp_x(isset($c['methode']) ? $c['methode'] : 'GET') . '" ';
        $o .= 'CmdOffMethod="' . wp_x(isset($c['methode']) ? $c['methode'] : 'GET') . '" ';
        $o .= 'CmdOn="' . wp_x($c['ein']) . '" ';
        $o .= 'CmdOff="' . wp_x(isset($c['aus']) ? $c['aus'] : '') . '" ';
        $o .= 'Analog="' . (!empty($c['analog']) ? 'true' : 'false') . '"';
        $o .= '/>' . $crlf;
    }
    $o .= '</VirtualOut>' . $crlf;
    return $o;
}

/** Einheit je Feld fuer die Anzeige in Loxone (Unit der Vorlage). Die
 *  Kurzform steht in der Sprachdatei unter VORLAGE_KACHEL - der Comment eines
 *  Eingangs wird in Loxone Config zum Kachelnamen (Regeln/07) und bekommt
 *  deshalb nicht den erklaerenden Satz aus FELD, der in der Tabelle der
 *  Oberflaeche steht. Bis 0.9.19 waren sechs davon ueber 40 Zeichen lang,
 *  der laengste 69 (gemessen mit Werkzeuge/vorlagen_pruefen.py). */
function wp_einheiten()
{
    return array(
        'OK'         => '<v>',
        'STUFE'      => '<v>',
        'ALTER'      => '<v> s',
        'BUDGET'     => '<v>',
        'STOERUNG'   => '<v>',
        'AUSSEN'     => '<v.1> °C',
        'VORLAUF'    => '<v.1> °C',
        'VLSOLL'     => '<v.1> °C',
        'HEIZKURVE'  => '<v.2>',
        'RUECKLAUF'  => '<v.1> °C',
        'RAUM'       => '<v.1> °C',
        'SOLL'       => '<v.1> °C',
        'WW'         => '<v.1> °C',
        'WWSOLL'     => '<v.1> °C',
        'LEISTUNG'   => '<v> W',
        'KOMPRESSOR' => '<v>',
        'WWZWANG'    => '<v>',
        'EIN'        => '<v>',
        'BETRIEBSART' => '<v>',
        'COP'        => '<v.2>',
        'STROM'      => '<v.1> kWh',
        'WAERME'     => '<v.1> kWh',
        'SPREIZUNG'  => '<v.1> K',
        'TAKTE'      => '<v>',
        'LAUFZEIT'   => '<v.1> min',
        'LAUFANTEIL' => '<v> %',
    );
}

function wp_vorlage_ein()
{
    $einheit = wp_einheiten();
    $cmds = array();
    foreach (wp_statusfelder() as $name => $d) {
        list($analog, $min, $max, $schluessel) = $d;
        $cmds[] = array(
            'title'   => 'WP_' . $name,
            'comment' => trim(strip_tags(html_entity_decode(wp_t('VORLAGE_KACHEL.' . $name), ENT_QUOTES, 'UTF-8'))),
            'unit'    => isset($einheit[$name]) ? $einheit[$name] : '<v>',
            // Das Semikolon gehoert ins Muster, und zwar zwingend.
            // Loxone sucht die Zeichenkette woertlich und nimmt den ERSTEN
            // Treffer. Ohne fuehrendes Semikolon findet "SOLL=" auch die
            // Stelle in "WWSOLL=50" - solange SOLL vorher in der Zeile steht,
            // faellt das nicht auf, aber sobald ein Modell keinen
            // Raum-Sollwert liefert, stuende der Warmwasser-Sollwert im
            // falschen Eingang. Ein falscher Wert ist schlimmer als keiner.
            // In wp_zeile() ist jedem Feld ein Semikolon vorangestellt.
            'check'   => '\i;' . $name . '=\i\v',
            /* Gruppe 4 (0.9.35, Entwurf wp 2.3/2.6): MinVal nimmt den Fehlwert an (-999 bzw. -1, STUFE -1), damit
             * Loxone ihn nicht abschneidet; Signed folgt von selbst. Die Plausibilitaetsgrenzen bleiben. */
            'analog'  => $analog, 'min' => (wp_fehlwert($name) !== null ? min($min, wp_fehlwert($name)) : $min),
            'max' => $max,
        );
    }
    $cfg = wp_config();
    return array('VI_waermepumpe.xml', wp_xml_virtual_in_http(array(
        'title'   => 'Wärmepumpe Cloud',
        'address' => wp_endpunkt('status'),
        'polling' => (string) max(60, (int) $cfg['takt']),
        /* Sprachregel 13.10.2026 (Regeln/07, Welle Bild 12 VOLL): Titel fest, der Kommentar kommt
         * aus der Sprachdatei (deutsch wortgleich wie bis 0.9.30). */
        'comment' => trim(strip_tags(html_entity_decode(sprintf(wp_t('LOX.VI_KOMMENTAR'), date('d.m.Y')),
                                                        ENT_QUOTES, 'UTF-8'))),
    ), $cmds));
}

function wp_vorlage_aus()
{
    // Vier Ausgaenge, einer je SG-Ready-Zustand. Ein einzelner analoger
    // Ausgang waere kuerzer, aber dann muesste der Anwender in Loxone eine
    // Zahl bilden - vier Digitalausgaenge lassen sich direkt an die vier
    // Ausgaenge einer Logik haengen.
    $cmds = array();
    for ($s = 1; $s <= WP_STUFEN; $s++) {
        $cmds[] = array(
            'title'   => 'WP_SGREADY_' . $s,
            'comment' => trim(strip_tags(html_entity_decode(wp_t('SG.STUFE' . $s), ENT_QUOTES, 'UTF-8'))),
            'ein'     => wp_endpunkt('sgready') . '&stufe=' . $s,
            'methode' => 'GET',
            'analog'  => 0,
        );
    }
    /* Warmwasser-Zwangsladung als EIGENER Ausgang.
     *
     * Nur bei Herstellern, die es koennen - bei myUplink gaebe es sonst einen
     * virtuellen Ausgang in Loxone, der immer mit einer Absage antwortet. Ein
     * Bedienelement ohne Wirkung ist schlimmer als keines.
     *
     * Ein Ausgang mit Ein- UND Ausbefehl, nicht zwei: das Laden ist ein
     * Zustand, kein Ereignis, und so haengt es in Loxone an einem einzigen
     * Digitalausgang. */
    $cfg_ww = wp_config();
    if (wp_ww_moeglich($cfg_ww['hersteller'])) {
        $cmds[] = array(
            'title'   => 'WP_WW_BOOST',
            'comment' => trim(strip_tags(html_entity_decode(wp_t('LOX.WW_KOMMENTAR'), ENT_QUOTES, 'UTF-8'))),
            'ein'     => wp_endpunkt('ww_boost') . '&ein=1',
            'aus'     => wp_endpunkt('ww_boost') . '&ein=0',
            'methode' => 'GET',
            'analog'  => 0,
        );
    }
    $p = wp_paths();
    $host = isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== ''
        ? preg_replace('/[^A-Za-z0-9\.\-:]/', '', (string) $_SERVER['HTTP_HOST'])
        : (gethostname() ?: 'loxberry');
    return array('VQ_waermepumpe.xml', wp_xml_virtual_out(array(
        'title'   => 'Wärmepumpe SG Ready',
        'address' => 'http://' . $host,
        /* Sprachregel 13.10.2026: Titel fest, Kommentar aus der Sprachdatei (siehe oben). */
        'comment' => trim(strip_tags(html_entity_decode(sprintf(wp_t('LOX.VQ_KOMMENTAR'), date('d.m.Y')),
                                                        ENT_QUOTES, 'UTF-8'))),
        'close'   => 1,
        'cmdsep'  => '',
    ), $cmds));
}

/* ==================================================================
 * Statuszeile und Abruf
 *
 * EINE Funktion baut die Zeile, und Endpunkt wie Selbstpruefung benutzen
 * genau diese. Zwei Stellen, die dasselbe Format erzeugen, laufen frueher
 * oder spaeter auseinander - dann stimmt die Vorlage nicht mehr zur
 * Wirklichkeit, und der Fehler faellt erst in Loxone Config auf.
 * ================================================================== */

/**
 * Die Werte, die nach draussen gehen - EINE Quelle fuer BEIDE Wege.
 *
 * Bis 0.9.10 gab es zwei: wp_zeile() lief ueber wp_felder(), die Vorlage und
 * die Themen-Tabelle ueber wp_statusfelder(), und der MQTT-Zweig in
 * wp_abrufen() baute sich seine Liste noch einmal selbst zusammen. Das Ergebnis
 * waren drei Listen, die auseinanderliefen:
 *
 *   - COP, STROM und WAERME standen in der Vorlage und in der Themen-Tabelle,
 *     kamen aber in der Statuszeile NIE vor. Wer die Vorlage einliest, bekam
 *     drei virtuelle Eingaenge, die dauerhaft auf 0 stehen - ausgerechnet die
 *     Arbeitszahl.
 *   - ALTER stand in der Statuszeile und in der Themen-Tabelle, wurde aber
 *     ueber MQTT nie gesendet. Genau darauf beruht die Ausfallerkennung, und
 *     MQTT ist laut Reiter "Einbindung in Loxone" der Regelweg.
 *
 * Beides ist am 16.08.2026 gemessen worden: Zeile 17 von 20 Feldern, MQTT 15.
 * Deshalb baut jetzt DIESE Funktion die Werte, und wp_zeile() wie der
 * MQTT-Zweig nehmen genau sie. Laeuft etwas auseinander, faellt es in der
 * Selbstpruefung auf, nicht erst in Loxone Config.
 */
function wp_ausgabewerte($stand, $cfg)
{
    /* ALTER: vor dem ersten Erfolg -1 statt einer erfundenen 86400 (Regeln/03
     * "Zeitstempel 0 heisst noch nie", Bauliste C5; ueber MQTT ging bis 0.9.26
     * ALTER 86400 hinaus, gemessen waermepumpe_agenten/code Befund 5).
     * OK: 0, sobald der letzte Erfolg aelter als das Dreifache des wirksamen
     * Takts ist (Entscheidung Nr. 4, Bauliste C4; bis 0.9.26 blieb OK=1 bei
     * totem Abrufdienst unbegrenzt stehen). ALTER bleibt daneben unveraendert. */
    $zeit = (int) $stand['zeit'];
    $alter = $zeit > 0 ? min(86400, max(0, time() - $zeit)) : -1;
    $ok = (int) $stand['ok'] ? 1 : 0;
    if ($ok && $zeit > 0 && (time() - $zeit) > 3 * max(1, (int) $cfg['takt'])) { $ok = 0; }
    $aus = array(
        'OK'     => $ok,
        /* Gruppe 4 (0.9.35, Entwurf wp 2.3, E4): -1 statt "-", solange noch kein Zustand gesetzt ist - ueber MQTT
         * und in der HTTP-Zeile. Intern bleibt "-" (wp_stufe_gilt(), Vergleich im Endpunkt). */
        'STUFE'  => wp_stufe_gilt($stand, $cfg) === '-' ? -1 : wp_stufe_gilt($stand, $cfg),
        'ALTER'  => $alter,
        'BUDGET' => wp_budget_rest($cfg['hersteller']),
        /* Fehlgeschlagene Abrufe IN FOLGE.
         *
         * OK allein sagt nur "der letzte Durchlauf ging schief" - und ein
         * einzelner Aussetzer einer Cloud ist normal. Erst die Folge trennt
         * "haekelt kurz" von "seit sechs Stunden tot", und genau diese
         * Unterscheidung braucht man in Loxone, um nicht bei jedem Schluckauf
         * eine Meldung abzusetzen. 0 heisst: der letzte Abruf saß. */
        'STOERUNG' => (int) (isset($stand['fehler_folge']) ? $stand['fehler_folge'] : 0),
    );
    foreach (wp_statusfelder() as $name => $d) {
        if (isset($aus[$name])) { continue; }          // die vier Zustandsfelder stehen schon
        /* Gruppe 4 (0.9.35, Entwurf wp 2.3, E4; ENTSCHEIDUNGEN Gruppe 3 und 4): kein Wert oder "-" (verschwundener
         * Zustand, unbekannter Text) sendet den Fehlwert - -999 mit Vorzeichen, sonst -1 (wp_fehlwert()) -, ueber
         * MQTT UND in der HTTP-Zeile. Bis 0.9.34 ging nichts hinaus, und Loxone las 0 oder behielt einen alten
         * Wert ("0 °C Ruecklauf" ist eine falsche Aussage). Intern bleibt "-" im Stand. */
        $v = isset($stand['werte'][$name]) ? $stand['werte'][$name] : null;
        $aus[$name] = ($v === null || $v === '' || $v === '-') ? wp_fehlwert($name) : $v;
    }
    return $aus;
}

function wp_zeile($stand, $cfg)
{
    $teile = array('WP');
    foreach (wp_ausgabewerte($stand, $cfg) as $name => $v) {
        $teile[] = $name . '=' . (is_numeric($v) ? (0 + $v) : $v);
    }
    return implode(';', $teile);
}

/**
 * Einen Abruf durchfuehren und den Zwischenstand fortschreiben.
 *
 * Wird vom Cron und vom Reiter Test benutzt. $erzwingen umgeht den Takt -
 * aber niemals das Tagesbudget: ein Knopf, der ein Kontingent leerraeumt,
 * das erst am naechsten Tag zurueckkommt, waere eine Falle.
 */
function wp_abrufen($erzwingen = false)
{
    $cfg = wp_config();
    $stand = wp_stand();

    if ($cfg['hersteller'] === '') { return array(0, 'KEIN_HERSTELLER'); }

    /* DIE BREMSE HAENGT AM LETZTEN VERSUCH, NICHT AM LETZTEN ERFOLG.
     *
     * Bis 0.9.16 stand hier $stand['zeit'] - dieselbe Marke, die ALTER
     * traegt. Die wird mit gutem Grund nur fortgeschrieben, wenn wirklich
     * Werte kamen (weiter unten, im Zweig $u['werte']): sonst saehe ein toter
     * Abruf in Loxone aus wie ein frischer. Fuer den Takt ist genau das aber
     * die falsche Marke. Sobald ein Abruf scheitert, bleibt sie stehen, die
     * Bedingung ist dauerhaft falsch, und cron.01min schickt JEDE MINUTE eine
     * echte Anfrage an die Herstellercloud.
     *
     * Gemessen (EMS-ESP auf 192.0.2.1, Takt 300 s, vier Cron-Laeufe):
     *
     *     letzter Erfolg 10 s her    0 von 4 gingen ins Netz   (gebremst)
     *     letzter Erfolg 420 s her   4 von 4 gingen ins Netz   <-- der Fehler
     *
     * Der Mindesttakt des Herstellers ist damit ausgerechnet im Stoerfall
     * wirkungslos - und der Stoerfall "Kennwort abgelehnt" ist der, bei dem
     * MELCloud laut dem Kopfkommentar dieser Datei das ganze Konto fuer
     * Stunden sperrt.
     *
     * Deshalb zwei Marken statt einer:
     *   zeit    - letzter Durchlauf MIT Werten. Traegt ALTER. Unveraendert.
     *   versuch - letzter Durchlauf ueberhaupt. Traegt die Bremse.
     *
     * Der Rueckfall auf 'zeit' faengt den Uebergang ab: auf einer Anlage, die
     * von 0.9.16 kommt, gibt es 'versuch' noch nicht. */
    $letzter = max((int) (isset($stand['versuch']) ? $stand['versuch'] : 0),
                   (int) $stand['zeit']);
    if ($letzter > time()) {     // Uhr zurueckgestellt: gleich wieder abrufen
        $stand['zeit'] = min((int) $stand['zeit'], time());
        $letzter = 0;
    }
    if (!$erzwingen && $letzter > 0 && (time() - $letzter) < (int) $cfg['takt']) {
        return array(1, 'NOCH_FRISCH');
    }
    if (!wp_budget_frei($cfg['hersteller'])) {
        wp_log('Tagesbudget aufgebraucht - kein Abruf', 'budget_leer');
        return array(0, 'BUDGET_LEER');
    }

    /* Ab hier geht wirklich eine Anfrage hinaus - also wird die Bremsmarke
     * gesetzt, und zwar VOR dem Abruf und sofort auf die Platte.
     *
     * Erst hinterher zu schreiben hiesse: ein Lauf, der in einer Zeitgrenze
     * haengenbleibt oder abgeraeumt wird, hinterliesse keine Marke - und der
     * naechste Cronlauf ginge eine Minute spaeter wieder hinaus, ausgerechnet
     * gegen eine Gegenstelle, die gerade nicht mag. Das ist ein Schreibvorgang
     * je tatsaechlichem Abruf, nicht je Minute. */
    $stand['versuch'] = time();
    if ($stand['hersteller'] !== '' && $stand['hersteller'] !== $cfg['hersteller']) {
        // Zeitmarke, Fehlerfolge und offene Einrichtung gehoeren zu einer anderen Anlage.
        $stand = array_merge($stand, array('zeit' => 0, 'fehler_folge' => 0, 'fehler_letzt' => '', 'fehler_seit' => 0, 'offen_zeit' => 0));
    }
    $stand['hersteller'] = $cfg['hersteller'];
    if (wp_einrichtung_offen($cfg, $stand)) { $stand['offen_zeit'] = time(); }
    wp_stand_write($stand);

    /* Zufaellige Verzoegerung vor dem tatsaechlichen Abruf.
     *
     * Cron startet zur Sekunde 00. Ohne Streuung schlagen alle
     * Installationen, die gerade faellig sind, in derselben Sekunde beim
     * Hersteller auf - und nach einer Stoerung, wenn alle zugleich wieder
     * anlaufen, erst recht. Das beantworten Cloud-Dienste gern mit 502 oder
     * 504, was hier wie ein eigener Fehler aussieht.
     *
     * Die Verzoegerung steht bewusst HIER und nicht am Anfang von
     * wp_abruf.php: dort wuerde sie jede Minute laufen, auch in den 8 von 9
     * Durchgaengen, in denen ohnehin nichts abgerufen wird - ein PHP-Prozess,
     * der jede Minute drei Sekunden lang schlaeft, ohne etwas zu tun.
     * Beim erzwungenen Abruf ueber den Knopf im Reiter Test entfaellt sie,
     * dort soll es zuegig gehen.
     */
    if (!$erzwingen) { usleep(mt_rand(0, 3000000)); }

    $erg = wp_lesen($cfg);
    $stand['ok'] = (int) $erg['ok'];
    $stand['fehler'] = (string) $erg['fehler'];

    if ($erg['ok']) {
        $u = wp_umrechnen($erg['roh'], $cfg);

        // Rohantwort und Feldwege werden IMMER fortgeschrieben, auch wenn
        // nichts Brauchbares drinsteht - der Reiter Test lebt davon, dass man
        // sich ansehen kann, was tatsaechlich gekommen ist.
        $stand['roh'] = $erg['roh'];
        $stand['wege'] = $u['wege'];

        if ($u['werte']) {
            $wp_vorher = isset($stand['werte']) && is_array($stand['werte']) ? $stand['werte'] : array();
            $stand['werte'] = $u['werte'];
            $stand['zeit'] = time();

            /* Ein retained Zustand, den ein ERFOLGREICHER Abruf nicht mehr
             * liefert, wird "-" (Entscheidung Nr. 5 und 8, Bauliste C7). Bis
             * 0.9.26 blieb der Altwert im Broker stehen, zusammen mit OK=1
             * (gemessen, waermepumpe_agenten/code Befund 6, mqtt Befund 4). Der
             * Strich bleibt im Stand, bis das Feld wiederkommt - die Statuszeile
             * zeigt dann FELD=-. Nur Felder, die vorher geliefert wurden. */
            $wp_ret = wp_retain_tabelle();
            foreach (wp_felder() as $wp_fn => $wp_unused) {
                if (empty($wp_ret[$wp_fn]) || isset($stand['werte'][$wp_fn])) { continue; }
                if (isset($wp_vorher[$wp_fn])) { $stand['werte'][$wp_fn] = '-'; }
            }

            /* Spreizung und Verdichtertakt fortschreiben. Steht bewusst HIER
             * und nicht weiter unten: der Takt lebt von den Flanken, und die
             * gibt es nur bei einem Durchlauf, der wirklich Werte gebracht hat.
             * Bei einer leeren Antwort darf nichts gezaehlt werden - sonst
             * saehe ein stillstehender Verdichter aus wie ein abgeschalteter. */
            $stand = wp_abgeleitete_werte($stand, $cfg);

            // Faellige Nachmessung des Wirksamkeitsnachweises nachtragen.
            $stand = wp_sg_verlauf_nachmessen($stand);

            // Den Sollwert im Normalbetrieb einmal merken. Ohne ihn weiss die
            // Nachbildung nicht, worauf sie nach einer Anhebung zurueckstellen
            // soll - und wuerde die Anhebung bei jedem Durchlauf aufaddieren.
            if ((float) $cfg['basis_soll'] <= 0
                && (int) ($stand['stufe_gesetzt'] ?: 2) === 2
                && isset($stand['werte']['SOLL']) && (float) $stand['werte']['SOLL'] > 0) {
                $cfg['basis_soll'] = (float) $stand['werte']['SOLL'];
                wp_config_write($cfg);
                wp_log('Sollwert im Normalbetrieb gemerkt: ' . $cfg['basis_soll']);
            }

        } elseif ($stand['werte']) {
            // HTTP 200, gueltiges JSON - und trotzdem kein einziger Wert
            // darin. Das kommt vor: MELCloud antwortet in Stoerfaellen mit
            // einem gueltigen Objekt, das nur eine ErrorId traegt, und eine
            // voruebergehend offline gemeldete Anlage liefert eine Huelle
            // ohne Messwerte.
            //
            // Ein solcher Durchlauf darf NICHT als Erfolg zaehlen. Wuerde
            // hier zeit fortgeschrieben, saehe die Anlage in Loxone taufrisch
            // aus, waehrend in Wirklichkeit seit Stunden nichts mehr kommt -
            // und die Ausfallerkennung ueber WP_ALTER, die genau dagegen
            // gebaut ist, loeste nie aus. Die alten Werte bleiben stehen,
            // ALTER waechst weiter, und Loxone meldet den Ausfall.
            $stand['ok'] = 0;
            $stand['fehler'] = 'LEERE_ANTWORT';
            $erg['ok'] = 0;
            $erg['fehler'] = 'LEERE_ANTWORT';
            wp_log('Antwort ohne verwertbare Werte - alter Stand bleibt stehen, '
                 . 'Datenalter laeuft weiter', 'leere_antwort');
        }
        // Sonderfall: noch nie Werte gehabt (erste Einrichtung, Zuordnung
        // stimmt noch nicht). Dann bleibt es bei ok=1, denn es gibt keinen
        // alten Stand zu schuetzen - und der Reiter Test soll sagen koennen,
        // dass die Verbindung steht und nur die Zuordnung fehlt.

        /* Arbeitszahl - hoechstens einmal je Stunde.
         *
         * Sie braucht je Zaehlreihe eine eigene Anfrage, und die Zahlen
         * aendern sich im Tagesraster ohnehin kaum. Sie im Abruftakt zu
         * holen waere ein Vielfaches an Anfragen fuer denselben Wert. */
        if (!empty($cfg['cop_ein']) && $erg['ok']
            && in_array($cfg['hersteller'], array('vaillant', 'emsesp'), true)) {
            $faellig = ((int) (isset($stand['cop_zeit']) ? $stand['cop_zeit'] : 0)) + 3600 <= time();
            if ($faellig || $erzwingen) {
                /* Frisch einlesen: wp_va_lesen() kann die Reglerart eben erst
                 * ermittelt und geschrieben haben. Die Kopie hier oben waere
                 * dann noch leer, und die Energieadresse zeigte ins Leere. */
                $cfg = wp_config();
                /* Zwei Hersteller, zwei Wege zur selben Zahl: myVAILLANT
                 * liefert fertige Summen je Zeitraum, EMS-ESP nur
                 * Gesamtzaehler - daraus wird die Differenz gebildet. */
                $c = $cfg['hersteller'] === 'emsesp'
                    ? wp_ems_cop($cfg, $erg['roh'], (int) $cfg['cop_tage'])
                    : wp_va_cop($cfg, $erg['roh'], (int) $cfg['cop_tage']);
                $stand['cop_zeit']  = time();
                $stand['cop_grund'] = $c['grund'];
                if ($c['cop'] !== null) {
                    $stand['werte']['COP'] = $c['cop'];
                }
                if ($c['strom'] !== null)  { $stand['werte']['STROM']  = round($c['strom'], 1); }
                if ($c['waerme'] !== null) { $stand['werte']['WAERME'] = round($c['waerme'], 1); }
                if ($c['cop'] === null && $c['grund'] !== '') {
                    wp_log('Arbeitszahl nicht gerechnet: ' . $c['grund'], 'cop_' . $c['grund']);
                }
            } elseif (isset($stand['werte'])) {
                // Nicht faellig: die zuletzt gerechneten Werte stehen lassen,
                // damit sie nicht jede Runde aus dem Abbild verschwinden.
                foreach (array('COP', 'STROM', 'WAERME') as $f) {
                    if (isset($stand['werte_cop'][$f])) {
                        $stand['werte'][$f] = $stand['werte_cop'][$f];
                    }
                }
            }
            $stand['werte_cop'] = array();
            foreach (array('COP', 'STROM', 'WAERME') as $f) {
                if (isset($stand['werte'][$f])) { $stand['werte_cop'][$f] = $stand['werte'][$f]; }
            }
        }

    } else {
        wp_log('Abruf fehlgeschlagen: ' . $erg['fehler'], 'abruf_' . $erg['fehler']);
    }

    /* Stoerungszaehler fortschreiben.
     *
     * Zurueckgesetzt wird nur, wenn der Durchlauf WIRKLICH Werte gebracht hat -
     * $erg['ok'] wird oben bei einer leeren Antwort ausdruecklich auf 0
     * gesetzt. Sonst zaehlte eine Anlage, die brav HTTP 200 mit einer leeren
     * Huelle antwortet, als "geht wieder". */
    if ($erg['ok']) {
        $stand['fehler_folge'] = 0;
        $stand['fehler_letzt'] = '';
        $stand['fehler_seit']  = 0;
    } else {
        $stand['fehler_folge'] = (int) (isset($stand['fehler_folge']) ? $stand['fehler_folge'] : 0) + 1;
        $stand['fehler_letzt'] = (string) $erg['fehler'];
        $stand['fehler_zeit']  = time();
        if ((int) $stand['fehler_folge'] === 1 || empty($stand['fehler_seit'])) {
            // Beginn der Folge. Auf einer Anlage, die von 0.9.19 kommt, fehlt
            // der Wert mitten in einer laufenden Folge - dann gilt ab jetzt,
            // und die Pruefzeile sagt "mindestens seit".
            $stand['fehler_seit'] = time();
        }
    }
    wp_stand_write($stand);

    /* IMMER senden, auch nach einem Fehlschlag - und zwar genau die Werte, die
     * auch die Statuszeile traegt.
     *
     * Bis 0.9.10 stand dieser Block innerhalb von if ($erg['ok']). Auf dem Weg,
     * den dieses Plugin selbst den Regelweg nennt, kam damit bei einer Stoerung
     * NICHTS an: die virtuellen Eingaenge behielten ihren letzten Wert, und in
     * der App sah alles normal aus. Das ist genau die Lage, gegen die Schritt 5
     * im Reiter "Einbindung in Loxone" gebaut ist.
     *
     * Jetzt gehen bei jedem Durchlauf OK, ALTER und der Stoerungszaehler
     * hinaus. Bleibt OK auf 0 und waechst ALTER, ist das in Loxone eine
     * Aussage - vorher war es Schweigen.
     *
     * NUR das Signal, nicht die alten Messwerte (BERICHTIGT in 0.9.23).
     * Bis 0.9.22 gingen nach einem Fehlschlag auch alle Werte des letzten
     * Erfolgs erneut hinaus - Aussentemperatur, Vorlauf, Leistung ohne
     * Retain, also als frische Messung. Ein virtueller Eingang in Loxone sah
     * damit bei jedem Takt einen neuen Wert und fiel nie auf seinen
     * Fehlwert zurueck, obwohl seit Stunden nichts gemessen war (in WSL
     * gemessen, Pruefung-WaermepumpeCloud-0.9.23, Fall R13). Regeln/07,
     * Abschnitt 3: bei einer Stoerung geht ueber MQTT nur das Signal hinaus.
     * Die Statuszeile des HTTP-Endpunkts traegt weiter alles - dort steht
     * ALTER in derselben Zeile. */
    $wp_raus = wp_ausgabewerte($stand, $cfg);
    if (!$erg['ok']) {
        $wp_raus = array_intersect_key($wp_raus, array_flip(wp_mqtt_signalfelder()));
    }
    wp_mqtt_senden($wp_raus);
    return array((int) $erg['ok'], (string) $erg['fehler']);
}

/**
 * Warmwasser-Zwangsladung - eigenstaendig, unabhaengig von SG Ready.
 *
 * WARUM EIGENSTAENDIG?
 *
 * Bis 0.9.10 gab es die Zwangsladung nur als Anhaengsel des Zustands 4: wer
 * den Speicher mit PV-Ueberschuss laden wollte, musste den Heizkreis
 * mitanheben. Im Sommer ist das genau verkehrt - dann will man den Speicher
 * laden und die Heizung in Ruhe lassen. Das ist der haeufigste Anwendungsfall
 * ueberhaupt, und er brauchte bisher einen Umweg.
 *
 * Rueckgabe wie ueberall: array(ok, grund, beschreibung).
 *
 * MYUPLINK KANN ES NICHT, und das wird gesagt statt geraten. Die Nibe-Anbindung
 * dieses Plugins schreibt ausschliesslich die beiden SG-Ready-Register; einen
 * belegten Parameter fuer die Warmwasser-Zwangsladung gibt es hier nicht, und
 * eine geratene Parameternummer waere schlimmer als eine Absage - sie stuende
 * in Loxone und saehe aus wie eine Funktion.
 */
function wp_ww_boost($cfg, $ein)
{
    $ein = $ein ? true : false;
    switch ($cfg['hersteller']) {

        case 'vaillant':
            list($ok, $grund) = wp_va_ww_boost($cfg, $ein);
            return array($ok, $grund, 'Warmwasser-Aufheizung ' . ($ein ? 'ein' : 'aus'));

        case 'onecta':
            list($ok, $grund) = wp_oc_setzen($cfg, 'domesticHotWaterTank', 'powerfulMode',
                                             $ein ? 'on' : 'off');
            return array($ok, $grund, 'domesticHotWaterTank.powerfulMode=' . ($ein ? 'on' : 'off'));

        case 'melcloud':
            list($ok, $grund) = wp_ml_setzen($cfg, array('ForcedHotWaterMode' => $ein));
            return array($ok, $grund, 'ForcedHotWaterMode=' . ($ein ? 'true' : 'false'));

        case 'emsesp':
            // Derselbe Hebel, den die SG-Ready-Nachbildung bei Zustand 4
            // benutzt - eine Einmalladung des Speichers.
            list($ok, $grund) = wp_ems_schreiben($cfg, 'boiler', 'onetime', $ein);
            return array($ok, $grund, 'boiler.onetime=' . ($ein ? 'ein' : 'aus'));

        case 'myuplink':
            return array(0, 'NICHT_UNTERSTUETZT', '');
    }
    return array(0, 'KEIN_HERSTELLER', '');
}

/** Kann dieser Hersteller die Warmwasser-Zwangsladung? */
function wp_ww_moeglich($hersteller)
{
    return in_array($hersteller, array('vaillant', 'onecta', 'melcloud', 'emsesp'), true);
}

/**
 * Warmwasser-Zwangsladung als Befehl aus Loxone (Bauliste C3, X-7,
 * Entscheidungen Nr. 19 und 28).
 *
 * Derselbe Wert wie der zuletzt GESENDETE innerhalb von 60 s: nichts senden,
 * nichts schreiben, UNVERAENDERT. Bis 0.9.26 gingen drei gleiche Aufrufe in
 * einer Sekunde als drei Befehle hinaus - bei EMS-ESP startete jeder eine
 * Einmalladung neu (gemessen, waermepumpe_agenten/code Befund 3). Nach einem
 * Fehlschlag gilt die Wiederholregel aus wp_wiederholung_pruefen().
 * Rueckgabe: array(ok, grund, beschreibung, unveraendert).
 */
function wp_ww_befehl($cfg, $ein)
{
    $ein = $ein ? 1 : 0;
    $stand = wp_stand();
    if (isset($stand['ww_wert'], $stand['ww_zeit']) && (int) $stand['ww_wert'] === $ein
        && (int) $stand['ww_zeit'] > 0 && (time() - (int) $stand['ww_zeit']) < WP_GLEICHWERT_SEKUNDEN) {
        return array(1, 'UNVERAENDERT', '', true);
    }
    if (isset($stand['ww_fehl_wert'], $stand['ww_fehl_zeit']) && (int) $stand['ww_fehl_wert'] === $ein) {
        $sperre = wp_wiederholung_pruefen($cfg, (int) $stand['ww_fehl_zeit'], $stand);
        if ($sperre !== '') { return array(0, $sperre, '', false); }
        wp_stand_write($stand);
    }
    list($ok, $grund, $was) = wp_ww_boost($cfg, $ein === 1);
    if ($ok) {
        $stand['ww_wert'] = $ein;
        $stand['ww_zeit'] = time();
        unset($stand['ww_fehl_wert'], $stand['ww_fehl_zeit']);
    } else {
        $stand['ww_fehl_wert'] = $ein;
        $stand['ww_fehl_zeit'] = time();
        unset($stand['ww_wert'], $stand['ww_zeit']);
    }
    wp_stand_write($stand);
    return array($ok, $grund, $was, false);
}

/* ==================================================================
 * Wirksamkeitsnachweis
 *
 * Bei VIER der fuenf Hersteller ist SG Ready nachgebildet - das Plugin hebt
 * einen Sollwert an oder setzt eine Schnellabweichung, statt einen SG-Ready-
 * Eingang zu bedienen. Ob das an einer bestimmten Anlage etwas BEWIRKT, kann
 * niemand von aussen wissen: es haengt an Modell, Firmware, Heizkurve und
 * daran, ob die Anlage den Wunsch ueberhaupt annimmt.
 *
 * Bisher stand darueber nur ein Vorbehalt in der README. Ein Vorbehalt ist
 * aber ein Auftrag, kein Ergebnis - und beantworten laesst sich die Frage mit
 * dem, was ohnehin schon abgerufen wird: Vorlauf und Leistungsaufnahme vor dem
 * Wechsel, und dieselben Werte eine Weile danach.
 *
 * Deshalb dieser Ringspeicher. Er behauptet nichts, er stellt zwei Messwerte
 * nebeneinander und ueberlaesst das Urteil dem Bewohner.
 * ================================================================== */

define('WP_VERLAUF_MAX', 20);      // Eintraege im Ringspeicher
define('WP_VERLAUF_NACH', 900);    // Sekunden bis zur Nachmessung (15 Minuten)

/** Einen Zustandswechsel festhalten - mit den Werten, wie sie JETZT sind. */
function wp_sg_verlauf_eintragen($stand, $stufe, $was)
{
    $w = isset($stand['werte']) && is_array($stand['werte']) ? $stand['werte'] : array();
    $v = isset($stand['sg_verlauf']) && is_array($stand['sg_verlauf'])
        ? $stand['sg_verlauf'] : array();

    $e = array(
        'zeit'  => time(),
        'stufe' => (int) $stufe,
        'was'   => (string) $was,
        'nach'  => 0,     // Zeitpunkt der Nachmessung, 0 = steht noch aus
    );
    // Nur was wirklich da ist. Ein fehlender Wert bleibt fehlend - eine Null
    // hiesse "0 Grad Vorlauf" und waere eine Falschaussage.
    foreach (array('VORLAUF', 'LEISTUNG', 'SOLL', 'RAUM') as $f) {
        if (isset($w[$f]) && is_numeric($w[$f])) { $e['vor_' . $f] = 0 + $w[$f]; }
    }
    array_unshift($v, $e);
    $stand['sg_verlauf'] = array_slice($v, 0, WP_VERLAUF_MAX);
    return $stand;
}

/**
 * Die Nachmessung nachtragen, sobald sie faellig ist.
 *
 * Wird bei jedem Abruf aufgerufen. Nachgetragen wird genau EINMAL je Eintrag
 * und fruehestens nach WP_VERLAUF_NACH Sekunden - vorher sagt der Vergleich
 * nichts, weil eine Waermepumpe traeg ist.
 *
 * Wenn zwischendurch ein neuer Zustand gesetzt wurde, wird NICHT mehr
 * nachgemessen: der gemessene Unterschied gehoerte dann zu zwei Wechseln
 * gleichzeitig und liesse sich keinem zuordnen. Ein Wert, der nicht zuordenbar
 * ist, gehoert nicht in eine Tabelle, die Wirksamkeit belegen soll.
 */
function wp_sg_verlauf_nachmessen($stand)
{
    if (!isset($stand['sg_verlauf']) || !is_array($stand['sg_verlauf'])) { return $stand; }
    $w = isset($stand['werte']) && is_array($stand['werte']) ? $stand['werte'] : array();
    $jetzt = time();
    foreach ($stand['sg_verlauf'] as $i => $e) {
        if (!empty($e['nach'])) { continue; }                       // schon nachgemessen
        if ($jetzt - (int) $e['zeit'] < WP_VERLAUF_NACH) { continue; }  // noch zu frueh
        if ($i > 0) {
            // Es gibt einen juengeren Eintrag - dieser hier ist ueberholt.
            $stand['sg_verlauf'][$i]['nach'] = -1;
            continue;
        }
        $stand['sg_verlauf'][$i]['nach'] = $jetzt;
        foreach (array('VORLAUF', 'LEISTUNG', 'SOLL', 'RAUM') as $f) {
            if (isset($w[$f]) && is_numeric($w[$f])) {
                $stand['sg_verlauf'][$i]['nach_' . $f] = 0 + $w[$f];
            }
        }
    }
    return $stand;
}

/**
 * Den gewuenschten SG-Ready-Zustand durchsetzen, wenn noetig.
 *
 * Geschrieben wird NUR bei einer Aenderung. Ein Schreibbefehl je Minute
 * waere bei Daikin nach drei Stunden das Tagesbudget und bei MELCloud ein
 * Grund, ausgesperrt zu werden.
 */
function wp_sg_durchsetzen($cfg = null, $anforderung = false)
{
    /* $anforderung: true, wenn Loxone (Endpunkt) oder ein Knopf im Reiter Test
     * gerade eben diesen Zustand angefordert hat. Dann gilt die Anforderung -
     * die Rueckfaelle (Sperre, Anhebung, abgelaufene Schnellabweichung) prueft
     * der naechste Cron-Lauf. Aus dem Cron kommt false. */
    if ($cfg === null) { $cfg = wp_config(); }
    if (empty($cfg['sg_ein'])) { return array(1, 'SG_AUS', ''); }

    /* Nichts schalten, bevor jemand darum gebeten hat.
     *
     * sg_stufe traegt als Vorgabe die 2 (Normalbetrieb). Ohne diese Sperre
     * wuerde der erste Cron-Lauf nach dem Einrichten also ungefragt
     * "Normalbetrieb" an die Waermepumpe schicken - bei Daikin heisst das
     * onOffMode=on, und damit liefe ein Heizkreis wieder an, den der
     * Bewohner womoeglich mit Absicht ausgeschaltet hatte. Ein Plugin, das
     * beim ersten Start von sich aus die Heizung anwirft, ist ein Plugin,
     * dem man beim zweiten Mal nicht mehr traut.
     *
     * Gesetzt wird die Marke erst, wenn Loxone ueber den Endpunkt oder der
     * Nutzer ueber die Knoepfe im Reiter Test einen Zustand anfordert.
     */
    if (empty($cfg['sg_angefordert'])) { return array(1, 'NIE_ANGEFORDERT', ''); }

    $stand = wp_stand();

    /* myVAILLANT stellt die Schnellabweichung nach veto_stunden selbst zurueck
     * (Entscheidung Nr. 31, Bauliste C6). Dann gilt Stufe 2 - gesendet wird
     * nichts, die Cloud hat es schon getan. Aus dem Cron faellt auch der Wunsch
     * auf 2: die Anhebung wird nicht von selbst erneuert, Loxone fordert sie
     * bei Bedarf neu an. */
    if ($cfg['hersteller'] === 'vaillant' && wp_va_veto_abgelaufen($cfg, $stand)) {
        $war = (int) $stand['stufe_gesetzt'];
        $stand['stufe_gesetzt'] = 2;
        $stand['stufe_zeit'] = time();
        $stand['stufe_quittiert'] = 'Schnellabweichung abgelaufen';
        wp_stand_write($stand);
        wp_log('myVAILLANT: die Schnellabweichung fuer Stufe ' . $war . ' ist nach '
             . (float) $cfg['veto_stunden'] . ' h in der Cloud abgelaufen - es gilt wieder Stufe 2 (Normalbetrieb).');
        if (!$anforderung) {
            $cfg['sg_stufe'] = 2;
            wp_config_write($cfg);
        }
        wp_mqtt_senden(array('STUFE' => 2));
    }

    $wunsch = (int) $cfg['sg_stufe'];
    if (!$anforderung && wp_sg_sperre_abgelaufen($cfg, $stand)) {
        // Einmal-Schluessel: gelingt der Rueckfall nicht, steht die Zeile
        // hoechstens einmal je Stunde im Protokoll (waermepumpe_agenten/code Befund 1).
        wp_log('Sperre laeuft seit mehr als ' . (int) $cfg['sperre_max']
             . ' Minuten - Rueckfall auf Normalbetrieb.', 'sg_rueckfall_sperre');
        $wunsch = 2;
        $cfg['sg_stufe'] = 2;
        wp_config_write($cfg);
    }
    if (!$anforderung && wp_sg_anhebung_abgelaufen($cfg, $stand)) {
        wp_log('Anhebung (Stufe ' . (int) $stand['stufe_gesetzt'] . ') laeuft seit mehr als '
             . (int) $cfg['anhebung_max'] . ' Minuten - Rueckfall auf Normalbetrieb.', 'sg_rueckfall_anhebung');
        $wunsch = 2;
        $cfg['sg_stufe'] = 2;
        wp_config_write($cfg);
    }
    if ((int) $stand['stufe_gesetzt'] === $wunsch) {
        if (isset($stand['sg_fehl_stufe']) || isset($stand['sg_fehl_zeit'])) {
            unset($stand['sg_fehl_stufe'], $stand['sg_fehl_zeit']);
            wp_stand_write($stand);
        }
        return array(1, 'UNVERAENDERT', '');
    }

    /* Derselbe Zustand ist eben gescheitert: Wiederholung nur nach der Regel
     * aus wp_wiederholung_pruefen() (Bauliste C2). Ein ANDERER Zustand geht
     * sofort hinaus. */
    if (isset($stand['sg_fehl_stufe']) && (int) $stand['sg_fehl_stufe'] === $wunsch) {
        $sperre = wp_wiederholung_pruefen($cfg,
            (int) (isset($stand['sg_fehl_zeit']) ? $stand['sg_fehl_zeit'] : 0), $stand);
        if ($sperre !== '') {
            if ($sperre !== 'WIEDERHOLUNG_GEBREMST') {
                wp_log('SG Ready ' . $wunsch . ': die Reserve fuer Wiederholungen ('
                     . (int) $cfg['budget_schreiben'] . ' in 24 h) ist aufgebraucht - es wird nicht '
                     . 'weiter wiederholt, bis Loxone einen anderen Zustand anfordert.', 'sg_' . $sperre);
            }
            return array(0, $sperre, '');
        }
        wp_stand_write($stand);
    }

    list($ok, $grund, $was) = wp_sg_anwenden($cfg, $wunsch, $stand);
    if ($ok) {
        $stand['stufe_gesetzt'] = $wunsch;
        $stand['stufe_zeit'] = time();
        $stand['stufe_quittiert'] = $was;
        unset($stand['sg_fehl_stufe'], $stand['sg_fehl_zeit']);
        $stand = wp_sg_verlauf_eintragen($stand, $wunsch, $was);
        wp_stand_write($stand);
        wp_log('SG Ready ' . $wunsch . ' gesetzt (' . $was . ')');
        wp_mqtt_senden(array('STUFE' => $wunsch));
    } else {
        $stand['sg_fehl_stufe'] = $wunsch;
        $stand['sg_fehl_zeit'] = time();
        wp_stand_write($stand);
        wp_log('SG Ready ' . $wunsch . ' fehlgeschlagen: ' . $grund, 'sg_' . $grund);
    }
    return array($ok, $grund, $was);
}

/* ==================================================================
 * Ansagen ueber die gemeinsame Sprachausgabe (Nr. 36 b, Stufe 2, seit 0.9.27)
 * ==================================================================
 *
 * Ab Werk aus (Ausgabeart 'aus'). Drei Anlaesse, je einzeln abwaehlbar:
 *   anmeldung  die Herstellercloud weist die Anmeldung ab (abgelaufen oder
 *              Zugangsdaten abgelehnt) - nicht ein Netzfehler beim Anmelden;
 *   ausfall    seit mehr als wp_ansage_grenze() Sekunden keine Werte UND
 *              mindestens zwei misslungene Abrufe in Folge - nie ein
 *              einzelner Aussetzer;
 *   stoerung   (nur myVAILLANT, WP-Ansage-1, Entscheidung 02.10.) die Liste der
 *              Diagnosecodes ist nicht leer - eigener Abruf nach einem
 *              gelungenen Abruf, nur wenn eine Ausgabeart gewaehlt und der
 *              Haken an ist; ausgewertet wird nur die Anzahl.
 * Angesagt wird die FLANKE (Beginn), nicht der Zustand: ein anhaltender
 * Ausfall spricht einmal; erst nach dem Ende und einem neuen Eintritt wieder,
 * und hoechstens einmal je Anlass in WP_ANSAGE_SPERRE_S. Der Merker
 * ansage.json im Datenordner haelt nur Zustand und Zeitpunkt - nie Text oder
 * Token. Laesst er sich nicht schreiben, wird nichts angesagt (geschlossen).
 * Gesprochen wird aus dem Minutentakt nach dem Abruf; Statuszeile, MQTT und
 * Protokoll bleiben davon unberuehrt. Ins Protokoll kommt nur die Kurzform
 * (ansage_kurz()), nie der Text.
 *
 * Die uebrigen Hersteller liefern dieser Linie keinen Fehlercode (wp_felder()):
 * dort gibt es den Anlass "stoerung" nicht.
 */
define('WP_ANSAGE_AUSFALL_S', 1800);   // Untergrenze der Ausfallgrenze; sonst 3x Takt
define('WP_ANSAGE_SPERRE_S', 3600);    // hoechstens eine Ansage je Anlass in dieser Zeit

/** Erlaubte Ausgabearten: alle des Moduls ausser 'audioserver' (Loxone holt hier keinen Text ab). */
function wp_ansage_modi()
{
    /* Nachtwelle N6 (0.9.37, Pflegewelle 22): dazu Sonos4Lox und, ab Modul 1.1.4, SonoX (ungemessen, kein Sonos im
     * Haus; das Modul prueft Installation und Zone bzw. Raum). Weitere Ausgabeziele (Tabelle, 'ziele') seit 0.9.37
     * mit Stamm 1.2.1 - wp_mit_zielen() unten; ohne Tabelle wie 1.1.4. Die Fassungspruefung schuetzt vor einer zuerst
     * geladenen aelteren Abschrift (Modul 1.1.4, Kopf "Wer 'sonox' anbietet"). */
    $m = array('aus', 'musicserver', 'ms4h', 'custom', 'alexang', 'cc4lox', 'sonos4lox');
    if (defined('ANSAGE_FASSUNG') && version_compare(ANSAGE_FASSUNG, '1.1.4', '>=')) { $m[] = 'sonox'; }
    return $m;
}

/** Optionen fuer Formular-Baustein und Formular-Lesen. */
function wp_ansage_opt()
{
    return array('modi' => wp_ansage_modi());
}

/** Welle Mehrfach-Ziele (Sprachmodul 1.2.1): bietet diese Linie die Tabelle der weiteren Ausgabeziele an? Nur, wenn die
 *  geladene Abschrift sie kann - laden zwei Abschriften im selben Prozess, gilt die zuerst geladene. */
function wp_mit_zielen() {
    return version_compare(ANSAGE_FASSUNG, '1.2.0', '>=') && function_exists('ansage_ziele_html')
        && function_exists('ansage_ziele_pruefen') && function_exists('ansage_testknoepfe_html');
}

/** Welle Mehrfach-Ziele (Sprachmodul 1.2.1), X-2 mit flachen Schluesseln (name.N): die Felder der Tabelle heissen im
 *  Formular name[N] (N = 2..6, ansage_ziel_feldnamen()). wp_ziele_x2_name() macht daraus name.N (Beanstandung und
 *  Markierung), wp_ziele_x2_post() aus den gesammelten Eingaben wieder das POST der Tabelle (ziele_post). */
function wp_ziele_x2_name($n) {
    return is_string($n) ? (string) preg_replace('/^(tts_ziel_[a-z]+)\[([2-9])\]\z/', '$1.$2', $n) : $n;
}
function wp_ziele_x2_post(array $werte) {
    $p = array();
    foreach ($werte as $k => $v) {
        if (is_string($v) && preg_match('/^(tts_ziel_[a-z]+)\.([2-9])\z/', (string) $k, $m)) { $p[$m[1]][(int) $m[2]] = $v; }
    }
    return isset($p['tts_ziel_art']) ? $p : null;
}

/** Welle Mehrfach-Ziele (0.9.37), X-2: die Tabelle aus dem POST (name[N], N = 2..6) flach als name.N - nur, was gesendet
 *  wurde (ein fehlender Haken bleibt aus), und nur, wenn die geladene Abschrift die Tabelle kann. */
function wp_ziele_x2_werte()
{
    $w = array();
    if (!wp_mit_zielen()) { return $w; }
    foreach (array('tts_ziel_art', 'tts_ziel_wo', 'tts_ziel_laut', 'tts_ziel_sprache', 'tts_ziel_ein', 'tts_ziel_loeschen') as $n) {
        if (!isset($_POST[$n]) || !is_array($_POST[$n])) { continue; }
        for ($i = 2; $i <= 6; $i++) {
            if (isset($_POST[$n][$i]) && is_string($_POST[$n][$i]) && strlen($_POST[$n][$i]) <= 1024
                && preg_match('//u', $_POST[$n][$i])) {
                $w[$n . '.' . $i] = $_POST[$n][$i];
            }
        }
    }
    return $w;
}

/** Die Anlaesse: Name => Schluessel des Hakens in der Konfiguration. */
function wp_ansage_anlaesse()
{
    return array('anmeldung' => 'ansage_anmeldung', 'ausfall' => 'ansage_ausfall', 'stoerung' => 'ansage_stoerung');
}

/**
 * WP-Ansage-1: die Diagnosecodes der Anlage bei myVAILLANT (eigener Abruf, Entscheidung des
 * Hausherrn 02.10.2026). Am Konto des Hausherrn gemessen (GERAETEMESSUNG_2026-10-02_abend.md):
 * .../end-user-app-api/v1/systems/<id>/diagnostic-trouble-codes -> 200 mit leerer Liste,
 * .../tli/diagnostic-trouble-codes -> 404. Die Form eines Eintrags ist noch nicht belegt;
 * ausgewertet wird deshalb nur die Anzahl. Rueckgabe array(Anzahl|null, Grund); null heisst
 * "nicht feststellbar" (der gemerkte Zustand bleibt).
 */
function wp_va_diagnose($cfg)
{
    if ($cfg['hersteller'] !== 'vaillant' || (string) $cfg['system'] === '') { return array(null, 'KEIN_SYSTEM'); }
    list($code, $d, $fehler) = wp_va_abfrage('GET', wp_va_api('tli') . '/systems/' . rawurlencode($cfg['system'])
                                             . '/diagnostic-trouble-codes');
    if ($code !== 200) {
        $g = $fehler !== '' ? $fehler : 'HTTP_' . $code;
        wp_log('myVAILLANT: Diagnosecodes nicht gelesen (' . $g . ') - Anlass "Stoerung" nicht feststellbar.',
               'va_diagnose_' . preg_replace('/[^A-Z0-9_]/', '', strtoupper($g)));
        return array(null, $g);
    }
    if (!is_array($d) || ($d && array_keys($d) !== range(0, count($d) - 1))) {
        wp_log('myVAILLANT: Diagnosecodes in unbekannter Form (keine Liste) - nicht ausgewertet.', 'va_diagnose_form');
        return array(null, 'FORM');
    }
    return array(count($d), '');
}

/** Der Block tts, vervollstaendigt (ab Werk 'aus'). */
function wp_tts($cfg = null)
{
    $cfg = $cfg === null ? wp_config() : $cfg;
    list($t) = ansage_unbekannte_verwerfen(isset($cfg['tts']) && is_array($cfg['tts']) ? $cfg['tts'] : array());
    return ansage_block_oder_aus($t, wp_ansage_modi());
}

/** Ist eine Ausgabeart gewaehlt? */
function wp_ansage_an($cfg = null)
{
    $t = wp_tts($cfg);
    return is_string($t['mode']) && $t['mode'] !== 'aus' && in_array($t['mode'], wp_ansage_modi(), true);
}

/** Der Kontext des Moduls: Webport, Kopfzeile, Datenordner fuer <art>_letzte.json, Texte. */
function wp_ansage_k()
{
    $p = wp_paths();
    return array(
        'werk' => ansage_werk_modus(),
        'port'   => ansage_webport($p['home'] !== '' ? $p['home'] . '/config/system/general.json' : ''),
        'kopf'   => array('User-Agent: LoxBerry Waermepumpe Cloud'),
        'ordner' => @is_dir($p['datadir']) ? $p['datadir'] : '',
        't'      => function ($s) { return wp_t($s); },
        /* K_TTS_EINTRAG: den Satz bringt das Modul seit 1.1.2 selbst mit; die Umlenkung auf
         * DURCHSAGE.SICH_EINTRAG ist seit 0.9.29 gestrichen (X-10). Ab Werk aus - kein 'werk'. */
    );
}

/** Ab wie vielen Sekunden ohne Werte ist es ein Ausfall? Mindestens 30 min, sonst das Dreifache des Takts. */
function wp_ansage_grenze($cfg)
{
    return max(WP_ANSAGE_AUSFALL_S, 3 * max(60, (int) $cfg['takt']));
}

function wp_ansage_datei()
{
    return wp_datadir() . '/ansage.json';
}

/**
 * Die Abweisung einer Anmeldung in DIESEM Lauf (nur im Prozess). Gesetzt an den
 * Stellen, an denen die Linie sie schon erkennt; '' = keine gesehen.
 */
function wp_anmeldung_abgewiesen($neu = null)
{
    static $grund = '';
    if ($neu !== null) { $grund = (string) $neu; }
    return $grund;
}

/** Ein Grund aus wp_va_anmelden()/wp_va_erneuern(), der eine Abweisung ist (kein Netzfehler). */
function wp_va_grund_abgewiesen($g)
{
    $g = (string) $g;
    if ($g === 'BOTPRUEFUNG' || $g === 'ZUGANGSDATEN_ABGELEHNT') { return true; }
    if (strpos($g, 'TOKEN_ABGELEHNT_') !== 0) { return false; }
    $rest = substr($g, 16);
    /* Der Anmeldedienst hat geantwortet und abgelehnt (invalid_grant ...) oder mit 400/401/403;
     * HTTP_0 (keine Verbindung) und 5xx sind Stoerungen, keine Abweisung. */
    if (strpos($rest, 'HTTP_') !== 0) { return $rest !== ''; }
    return in_array($rest, array('HTTP_400', 'HTTP_401', 'HTTP_403'), true);
}

/** Seit wann fehlen Werte? Seit dem letzten gelungenen Abruf; gelang nie einer, seit dem ersten Fehlversuch. 0 = kein Fehlversuch. */
function wp_ausfall_seit(array $stand)
{
    return (int) $stand['zeit'] > 0 ? (int) $stand['zeit'] : (int) $stand['fehler_seit'];
}

/**
 * Die Lage der Anlaesse nach diesem Lauf. true = steht an, false = steht nicht an,
 * null = in diesem Lauf nicht feststellbar (dann bleibt der gemerkte Zustand).
 */
function wp_ansage_lage($cfg, $stand, $grund, $jetzt, $diagnose = null)
{
    $l = array('anmeldung' => null, 'ausfall' => false, 'stoerung' => null);
    if ($cfg['hersteller'] !== 'vaillant') {
        $l['stoerung'] = false;         // nur myVAILLANT liefert Diagnosecodes
    } elseif ($diagnose !== null) {
        $l['stoerung'] = (int) $diagnose > 0;
    }
    if ($cfg['hersteller'] === 'emsesp' || $cfg['hersteller'] === '') {
        $l['anmeldung'] = false;        // EMS-ESP liest ohne Anmeldung
    } elseif ($grund === 'KEIN_TOKEN') {
        if (wp_anmeldung_abgewiesen() !== '' || ($cfg['hersteller'] === 'onecta' && wp_oc_abgelaufen())) {
            $l['anmeldung'] = true;
        }
        // sonst: kein Zugang eingerichtet oder Netzfehler beim Anmelden - nicht feststellbar
    } elseif ($grund === '' || $grund === 'LEERE_ANTWORT' || strpos($grund, 'HTTP_') === 0) {
        $l['anmeldung'] = false;        // ein Zugriffsmerkmal lag vor
    }
    $grenze = wp_ansage_grenze($cfg);
    $seit = wp_ausfall_seit($stand);
    if ($seit > 0 && (int) $stand['fehler_folge'] >= 2 && $jetzt - $seit < $grenze) { $l['ausfall'] = null; }     // Uhr zurueckgestellt: ein gemeldeter Ausfall gilt weiter
    if ($seit > 0 && (int) $stand['fehler_folge'] >= 2
            && $jetzt - max($seit, (int) $stand['offen_zeit']) >= $grenze) {
        // Wie im Healthcheck: kein Ausfall vor einer vollen Grenze nach dem Hochfahren oder bei offener Einrichtung.
        $lauf = gesund_laufzeit();
        $l['ausfall'] = ($lauf >= 0 && $lauf < $grenze) || wp_einrichtung_offen($cfg, $stand) ? null : true;
    }
    return $l;
}

/** Der Satz einer Ansage - aus der Sprachdatei, ohne Auszeichnung. */
function wp_ansage_text($anlass, $stand, $jetzt, $anzahl = 0)
{
    if ($anlass === 'stoerung') {
        $t = (int) $anzahl === 1 ? wp_t('DURCHSAGE.TEXT_STOERUNG_EINS')
                                 : sprintf(wp_t('DURCHSAGE.TEXT_STOERUNG_MEHR'), (int) $anzahl);
    } elseif ($anlass === 'ausfall') {
        $t = sprintf(wp_t('DURCHSAGE.TEXT_AUSFALL'), (int) floor(max(0, $jetzt - wp_ausfall_seit($stand)) / 60));
    } else {
        $t = wp_t('DURCHSAGE.TEXT_ANMELDUNG');
    }
    return trim(html_entity_decode(strip_tags($t), ENT_QUOTES, 'UTF-8'));
}

/* ---------------- Sprachansagen: Regeln aus dem Stamm (0.9.40, Welle S2, Stamm sprachausgabe.php 1.3.2) ----------------
 *
 * Nachtruhe, Sperre und Schalter "Ansagen aus" stehen im Stamm. Ab Werk EIN: ansage_werk_block() in den Vorgaben, also nur fuer einen
 * nie gespeicherten Block; ein gespeicherter bleibt, auch 'aus'. Ein Minutenlauf und ein Dienst sprechen nie selbst: Sie legen den Anlass
 * in <Daten>/ansage_warte.json, ein abgekoppelter Sender (php -r, eigene Sperre) spricht und wartet auf die Lautsprecher.
 */

/** So alt darf ein wartender Anlass werden (nach einem Update oder Hang wird nichts Aufgestautes angesagt). */
if (!defined('WP_ANSAGE_HOECHSTALTER')) { define('WP_ANSAGE_HOECHSTALTER', 600); }

/** Die Regeln: gespeichert und gueltig, sonst aus einer alten Einstellung dieser Linie, sonst die Vorgabe (mit Nachtruhe). */
function wp_ansage_regeln($cfg = null)
{
    if ($cfg === null) { $cfg = wp_config(); }
    $g = '';
    if (isset($cfg['ansage_regeln'])) {
        $r = ansage_regeln_wert($cfg['ansage_regeln'], $g);
        return $r === null ? ansage_regeln_vorgaben() : $r;
    }
    $r = ansage_regeln_vorgaben();
    $p = ansage_regeln_wert($r, $g);
    return $p === null ? ansage_regeln_vorgaben() : $p;
}

/** Die Warteliste unter einer Dateisperre aendern: $fn(Liste) -> array(neue Liste, Ergebnis). */
function wp_ansage_warte($fn)
{
    $d = wp_paths()['datadir'];
    if (!is_dir($d)) { @mkdir($d, 0775, true); }
    $h = meld_auf($d . '/ansage_warte.json');
    if ($h === null) { return null; }
    $alt = json_decode((string) stream_get_contents($h), true);
    list($neu, $erg) = call_user_func($fn, is_array($alt) ? $alt : array());
    meld_fuellen($h, $neu);
    fclose($h);
    return $erg;
}

/**
 * Anlaesse hinlegen und den Sender starten; wartet auf nichts. $l: Eintraege fuer ansage_regel_sprechen() (schluessel, text, dringend,
 * sperre_min, nur_nach). Die Schale schliesst vor dem exec jede Deskriptor-Nummer ueber 2, sonst erbte der Sender die Sperren des Rufers.
 */
function wp_ansage_legen(array $l, $jetzt = null)
{
    if (!$l) { return 'nichts'; }
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    wp_ansage_warte(function ($alt) use ($l, $jetzt) {
        foreach ($l as $e) { $alt[] = $e + array('zeit' => $jetzt); }
        return array(array_slice($alt, -50), null);
    });
    $php = (defined('PHP_BINARY') && PHP_BINARY !== '' && is_executable(PHP_BINARY) && stripos(basename(PHP_BINARY), 'php') === 0 && stripos(basename(PHP_BINARY), 'fpm') === false) ? PHP_BINARY : 'php';
    $befehl = 'for f in /proc/$$/fd/*; do n=${f##*/}; [ "$n" -gt 2 ] 2>/dev/null && eval "exec $n>&-"; done; '
            . 'exec ' . escapeshellarg($php) . ' -r ' . escapeshellarg('chdir(dirname($argv[1])); $_SERVER["SCRIPT_FILENAME"] = $_SERVER["PHP_SELF"] = $argv[1]; require $argv[1]; wp_ansage_senden();') . ' -- ' . escapeshellarg(__FILE__);
    $aus = array();
    $rc = 1;
    @exec('bash -c ' . escapeshellarg($befehl) . ' </dev/null >/dev/null 2>&1 &', $aus, $rc);
    return $rc === 0 ? 'gestartet' : 'kein_start';
}

/** Das Sprechtoken aus Alexa-NG und Chromecast4lox uebernehmen (Stamm 1.3.1). Schreibt NUR bei einer Aenderung, nennt nie das Token. */
function wp_ansage_token_pflegen($cfg = null)
{
    if ($cfg === null) { $cfg = wp_config(); }
    list($neu, $her2, $g) = ansage_token_abgleich(wp_tts($cfg), isset($cfg['ansage_token_herkunft']) ? $cfg['ansage_token_herkunft'] : array(), wp_ansage_k());
    if (!$g) { return false; }
    $cfg = wp_config();
    $cfg['tts'] = $neu;
    $cfg['ansage_token_herkunft'] = $her2;
    if (!wp_config_write($cfg)) { return false; }
    wp_log('Ansage: Sprechtoken uebernommen (' . implode(', ', $g) . ').');
    return true;
}

/** Der Block fuer Testansage und Pruefzeile: uebernommene Token aufgeloest. Nur im Speicher. */
function wp_ansage_vor_ort($cfg = null)
{
    if ($cfg === null) { $cfg = wp_config(); }
    return ansage_tafel_einreihen(ansage_token_fuer_lauf(wp_tts($cfg), isset($cfg['ansage_token_herkunft']) ? $cfg['ansage_token_herkunft'] : array(), wp_ansage_k()), wp_ansage_regeln($cfg), wp_ansage_k(), true);     // Stamm 1.4.0: die Tafel, wenn sie bereitsteht
}

/** Der Block fuer die Pruefzeile: nur die eingerichteten Ziele; ist keines eingerichtet, sagt die Zeile "aus" statt eines Kreuzes. */
function wp_ansage_pruefblock($cfg = null)
{
    if ($cfg === null) { $cfg = wp_config(); }
    $t = wp_tts($cfg);
    if ($t['mode'] === 'aus') { return $t; }
    list($b) = ansage_ziele_bereit(wp_ansage_vor_ort($cfg), wp_ansage_k());
    if ($b === null) { $t['mode'] = 'aus'; return $t; }
    return $b;
}

/** Die Lage im Reiter Test: Ziele, Nachtruhe, Schalter. Nur im geoeffneten Reiter (der Schalter fragt den Broker). */
function wp_ansage_lage_html($cfg = null)
{
    if ($cfg === null) { $cfg = wp_config(); }
    $k = wp_ansage_k();
    $o = array();
    foreach (ansage_regel_lage(wp_tts($cfg), wp_ansage_regeln($cfg), $k, true) as $z) {
        $o[] = '<div class="sm-hilfe">' . htmlspecialchars((string) $z[1], ENT_QUOTES, 'UTF-8') . '</div>';
    }
    return implode("\n", $o) . "\n";
}

/** Die Felder der Regeln fuer die Einmalmeldung (X-2). */
function wp_ansage_regel_felder(array $anlaesse = array())
{
    return ansage_regeln_x2_felder($anlaesse);
}

/**
 * Im Vorgang sprechen, wo der Rufer das Ergebnis braucht (Antwort an Loxone, Befehl): Regeln aus dem Stamm mit "dringend, ohne Sperre" - es zaehlt nur der Schalter.
 * Schalter gesetzt: stand -1, Kennung SCHALTER. Nichts bereit oder Original-Audioserver: wie bisher ansage_sprechen(), damit die Antwort sagt, was fehlt.
 */
function wp_ansage_direkt($text, array $e = array(), $tts = null)
{
    $conf = wp_config();
    $k = wp_ansage_k();
    $t = $tts === null ? wp_tts($conf) : $tts;
    $a = ansage_regel_sprechen(array($e + array('schluessel' => 'direkt', 'text' => (string) $text, 'dringend' => true, 'sperre_min' => 0)), $t, wp_ansage_regeln($conf), $k);
    if ($a['r'] !== null) { return $a['r']; }
    if ($a['regel'] === 'SCHALTER') {
        return array('stand' => -1, 'kennung' => 'SCHALTER', 'art' => isset($t['mode']) ? (string) $t['mode'] : '-', 'http' => 0, 'zeile' => '', 'zeichen' => 0);
    }
    return ansage_sprechen((string) $text, $t, $k);
}

/**
 * Der Sender: eigene Sperre, nimmt die Warteliste und spricht nach den Regeln. "aus" und "kein Ziel eingerichtet" hinterlassen keine Zeile;
 * ein gescheitertes Ziel genau eine je Aenderung (ab Werk EIN darf kein Protokoll vollaufen). Text und Token stehen nie im Protokoll.
 */
function wp_ansage_senden($jetzt = null, $noch = 20)
{
    $d = wp_paths()['datadir'];
    if (!is_dir($d)) { @mkdir($d, 0775, true); }
    $fh = @fopen(meld_ort($d . '/ansage_senden.lock'), 'c');
    if ($fh === false || !flock($fh, LOCK_EX | LOCK_NB)) { return 'laeuft'; }
    $erg = 'nichts';
    $l = wp_ansage_warte(function ($alt) { return array(array(), $alt); });
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    $frisch = array();
    foreach (is_array($l) ? $l : array() as $e) {
        if (is_array($e) && isset($e['zeit']) && $jetzt - (int) $e['zeit'] <= WP_ANSAGE_HOECHSTALTER) { $frisch[] = $e; }
    }
    $frisch = meld_ueberholt($frisch);
    if ($frisch) {
        $conf = wp_config();
        wp_ansage_token_pflegen($conf);
        $conf = wp_config();
        wp_meld_senden($frisch, $conf);     // 0.9.53: dieselben Anlaesse an SignalBot (eigene Haken)
        $frisch = wp_meld_nur_ansage($frisch, $conf);     // die Ansage nur mit ihrem eigenen Haken
        $a = ansage_regel_sprechen($frisch, wp_tts($conf), wp_ansage_regeln($conf), wp_ansage_k());
        $erg = $a['regel'] !== '' ? $a['regel'] : 'gesprochen';
        if ($a['r'] !== null) {
            $merk = $d . '/ansage_lage.txt';
            $lage = $a['r']['stand'] === 1 ? 'gesprochen' : ansage_kurz($a['r']);
            if ($a['r']['stand'] === 1 || (string) @file_get_contents($merk) !== $lage) { wp_log('Ansage: ' . ansage_regel_kurz($a)); }
            @file_put_contents($merk, $lage);
        } elseif (!in_array($a['regel'], array('AUS', 'KEIN_ZIEL', 'KEIN_TEXT'), true)) {     // KEIN_TEXT: alles war nur fuer SignalBot
            wp_log('Ansage entfaellt: ' . ansage_regel_kurz($a));
        }
    }
    flock($fh, LOCK_UN);
    fclose($fh);
    // was waehrend des Sendens dazukam, traf auf die Sperre
    if ($noch > 0 && wp_ansage_warte(function ($alt) { return array($alt, count($alt)); })) { wp_ansage_senden($jetzt, $noch - 1); }
    return $erg;
}

/**
 * Aus bin/wp_abruf.php nach dem Abruf (unter der Abrufsperre). $grund ist die
 * Rueckgabe von wp_abrufen(). Rueckgabe array(versucht, gescheitert).
 */
/** 0.9.53: Diagnosecodes (eine eigene Cloud-Anfrage) nur, wenn die Stoerung angesagt (Ausgabeart und Haken) ODER an
 *  SignalBot gemeldet werden soll - ab Werk und bei abgewaehltem Anlass geht weiter keine Anfrage hinaus. */
function wp_meld_diagnose_noetig($cfg)
{
    return wp_meld_will('stoerung', $cfg);
}

function wp_ansage_takt($grund, $jetzt = null)
{
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    $cfg = wp_config();
    $datei = wp_ansage_datei();
    if (!wp_ansage_an($cfg) && !wp_meld_aktiv($cfg)) {     // 0.9.53: auch fuer die Meldung an SignalBot
        /* Aus: nichts sagen, nichts merken - ab Werk entsteht keine Datei. */
        meld_merker_schreiben($datei, '');
        return array(0, 0);
    }
    $stand = wp_stand();
    $m = json_decode(meld_merker_lesen($datei), true);
    $aktiv = (is_array($m) && isset($m['aktiv']) && is_array($m['aktiv'])) ? $m['aktiv'] : array();
    $zuletzt = (is_array($m) && isset($m['gesprochen']) && is_array($m['gesprochen'])) ? $m['gesprochen'] : array();
    $diag_alt = (is_array($m) && isset($m['diagnose']) && is_array($m['diagnose'])) ? $m['diagnose'] : null;
    /* WP-Ansage-1: Diagnosecodes nur nach einem in DIESEM Lauf gelungenen Abruf (also im Abruftakt), nur bei
     * myVAILLANT und nur mit Haken - ab Werk und bei abgewaehltem Anlass geht keine zusaetzliche Anfrage hinaus. */
    $diag = null;
    if ($cfg['hersteller'] === 'vaillant' && (string) $grund === '' && wp_meld_diagnose_noetig($cfg)) {     // 0.9.53
        list($diag) = wp_va_diagnose($cfg);
    }
    $lage = wp_ansage_lage($cfg, $stand, (string) $grund, $jetzt, $diag);
    $neu = array();
    $faellig = array();
    $wege = array();
    foreach (wp_ansage_anlaesse() as $an => $schl) {
        $war = !empty($aktiv[$an]);
        $ist = $lage[$an] === null ? $war : (bool) $lage[$an];
        $will = $ist && (wp_meld_will($an, $cfg) || ($war && wp_ansage_anlass_sprache($an, $cfg)     // schon angesagt, gerade hoert niemand
                && ansage_gesprochen($an, isset($zuletzt[$an]) ? $zuletzt[$an] : 0, wp_tts($cfg), wp_ansage_k())));
        $neu[$an] = $will ? 1 : 0;       // ohne eingeschalteten Weg ungemerkt: Nach dem Einschalten gilt der Zustand als neu
        $wege[$an] = wp_meld_nachholen($an, $will ? ($war ? 1 : 2) : 0, $jetzt);
        if ($will && !$war) { $faellig[] = $an; $zuletzt[$an] = $jetzt; }
    }
    $wege = array_filter($wege);
    $alt = array();
    foreach (wp_ansage_anlaesse() as $an => $schl) { $alt[$an] = !empty($aktiv[$an]) ? 1 : 0; }
    if ($neu === $alt && !$faellig && !$wege && is_array($m) && $diag === null) { return array(0, 0); }
    foreach ($zuletzt as $kk => $tt) {
        if (!is_string($kk) || !isset($neu[$kk]) || !is_numeric($tt)) { unset($zuletzt[$kk]); }
    }
    $merk = array('aktiv' => $neu, 'gesprochen' => $zuletzt);
    if ($diag !== null) {
        $merk['diagnose'] = array('zeit' => $jetzt, 'anzahl' => (int) $diag);   // nur die Anzahl, nie Inhalte
    } elseif ($diag_alt !== null) {
        $merk['diagnose'] = $diag_alt;
    }
    if (meld_merker_schreiben($datei, json_encode($merk), 0600) === '') {
        wp_log('Ansage: der Merker ' . $datei . ' liess sich nicht schreiben - es wird nichts angesagt.',
               'ansage_merker');
        return array(0, 0);
    }
    /* 0.9.40: Sperre und Nachtruhe stehen im Stamm, gesprochen wird in einem eigenen Vorgang. Die Stoerung spricht auch nachts. */
    wp_ansage_token_pflegen($cfg);
    $legen = array();
    $anzahl = isset($merk['diagnose']['anzahl']) ? (int) $merk['diagnose']['anzahl'] : 0;
    foreach (array_merge($faellig, array_keys($wege)) as $an) {
        $legen[] = array('schluessel' => (string) $an, 'text' => wp_ansage_text($an, $stand, $jetzt, $anzahl), 'dringend' => $an === 'stoerung')
                 + (isset($wege[$an]) ? array('weg' => $wege[$an]) : array());
    }
    wp_ansage_legen($legen, $jetzt);
    return array(count($legen), 0);
}

/** Die Zeile im Reiter Test: Ausgabeart (Modul), dazu die Anlaesse und die letzte Ansage eines Anlasses. */
function wp_pruefe_ansage($offen)
{
    $cfg = wp_config();
    $k = wp_ansage_k();
    list($st, $text) = ansage_pruefzeile(wp_ansage_pruefblock(), (bool) $offen, $k);
    if ($st !== -2) {
        $teile = array();
        $namen = array('anmeldung' => wp_t('DURCHSAGE.N_ANMELDUNG'), 'ausfall' => wp_t('DURCHSAGE.N_AUSFALL'),
                       'stoerung' => wp_t('DURCHSAGE.N_STOERUNG'));
        foreach (wp_ansage_anlaesse() as $an => $schl) {
            if ($an === 'stoerung' && $cfg['hersteller'] !== 'vaillant') { continue; }
            $teile[] = $namen[$an] . ' ' . wp_t(empty($cfg[$schl]) ? 'DURCHSAGE.ANLASS_AUS' : 'DURCHSAGE.ANLASS_AN');
        }
        $text .= ' ' . wp_e(sprintf(wp_t('DURCHSAGE.T_ANLAESSE'), implode(', ', $teile)));
        $m = json_decode(meld_merker_lesen(wp_ansage_datei()), true);
        if ($cfg['hersteller'] === 'vaillant' && is_array($m) && isset($m['diagnose']['zeit'], $m['diagnose']['anzahl'])) {
            $text .= ' ' . wp_e(sprintf(wp_t('DURCHSAGE.T_DIAGNOSE'), (int) $m['diagnose']['anzahl'],
                                        date('d.m.Y H:i', (int) $m['diagnose']['zeit'])));
        }
        $g = (is_array($m) && isset($m['gesprochen']) && is_array($m['gesprochen'])) ? $m['gesprochen'] : array();
        arsort($g);
        $an = key($g);
        if (is_string($an) && isset($namen[$an]) && (int) $g[$an] > 0) {
            $text .= ' ' . wp_e(sprintf(wp_t('DURCHSAGE.T_ZULETZT'), $namen[$an], date('d.m.Y H:i', (int) $g[$an])));
        }
    }
    return array($st === 1 ? 1 : ($st === 0 ? 0 : -1), $text);
}

/* ==================================================================
 * Sprache (Pflicht: Deutsch und Englisch)
 *
 * Englisch ist die Rueckfallebene, nicht Deutsch.
 * ================================================================== */

function wp_sprache()
{
    $s = 'de';
    if (class_exists('LBSystem', false) && method_exists('LBSystem', 'lblanguage')) {
        $s = LBSystem::lblanguage();
    } elseif (getenv('LBLANG')) {
        $s = getenv('LBLANG');
    }
    $s = strtolower(substr((string) $s, 0, 2));
    return in_array($s, array('de', 'en'), true) ? $s : 'en';
}

function wp_t($schluessel)
{
    static $texte = null;
    if ($texte === null) {
        /* Ohne Wurzel (Archivmodus) die eigenen Sprachdateien. Bis 0.9.22 wurde
         * der Pfad mit leerem home gebildet und lautete
         * /templates/plugins/<ordner>/lang ab der Laufwerkswurzel - was dort
         * lag, wurde als Sprachdatei geladen (in WSL gemessen,
         * Pruefung-WaermepumpeCloud-0.9.23, Fall T1). */
        $p = wp_paths();
        $pfad = $p['home'] !== '' ? $p['home'] . '/templates/plugins/' . $p['plugin'] . '/lang' : '';
        if ($pfad === '' || !is_dir($pfad)) { $pfad = dirname(dirname(__DIR__)) . '/templates/lang'; }
        $texte = @parse_ini_file($pfad . '/language_' . wp_sprache() . '.ini', true, INI_SCANNER_RAW);
        if (!is_array($texte)) { $texte = array(); }
        $rueck = @parse_ini_file($pfad . '/language_en.ini', true, INI_SCANNER_RAW);
        if (is_array($rueck)) { $texte = array_replace_recursive($rueck, $texte); }
        foreach ($texte as $ab => $paare) {
            if (!is_array($paare)) { continue; }
            foreach ($paare as $s => $w) { $texte[$ab][$s] = trim((string) $w, '"'); }
        }
    }
    list($a, $s) = array_pad(explode('.', $schluessel, 2), 2, '');
    return isset($texte[$a][$s]) ? $texte[$a][$s] : $schluessel;
}


/**
 * Eine Sicherungsdatei einlesen - und dabei NICHTS durchgehen lassen.
 *
 * Die sieben Punkte aus REGELN_2, und der wichtigste ist der dritte: eine
 * halb gueltige Datei ueberschreibt GAR NICHTS. Wer eine Sicherung
 * zurueckspielt, will entweder den ganzen Stand oder gar keinen - eine zur
 * Haelfte uebernommene Konfiguration ist schlimmer als die alte, und man
 * sieht es ihr nicht an.
 *
 * Unbekannte Schluessel sind eine Beanstandung, kein stiller Verlust: sie
 * stammen aus einer anderen Fassung oder einem anderen Plugin.
 *
 * Rueckgabe: array(Konfiguration|null, Beanstandungen[], uebernommene Werte).
 */
/**
 * Taugt ein Wert ueberhaupt fuer eine Einstellung dieses Plugins?
 *
 * Bis 0.9.16 wurde nur der SCHLUESSEL geprueft und der Wert ungeprueft
 * uebernommen. Gemessen an 0.9.16, jeweils angenommen und gespeichert:
 * ein Feld statt einer Zeichenkette (danach "Array to string conversion" bei
 * JEDEM Seitenaufbau, auch im Cron und im Endpunkt, weil alle dieselbe
 * Bibliothek laden), ein Wert mit 100 000 Zeichen (der Reiter MQTT wuchs auf
 * 2,8 MB), ein Wahrheitswert im Zahlenfeld und ein Zeilenumbruch im
 * MQTT-Thema.
 *
 * Geprueft wird die FORM, nicht der Inhalt: was inhaltlich zulaessig ist,
 * entscheidet weiterhin wp_config() an einer Stelle fuer alle Wege.
 */
function wp_wert_taugt($w, $zeilen = false)
{
    if (is_array($w) || is_object($w) || is_bool($w) || is_null($w)) { return false; }
    $s = (string) $w;
    if (strlen($s) > WP_ZUORDNUNG_MAX * 4) { return false; }
    /* Die Feldzuordnung traegt "eine Zeile je Feld" (TEST.ZUORDNUNG_TEXT) -
     * dort sind Zeilenumbrueche erlaubt (Bauliste O5, X-3; bis 0.9.26 wurde
     * die EIGENE Sicherung mit mehrzeiliger Zuordnung abgewiesen, gemessen
     * waermepumpe_agenten/oberflaeche Befund 6). Die Laenge in Zeichen prueft
     * wp_zuordnung_pruefen(). */
    $muster = $zeilen ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/' : '/[\x00-\x08\x0A-\x1F\x7F]/';
    if (!$zeilen && strlen($s) > WP_ZUORDNUNG_MAX) { return false; }
    return preg_match($muster, $s) !== 1;
}

/**
 * Die Feldzuordnung pruefen - dieselbe Pruefung fuer Formular und
 * Zurueckspielen (Bauliste O5). Rueckgabe: Liste der Beanstandungen (HTML).
 */
function wp_zuordnung_pruefen($text)
{
    $f = array();
    $text = (string) $text;
    if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text)) {
        $f[] = wp_t('TEST.FEHLER_ZUORDNUNG_ZEICHEN');
        return $f;
    }
    $zeichen = preg_match_all('/./us', $text);
    if ($zeichen === false) { $zeichen = strlen($text); }
    if ($zeichen > WP_ZUORDNUNG_MAX) {
        $f[] = sprintf(wp_t('TEST.FEHLER_ZUORDNUNG_LANG'), WP_ZUORDNUNG_MAX);
        return $f;
    }
    $bekannt = array_keys(wp_felder());
    foreach (wp_zuordnung_lesen($text) as $n => $v) {
        if (!in_array($n, $bekannt, true)) {
            $f[] = sprintf(wp_t('TEST.FEHLER_ZUORDNUNG_FELD'), wp_e($n), wp_e(implode(', ', $bekannt)));
        }
    }
    return $f;
}

/** Ganzzahl in Grenzen, als Zahl oder Ziffernfolge (keine Nachkommastelle,
 *  kein Rest - Entscheidung Nr. 19: nichts still runden). */
function wp_ganzzahl_in($w, $min, $max)
{
    if (is_float($w) && floor($w) == $w) { $w = (int) $w; }
    $s = trim((string) $w);
    return preg_match('/^-?[0-9]+\z/', $s) === 1 && (int) $s >= $min && (int) $s <= $max;
}

/** Dezimalzahl in Grenzen, Komma oder Punkt. */
function wp_zahl_in($w, $min, $max)
{
    $s = str_replace(',', '.', trim((string) $w));
    return preg_match('/^-?[0-9]+(\.[0-9]+)?\z/', $s) === 1 && (float) $s >= $min && (float) $s <= $max;
}

/** Kleinster zulaessiger Takt fuer Hersteller und Schreibreserve - dieselbe
 *  Rechnung wie in wp_config(), nur beanstandet statt angehoben. */
function wp_takt_untergrenze($hersteller, $reserve)
{
    $info = wp_hersteller_info($hersteller);
    if (!$info) { return 60; }
    $u = max(60, (int) $info['mindesttakt']);
    if (!empty($info['budget'])) { $u = max($u, wp_takt_aus_budget($info['budget'], (int) $reserve)); }
    return $u;
}

/**
 * Einen Wert aus einer Sicherung pruefen wie das Formular (Bauliste C10,
 * Fehlerklasse 10/12, waermepumpe_agenten/code Befund 9, oberflaeche Befund 5).
 *
 * Bis 0.9.26 wurde nur die Form geprueft: hersteller "xyz" hob die
 * Einrichtung auf, sg_stufe "9" wurde zum Anlaufbefehl, takt "abc" zu 60,
 * ein Umlaut im Thema verschwand - jedes Mal mit "angenommen".
 * $alle = die ganze Datei (fuer Abhaengigkeiten wie Takt/Hersteller),
 * $jetzt = die geltende Konfiguration. Rueckgabe '' = gut, sonst der Grund.
 */
function wp_einstellung_pruefen($k, $w, $alle, $jetzt)
{
    $wert = function ($n) use ($alle, $jetzt) {
        return array_key_exists($n, $alle) && !is_array($alle[$n]) ? $alle[$n] : $jetzt[$n];
    };
    if ($k === 'meldung') {     // 0.9.53: Block der Meldungen an SignalBot (gemeinsames Modul meldung.php)
        $f = meld_block_pruefen($w, wp_meld_anlaesse());
        return $f ? wp_e(meld_beanstandung_text($f[0], wp_meld_k())) : '';
    }
    $s = trim((string) $w);
    switch ($k) {
        case 'hersteller':
            return ($s === '' || wp_hersteller_info($s)) ? '' : wp_t('EINST.SICH_G_HERSTELLER');
        case 'geraet': case 'gebaeude': case 'system':
            return ($s === '' || preg_match('/^[A-Za-z0-9_\-]{1,128}\z/', $s)) ? '' : wp_t('EINST.SICH_G_KENNUNG');
        case 'geraetetyp':
            return wp_ganzzahl_in($w, -1, 20) ? '' : wp_t('EINST.SICH_G_ZAHL');
        case 'marke':
            $m = wp_va_marken();
            return isset($m[$s]) ? '' : wp_t('EINST.SICH_G_AUSWAHL');
        case 'land':
            $l = wp_va_laender((string) $wert('marke'));
            return ($s === '' && !$l) || isset($l[$s]) ? '' : wp_t('EINST.SICH_G_AUSWAHL');
        case 'regler':
            return in_array($s, array('', 'tli', 'vrc700'), true) ? '' : wp_t('EINST.SICH_G_AUSWAHL');
        case 'zone':          return wp_ganzzahl_in($w, 0, 10) ? '' : sprintf(wp_t('EINST.SICH_G_BEREICH'), 0, 10);
        case 'dhw':           return wp_ganzzahl_in($w, 0, 255) ? '' : sprintf(wp_t('EINST.SICH_G_BEREICH'), 0, 255);
        case 'veto_stunden':  return wp_ganzzahl_in($w, 1, 24) ? '' : sprintf(wp_t('EINST.SICH_G_BEREICH'), 1, 24);
        case 'cop_tage':      return wp_ganzzahl_in($w, 1, 365) ? '' : sprintf(wp_t('EINST.SICH_G_BEREICH'), 1, 365);
        case 'ems_hc':        return wp_ganzzahl_in($w, 1, 8) ? '' : sprintf(wp_t('EINST.SICH_G_BEREICH'), 1, 8);
        case 'ems_gpio1': case 'ems_gpio4':
            return wp_ganzzahl_in($w, 0, 48) ? '' : sprintf(wp_t('EINST.SICH_G_BEREICH'), 0, 48);
        case 'ems_url':
            return ($s === '' || preg_match('#^https?://#i', $s)) ? '' : wp_t('EINST.SICH_G_ADRESSE');
        case 'ems_sg_art':
            return in_array($s, array('nachbildung', 'klemmen'), true) ? '' : wp_t('EINST.SICH_G_AUSWAHL');
        case 'ems_thermostat': case 'cop_ein': case 'sg_ein': case 'sg_angefordert':
        case 'ww_boost_4': case 'mqtt_ein': case 'ansage_anmeldung': case 'ansage_ausfall':
        case 'ansage_stoerung': case 'befehle_mqtt_ein': case 'befehle_mqtt_steuern':
            return wp_ganzzahl_in($w, 0, 1) ? '' : wp_t('EINST.SICH_G_HAKEN');
        case 'takt':
            $u = wp_takt_untergrenze((string) $wert('hersteller'), (int) $wert('budget_schreiben'));
            return wp_ganzzahl_in($w, $u, 3600) ? '' : sprintf(wp_t('EINST.SICH_G_BEREICH'), $u, 3600);
        case 'budget_schreiben':
            return wp_ganzzahl_in($w, 0, 150) ? '' : sprintf(wp_t('EINST.SICH_G_BEREICH'), 0, 150);
        case 'sg_stufe':      return wp_ganzzahl_in($w, 1, WP_STUFEN) ? '' : sprintf(wp_t('EINST.SICH_G_BEREICH'), 1, WP_STUFEN);
        case 'sperre_max': case 'anhebung_max':
            return wp_ganzzahl_in($w, 5, 720) ? '' : sprintf(wp_t('EINST.SICH_G_BEREICH'), 5, 720);
        case 'anhebung_3': case 'anhebung_4':
            return wp_ganzzahl_in($w, 0, 15) ? '' : sprintf(wp_t('EINST.SICH_G_BEREICH'), 0, 15);
        case 'basis_soll':
            return wp_zahl_in($w, 0, 90) ? '' : sprintf(wp_t('EINST.SICH_G_BEREICH'), 0, 90);
        case 'zuordnung':
            return wp_zuordnung_pruefen((string) $w) ? wp_t('EINST.SICH_G_ZUORDNUNG') : '';
        case 'mqtt_topic':
            return preg_match('#^[A-Za-z0-9_\-]+(/[A-Za-z0-9_\-]+)*\z#', $s) ? '' : wp_t('EINST.SICH_G_THEMA');
    }
    return '';
}

/** Den geprueften Wert in der Form ablegen, die das Formular speichert. */
function wp_einstellung_wert($k, $w)
{
    $ganz = array('geraetetyp', 'zone', 'dhw', 'veto_stunden', 'cop_tage', 'ems_hc', 'ems_gpio1',
                  'ems_gpio4', 'ems_thermostat', 'cop_ein', 'sg_ein', 'sg_angefordert', 'ww_boost_4',
                  'mqtt_ein', 'takt', 'budget_schreiben', 'sg_stufe', 'sperre_max', 'anhebung_max',
                  'anhebung_3', 'anhebung_4', 'ansage_anmeldung', 'ansage_ausfall', 'ansage_stoerung',
                  'befehle_mqtt_ein', 'befehle_mqtt_steuern');
    if (in_array($k, $ganz, true)) { return (int) trim((string) $w); }
    if ($k === 'basis_soll') { return (float) str_replace(',', '.', trim((string) $w)); }
    if ($k === 'zuordnung') { return (string) $w; }
    return trim((string) $w);
}

/** Zugangsdaten aus einer Sicherung pruefen wie das Formular (Bauliste C10). */
function wp_geheim_pruefen($k, $w)
{
    $s = trim((string) $w);
    if ($s === '') { return ''; }
    switch ($k) {
        case 'benutzer':      return filter_var($s, FILTER_VALIDATE_EMAIL) ? '' : wp_t('EINST.SICH_G_EMAIL');
        case 'client_id':
            return preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}\z/', $s)
                ? '' : wp_t('EINST.SICH_G_KENNUNG');
        case 'client_secret': return strlen($s) >= 16 ? '' : wp_t('EINST.SICH_G_KURZ');
        case 'redirect_uri':  return preg_match('#^https?://#i', $s) ? '' : wp_t('EINST.SICH_G_ADRESSE');
        case 'ems_token':     return (substr_count($s, '.') === 2 && strlen($s) >= 40) ? '' : wp_t('EINST.SICH_G_JWT');
    }
    return '';
}

/** Die Schluessel der Zugangsdaten (geheim.json). In der Sicherungsdatei stehen sie seit 0.9.20 flach mit der
 *  Vorsilbe geheim_, damit sie nie mit einer Einstellung zusammenfallen - seit 0.9.48 als flacher Teil 'geheim' des
 *  gemeinsamen Sicherungsmoduls ('teile_flach', wp_sicherung_beschreibung()). */
function wp_geheim_schluessel()
{
    return array('client_id', 'client_secret', 'benutzer', 'passwort',
                 'refresh_token', 'redirect_uri', 'va_refresh', 'ems_token');
}

/* ==================================================================
 * Einstellungen sichern und zurueckspielen - gemeinsames Sicherungsmodul
 * ==================================================================
 *
 * Seit 0.9.48 (Auftrag des Hausherrn 18.11.2026, "Ja, umbauen"; Regeln/05):
 * Kopf, Lesen, Pruefen, Zurueckspielen, Haken und Meldungen macht das
 * gemeinsame Sicherungsmodul (Abschrift sicherung.php neben dieser Datei), in
 * allen Plugins dieser Reihe gleich. Diese Linie uebergibt nur ihre
 * Beschreibung (wp_sicherung_beschreibung()). Bis 0.9.47 standen hier eigene
 * Funktionen wp_sicherung_bauen()/wp_sicherung_lesen() ohne Kennzeichen, die
 * jeden fehlenden Schluessel still behielten und eine Datei ohne Kopf
 * annahmen.
 *
 * Die Sicherung traegt das Aktionstoken und die Zugangsdaten der
 * Herstellercloud (Hausstandard seit 03.09.2026: ohne sie ist sie nach dem
 * Zurueckspielen wertlos); der Formulartoken, die Sprechtoken der
 * Sprachausgabe und der Vermerk ansage_token_herkunft gehoeren nicht hinein.
 */

/** Die Zugangsdaten fuer die Sicherungsdatei und als geltender Stand des Teils 'geheim': genau die Felder aus
 *  wp_geheim_schluessel(), je als Zeichenkette (wie bis 0.9.47 in wp_sicherung_bauen()). */
function wp_sicherung_geheim_felder()
{
    $g = wp_geheim();
    $aus = array();
    foreach (wp_geheim_schluessel() as $k) {
        $aus[$k] = (isset($g[$k]) && is_scalar($g[$k])) ? (string) $g[$k] : '';
    }
    return $aus;
}

/** Der Teil 'geheim' einer Sicherung: je Feld dieselbe Pruefung wie bis 0.9.47 (wp_wert_taugt(),
 *  wp_geheim_pruefen()). Ein Feld, das die Datei nicht traegt, hat das Modul schon mit dem geltenden Wert
 *  gefuellt ('fehlt' => 'behalten'); ein leeres Feld laesst den geltenden Wert stehen (Regel 3 des Moduls).
 *  Rueckgabe fuer das Modul: array(Felder|null, Beanstandungen[]). Namen in den Meldungen wie in der Datei. */
function wp_sicherung_geheim_lesen($w)
{
    $aus = array();
    $mangel = array();
    foreach (wp_geheim_schluessel() as $f) {
        $v = (is_array($w) && array_key_exists($f, $w)) ? $w[$f] : '';
        $grund = wp_wert_taugt($v) ? wp_geheim_pruefen($f, $v) : wp_t('EINST.SICH_G_FORM');
        if ($grund !== '') {
            $mangel[] = sprintf(wp_t('EINST.SICH_WERT_GRUND'), wp_e('geheim_' . $f), $grund);
            continue;
        }
        $aus[$f] = trim((string) $v) === '' ? '' : (string) $v;
    }
    return $mangel ? array(null, $mangel) : array($aus, array());
}

/** Ein einzelner Wert einer Einstellung aus der Sicherung - dieselbe Pruefung wie bis 0.9.47: erst die Form
 *  (wp_wert_taugt()), dann der Inhalt wie im Formular (wp_einstellung_pruefen()). 'takt' und 'land' haengen an
 *  anderen Einstellungen (Hersteller, Schreibbudget, Marke) und werden in wp_sicherung_quer() mit dem ganzen neuen
 *  Stand geprueft. Rueckgabe '' = gut, sonst der Satz (Name maskiert, nie der Wert). */
function wp_sicherung_wert_grund($k, $w)
{
    if (!wp_wert_taugt($w, $k === 'zuordnung')) {
        return sprintf(wp_t('EINST.SICH_WERT'), wp_e($k));
    }
    if ($k === 'aktionstoken') {
        /* Ein leeres Token laesst das geltende stehen (Regel 3 des Moduls, wie bis 0.9.47). Ein Token in falscher
         * Form wird seit 0.9.48 beanstandet - bis 0.9.47 blieb dann still das geltende. */
        return preg_match('/^[A-Za-z0-9]{24,}\z/', (string) $w)
            ? '' : sprintf(wp_t('EINST.SICH_WERT_GRUND'), wp_e($k), wp_t('EINST.SICH_G_TOKEN'));
    }
    if ($k === 'takt' || $k === 'land') { return ''; }
    $grund = wp_einstellung_pruefen($k, $w, array(), array());
    /* 0.9.53: kein Praefix auf einem gemeinsamen Bereich unter haus/ (Regeln/07) - wie im Formular. */
    if ($grund === '' && $k === 'mqtt_topic' && is_string($w) && hb_bereich($w) !== '') {
        $grund = wp_e(sprintf(wp_t('HAUSBEREICH.SICH_W'), hb_bereich($w)));
    }
    return $grund === '' ? '' : sprintf(wp_t('EINST.SICH_WERT_GRUND'), wp_e($k), $grund);
}

/** Quer ueber die Einstellungen (Rueckruf 'quer'): Takt gegen Hersteller und Schreibbudget, Land gegen die Marke -
 *  mit dem ganzen neuen Stand, wie bis 0.9.47 mit der ganzen Datei und dem geltenden Stand dahinter. Nur, wenn sonst
 *  nichts beanstandet ist. Rueckgabe fuer das Modul: Liste von array(Name, Satz). */
function wp_sicherung_quer($neu, $r)
{
    if (!empty($r['beanstandet']) || !is_array($neu)) { return array(); }
    $aus = array();
    foreach (array('land', 'takt') as $k) {
        if (!array_key_exists($k, $neu)) { continue; }
        $grund = wp_einstellung_pruefen($k, $neu[$k], $neu, $neu);
        if ($grund !== '') { $aus[] = array($k, sprintf(wp_t('EINST.SICH_WERT_GRUND'), wp_e($k), $grund)); }
    }
    return $aus;
}

/**
 * Die Beschreibung dieser Linie fuer das gemeinsame Sicherungsmodul (seit 0.9.48).
 *
 *  - Kennzeichen: der Name des Repositorys. Bis 0.9.47 trug der Kopf kein
 *    _plugin; eine solche Sicherung erkennt wp_sicherung_alt_erkennen().
 *  - Vorgaben: wp_vorgaben(); darin seit dem 18.11.2026 auch die beiden
 *    Schluessel, die die gemeinsame Sprachausgabe in waermepumpe.json schreibt
 *    (ansage_regeln seit 0.9.40, der Vermerk ansage_token_herkunft), wie bei
 *    Spotpreis-Octopus und -Tibber - Regeln/05: was ein gemeinsames Modul in
 *    die Konfiguration schreibt, steht in den Vorgaben der Linie. Bis dahin
 *    ergaenzte erst diese Beschreibung sie.
 *  - Pflicht sind die 33 Einstellungen, die jede Sicherung seit 0.9.20 traegt
 *    (gemessen 18.11.2026 an wp_vorgaben() der Archive 0.9.20 bis 0.9.47).
 *    Die spaeter hinzugekommenen behalten ihren geltenden Wert, wenn sie
 *    fehlen (Regel 6): anhebung_max (0.9.26), tts und die drei Ansage-Anlaesse
 *    (0.9.27), befehle_mqtt_ein/befehle_mqtt_steuern (0.9.35), ansage_regeln
 *    (0.9.40, nur nach dem Speichern der Ansage-Regeln in der Datei).
 *  - Uebergang wie bis 0.9.47: einer Sicherung bis 0.9.34 fehlen die beiden
 *    Haken der Befehlsbruecke; damals gab es keine Bruecke, sie ergibt "aus"
 *    (wp_sicherung_vorbehandeln()), und die Meldung nennt sie.
 *  - Zugangsdaten: der flache Teil 'geheim' (geheim_<feld> in der Datei),
 *    gespeichert nach geheim.json; jedes Feld darf fehlen und behaelt dann
 *    seinen Wert (Sicherungen ohne einzelne Felder hat es nie gegeben, eine
 *    Sicherung ohne jedes Feld - vor 0.9.20 - hat keinen Kopf und wird
 *    abgewiesen).
 *  - tts: Unterschluessel des Sprachmoduls samt Sprechtoken (eine Datei, die
 *    eines traegt, wird abgewiesen) und die Liste der weiteren Ziele.
 */
function wp_sicherung_beschreibung()
{
    $p = wp_paths();
    $vorgaben = wp_vorgaben();
    $schluessel = array();
    foreach (array_keys($vorgaben) as $k) {
        /* tts und ansage_regeln bekommen unten ihren Block; der Vermerk ansage_token_herkunft kommt nie aus einer
         * Datei ('nie_aus_datei') und braucht keinen Knoten. */
        if ($k === 'tts' || $k === 'ansage_regeln' || $k === 'ansage_token_herkunft') { continue; }
        $schluessel[$k] = array(
            'pruefen' => function ($w) use ($k) { return wp_sicherung_wert_grund($k, $w); },
            'wandeln' => function ($w) use ($k) { return $k === 'aktionstoken' ? (string) $w : wp_einstellung_wert($k, $w); },
        );
    }
    $tts = array_merge(array_keys(ansage_vorgaben()), ansage_geheim());
    $tts_knoten = array();
    if (wp_mit_zielen()) {
        $tts[] = 'ziele';
        $tts_knoten['ziele'] = sicherung_liste(array('art', 'wo', 'laut', 'sprache', 'ein'));
    }
    $schluessel['tts'] = sicherung_block($tts, $tts_knoten) + array(
        'sichern' => 'ansage_sicherung_bereinigen',
        /* Nr. 36 b: eine Sicherung dieses Plugins traegt nie ein Sprechtoken - traegt die Datei eines (auch als Liste
         * oder null), stammt sie nicht aus "Einstellungen sichern" und wird abgewiesen; die geltenden bleiben.
         * Ausgabeart, Adresse und Vorlage werden wie im Formular geprueft (Heimnetz). Der Block der Datei kommt als
         * 4. Argument (Modul 1.2.0), vor Regel 2 und 3. */
        'pruefen' => function ($w, $k = '', $neu = null, $roh = null) {
            $tm = ansage_sicherung_mangel($roh);
            if ($tm) { return sprintf(wp_t('DURCHSAGE.SICH_TOKEN'), wp_e(implode(', ', $tm))); }
            $g = '';
            if (ansage_wert_pruefen($w, $g, wp_ansage_modi()) === null) {
                return sprintf(wp_t('DURCHSAGE.SICH_WERT'), wp_e(ansage_kennung_text($g, wp_ansage_k())));
            }
            return '';
        },
        'wandeln' => function ($w) { $g = ''; return ansage_wert_pruefen($w, $g, wp_ansage_modi()); },
    );
    /* S2 (0.9.40): ungueltig = abgewiesen, gueltig = in der Form von ansage_regeln_wert() uebernommen. */
    $schluessel['ansage_regeln'] = sicherung_block(array_keys(ansage_regeln_vorgaben())) + array(
        'pruefen' => function ($w) { $g = ''; return ansage_regeln_wert($w, $g) === null ? wp_t('DURCHSAGE.SICH_WERT') : ''; },
        'wandeln' => function ($w) { $g = ''; return ansage_regeln_wert($w, $g); },
    );
    foreach (array('anhebung_max', 'tts', 'ansage_anmeldung', 'ansage_ausfall', 'ansage_stoerung',
                   'befehle_mqtt_ein', 'befehle_mqtt_steuern', 'ansage_regeln') as $k) {
        $schluessel[$k]['fehlt'] = 'behalten';
    }
    $schluessel['meldung'] = meld_sicherung_knoten(wp_meld_anlaesse(), wp_meld_k());     // 0.9.53
    $schluessel['schaubild'] = schaubild_sicherung_knoten(array('t' => 'wp_t'));
    $geheim_knoten = array();
    foreach (wp_geheim_schluessel() as $f) { $geheim_knoten[$f] = array('fehlt' => 'behalten'); }
    $schluessel['geheim'] = sicherung_block(wp_geheim_schluessel(), $geheim_knoten);
    return array(
        'kennzeichen' => 'LoxBerry-Plugin-WaermepumpeCloud',
        // derselbe Satz wie bis 0.9.47 - daran erkennt wp_sicherung_alt_erkennen() die aelteren Sicherungen
        'hinweis' => 'Sicherung des LoxBerry-Plugins Waermepumpe Cloud. Enthaelt das '
                   . 'Aktionstoken und die Zugangsdaten der Herstellercloud - wie ein Passwort behandeln. '
                   . 'Die Sprechtoken der Sprachausgabe sind nie enthalten.',
        /* Die Fassung im Kopf kommt aus der Plugin-Datenbank bzw. plugin.cfg (sicherung_fassung_lesen()). */
        'home' => isset($p['home']) ? (string) $p['home'] : '',
        'ordner' => isset($p['plugin']) ? (string) $p['plugin'] : '',
        'plugin_cfg' => dirname(dirname(__DIR__)) . '/plugin.cfg',
        'vorgaben' => $vorgaben,
        'schluessel' => $schluessel,
        'nie_aus_datei' => array('ansage_token_herkunft'),
        /* 0.9.53: nie mit Wert in den Lade-Beanstandungen (Modul 1.3.0) - die Sprechtoken. */
        'geheim' => array_map(function ($n) { return 'tts.' . $n; }, ansage_geheim()),
        'teile' => array('geheim' => 'wp_sicherung_geheim_lesen'),
        'teile_flach' => array('geheim' => 'geheim_'),
        'teile_jetzt' => array('geheim' => 'wp_sicherung_geheim_felder'),
        'vorbehandeln' => 'wp_sicherung_vorbehandeln',
        'quer' => 'wp_sicherung_quer',
        'uebersetzer' => 'wp_sicherung_alt_erkennen',
        'jetzt' => function () { return wp_config(); },
        't' => 'wp_t',
        'e' => 'wp_e',
    );
}

/** Uebergang (Rueckruf 'vorbehandeln'), wie bis 0.9.47: einer Sicherung bis 0.9.34 fehlen die beiden Haken der
 *  Befehlsbruecke - damals gab es keine Bruecke, sie ergibt "aus" (0), nicht den geltenden Wert. Das Modul nennt
 *  die beiden dann mit K_FEHLT_UEBERGANG. */
function wp_sicherung_vorbehandeln($bereit, $jetzt, $daten)
{
    foreach (array('befehle_mqtt_ein', 'befehle_mqtt_steuern') as $k) {
        if (is_array($daten) && !array_key_exists($k, $daten)) { $bereit[$k] = 0; }
    }
    return $bereit;
}

/**
 * Eine Sicherung dieser Linie aus der Zeit vor dem Kennzeichen _plugin
 * (0.9.20 bis 0.9.47) traegt den Kopf _hinweis, den nur der Sichern-Knopf
 * dieser Linie schreibt: "Sicherung des LoxBerry-Plugins Waermepumpe Cloud.
 * Enthaelt ..." - in allen 28 Fassungen derselbe Anfang, fest im Code (nicht
 * aus der Sprachdatei), gemessen 18.11.2026 an den Archiven 0.9.20 bis 0.9.47.
 * Daran wird sie erkannt. 0.9.15 bis 0.9.19 schrieben gar keinen Kopf
 * (json_encode(wp_config()) im Knopf); eine solche Datei ist nicht sicher von
 * einer fremden zu unterscheiden und wird abgewiesen (Regeln/05, Regel 1).
 */
function wp_sicherung_alt_erkennen($d)
{
    return (is_array($d) && isset($d['_hinweis']) && is_string($d['_hinweis'])
            && strpos($d['_hinweis'], 'Sicherung des LoxBerry-Plugins Waermepumpe Cloud.') === 0) ? $d : null;
}

/** Vor dem Speichern (Rueckruf 'vorbereiten'), wie bis 0.9.47: tts - fehlt die Liste der weiteren Ziele in der
 *  Sicherung (aeltere Fassung), gelten die jetzigen weiter ($spaet nennt sie); dann mit dem geltenden Block
 *  vervollstaendigt, und die geltenden Sprechtoken bleiben. Fehlt der ganze Block, hat das Modul den geltenden
 *  schon behalten. */
function wp_sicherung_vorbereiten(array $neu, $jetzt, array $r, &$spaet)
{
    $spaet = array();
    if (in_array('tts', $r['fehlt_behalten'], true) || !isset($neu['tts']) || !is_array($neu['tts'])) { return $neu; }
    $tj = (is_array($jetzt) && isset($jetzt['tts']) && is_array($jetzt['tts'])) ? $jetzt['tts'] : array();
    /* Aus dem geltenden Block nur, was die Beschreibung kennt: ein unbekannter Unterschluessel der geltenden
     * Konfiguration faellt beim Zurueckspielen weg und wird genannt (Modul 1.2.4, Entscheidung des Hausherrn
     * 15.11.2026); bis 0.9.47 blieb er still stehen. */
    $tk = array_merge(array_keys(ansage_vorgaben()), ansage_geheim(), array('ziele'));
    $tj = array_intersect_key($tj, array_flip($tk));
    $t = $neu['tts'];
    if (function_exists('ansage_sicherung_spaet')) {
        list($t, $spaet) = ansage_sicherung_spaet($t, $tj);
    }
    list($tv) = ansage_vervollstaendigen($t + $tj);
    $neu['tts'] = ansage_sicherung_tokens_behalten($tv, $tj);
    return $neu;
}

/** Die Sicherungsdatei als Feld (Kopf und Inhalt baut das Modul; die Zugangsdaten als Teil 'geheim'). Wuerde das
 *  eigene Zurueckspielen sie abweisen, nennt der Kopf _warnung die Namen (nie Werte). */
function wp_sicherung_bauen()
{
    return sicherung_bauen(wp_sicherung_beschreibung(), wp_config(),
                           array('geheim' => wp_sicherung_geheim_felder()));
}

/**
 * Zwischengespeicherte Anmeldungen verwerfen, wenn sich Zugangsdaten aendern.
 *
 * Bis 0.9.19 blieb ein Zugriffsmerkmal des ALTEN Kontos im Zwischenspeicher
 * liegen, bis es ablief: wer Konto oder Kennwort tauschte, bekam bis dahin
 * weiter die Daten des vorigen Kontos - ohne Meldung.
 */
function wp_anmeldungen_verwerfen()
{
    foreach (array('token_myuplink.json', 'token_onecta.json', 'token_melcloud.json',
                   'token_vaillant.json') as $f) {
        $pfad = wp_tmpdir() . '/' . $f;
        if (is_file($pfad)) { @unlink($pfad); }
    }
    if (function_exists('wp_va_keksglas') && is_file(wp_va_keksglas())) { @unlink(wp_va_keksglas()); }
    if (function_exists('wp_va_browser_datei') && is_file(wp_va_browser_datei())) { @unlink(wp_va_browser_datei()); }
}

/**
 * Welche Einstellungen der EIGENEN Sicherung liessen sich nicht zurueckspielen?
 * (X-3, Bauliste O5) Dieselbe Pruefung wie beim Zurueckspielen - seit 0.9.48
 * die des gemeinsamen Sicherungsmoduls (sicherung_selbstpruefung()).
 * Rueckgabe: Liste der Namen - nie Werte.
 */
function wp_nicht_zurueckspielbar()
{
    return sicherung_selbstpruefung(wp_sicherung_beschreibung(), wp_sicherung_bauen(), wp_config());
}


/* ==================================================================
 * WACHPOSTEN GEGEN FREMDE FORMULARE
 * ==================================================================
 *
 * htmlauth/ schuetzt gegen den UNANGEMELDETEN Aufruf. Es schuetzt nicht
 * dagegen, dass der Browser eines angemeldeten Bedieners ein Formular
 * abschickt, das auf einer fremden Seite steht - die Anmeldung schickt er
 * automatisch mit.
 *
 * Gemessen an Schwesterlinien (Skoda Connect 0.9.12, Midea 4.2.12, beide
 * am 27.08.2026): ein einziger fremder POST genuegte, um das Aktionstoken
 * neu zu wuerfeln. Danach beantwortet der Endpunkt jeden Virtuellen Eingang
 * mit 403 - und ein Virtueller Eingang wertet die Antwort NICHT aus. Der
 * Ausfall bleibt still.
 *
 * Der leere Fall wird eigens abgefangen: hash_equals('', '') ist in PHP
 * TRUE. Wer das Feld nicht vor dem Vergleich auf leer prueft, hat einen
 * Posten gebaut, den jeder passiert, der das Feld leer laesst.
 *
 * Das Merkmal wird aus $_POST und $_GET gelesen, nie aus $_REQUEST:
 * $_REQUEST enthaelt je nach variables_order auch Cookies.
 * ================================================================== */

function wp_merkwort()
{
    static $wort = null;
    if ($wort !== null) {
        return $wort;
    }
    $pfade = wp_paths();
    $verz  = isset($pfade['datadir']) ? $pfade['datadir'] : '';
    if ($verz === '') {
        return '';
    }
    $datei = $verz . '/formmerkwort';
    if (is_readable($datei)) {
        $roh = trim((string) @file_get_contents($datei));
        if (preg_match('/^[0-9a-f]{32,64}$/', $roh)) {
            $wort = $roh;
            return $wort;
        }
    }
    if (function_exists('random_bytes')) {
        $neu = bin2hex(random_bytes(24));
    } else {
        $neu = substr(hash('sha256', uniqid((string) mt_rand(), true) . microtime(true)), 0, 48);
    }
    if (!is_dir($verz)) {
        @mkdir($verz, 0775, true);
    }
    /* Rechte VOR dem Inhalt: zwischen Anlegen und chmod laege sonst ein
     * Fenster, in dem das Merkwort fuer alle lesbar ist. */
    $tmp = $datei . '.tmp.' . getmypid();
    /* Erst leer anlegen, DANN die Rechte, dann fuellen. Bis 0.9.16 stand hier
     * file_put_contents vor dem chmod - also genau das Fenster, das der
     * Kommentar darueber schliessen will. wp_json_schreiben() macht es
     * richtig vor. Und die Prozessnummer im Namen, weil Cron, Oberflaeche und
     * Endpunkt dieselbe Datei schreiben koennen. */
    if (is_file($tmp)) { @unlink($tmp); }
    @touch($tmp);
    @chmod($tmp, 0600);
    // Erfolg heisst: alle Zeichen stehen in der Datei (Bauliste C12).
    if (@file_put_contents($tmp, $neu) === strlen($neu)) {
        if (@rename($tmp, $datei)) {
            @chmod($datei, 0600);
        } else {
            @unlink($tmp);
        }
    }
    $wort = $neu;
    return $wort;
}

function wp_formtoken()
{
    $grund = wp_merkwort();
    return $grund === '' ? '' : hash_hmac('sha256', 'formular-v1', $grund);
}

/* Das versteckte Feld. Bewusst OHNE den Escape-Helfer des Plugins: der
 * steht bei einigen Linien in index.php und waere von hier aus nicht da.
 * Der Wert ist hexadezimal. */
function wp_fmt()
{
    return '<input data-role="none" type="hidden" name="fmt" value="'
         . htmlspecialchars(wp_formtoken(), ENT_QUOTES, 'UTF-8') . '">';
}

/** Rueckgabe: '' wenn die Anfrage durchgelassen wird, sonst der Grund. */
function wp_wachposten()
{
    if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        return '';
    }
    $soll = wp_formtoken();
    $ist = isset($_POST['fmt']) ? $_POST['fmt']
         : (isset($_GET['fmt']) ? $_GET['fmt'] : null);
    if (!is_string($ist) || $ist === '' || $soll === '') {
        return wp_t('WACHE.FEHLT');
    }
    if (!hash_equals($soll, $ist)) {
        return wp_t('WACHE.FALSCH');
    }
    return '';
}

/* ==================================================================
 * Gruppe 4 / MQTT (0.9.35): Fehlwerte, Namenstabelle, Befehle und Befehlsbruecke
 *
 * Grundlage: Musterprojekt/entwurf_gruppe4_wp.txt (E1-E15 nach Empfehlung bzw. nach
 * ENTSCHEIDUNGEN_GRUPPE4_MQTT.md), Bauvorschrift wz_bild/GRUPPE4_BAUVORSCHRIFT.md. Fuer Werte ueber
 * das MQTT-Gateway gibt es KEINE Importvorlage: je Wert ein einfacher Virtueller Eingang, Name genau
 * so, wie das Gateway ihn vergibt (Gruppe 1 Nachtrag 2). Die Namen kommen aus EINER Funktion
 * (wp_mqtt_gateway_name()) fuer Namenstabelle, Hakenliste, Baustein-Liste und Selbstpruefung. Die
 * HTTP-Vorlagen bleiben fuer bestehende Anlagen (Reiter "Einbindung in Loxone", zugeklappt).
 * ================================================================== */

/**
 * Der Fehlwert eines Feldes, das die Anlage nicht liefert (Entwurf wp 2.3, E4; ENTSCHEIDUNGEN Gruppe 3
 * und 4): -999 fuer Felder mit Vorzeichen (Min < 0 in wp_statusfelder(): die Temperaturen und die
 * Spreizung - -1 °C ist ein echter Wert), sonst -1 (auch STUFE: -1 = noch kein Zustand gesetzt).
 * null fuer die Felder, die immer einen Wert tragen: OK, ALTER (-1 = noch nie), STOERUNG und BUDGET
 * (-1 ist dort schon belegt und heisst "kein Tagesbudget", Ausnahme E4).
 */
function wp_fehlwert($name)
{
    if (in_array((string) $name, array('OK', 'ALTER', 'BUDGET', 'STOERUNG'), true)) { return null; }
    $sf = wp_statusfelder();
    if (!isset($sf[$name])) { return null; }
    return ((float) $sf[$name][1] < 0) ? -999 : -1;
}

/** Der Themenpraefix, gesaeubert wie in wp_config(). Liest nur (wp_config(false)). */
function wp_mqtt_praefix()
{
    $c = wp_config(false);
    return trim((string) $c['mqtt_topic'], '/');
}

/** Der Name, unter dem das MQTT-Gateway ein Thema an den Miniserver gibt: "/", Leerzeichen und "%"
 *  werden "_" (Regeln/07, Umbenennungsregel beider Gateway-Fassungen) - waermepumpe_STUFE,
 *  waermepumpe_status_zaehler. */
function wp_mqtt_gateway_name($thema, $praefix = null)
{
    if ($praefix === null) { $praefix = wp_mqtt_praefix(); }
    return str_replace(array('/', ' ', '%'), '_', trim((string) $praefix, '/') . '/' . (string) $thema);
}

/** Themen, die das Plugin sendet, die die Musterseiten aber nicht brauchen (Entwurf wp 2.4, E5, E6):
 *  OK (Signal je Abruf - status/ok traegt dieselbe Aussage jede Minute), ALTER und status/ts (kein
 *  Alter in Sekunden, Regeln/07), status/befehle (Lebenszeichen der Bruecke; Haken ja, Musterseite nein). */
function wp_mqtt_nicht_im_muster()
{
    return array('OK', 'ALTER', 'status/ts', 'status/befehle');
}

/** Einheit ohne Formatzeichen (fuer die Spalte Einheit/Bereich): "<v.1> °C" -> "°C". */
function wp_mqtt_einheit($name)
{
    $e = wp_einheiten();
    if (!isset($e[$name])) { return ''; }
    return trim(preg_replace('/<v(\.\d)?>/', '', (string) $e[$name]));
}

/**
 * Die Namenstabelle (Reiter "Einbindung in Loxone", Schritt 3) - EINE Liste fuer Tabelle, Hakenliste
 * und Selbstpruefung. Reihenfolge wie wp_statusfelder(), dann das Lebenszeichen und status/befehle (sendet
 * die Befehlsbruecke). Je Zeile: thema, name, bedeutung (Sprachschluessel), bereich, fehlwert (null = keiner),
 * im_muster, haken. Alle Werte sind Zahlen (WWZWANG/EIN/KOMPRESSOR macht das Plugin zu 1/0/-1,
 * BETRIEBSART zu 0/1/2/-1).
 * $praefix: fuer die Gegenprobe; sonst der eingestellte.
 */
function wp_mqtt_namen($praefix = null)
{
    if ($praefix === null) { $praefix = wp_mqtt_praefix(); }
    $ohne = wp_mqtt_nicht_im_muster();
    $nc = wp_mqtt_noncached();
    $aus = array();
    foreach (wp_statusfelder() as $t => $d) {
        $fw = wp_fehlwert($t);
        $min = ($fw !== null && $fw < (float) $d[1]) ? $fw : $d[1];
        $u = wp_mqtt_einheit($t);
        $aus[] = array('thema' => $t, 'name' => wp_mqtt_gateway_name($t, $praefix), 'bedeutung' => $d[3],
                       'bereich' => (0 + $min) . ' … ' . (0 + $d[2]) . ($u !== '' ? ' ' . $u : ''),
                       'fehlwert' => $fw, 'im_muster' => !in_array($t, $ohne, true),
                       'haken' => !in_array($t, $ohne, true), 'noncached' => in_array($t, $nc, true));
    }
    $lz = wp_lebenszeichen_themen();
    $lz['status/befehle'] = 'BEFEHL.TH_STATUS';
    $ber = array('status/ts' => '0 … 2000000000 s', 'status/zaehler' => '0 … 999', 'status/ok' => '0 … 1',
                 'status/befehle' => '-1 … 1');
    foreach ($lz as $t => $schl) {
        $aus[] = array('thema' => $t, 'name' => wp_mqtt_gateway_name($t, $praefix), 'bedeutung' => $schl,
                       'bereich' => isset($ber[$t]) ? $ber[$t] : '', 'fehlwert' => null,
                       'im_muster' => !in_array($t, $ohne, true),
                       'haken' => !in_array($t, $ohne, true) || $t === 'status/befehle',
                       'noncached' => in_array($t, $nc, true));
    }
    return $aus;
}

/** Noncached unter Gateway V2 (Nachtwelle N6, Nachtrag 29.10.): status/ok und status/befehle - V2 reicht einen
 *  gleichbleibenden Wert nach einem Neustart des Miniservers sonst nicht neu weiter. EINE Quelle fuer Namenstabelle,
 *  Hakenliste (Spalte Noncached) und Selbsttest. */
function wp_mqtt_noncached()
{
    return array('status/ok', 'status/befehle');
}

/** Hakenliste fuer Gateway V2 (Entwurf wp 2.4): die 25 Zahlen der Musterseiten und status/befehle, 26 Haken.
 *  Noncached seit 0.9.37: status/ok und status/befehle (wp_mqtt_noncached()); kein Thema braucht "Zuruecksetzen
 *  nach Senden". Je Zeile array(Thema voll, Name, Sprachschluessel der Bedeutung, noncached). */
function wp_mqtt_hakenliste()
{
    $p = wp_mqtt_praefix();
    $aus = array();
    foreach (wp_mqtt_namen($p) as $z) {
        if ($z['haken']) { $aus[] = array($p . '/' . $z['thema'], $z['name'], $z['bedeutung'], $z['noncached']); }
    }
    return $aus;
}

/* ---------------- Gateway V2: Selbsttest der Haken (Nachtwelle N6, 0.9.37) ---------------- */

/** Die angehakten Themen des MQTT-Gateways V2 (gesund.php): Thema => Noncached, null = nicht lesbar. */
function wp_v2_abos($daten)
{
    return gesund_abos($daten);
}

/** Soll gegen Ist (gesund.php): array(1|0, fehlt, noncached_fehlt, noncached_zu_viel, angehakt, soll). */
function wp_v2_haken_abgleich(array $soll, array $abo)
{
    return gesund_haken_abgleich($soll, $abo);
}

/**
 * Das Soll fuer den Selbsttest: wp_mqtt_hakenliste() - DIESELBE Funktion wie die Hakenliste im Reiter "Einbindung in Loxone"
 * (Regeln/07), mit ihren Textthemen (die Musterseiten haben dafuer Texteingaenge) und Noncached aus wp_mqtt_noncached().
 */
function wp_v2_haken_soll()
{
    $aus = array();
    foreach (wp_mqtt_hakenliste() as $z) {
        $aus[] = array('thema' => $z[0], 'name' => $z[1], 'noncached' => (bool) $z[3]);
    }
    return $aus;
}

/**
 * Selbsttestzeile "Gateway V2: sind alle Datenpunkte der Hakenliste angehakt?" (Nachtwelle N6, Vorschrift Punkt 4):
 * array(1|0|2, Text ohne Markup). 1 alle Haken da und Noncached wie in der Hakenliste; 0 es fehlt ein Haken oder
 * Noncached stimmt nicht (mit Namen); 2 trifft nicht zu (MQTT dieses Plugins aus, Gateway V1) oder nicht
 * feststellbar (Fassung 0, keine Wurzel, subscriptions.json nicht lesbar). Liest nur.
 */
function wp_v2_haken_lage($cfg = null)
{
    if ($cfg === null) {
        $cfg = wp_config();
    }
    if (empty($cfg['mqtt_ein'])) {
        return array(2, wp_t('TEST.V2_AUS'));
    }
    $m = wp_mqtt_zustand();
    $fassung = (int) $m['fassung'];
    $home = (string) wp_paths()['home'];
    if ($fassung === 0 || $home === '') {
        return array(2, wp_t('TEST.V2_UNKLAR'));
    }
    if ($fassung < 2) {
        return array(2, wp_t('TEST.V2_V1'));
    }
    $abo = wp_v2_abos(@json_decode((string) @file_get_contents($home . '/config/system/subscriptions.json'), true));
    if ($abo === null) {
        return array(2, wp_t('TEST.V2_UNKLAR'));
    }
    $liste = wp_v2_haken_soll();
    if (!$liste) {
        return array(2, wp_t('TEST.V2_LEER'));   // leere Hakenliste: kein Urteil (Hausform wie N7)
    }
    list($ok, $fehlt, $nc_fehlt, $nc_zuviel, $da, $soll) = wp_v2_haken_abgleich($liste, $abo);
    $txt = sprintf(wp_t('TEST.V2_ZAHL'), $da, $soll);
    if ($fehlt) {
        $txt .= ' ' . sprintf(wp_t('TEST.V2_FEHLT'), implode(', ', array_slice($fehlt, 0, 12))
            . (count($fehlt) > 12 ? ' …' : ''));
    }
    if ($nc_fehlt) {
        $txt .= ' ' . sprintf(wp_t('TEST.V2_NC_FEHLT'), implode(', ', $nc_fehlt));
    }
    if ($nc_zuviel) {
        $txt .= ' ' . sprintf(wp_t('TEST.V2_NC_ZUVIEL'), implode(', ', $nc_zuviel));
    }
    return array($ok, $txt);
}

/** Pflichtangaben, die dem gewaehlten Hersteller fehlen (Beschriftungen aus dem Reiter Einstellungen). */
function wp_gesund_fehlt(array $cfg, array $g)
{
    $h = $cfg['hersteller'];
    $soll = array();
    if ($h === 'emsesp') {
        $soll['EINST.L_EMS_URL'] = $cfg['ems_url'];
        if (!empty($cfg['sg_ein']) && !empty($cfg['sg_angefordert'])) { $soll['EINST.L_EMS_TOKEN'] = $g['ems_token']; }
    } elseif ($h === 'melcloud' || $h === 'vaillant') {
        if ($h === 'melcloud' || $g['va_refresh'] === '') {
            $z = $h === 'vaillant' ? '_VA' : '';
            $soll['EINST.L_BENUTZER' . $z] = $g['benutzer'];
            $soll['EINST.L_PASSWORT' . $z] = $g['passwort'];
        }
        if ($h === 'melcloud') { $soll['EINST.L_GEBAEUDE'] = $cfg['gebaeude']; }
    } else {
        $soll['EINST.L_CLIENTID'] = $g['client_id'];
        $soll['EINST.L_SECRET'] = $g['client_secret'];
    }
    if ($h === 'vaillant') {
        $soll['EINST.L_SYSTEM'] = $cfg['system'];
    } elseif ($h !== 'emsesp') {
        $soll['EINST.L_GERAET'] = $cfg['geraet'];
    }
    $aus = array();
    foreach ($soll as $k => $w) {
        if (trim((string) $w) === '') { $aus[] = wp_t($k); }
    }
    return $aus;
}

/** Fehlt noch etwas, ohne das kein Abruf gelingen kann? Das EMS-Token braucht nur das Schalten; die Gebaeude-ID fehlt nicht,
 *  wenn der Abruf ohne sie schon Werte brachte. */
function wp_einrichtung_offen(array $cfg, $stand = null)
{
    $g = wp_geheim();
    $stand = $stand === null ? wp_stand() : $stand;
    $egal = array('sg_ein' => 0) + ((int) $stand['zeit'] > 0 ? array('gebaeude' => '-') : array());
    return (bool) wp_gesund_fehlt($egal + $cfg, $g)
        || ($cfg['hersteller'] === 'onecta' && $g['refresh_token'] === '');
}

/** Die Fakten fuer den Healthcheck (gesund.php); schreibt nichts. */
function wp_gesund_lage()
{
    $cfg = wp_config(false);
    $g = wp_geheim();
    $stand = wp_stand();
    $h = $cfg['hersteller'];
    $bereit = $h !== '';
    $alter = (int) $stand['zeit'] > 0 ? max(0, time() - (int) $stand['zeit']) : -1;
    $b = array();
    if (!$bereit) {
        $b[] = gesund_b_einrichten(wp_t('EINST.L_HERSTELLER'));
    } else {
        $fehlt = wp_gesund_fehlt($cfg, $g);
        $ve = $h === 'vaillant' ? wp_va_erneuerung_lage() : null;
        $frist = wp_ansage_grenze($cfg);
        $b[] = gesund_b_fehlt($fehlt);
        if (wp_einrichtung_offen($cfg, $stand)) {
            if (!$fehlt) { $b[] = array(4, wp_t('GESUND.ANMELDEN')); }
        } else {
            if (($h === 'onecta' && wp_oc_abgelaufen()) || ($ve && !empty($ve['bis']) && (int) $ve['bis'] <= time()
                    && ($g['benutzer'] === '' || $g['passwort'] === ''))) {
                $b[] = array(3, wp_t('GESUND.ABGELAUFEN'));
            }
            $ab = $alter < 0 ? (int) $stand['fehler_seit'] : 0;
            if ((int) $stand['offen_zeit'] > (int) $stand['zeit']) { $ab = (int) $stand['offen_zeit']; }
            $versucht = $ab > 0 ? max(0, time() - $ab) : -1;
            $b[] = gesund_b_alter('ABRUF', $alter, $frist, null, $versucht);
        }
            if (!empty($cfg['sg_ein']) && !empty($cfg['sg_angefordert'])) {
            $s = (int) $stand['stufe_gesetzt'];
            $seit = (int) $stand['stufe_zeit'] > 0 ? time() - (int) $stand['stufe_zeit'] : 0;
            $max = 60 * (int) ($s === 1 ? $cfg['sperre_max'] : $cfg['anhebung_max']);
            $lauf = gesund_laufzeit();
            if (in_array($s, array(1, 3, 4), true) && $seit > $max + $frist && ($lauf < 0 || $lauf > $frist)) {
                $b[] = array(4, sprintf(wp_t('GESUND.STUFE_HAENGT'), $s, gesund_dauer($seit)));
            } elseif (isset($stand['sg_fehl_stufe']) && (int) $stand['sg_fehl_stufe'] === (int) $cfg['sg_stufe']) {
                $b[] = array(6, sprintf(wp_t('GESUND.STUFE_OFFEN'), (int) $cfg['sg_stufe']));
            }
        }
    }
    $mqtt = !empty($cfg['mqtt_ein']);
    return array('bereit' => $bereit, 'befunde' => $b, 'gut' => gesund_gut('ABRUF', $alter),
        'mqtt' => $mqtt ? 'udp' : '', 'haken' => $mqtt ? wp_v2_haken_soll() : null);
}

/**
 * Pruefzeile "Namenstabelle" (Entwurf wp 2.4): jeder Name der Tabelle ist ein Thema aus wp_statusfelder()
 * bzw. wp_lebenszeichen_themen() (dazu status/befehle der Bruecke) unter dem eingestellten Praefix, und
 * jedes Thema steht in der Tabelle. Die Gegenseite wird OHNE wp_mqtt_gateway_name() gebildet. $namen: fuer
 * die Gegenprobe (ein falsch geschriebener Name muss rot werden). Rueckgabe array(1|0, Text).
 */
function wp_mqtt_namen_probe($namen = null)
{
    $p = wp_mqtt_praefix();
    if ($namen === null) {
        $namen = array();
        foreach (wp_mqtt_namen($p) as $z) { $namen[] = $z['name']; }
    }
    $soll = array();
    foreach (array_merge(array_keys(wp_statusfelder()), array_keys(wp_lebenszeichen_themen()), array('status/befehle')) as $t) {
        $soll[] = strtr($p . '/' . $t, array('/' => '_', ' ' => '_', '%' => '_'));
    }
    $nur_tabelle = array_values(array_diff($namen, $soll));
    $nur_themen = array_values(array_diff($soll, $namen));
    if ($nur_tabelle || $nur_themen) {
        return array(0, sprintf(wp_t('TEST.A_NAMEN_NEIN'),
            wp_e($nur_tabelle ? implode(', ', $nur_tabelle) : '-'), wp_e($nur_themen ? implode(', ', $nur_themen) : '-')));
    }
    return array(1, sprintf(wp_t('TEST.A_NAMEN_JA'), count($namen)));
}

/* ---------------- Befehle: EINE Funktion fuer Endpunkt und Befehlsbruecke ----------------
 * Bis 0.9.34 stand diese Pruefung in webfrontend/html/index.php. Seit 0.9.35 rufen der HTTP-Endpunkt
 * (Quelle 'http', Antwort unveraendert) und die Befehlsbruecke (Quelle 'mqtt', bin/befehle_zuordnung.php)
 * dieselbe Funktion: Wertpruefung, Haken "SG Ready aktiv", Befehlsbremse X-7 (gleicher Zustand -> nichts
 * senden), Konfiguration nur bei einer Aenderung schreiben, sofort durchsetzen mit Wiederholregel. Die
 * Token-Pruefung und die Klemmenform k1/k2 bleiben im Endpunkt; auf dem MQTT-Weg ersetzen Broker-Anmeldung
 * und beide Haken das Token (Entwurf gemeinsam E13). */

/**
 * Einen Befehl ausfuehren. $aktion 'sgready' (array('stufe' => '1'..'4')) oder 'ww_boost'
 * (array('ein' => '0'|'1'), fehlt 'ein', gilt '1' wie am Endpunkt). Rueckgabe array(HTTP-Code, Antwortzeile
 * ohne Zeilenende) - die Zeile wortgleich wie bis 0.9.34 am Endpunkt.
 */
function wp_befehl_ausfuehren($aktion, array $par, $quelle = 'http')
{
    /* NUR LESEN wie der Endpunkt (wp_config(false)): kein Token anlegen, nichts heilen. */
    $cfg = wp_config(false);
    $weg = ($quelle === 'mqtt') ? 'ueber MQTT' : ($quelle === 'web' ? 'im Schaubild' : 'ueber den Endpunkt');
    if ($aktion === 'ww_boost') {
        /* Bewusst NICHT an sg_ein gebunden (wie bis 0.9.34): wer SG Ready abgeschaltet hat, kann den
         * Speicher trotzdem laden wollen. */
        if (!wp_ww_moeglich($cfg['hersteller'])) {
            return array(501, 'WP;OK=0;AKTION=ww_boost;GRUND=NICHT_UNTERSTUETZT'
                              . ';HERSTELLER=' . preg_replace('/[^a-z]/', '', (string) $cfg['hersteller']));
        }
        $roh = array_key_exists('ein', $par) ? (string) $par['ein'] : '1';
        if (!preg_match('/^[01]$/', $roh)) {
            return array(400, 'WP;OK=0;AKTION=ww_boost;GRUND=EIN_UNGUELTIG');
        }
        $ein = (int) $roh;
        /* Befehlsbremse (Bauliste C3, X-7, Nr. 19): derselbe Wert wie der zuletzt gesendete innerhalb von
         * 60 s geht nicht noch einmal hinaus - UNVERAENDERT=1, nichts gesendet, nichts geschrieben. Nach einem
         * Fehlschlag gilt die Wiederholregel (wp_ww_befehl()). */
        list($ok, $grund, $was, $gleich) = wp_ww_befehl($cfg, $ein);
        if ($gleich) {
            return array(200, 'WP;OK=1;AKTION=ww_boost;EIN=' . $ein . ';UNVERAENDERT=1');
        }
        if (!$ok) {
            return array(502, 'WP;OK=0;AKTION=ww_boost;EIN=' . $ein . ';GRUND=' . $grund);
        }
        wp_log('Warmwasser-Zwangsladung ' . $weg . ' ' . ($ein ? 'ein' : 'aus') . ' (' . $was . ')');
        return array(200, 'WP;OK=1;AKTION=ww_boost;EIN=' . $ein);
    }
    if ($aktion === 'sgready') {
        if (empty($cfg['sg_ein'])) {
            return array(403, 'WP;OK=0;GRUND=SGREADY_AUS');
        }
        $roh = array_key_exists('stufe', $par) ? (string) $par['stufe'] : '';
        if (!preg_match('/^[1-4]$/', $roh)) {
            return array(400, 'WP;OK=0;GRUND=STUFE_UNGUELTIG');
        }
        $stufe = (int) $roh;
        list($k1, $k2) = wp_sg_klemmen($stufe);
        /* Befehlsbremse (Bauliste C3, X-7, Nr. 19). Gilt die angeforderte Stufe schon wirklich
         * (wp_stufe_gilt(), nicht der Wunsch) und ist sie auch die zuletzt angeforderte, wird nichts gesendet
         * und nichts geschrieben: UNVERAENDERT=1. Davon lebt das Auffrischen alle 15 min (Musterseite #29,
         * #44, #45): es kostet keinen Cloud-Aufruf. */
        if (wp_stufe_gilt(wp_stand(), $cfg) === $stufe && (int) $cfg['sg_stufe'] === $stufe
            && !empty($cfg['sg_angefordert'])) {
            return array(200, sprintf('WP;OK=1;AKTION=sgready;STUFE=%d;K1=%d;K2=%d;UNVERAENDERT=1', $stufe, $k1, $k2));
        }
        // Geschrieben wird nur, was sich aendert.
        if ((int) $cfg['sg_stufe'] !== $stufe || empty($cfg['sg_angefordert'])) {
            $cfg['sg_stufe'] = $stufe;
            // Ab jetzt darf gesetzt werden - vorher hat niemand darum gebeten.
            $cfg['sg_angefordert'] = 1;
            if (!wp_config_write($cfg)) {
                return array(500, 'WP;OK=0;GRUND=NICHT_GESPEICHERT');
            }
        }
        /* Sofort durchsetzen, nicht bis zum naechsten Cron warten. Ist derselbe Zustand eben gescheitert,
         * gilt die Wiederholregel (Bauliste C2): GRUND=WIEDERHOLUNG_GEBREMST, nichts gesendet. */
        list($ok, $grund, $was) = wp_sg_durchsetzen($cfg, true);
        if (!$ok) {
            return array(502, 'WP;OK=0;STUFE=' . $stufe . ';GRUND=' . $grund);
        }
        if ($quelle !== 'http') {
            /* Nur der MQTT-Weg und das Schaubild schreiben diese Zeile; die Antwort des Endpunkts und sein Protokoll bleiben wie
             * bis 0.9.34 (Wirkungstest). */
            wp_log('SG Ready ' . $stufe . ' ' . $weg . ' angefordert' . ($grund === 'UNVERAENDERT' ? ' (galt schon).' : '.'));
        }
        return array(200, sprintf('WP;OK=1;AKTION=sgready;STUFE=%d;K1=%d;K2=%d%s', $stufe, $k1, $k2,
                                  $grund === 'UNVERAENDERT' ? ';UNVERAENDERT=1' : ''));
    }
    return array(400, 'WP;OK=0;GRUND=UNBEKANNTE_AKTION');
}

/** Die Rueckgabe von wp_befehl_ausfuehren() fuer die Bruecke: array(bool, Grund). 200 heisst angenommen,
 *  auch mit UNVERAENDERT=1; sonst der GRUND der Antwortzeile (SGREADY_AUS, STUFE_UNGUELTIG, NICHT_GESPEICHERT,
 *  WIEDERHOLUNG_GEBREMST, NICHT_UNTERSTUETZT, KEIN_HERSTELLER, die Cloud-Gruende) in die Quittung. */
function wp_befehl_bruecke($r)
{
    if (is_array($r) && isset($r[0]) && (int) $r[0] === 200) { return array(true, ''); }
    $z = (is_array($r) && isset($r[1])) ? (string) $r[1] : '';
    return array(false, preg_match('/;GRUND=([A-Z0-9_]+)/', $z, $m) ? $m[1] : 'FEHLER');
}

/** Einstellungen fuer die Zuordnung (Entwurf gemeinsam 2.5): Praefix aus mqtt_topic, annehmen = Haken
 *  "Befehle ueber MQTT annehmen" UND MQTT an, eingreifend = zweiter Haken "Waermepumpe ueber MQTT steuern". */
function wp_befehle_einstellungen()
{
    $c = wp_config(false);
    $mqtt = !empty($c['mqtt_ein']);
    return array('praefix' => trim((string) $c['mqtt_topic'], '/'),
                 'annehmen' => !empty($c['befehle_mqtt_ein']) && $mqtt,
                 'eingreifend' => !empty($c['befehle_mqtt_steuern']), 'mqtt_ein' => $mqtt);
}

/** Der Befehl, wie Loxone ihn sendet (Liste "WaermepumpeCloud" #7/#9/#11/#41/#25): "publish <praefix>/befehl/
 *  <name> <wert>" unter dem eingestellten Praefix; dieselbe Form wie bb_loxone_befehl() der Bruecke. */
function wp_befehl_loxone($name, $wert)
{
    return 'publish ' . wp_mqtt_praefix() . '/befehl/' . $name . ' ' . $wert;
}

/* ---------------- Befehlsbruecke (bin/befehlsbruecke.php, Stammfassung Werkzeuge/gemeinsam) ---------------- */

/** Wo liegt bin/befehlsbruecke.php? Installiert unter bin/plugins/<ordner>, im Archiv neben webfrontend. */
function wp_bruecke_datei()
{
    $p = wp_paths();
    $kand = array();
    if ($p['home'] !== '') { $kand[] = $p['home'] . '/bin/plugins/' . $p['plugin'] . '/befehlsbruecke.php'; }
    $kand[] = dirname(dirname(__DIR__)) . '/bin/befehlsbruecke.php';
    foreach ($kand as $k) {
        if (is_file($k)) { return $k; }
    }
    return '';
}

/** Die Bruecke als Bibliothek laden (BB_NUR_LADEN: kein Hauptteil). */
function wp_bruecke_laden()
{
    if (function_exists('bb_waechter')) { return true; }
    $f = wp_bruecke_datei();
    if ($f === '') { return false; }
    if (!defined('BB_NUR_LADEN')) { define('BB_NUR_LADEN', true); }
    require_once $f;
    return function_exists('bb_waechter');
}

/**
 * Der Waechter der Bruecke aus dem Minutentakt (bin/wp_abruf.php, Entwurf wp E10): startet sie nur mit dem Haken
 * "Befehle ueber MQTT annehmen", haelt sie sonst an und sendet <praefix>/status/befehle. Der Aufrufer faengt jede
 * Ausnahme (try/catch in bin/wp_abruf.php) - der Abruf bleibt davon unberuehrt. Rueckgabe wie bb_waechter() oder
 * array(null, Grund) ohne Bruecke.
 */
function wp_bruecke_waechter()
{
    if (!wp_bruecke_laden()) { return array(null, 'bin/befehlsbruecke.php fehlt'); }
    return bb_waechter();
}

/**
 * Direktstart bzw. -stopp beim Speichern des Reiters MQTT (Bauart fer_bruecke_schalten(), eb_bruecke_schalten()):
 * der Waechter im Minutentakt startet nach einem Start hoechstens alle 600 s neu. befehlsbruecke.sh start startet
 * nur nach --soll, nie als root, nie waehrend eines Updates, nie doppelt.
 * Rueckgabe array(''|'ein'|'aus'|'start_fehl'|'stop_fehl', Ausgabe).
 */
function wp_bruecke_schalten()
{
    if (!wp_bruecke_laden()) { return array('', ''); }
    $p = bb_pfade();
    if (!$p) { return array('', ''); }
    $e = wp_befehle_einstellungen();
    $laeuft = (bool) bb_dienste();
    if ($e['annehmen']) {
        if ($laeuft) { return array('', ''); }
        list($rc, $aus) = bb_sh($p, 'start');
        if ($rc === 0 && bb_dienste()) {
            wp_log('Befehlsbruecke beim Speichern gestartet.');
            return array('ein', $aus);
        }
        wp_log('Befehlsbruecke: Start beim Speichern gescheitert (Rueckgabe ' . (int) $rc . '): ' . substr($aus, 0, 200));
        return array('start_fehl', $aus);
    }
    if (!$laeuft) { return array('', ''); }
    list($rc, $aus) = bb_sh($p, 'stop');
    if ($rc === 0 && !bb_dienste()) {
        wp_log('Befehlsbruecke beim Speichern angehalten.');
        return array('aus', $aus);
    }
    return array('stop_fehl', $aus);
}

/** Die Befehlsliste der Bruecke (bb_liste(): EINE Quelle fuer Reiter und Vorlage) oder null. */
function wp_befehle_liste()
{
    if (!wp_bruecke_laden()) { return null; }
    list($z) = bb_zuordnung_laden();
    if ($z === null) { return null; }
    list($f) = bb_zuordnung_pruefen($z);
    if ($f) { return null; }
    return bb_liste($z, bb_einstellungen($z));
}

/** Vorlage "Wärmepumpe Cloud MQTT-Befehle" (bb_vorlage()): eigener Virtueller Ausgang an den UDP-Eingang des
 *  Gateways. Rueckgabe array(name, inhalt) oder null. */
function wp_befehle_vorlage()
{
    $l = wp_befehle_liste();
    if ($l === null) { return null; }
    $host = isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== ''
        ? preg_replace('/[^A-Za-z0-9\.\-]/', '', preg_replace('/:\d+\z/', '', (string) $_SERVER['HTTP_HOST']))
        : (gethostname() ?: 'loxberry');
    $mz = wp_mqtt_zustand();
    $port = (int) $mz['udpport'];
    return array('VQ_waermepumpe_mqtt.xml', bb_vorlage($l, $host !== '' ? $host : 'loxberry', $port > 0 ? $port : 11884));
}

/** Zeile "Laeuft die Befehlsbruecke?" (Entwurf gemeinsam 2.11): array(1|0|-1, Text). Gemessen wird das
 *  Erzeugnis (zustand.json: ts, abo, Zaehler) und ob ein Dienst argumentweise laeuft - wie der Waechter. */
function wp_pruef_bruecke()
{
    if (!wp_bruecke_laden()) { return array(0, wp_t('BEFEHL.P_FEHLT')); }
    list($z, $fehler) = bb_zuordnung_laden();
    if ($z === null) { return array(0, sprintf(wp_t('BEFEHL.P_DEFEKT'), wp_e($fehler))); }
    list($f) = bb_zuordnung_pruefen($z);
    if ($f) { return array(0, sprintf(wp_t('BEFEHL.P_DEFEKT'), wp_e($f[0]))); }
    $c = wp_config(false);
    if (empty($c['befehle_mqtt_ein'])) { return array(-1, wp_t('BEFEHL.P_AUS')); }
    if (empty($c['mqtt_ein'])) { return array(-1, wp_t('BEFEHL.P_MQTT_AUS')); }
    if (!bb_pfade()) { return array(-1, wp_t('BEFEHL.P_ARCHIV')); }
    $zu = bb_zustand_lesen();
    $alter = ($zu && isset($zu['ts'])) ? time() - (int) $zu['ts'] : null;
    if (!bb_dienste()) { return array(0, wp_t('BEFEHL.P_STEHT')); }
    if ($alter === null || $alter > BB_WACHE_GRENZE) { return array(0, sprintf(wp_t('BEFEHL.P_HAENGT'), (int) $alter)); }
    if (empty($zu['abo'])) {
        return array(0, sprintf(wp_t('BEFEHL.P_OHNE_ABO'), wp_e(isset($zu['fehler']) ? (string) $zu['fehler'] : '')));
    }
    $zl = (isset($zu['zaehler']) && is_array($zu['zaehler'])) ? $zu['zaehler'] : array();
    $t = sprintf(wp_t('BEFEHL.P_LAEUFT'), date('d.m.Y H:i', isset($zu['start']) ? (int) $zu['start'] : time()),
                 isset($zl['angenommen']) ? (int) $zl['angenommen'] : 0, isset($zl['abgelehnt']) ? (int) $zl['abgelehnt'] : 0,
                 isset($zl['verworfen']) ? (int) $zl['verworfen'] : 0);
    if (!empty($zu['letzter']) && is_array($zu['letzter'])) {
        $t .= ' ' . sprintf(wp_t('BEFEHL.P_LETZTER'), wp_e((string) $zu['letzter']['name']),
                            wp_e((string) $zu['letzter']['ergebnis']), max(0, time() - (int) $zu['letzter']['zeit']));
    }
    if (!empty($zl['verworfen'])) { $t .= ' ' . wp_t('BEFEHL.P_VERWORFEN'); }
    return array(1, $t);
}

/** Die Zeilen von "befehlsbruecke.php --pruefen" (bb_pruefen()) fuer den Reiter Test; leer ohne Bruecke. */
function wp_bruecke_pruefzeilen()
{
    if (!wp_bruecke_laden()) { return array(); }
    ob_start();
    bb_pruefen();
    $aus = (string) ob_get_clean();
    return array_values(array_filter(explode("\n", $aus), 'strlen'));
}

/**
 * 0.9.53 (Entscheidung des Hausherrn 23.11.2026 "Nur gemeinsame Bereiche", Regeln/07): Zeile im Reiter Test -
 * faellt das gespeicherte Themen-Praefix auf einen gemeinsamen Bereich unter haus/? Speichern und Zurueckspielen
 * weisen ein solches Praefix ab; ein schon gespeichertes bleibt in Betrieb und ist hier rot, grau bei ausgeschaltetem MQTT.
 * Liste und Pruefung aus dem gemeinsamen Modul haus_bereiche.php. Rueckgabe array(stand, html).
 */
function wp_pruef_praefix_haus($cfg)
{
    $p = (trim((string) $cfg['mqtt_topic'], '/') !== '' ? trim((string) $cfg['mqtt_topic'], '/') : 'waermepumpe');
    $b = hb_bereich($p);
    if ($b !== '') {
        if (!(!empty($cfg['mqtt_ein']))) {
            return array(-1, sprintf(wp_t('HAUSBEREICH.A_AUS'), wp_e($p), wp_e($b)));
        }
        return array(0, sprintf(wp_t('HAUSBEREICH.A_NEIN'), wp_e($p), wp_e($b)));
    }
    return array(1, sprintf(wp_t('HAUSBEREICH.A_JA'), wp_e($p)));
}

/**
 * 0.9.53: einmal je Aenderung eine Protokollzeile, solange das Praefix auf einen gemeinsamen Bereich faellt; der
 * Versand bleibt, wie er ist. Gemerkt in praefix_haus_gemeldet.txt im Datenordner. Rueckgabe der Bereich oder ''.
 */
function wp_praefix_haus_melden($cfg, $merk = null)
{
    $p = (trim((string) $cfg['mqtt_topic'], '/') !== '' ? trim((string) $cfg['mqtt_topic'], '/') : 'waermepumpe');
    if ($merk === null) {
        $merk = wp_paths()['datadir'] . '/praefix_haus_gemeldet.txt';
    }
    $b = hb_melden_faellig($p, $merk);
    if ($b !== '') {
        wp_log(hb_logtext($p, $b));
    }
    return $b;
}

if (!function_exists('wp_meld_block')) {

/* ---------------- Statusmeldungen an SignalBot (0.9.53, gemeinsames Modul meldung.php) ----------------
 *
 * Auftrag des Hausherrn 23.11.2026, Entscheidungen 23./24.11.2026: dieselben Anlaesse wie die Ansage, eigener Haken je
 * Anlass, ab Werk aus; Sperre, Bremse und Versand im Modul. Die Erkennung laeuft auch ohne Ausgabeart, wenn eine Meldung
 * eingeschaltet ist (wp_meld_aktiv()), und legt einen Anlass hin, wenn Ansage ODER Meldung ihn will
 * (wp_meld_will()); der Sender trennt die Wege wieder (wp_meld_nur_ansage()).
 */

/** Die meldbaren Anlaesse: Name => Beschriftung (dieselben wie die Ansage). */
function wp_meld_anlaesse()
{
    return array('anmeldung' => wp_t('DURCHSAGE.N_ANMELDUNG'), 'ausfall' => wp_t('DURCHSAGE.N_AUSFALL'), 'stoerung' => wp_t('DURCHSAGE.N_STOERUNG'));
}

/** Die ab-Werk-Haken der Ansage dieser Linie: so stehen auch die Haken der Meldung, solange der Block nie gespeichert ist. */
function wp_meld_haken_vorgabe()
{
    return array('anmeldung' => 1, 'ausfall' => 1, 'stoerung' => 1);
}

/** Ist der Haken dieses Anlasses fuer die ANSAGE gesetzt? */
function wp_ansage_anlass_sprache($a, $cfg = null)
{
    if ($cfg === null) { $cfg = wp_config(false); }
    $anl = wp_ansage_anlaesse(); return isset($anl[$a]) && is_array($cfg) && !empty($cfg[$anl[$a]]);
}

/** Der wirksame Block 'meldung' fuer den Betrieb (ungueltig gespeichert gilt als aus und wird im Formular genannt). */
function wp_meld_block($cfg = null)
{
    if ($cfg === null) { $cfg = wp_config(false); }
    list($b) = meld_block(is_array($cfg) && array_key_exists('meldung', $cfg) ? $cfg['meldung'] : null, wp_meld_anlaesse(), wp_meld_haken_vorgabe());
    return $b;
}

/** Die Beanstandungen eines gespeicherten Blocks (leer = gueltig). */
function wp_meld_bean($cfg = null)
{
    if ($cfg === null) { $cfg = wp_config(false); }
    list(, $f) = meld_block(is_array($cfg) && array_key_exists('meldung', $cfg) ? $cfg['meldung'] : null, wp_meld_anlaesse(), wp_meld_haken_vorgabe());
    return $f;
}

/** Ist irgendein Anlass zur Meldung eingeschaltet? Dann laeuft die Erkennung auch ohne Ausgabeart. */
function wp_meld_aktiv($cfg = null)
{
    return meld_irgendein_an(wp_meld_block($cfg));
}

/** Will die Ansage ODER die Meldung diesen Anlass? */
function wp_meld_will($a, $cfg = null)
{
    if ($cfg === null) { $cfg = wp_config(false); }
    return (wp_ansage_anlass_sprache($a, $cfg) && ansage_hoerbar(wp_tts($cfg), wp_ansage_regeln($cfg), wp_ansage_k())) || meld_anlass_an(wp_meld_block($cfg), (string) $a);
}

/** Der Kontext des Moduls: Datenordner (data/plugins/<ordner>, daraus der Absender) und Texte - wie bei der Ansage. */
function wp_meld_k()
{
    return wp_ansage_k();
}

/** Fiel eine Stoerung in die Sperre und haelt sie an: die Wege, auf denen sie jetzt noch einmal zu legen ist (meld_nachholen()). */
function wp_meld_nachholen($s, $stand, $jetzt)
{
    if (!function_exists('meld_nachholen')) { return ''; }
    $d = wp_paths()['datadir'];
    return meld_nachholen($s, $stand, $jetzt, $d, function () use ($d, $s) {
        $c = wp_config(false);
        $a = strtok($s, '|');
        return array('block' => wp_meld_block($c), 'm' => wp_meld_block($c)['sperre_min'], 'a' => wp_ansage_regeln($c)['sperre_min'], 'ordner' => $d,
            'ansage' => wp_ansage_anlass_sprache($a, $c) && ansage_hoerbar(wp_tts($c), wp_ansage_regeln($c), wp_ansage_k()));
    });
}

/** Fuer die Ansage nur Eintraege, deren Ansage-Haken gesetzt ist; ein Eintrag ohne bekannten Anlass bleibt wie bisher. */
function wp_meld_nur_ansage(array $l, $cfg = null)
{
    if ($cfg === null) { $cfg = wp_config(false); }
    $anl = wp_meld_anlaesse();
    $aus = array();
    foreach ($l as $e) {
        if (is_array($e) && array_key_exists(meld_anlass_von($e), $anl) && !wp_ansage_anlass_sprache(meld_anlass_von($e), $cfg)) { continue; }
        $aus[] = $e;
    }
    return $aus;
}

/** Die Eintraege an SignalBot melden. Protokoll: eine Zeile, wenn gesendet oder gescheitert (nie der Text). */
function wp_meld_senden(array $l, $cfg = null)
{
    if ($cfg === null) { $cfg = wp_config(false); }
    $b = wp_meld_block($cfg);
    if (empty($b['ein']) || !$l) { return null; }
    $a = meld_regel_senden($l, $b, wp_meld_k());
    if ($a['regel'] === '' || in_array($a['regel'], array('BREMSE', 'STAND', 'ORDNER'), true)) {
        wp_log(meld_regel_kurz($a));
    }
    return $a;
}

/** Der Knopf "Testmeldung senden": array(angenommen, Satz). Geht an Haken, Sperre und Bremse vorbei. */
function wp_meld_test()
{
    $r = meld_testmeldung(wp_meld_k());
    wp_log('Testmeldung an SignalBot: ' . ($r[0] ? 'angenommen' : 'nicht angenommen'));
    return $r;
}

/** Der Block im Einstellungsformular (unter den Ansage-Regeln, im selben Formular), mit Lage und Knopf. */
function wp_meld_form_html($cfg = null)
{
    if ($cfg === null) { $cfg = wp_config(false); }
    $e = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
    $k = wp_meld_k();
    $o = array();
    /* 0.9.53: unsichtbarer Doppel des Speicherknopfs VOR dem Knopf Testmeldung - die Eingabetaste in einem Textfeld
     * loest den ersten Absendeknopf des Formulars aus; sie soll speichern wie bisher, nicht die Testmeldung senden. */
    $o[] = '<button data-role="none" type="submit" name="speichern_ansage" value="1" tabindex="-1" aria-hidden="true" style="position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden"></button>';
    $o[] = '<h3>' . $e(meld_t('TITEL', $k)) . '</h3>';
    $o[] = meld_formular_html(wp_meld_block($cfg), wp_meld_anlaesse(), array(), $k);
    list(, $lage) = meld_pruefzeile(wp_meld_block($cfg), wp_meld_bean($cfg), $k);
    $o[] = '<div class="sm-hilfe">' . $e(meld_t('F_TEST', $k) . ' ' . $lage) . '</div>';
    $o[] = '<div class="sm-knopfreihe"><button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="meld_test" value="1">'
         . $e(meld_t('K_TEST', $k)) . '</button></div>';
    return implode("\n", $o) . "\n";
}
}
