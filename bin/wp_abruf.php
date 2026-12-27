#!/usr/bin/env php
<?php
/**
 * Waermepumpe Cloud fuer LoxBerry - der Abrufdienst
 *
 * Laeuft aus cron.01min, entscheidet aber selbst, ob eine Anfrage an die
 * Herstellercloud tatsaechlich hinausgeht. Der Minutentakt ist der Herzschlag,
 * nicht der Abruftakt.
 *
 * WARUM KEIN DAUERLAEUFER
 * Es gibt nichts zu empfangen. Alle drei Schnittstellen werden abgefragt, sie
 * schieben nichts. Ein Dauerlaeufer waere ein Prozess mehr, der beim
 * Plugin-Update haengen bleiben kann - ohne einen einzigen Vorteil.
 *
 * Aufrufe:
 *   wp_abruf.php                aus dem Cron
 *   wp_abruf.php jetzt          Takt umgehen (nicht das Tagesbudget)
 *   wp_abruf.php zeile          die Statuszeile ausgeben, ohne abzurufen
 *   wp_abruf.php --mqtt-leeren  aus der Deinstallation: zurueckbehaltene
 *                               MQTT-Themen der Linie leeren
 */

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
/* Die Bibliothek finden - NICHT ueber eine feste Zahl von ".." nach oben.
 *
 * Im entpackten Archiv liegen bin/ und webfrontend/ nebeneinander, auf dem
 * installierten LoxBerry in GETRENNTEN Baeumen:
 *
 *     <LoxBerry-Wurzel>/bin/plugins/<ordner>/wp_abruf.php
 *     <LoxBerry-Wurzel>/webfrontend/htmlauth/plugins/<ordner>/wp_lib.php
 *
 * dirname(__DIR__) ergibt dort <LoxBerry-Wurzel>/bin/plugins - gesucht wurde
 * bis 0.9.8 also .../bin/plugins/webfrontend/htmlauth/wp_lib.php. Die gibt es
 * nicht: der Dienst brach bei JEDEM Cron-Lauf mit einem fatalen Fehler ab
 * (gefunden am 16.08.2026 mit Werkzeuge/installationslage_pruefen.py).
 *
 * Welche Lage gilt, entscheidet seit 0.9.23 der EIGENE Ablageort, nicht die
 * Reihenfolge von Versuchen: liegt diese Datei unter .../plugins/<ordner>,
 * ist sie installiert, sonst liegt sie in einem ausgepackten Archiv. Bis
 * 0.9.22 wurden drei Kandidaten der Reihe nach probiert. In WSL gemessen
 * (Pruefung-WaermepumpeCloud-0.9.23): aus einem Archiv unter der
 * Laufwerkswurzel war der zweite /webfrontend/htmlauth/plugins/bin/wp_lib.php,
 * und was dort lag, lief als Bibliothek (Fall T4); mit LBHOMEDIR wurde aus
 * einem Archiv heraus die Bibliothek der Anlage geladen. Bauart
 * ZendureSolarFlow 0.9.26.
 */
if (basename(dirname(__DIR__)) === 'plugins') {
    $wp_lib = dirname(dirname(dirname(__DIR__)))
            . '/webfrontend/htmlauth/plugins/' . basename(__DIR__) . '/wp_lib.php';
} else {
    $wp_lib = dirname(__DIR__) . '/webfrontend/htmlauth/wp_lib.php';
}
if (!is_file($wp_lib)) {
    fwrite(STDERR, "Waermepumpe Cloud: wp_lib.php nicht gefunden. Gesucht wurde unter:\n  " . $wp_lib . "\n");
    exit(1);
}
require_once $wp_lib;

$modus = isset($argv[1]) ? (string) $argv[1] : 'takt';

/* Deinstallation: vor der Wurzelpruefung unten, weil wp_mqtt_leeren() eine
 * fehlende Wurzel selbst meldet (Rueckgabe 2) - und vor allem, was schreibt:
 * es wird nichts angelegt und nichts protokolliert. */
if ($modus === '--mqtt-leeren') {
    exit(wp_mqtt_leeren());
}

/* Ohne Wurzel oder aus einem Archiv heraus: nichts tun (wp_keine_wurzel_abbruch()
 * in wp_lib.php, dort die Messung). */
wp_keine_wurzel_abbruch('wp_abruf.php');

if ($modus === 'zeile') {
    echo wp_zeile(wp_stand(), wp_config()) . "\n";
    exit(0);
}

/* 0.9.47 (Regeln/05): fehlende Einstellungen einmal mit ihrer Vorgabe in waermepumpe.json eintragen - nach der
 * Wurzelpruefung, VOR dem ersten Lesen der Konfiguration (Waechter der Befehlsbruecke, wp_config() unten), nicht
 * waehrend einer Aktualisierung (Marke, siehe wp_config_vervollstaendigen()). Schreibt nur, wenn etwas fehlt.
 * try/catch: ein Fehler hier haelt den Abruf nicht auf. */
try {
    wp_geheim_heilen();
    wp_dienst_pflege();     // 0.9.53: vervollstaendigen und Lade-Beanstandungen einmal melden (Regeln/05)
} catch (Throwable $wp_vv) {
    wp_log('Konfiguration vervollstaendigen abgebrochen (' . get_class($wp_vv) . ') - der Abruf ist davon nicht '
         . 'betroffen.', 'vv_' . get_class($wp_vv));
}

/* Gruppe 4 / MQTT (0.9.35, Entwurf wp E10): der Waechter der Befehlsbruecke (gemeinsame Stammfassung). Er
 * startet sie nur mit dem Haken "Befehle ueber MQTT annehmen", haelt sie sonst an und sendet
 * <praefix>/status/befehle (nie retained). Er steht VOR der Sperre abruf.lock und VOR der Hersteller-Pruefung:
 * haelt ein haengender Cloud-Abruf die Sperre, endet der naechste Lauf unten mit exit(0) - der Waechter liefe
 * dann nicht; ebenso ohne gewaehlten Hersteller. try/catch: ein Fehler hier aendert weder den Abruf noch den
 * Rueckgabewert. Die Bruecke haelt ihre eigene Sperre (waechter.lock); befehlsbruecke.sh schliesst geerbte
 * Deskriptoren. */
try {
    wp_bruecke_waechter();
} catch (Throwable $wp_bw) {
    wp_log('Befehlsbruecke: Waechter abgebrochen (' . get_class($wp_bw) . ') - der Abruf ist davon nicht betroffen.',
           'bb_waechter_' . get_class($wp_bw));
}

/* Nur ein Lauf gleichzeitig. Ein zweiter Lauf wuerde dieselbe Anfrage noch
   einmal stellen - bei Daikin kostet das ein Stueck Tagesbudget. */
$sperre = wp_tmpdir() . '/abruf.lock';
$fh = @fopen($sperre, 'c');
if ($fh === false) { exit(1); }
if (!flock($fh, LOCK_EX | LOCK_NB)) { exit(0); }

/* bis 0.9.39 hiess dieses Feld $cfg: das LoxBerry-SDK ueberschreibt ein globales $cfg beim ersten Lesen von general.json (Ausfall MGiSmart 01.11.2026). */
$wp_lauf_cfg = wp_config();
if ($wp_lauf_cfg['hersteller'] === '') {
    // Noch nicht eingerichtet - das ist kein Fehler, nur nichts zu tun.
    flock($fh, LOCK_UN);
    fclose($fh);
    exit(0);
}

/* Erst schalten, dann lesen. Andersherum zeigte der Abruf noch den Zustand
   von vor dem Schaltbefehl, und die Statuszeile in Loxone haette eine Minute
   lang das Gegenteil dessen behauptet, was gerade angewiesen wurde. */
/* try/finally um die eigentliche Arbeit.
 *
 * Das Betriebssystem gibt eine Sperre frei, sobald der Prozess endet - auch
 * bei einem Absturz. Das ist richtig und der Grund, warum hier nie etwas
 * haengen geblieben ist. Der Block ist trotzdem da, und zwar fuer den Fall,
 * der NICHT das Prozessende ist: seit PHP 7 sind die meisten frueheren
 * fatalen Fehler Error-Ausnahmen. Die laufen durch finally, das Skript kann
 * danach noch etwas tun - und ohne finally waere die Sperre bis zum
 * Prozessende gehalten, obwohl die Arbeit laengst abgebrochen ist.
 *
 * Ausserdem sagt der Block dem naechsten Leser, dass zwischen Sperren und
 * Entsperren nichts hinzukommen darf, was daran vorbeifuehrt. */
$ok = false;
try {
    /* Erst schalten, dann lesen - siehe oben. */
    // Die Abo-Datei fuer das MQTT-Gateway auf dem eingestellten Praefix
    // halten (nach einem Update kommt sie mit der Vorgabe aus dem Archiv).
    wp_abo_nachziehen($wp_lauf_cfg);
    wp_sg_durchsetzen($wp_lauf_cfg);
    list($ok, $grund) = wp_abrufen($modus === 'jetzt');
    /* Das Lebenszeichen geht bei JEDEM Cron-Lauf hinaus, auch wenn kein Abruf
     * faellig war (Regeln/07, Abschnitt 3; Bauliste M2). Fluechtig. */
    wp_mqtt_lebenszeichen();
    /* Nr. 36 b (Stufe 2): Ansagen ueber die gemeinsame Sprachausgabe, ab Werk aus - NACH Abruf,
     * MQTT und Lebenszeichen, ohne Einfluss auf den Rueckgabewert (wp_ansage_takt() in wp_lib.php). */
    try {
        wp_ansage_takt($grund);
    } catch (Throwable $wp_ae) {
        wp_log('Ansage: abgebrochen (' . get_class($wp_ae) . ') - der Abruf ist davon nicht betroffen.');
    }
} finally {
    flock($fh, LOCK_UN);
    fclose($fh);
}
exit($ok ? 0 : 1);
