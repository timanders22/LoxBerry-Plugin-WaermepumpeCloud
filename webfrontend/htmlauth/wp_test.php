<?php
/**
 * Waermepumpe Cloud fuer LoxBerry - die Aktionen des Reiters Test
 *
 * Die Selbstpruefung beantwortet OHNE Loxone: traegt die Einrichtung?
 * Sie geht die Kette von unten nach oben durch - Hersteller, Zugangsdaten,
 * Anmeldung, Geraet, Daten, Feldzuordnung, SG Ready, MQTT, Token. Der erste
 * Kreuz-Eintrag ist in aller Regel die Ursache.
 */

function wp_pruefzeile($stand, $frage, $antwort)
{
    return array((int) $stand, $frage, $antwort);
}

/**
 * Den EIGENEN Endpunkt ueber 127.0.0.1 aufrufen (Bauliste O11, Regeln/04
 * Pflichtzeile "Antwortet der eigene Endpunkt?"). Das ist die einzige Zeile,
 * die die Stelle anspricht, die spaeter der Miniserver anspricht - sie findet
 * getrennte Baeume (html/htmlauth), die keine Lesepruefung sieht.
 * Serverseitig ist 127.0.0.1 die richtige Adresse. Aufgerufen wird nur
 * selftest=1: der Endpunkt prueft das Token und schaltet nichts.
 * Rueckgabe: array(konnte, HTTP-Code, Rumpf); konnte=0 heisst: weder curl noch
 * allow_url_fopen - dann ist die Zeile "nicht pruefbar".
 */
function wp_endpunkt_probe()
{
    $p = wp_paths();
    $cfg = wp_config();
    $url = 'http://127.0.0.1/plugins/' . rawurlencode($p['plugin']) . '/index.php?selftest=1&token='
         . rawurlencode((string) $cfg['aktionstoken']);
    $code = 0;
    $rumpf = '';
    $konnte = 0;
    if (function_exists('curl_init')) {
        $konnte = 1;
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 3);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        $rumpf = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if (PHP_VERSION_ID < 80000) { curl_close($ch); }
    } elseif (ini_get('allow_url_fopen')) {
        $konnte = 1;
        $ctx = stream_context_create(array('http' => array(
            'timeout' => 3, 'ignore_errors' => true, 'follow_location' => 0)));
        set_error_handler(function () { return true; });
        $fp = @fopen($url, 'r', false, $ctx);
        if ($fp !== false) {
            $meta = @stream_get_meta_data($fp);
            $rumpf = (string) @stream_get_contents($fp);
            @fclose($fp);
            $kopf = (is_array($meta) && isset($meta['wrapper_data']) && is_array($meta['wrapper_data']))
                ? $meta['wrapper_data'] : array();
            foreach ($kopf as $zk) {
                if (is_string($zk) && preg_match('#^HTTP/\S+\s+(\d{3})#', $zk, $m)) { $code = (int) $m[1]; }
            }
        }
        restore_error_handler();
    }
    return array($konnte, $code, substr($rumpf, 0, 200));
}

function wp_pruefungen()
{
    $cfg = wp_config();
    $g = wp_geheim();
    $stand = wp_stand();
    $z = array();
    $zugang_da = false;

    /* ---- Sind Konfiguration und Zugangsdaten heil? (NEU 0.9.20) ----
     *
     * Gelesen wird die Lage, die sich der Prozess beim ERSTEN Lesen gemerkt
     * hat (wp_lage), nicht der Zustand jetzt - die Selbstheilung beim ersten
     * Lesen haette ihn sonst schon beseitigt, und die Zeile saehe immer heil
     * aus (Regeln/05, Robonect 1.1.0). Geheilt ist nicht heil: die Zweitschrift
     * kann aelter sein als das, was verlorenging. */
    foreach (array('config' => 'waermepumpe.json', 'geheim' => 'geheim.json') as $wp_art => $wp_datei) {
        $wp_l = wp_lage($wp_art);
        if ($wp_l === 'ok' || $wp_l === 'leer') {
            $z[] = wp_pruefzeile($wp_l === 'ok' ? 1 : -1, sprintf(wp_t('TEST.F_DATEI'), $wp_datei),
                wp_t($wp_l === 'ok' ? 'TEST.A_DATEI_OK' : 'TEST.A_DATEI_LEER'));
        } elseif ($wp_l === 'geheilt') {
            $z[] = wp_pruefzeile(0, sprintf(wp_t('TEST.F_DATEI'), $wp_datei), wp_t('TEST.A_DATEI_GEHEILT'));
        } elseif ($wp_l === 'kaputt_geheilt') {
            $z[] = wp_pruefzeile(0, sprintf(wp_t('TEST.F_DATEI'), $wp_datei),
                sprintf(wp_t('TEST.A_DATEI_KAPUTT_GEHEILT'), wp_e($wp_datei . '.kaputt')));
        } elseif ($wp_l === 'kaputt_ohne_zweitschrift') {
            $z[] = wp_pruefzeile(0, sprintf(wp_t('TEST.F_DATEI'), $wp_datei),
                sprintf(wp_t('TEST.A_DATEI_KAPUTT'), wp_e($wp_datei . '.kaputt')));
        } else {
            $z[] = wp_pruefzeile(-1, sprintf(wp_t('TEST.F_DATEI'), $wp_datei), wp_t('TEST.A_DATEI_UNBEKANNT'));
        }
    }

    /* ---- Hersteller gewaehlt? ---- */
    // 0.9.53: faellt das Themen-Praefix auf einen gemeinsamen Bereich unter haus/ (Regeln/07)?
    $wp_hb = wp_pruef_praefix_haus($cfg);
    $z[] = wp_pruefzeile($wp_hb[0], wp_e(wp_t('HAUSBEREICH.F_TEST')), $wp_hb[1]);
    /* 0.9.53: Lade-Beanstandungen (Regeln/05, Sicherungsmodul 1.3.0) - rot, solange ein gespeicherter Wert beim Laden
     * nicht so gilt, wie er gespeichert ist; vor dem Hersteller, denn ohne ihn endet die Pruefung hier. */
    $wp_lb = wp_sicherung_beschreibung();
    $wp_la = wp_lade_beanstandungen($cfg);
    $z[] = wp_pruefzeile($wp_la ? 0 : 1, wp_e(sicherung_t('K_LADE_FRAGE', $wp_lb)),
        $wp_la ? implode('<br>', sicherung_lade_saetze($wp_lb, $wp_la)) : wp_e(sicherung_t('K_LADE_KEINE', $wp_lb)));
    $info = wp_hersteller_info($cfg['hersteller']);
    if (!$info) {
        $z[] = wp_pruefzeile(0, wp_t('TEST.F_HERSTELLER'), wp_t('TEST.A_HERSTELLER_KEINER'));
        return $z;   // ohne Hersteller ist jede weitere Frage sinnlos
    }
    $z[] = wp_pruefzeile(1, wp_t('TEST.F_HERSTELLER'),
        sprintf(wp_t('TEST.A_HERSTELLER_OK'), wp_e($info['name'])));

    /* ---- Zugangsdaten hinterlegt? Form pruefen, Wert nie zeigen. ---- */
    if ($cfg['hersteller'] === 'emsesp') {
        /* EMS-ESP braucht zum LESEN gar nichts. Ohne Zugriffsmerkmal laeuft
         * die Anzeige vollstaendig; nur Schreiben geht nicht. Deshalb ist ein
         * fehlendes Merkmal hier kein Kreuz, sondern ein Hinweis - solange
         * SG Ready ausgeschaltet ist. */
        $hat = trim((string) $g['ems_token']) !== '';
        if ($hat) {
            $z[] = wp_pruefzeile(1, wp_t('TEST.F_ZUGANG'),
                sprintf(wp_t('TEST.A_ZUGANG_EMS'), wp_e(wp_maske($g['ems_token']))));
        } else {
            $z[] = wp_pruefzeile(empty($cfg['sg_ein']) ? -1 : 0, wp_t('TEST.F_ZUGANG'),
                wp_t(empty($cfg['sg_ein']) ? 'TEST.A_ZUGANG_EMS_LESEN'
                                           : 'TEST.A_ZUGANG_EMS_FEHLT'));
        }
    } elseif ($cfg['hersteller'] === 'melcloud' || $cfg['hersteller'] === 'vaillant') {
        $da = $g['benutzer'] !== '' && $g['passwort'] !== '';
        // Seit 0.9.22 reicht bei myVAILLANT auch eine Anmeldung im Browser:
        // dann liegt ein Erneuerungsmerkmal vor, ein Passwort braucht es nicht.
        $zugang_da = $da || ($cfg['hersteller'] === 'vaillant' && $g['va_refresh'] !== '');
        $z[] = wp_pruefzeile($da ? 1 : 0, wp_t('TEST.F_ZUGANG'),
            $da ? sprintf(wp_t('TEST.A_ZUGANG_MELCLOUD'), wp_e($g['benutzer']),
                          wp_e(wp_maske($g['passwort'])))
                : wp_t('TEST.A_ZUGANG_FEHLT'));
    } else {
        $da = $g['client_id'] !== '' && $g['client_secret'] !== '';
        $zugang_da = $da;
        $z[] = wp_pruefzeile($da ? 1 : 0, wp_t('TEST.F_ZUGANG'),
            $da ? sprintf(wp_t('TEST.A_ZUGANG_OAUTH'), wp_e(wp_maske($g['client_id'])),
                          wp_e(wp_maske($g['client_secret'])))
                : wp_t('TEST.A_ZUGANG_FEHLT'));
    }

    /* ---- Bei Onecta zusaetzlich: Erneuerungsmerkmal aus der Anmeldung ---- */
    if ($cfg['hersteller'] === 'onecta') {
        $z[] = wp_pruefzeile($g['refresh_token'] !== '' ? 1 : 0, wp_t('TEST.F_ONECTA_ANMELDUNG'),
            $g['refresh_token'] !== '' ? wp_t('TEST.A_ONECTA_ANMELDUNG_OK')
                                       : wp_t('TEST.A_ONECTA_ANMELDUNG_FEHLT'));
    }

    /* ---- Bei myVAILLANT: Anmeldung im Browser und wie lange sie traegt (NEU 0.9.22) ---- */
    if ($cfg['hersteller'] === 'vaillant') {
        $ve = wp_va_erneuerung_lage();
        if ($g['va_refresh'] === '') {
            $z[] = wp_pruefzeile(0, wp_t('TEST.F_VA_BROWSER'), wp_t('TEST.A_VA_BROWSER_FEHLT'));
        } elseif ($ve && !empty($ve['bis'])) {
            $z[] = wp_pruefzeile((int) $ve['bis'] > time() ? 1 : 0, wp_t('TEST.F_VA_BROWSER'),
                sprintf(wp_t('TEST.A_VA_BROWSER_BIS'), wp_e(date('d.m.Y H:i', (int) $ve['bis'])),
                    wp_e(date('d.m.Y H:i', (int) $ve['angemeldet'])), wp_e((string) $ve['typ'])));
        } else {
            $z[] = wp_pruefzeile(1, wp_t('TEST.F_VA_BROWSER'), wp_t('TEST.A_VA_BROWSER_OHNE_ABLAUF'));
        }
    }

    /* ---- Antwortet die Cloud? ---- */
    if ($cfg['hersteller'] === 'emsesp') {
        /* Kein Anmeldeschritt - stattdessen die Frage, die hier zaehlt:
         * antwortet das Gateway ueberhaupt? */
        list($d, $grund) = wp_ems_holen($cfg, 'system/info');
        if (is_array($d)) {
            $fassung = wp_ems_fassung($d);
            $z[] = wp_pruefzeile(1, wp_t('TEST.F_GATEWAY'),
                sprintf(wp_t('TEST.A_GATEWAY_OK'), wp_e($fassung)));
        } else {
            $z[] = wp_pruefzeile(0, wp_t('TEST.F_GATEWAY'),
                sprintf(wp_t('TEST.A_GATEWAY_FEHL'), wp_e(wp_meld($grund))));
        }
    } else {

    /* Ohne Zugangsdaten wird die Cloud nicht gefragt - dann ist die Antwort
     * "nicht geprueft", kein Kreuz mit dem Rat, im Protokoll nachzusehen.
     * Bis 0.9.19 stand dort "Nein. Zugangsdaten pruefen; Naeheres steht im
     * Protokoll" (am Geraet 17.09.2026) - direkt unter der Zeile, die schon
     * sagte, dass es keine gibt, und das Protokoll hatte log_maint.pl laengst
     * geleert. */
    if (empty($zugang_da)) {
        $z[] = wp_pruefzeile(-1, wp_t('TEST.F_ANMELDUNG'), wp_t('TEST.A_ANMELDUNG_OHNE_ZUGANG'));
    } else {
    $token = '';
    switch ($cfg['hersteller']) {
        case 'myuplink': $token = wp_mu_token(); break;
        case 'onecta':   $token = wp_oc_token(); break;
        case 'melcloud': $token = wp_ml_schluessel(); break;
        case 'vaillant': $token = wp_va_token(); break;
    }
    if ($token !== '') {
        $z[] = wp_pruefzeile(1, wp_t('TEST.F_ANMELDUNG'), wp_t('TEST.A_ANMELDUNG_OK'));
    } elseif ($cfg['hersteller'] === 'onecta' && wp_oc_abgelaufen()) {
        // Wichtiger Unterschied: hier sind die Zugangsdaten in Ordnung, nur
        // die Anmeldung ist verfallen. Wer jetzt an Client ID und Secret
        // herumbessert, sucht an der falschen Stelle.
        $z[] = wp_pruefzeile(0, wp_t('TEST.F_ANMELDUNG'), wp_t('TEST.A_ANMELDUNG_ABGELAUFEN'));
    } elseif ($cfg['hersteller'] === 'vaillant' && wp_va_letzter_grund() === 'BOTPRUEFUNG') {
        // Die Zugangsdaten sind hier nicht der Fehler - wer sie neu eintippt,
        // sucht an der falschen Stelle.
        $z[] = wp_pruefzeile(0, wp_t('TEST.F_ANMELDUNG'), wp_t('TEST.A_ANMELDUNG_BOTPRUEFUNG'));
    } else {
        $z[] = wp_pruefzeile(0, wp_t('TEST.F_ANMELDUNG'), wp_t('TEST.A_ANMELDUNG_FEHL'));
    }
    }   /* Ende: Zugangsdaten vorhanden */

    }   /* Ende: alles ausser EMS-ESP */

    /* ---- Geraet gewaehlt? ---- */
    if ($cfg['hersteller'] === 'emsesp') {
        /* Bei EMS-ESP gibt es nichts auszuwaehlen - gelesen wird immer
         * boiler, und der Heizkreis ist eine Zahl, keine Kennung. Gefragt
         * wird deshalb, ob unter boiler tatsaechlich etwas steht. */
        list($d, $grund) = wp_ems_werte($cfg, 'boiler');
        if (is_array($d) && $d) {
            $z[] = wp_pruefzeile(1, wp_t('TEST.F_GERAET'),
                sprintf(wp_t('TEST.A_GERAET_EMS'), count($d), (int) $cfg['ems_hc']));
        } elseif ($grund === 'KEINE_ADRESSE') {
            /* Ohne Gatewayadresse wurde nichts gefragt - ein Strich, kein
             * Kreuz mit einer Ursache ueber den Bus (Bauliste O8,
             * waermepumpe_agenten/oberflaeche Befund 9). */
            $z[] = wp_pruefzeile(-1, wp_t('TEST.F_GERAET'), wp_t('TEST.A_GERAET_EMS_KEINE_ADRESSE'));
        } elseif ($grund !== '' && $grund !== 'NICHT_VORHANDEN') {
            /* Bis 0.9.44 landete hier JEDER Fehler unter "steht nichts" - auch
             * ein 429 oder eine Zeitueberschreitung, bei denen unter boiler
             * sehr wohl etwas steht. Dann den Grund nennen. */
            $z[] = wp_pruefzeile(0, wp_t('TEST.F_GERAET'),
                sprintf(wp_t('TEST.A_GERAET_EMS_FEHL'), wp_e(wp_meld($grund))));
        } else {
            $z[] = wp_pruefzeile(0, wp_t('TEST.F_GERAET'), wp_t('TEST.A_GERAET_EMS_LEER'));
        }
    } elseif ($cfg['hersteller'] === 'vaillant') {
        $z[] = $cfg['system'] === '' ? wp_pruefzeile(0, wp_t('TEST.F_GERAET'), wp_t('TEST.A_SYSTEM_KEINS'))
            : wp_pruefzeile(1, wp_t('TEST.F_GERAET'), sprintf(wp_t('TEST.A_SYSTEM_OK'), wp_e($cfg['system'])));
    } elseif ($cfg['geraet'] === '') {
        $z[] = wp_pruefzeile(0, wp_t('TEST.F_GERAET'), wp_t('TEST.A_GERAET_KEINS'));
    } elseif ($cfg['hersteller'] === 'melcloud' && $cfg['gebaeude'] === '') {
        // MELCloud braucht beides. Fehlt die Gebaeudekennung, antwortet der
        // Dienst mit einer leeren Seite statt mit einem Fehler - das sucht
        // man lange an der falschen Stelle.
        $z[] = wp_pruefzeile(0, wp_t('TEST.F_GERAET'), wp_t('TEST.A_GERAET_OHNE_GEBAEUDE'));
    } else {
        $z[] = wp_pruefzeile(1, wp_t('TEST.F_GERAET'),
            sprintf(wp_t('TEST.A_GERAET_OK'), wp_e($cfg['geraet'])));
    }

    /* ---- MELCloud: passt der Geraetetyp zum Schreibbefehl? ---- */
    if ($cfg['hersteller'] === 'melcloud') {
        $typen = wp_ml_typen();
        $typ = (int) $cfg['geraetetyp'];
        if ($typ === 1) {
            $z[] = wp_pruefzeile(1, wp_t('TEST.F_GERAETETYP'),
                sprintf(wp_t('TEST.A_GERAETETYP_OK'), wp_e($typen[1])));
        } elseif ($typ === -1) {
            $z[] = wp_pruefzeile(-1, wp_t('TEST.F_GERAETETYP'), wp_t('TEST.A_GERAETETYP_UNBEKANNT'));
        } else {
            // Hier wird bewusst NICHT geschrieben. Ein Klimageraet verlangt
            // einen anderen Endpunkt mit anderen Feldern; ein Schreibbefehl
            // im falschen Format waere schlimmer als gar keiner.
            $z[] = wp_pruefzeile(0, wp_t('TEST.F_GERAETETYP'),
                sprintf(wp_t('TEST.A_GERAETETYP_FALSCH'),
                        wp_e(isset($typen[$typ]) ? $typen[$typ] : ('Typ ' . $typ))));
        }
    }

    /* ---- Liegen Daten vor, und wie alt sind sie? ---- */
    if ((int) $stand['zeit'] === 0) {
        $z[] = wp_pruefzeile(0, wp_t('TEST.F_DATEN'), wp_t('TEST.A_DATEN_KEINE'));
    } else {
        $alter = time() - (int) $stand['zeit'];
        $frisch = $alter <= (int) $cfg['takt'] * 3;
        $z[] = wp_pruefzeile($frisch ? 1 : 0, wp_t('TEST.F_DATEN'),
            sprintf($frisch ? wp_t('TEST.A_DATEN_OK') : wp_t('TEST.A_DATEN_ALT'),
                    wp_zeitspanne($alter), (int) $cfg['takt']));
    }

    /* ---- Feldzuordnung: welcher Kandidat hat gegriffen? ---- */
    $treffer = 0;
    $moeglich = 0;
    $ohne = array();
    foreach (wp_felder() as $name => $d) {
        if (!wp_kandidaten($name, $cfg)) { continue; }   // fuer diesen Hersteller nicht vorgesehen
        $moeglich++;
        if (isset($stand['werte'][$name]) && $stand['werte'][$name] !== '-') { $treffer++; } else { $ohne[] = $name; }
    }
    if ($moeglich === 0) {
        $z[] = wp_pruefzeile(-1, wp_t('TEST.F_ZUORDNUNG'), wp_t('TEST.A_ZUORDNUNG_KEINE'));
    } elseif ($treffer === $moeglich) {
        $z[] = wp_pruefzeile(1, wp_t('TEST.F_ZUORDNUNG'),
            sprintf(wp_t('TEST.A_ZUORDNUNG_OK'), $treffer, $moeglich));
    } else {
        $z[] = wp_pruefzeile($treffer > 0 ? -1 : 0, wp_t('TEST.F_ZUORDNUNG'),
            sprintf(wp_t('TEST.A_ZUORDNUNG_TEIL'), $treffer, $moeglich, wp_e(implode(', ', $ohne))));
    }

    /* ---- SG Ready: echt oder nachgebildet? ---- */
    if (empty($cfg['sg_ein'])) {
        $z[] = wp_pruefzeile(-1, wp_t('TEST.F_SGREADY'), wp_t('TEST.A_SGREADY_AUS'));
    } elseif (empty($cfg['sg_angefordert'])) {
        $z[] = wp_pruefzeile(-1, wp_t('TEST.F_SGREADY'), wp_t('TEST.A_SGREADY_WARTET'));
    } elseif (wp_sg_echt($cfg['hersteller'])) {
        // Bei Nibe wird geprueft, ob es die beiden Register wirklich gibt -
        // nicht angenommen, dass die Nummern aus der Modbus-Liste auch in der
        // Punkteliste stehen.
        if (!is_array($stand['roh'])) {
            $z[] = wp_pruefzeile(0, wp_t('TEST.F_SGREADY'), wp_t('TEST.A_SGREADY_UNGEPRUEFT'));
        } elseif (wp_mu_sg_moeglich($stand['roh'])) {
            $r = wp_mu_sg_register();
            $z[] = wp_pruefzeile(1, wp_t('TEST.F_SGREADY'),
                sprintf(wp_t('TEST.A_SGREADY_ECHT'), $r['frei'], $r['zustand']));
        } else {
            $r = wp_mu_sg_register();
            $z[] = wp_pruefzeile(0, wp_t('TEST.F_SGREADY'),
                sprintf(wp_t('TEST.A_SGREADY_REGISTER_FEHLT'), $r['frei'], $r['zustand']));
        }
    } elseif ($cfg['hersteller'] === 'emsesp' && $cfg['ems_sg_art'] === 'klemmen') {
        /* Der Weg ueber die Klemmen steht und faellt mit zwei Dingen: den
         * beiden GPIO-Nummern und dem Zugriffsmerkmal. Fehlt eines davon,
         * wird nichts geschaltet - und zwar still, denn ein POST ohne
         * Merkmal beantwortet das Gateway mit 401, und das sieht in der
         * Zusammenfassung aus wie ein Netzproblem. */
        $p1 = (int) $cfg['ems_gpio1'];
        $p4 = (int) $cfg['ems_gpio4'];
        if ($p1 <= 0 || $p4 <= 0) {
            $z[] = wp_pruefzeile(0, wp_t('TEST.F_SGREADY'), wp_t('TEST.A_SGREADY_EMS_GPIO_FEHLT'));
        } elseif (trim((string) $g['ems_token']) === '') {
            $z[] = wp_pruefzeile(0, wp_t('TEST.F_SGREADY'), wp_t('TEST.A_SGREADY_EMS_TOKEN'));
        } else {
            $z[] = wp_pruefzeile(1, wp_t('TEST.F_SGREADY'),
                sprintf(wp_t('TEST.A_SGREADY_EMS_KLEMMEN'), $p1, $p4));
        }
    } elseif ($cfg['hersteller'] === 'emsesp') {
        $z[] = wp_pruefzeile(-1, wp_t('TEST.F_SGREADY'), wp_t('TEST.A_SGREADY_EMS_NACHBILDUNG'));
    } else {
        $z[] = wp_pruefzeile(-1, wp_t('TEST.F_SGREADY'),
            sprintf(wp_t('TEST.A_SGREADY_NACHGEBILDET'), wp_e($info['name'])));
    }

    /* ---- Grundsollwert fuer die Nachbildung ---- */
    if (!wp_sg_echt($cfg['hersteller']) && !empty($cfg['sg_ein'])) {
        $b = (float) $cfg['basis_soll'];
        $z[] = wp_pruefzeile($b > 0 ? 1 : 0, wp_t('TEST.F_BASIS'),
            $b > 0 ? sprintf(wp_t('TEST.A_BASIS_OK'), $b) : wp_t('TEST.A_BASIS_FEHLT'));
    }

    /* ---- Hoechstdauer der Anhebung (Entscheidung Nr. 31, Bauliste C6) ---- */
    if (!empty($cfg['sg_ein'])) {
        $wp_s = (int) $stand['stufe_gesetzt'];
        if (($wp_s === 3 || $wp_s === 4) && (int) $stand['stufe_zeit'] > 0) {
            $wp_ende = (int) $stand['stufe_zeit'] + (int) $cfg['anhebung_max'] * 60;
            if ($cfg['hersteller'] === 'vaillant') {
                $wp_ende = min($wp_ende, (int) $stand['stufe_zeit'] + wp_va_veto_sekunden($cfg));
            }
            $z[] = wp_pruefzeile($wp_ende > time() ? 1 : 0, wp_t('TEST.F_ANHEBUNG'),
                sprintf(wp_t($wp_ende > time() ? 'TEST.A_ANHEBUNG_LAEUFT' : 'TEST.A_ANHEBUNG_UEBER'), $wp_s,
                    wp_e(date('d.m.Y H:i', (int) $stand['stufe_zeit'])), wp_e(date('d.m.Y H:i', $wp_ende))));
        } else {
            $z[] = wp_pruefzeile(-1, wp_t('TEST.F_ANHEBUNG'),
                sprintf(wp_t('TEST.A_ANHEBUNG_KEINE'), (int) $cfg['anhebung_max']));
        }
    }

    /* ---- Tagesbudget ---- */
    if (!empty($info['budget'])) {
        $rest = wp_budget_rest($cfg['hersteller']);
        $anteil = $rest / max(1, (int) $info['budget']);
        $z[] = wp_pruefzeile($anteil > 0.2 ? 1 : 0, wp_t('TEST.F_BUDGET'),
            sprintf(wp_t('TEST.A_BUDGET'), $rest, (int) $info['budget'],
                    (int) $cfg['takt'], (int) $cfg['budget_schreiben']));
    }

    /* ---- Takt gegen die Untergrenze ---- */
    $z[] = wp_pruefzeile((int) $cfg['takt'] >= (int) $info['mindesttakt'] ? 1 : 0, wp_t('TEST.F_TAKT'),
        sprintf(wp_t('TEST.A_TAKT'), (int) $cfg['takt'], (int) $info['mindesttakt']));

    /* ---- MQTT ---- */
    $m = wp_mqtt_zustand();
    if (empty($cfg['mqtt_ein'])) {
        $z[] = wp_pruefzeile(-1, wp_t('TEST.F_MQTT'), wp_t('TEST.A_MQTT_AUS'));
    } elseif (!$m['gefunden']) {
        $z[] = wp_pruefzeile(0, wp_t('TEST.F_MQTT'), wp_t('TEST.A_MQTT_KEIN_ABSCHNITT'));
    } elseif (!$m['udpport']) {
        $z[] = wp_pruefzeile(0, wp_t('TEST.F_MQTT'), wp_t('TEST.A_MQTT_KEIN_PORT'));
    } elseif (!$m['autostart']) {
        $z[] = wp_pruefzeile(0, wp_t('TEST.F_MQTT'), wp_t('TEST.A_MQTT_KEIN_AUTOSTART'));
    } else {
        $z[] = wp_pruefzeile(1, wp_t('TEST.F_MQTT'),
            sprintf(wp_t('TEST.A_MQTT_OK'), (int) $m['udpport'], wp_e($cfg['mqtt_topic'])));
    }

    /* ---- Abo-Datei fuer das Gateway (NEU 0.9.20) ---- */
    list($wp_al, $wp_ai, $wp_as) = wp_abo_datei($cfg);
    if (empty($cfg['mqtt_ein'])) {
        $z[] = wp_pruefzeile(-1, wp_t('TEST.F_ABO'), wp_t('TEST.A_ABO_AUS'));
    } elseif ($wp_al === 'ok') {
        $z[] = wp_pruefzeile(1, wp_t('TEST.F_ABO'), sprintf(wp_t('TEST.A_ABO_OK'), wp_e($wp_as)));
    } else {
        $z[] = wp_pruefzeile(0, wp_t('TEST.F_ABO'), sprintf(wp_t('TEST.A_ABO_FEHL'),
            wp_e($wp_al === 'fehlt' ? '-' : $wp_ai), wp_e($wp_as)));
    }

    /* ---- Retain-Tabelle deckt jedes Thema, in BEIDE Richtungen ----
     *
     * Regeln/07: eine Liste, die nur in eine Richtung geprueft wird, ist umso
     * gruener, je kuerzer sie ist. Gezaehlt wird also: gesendet, aber ohne
     * Eintrag (ginge still 'publish' hinaus) UND eingetragen, aber nie
     * gesendet (eine Zusage ohne Deckung). Dazu die Regel, die nie brechen
     * darf: das Lebenszeichen, die Aussagen des Dienstes ueber sich selbst
     * (OK, STOERUNG) und die Werte mit Zeitbezug sind nicht retained
     * (wp_nie_retained(); bis 0.9.22 pruefte diese Zeile nur ALTER, und OK
     * wie STOERUNG gingen retained hinaus - Bestandsliste
     * klasse-E/Dienstzustand-retained_2026-09-19.md). */
    $wp_ret = wp_retain_tabelle();
    $wp_sf  = wp_statusfelder();
    $ohne   = array_diff(array_keys($wp_sf), array_keys($wp_ret));
    $zuviel = array_diff(array_keys($wp_ret), array_keys($wp_sf));
    $wp_nie = array();
    foreach (wp_nie_retained() as $wp_n) {
        if (!empty($wp_ret[$wp_n])) { $wp_nie[] = $wp_n; }
    }
    if (!$wp_sf) {
        $z[] = wp_pruefzeile(0, wp_t('TEST.F_RETAIN'), wp_t('TEST.A_RETAIN_LEER'));
    } elseif ($ohne || $zuviel || $wp_nie) {
        $z[] = wp_pruefzeile(0, wp_t('TEST.F_RETAIN'), sprintf(wp_t('TEST.A_RETAIN_LUECKE'),
            wp_e($ohne ? implode(', ', $ohne) : '-'), wp_e($zuviel ? implode(', ', $zuviel) : '-'),
            $wp_nie ? sprintf(wp_t('TEST.A_RETAIN_ALTER'), wp_e(implode(', ', $wp_nie))) : ''));
    } else {
        $z[] = wp_pruefzeile(1, wp_t('TEST.F_RETAIN'), sprintf(wp_t('TEST.A_RETAIN_OK'),
            count($wp_sf), count(array_filter($wp_ret))));
    }

    /* ---- Gruppe 4 / MQTT (0.9.35): Namenstabelle und Befehlsbruecke ----
     * Die Namen der Einbindung in Loxone gegen die gesendeten Themen (Entwurf wp 2.4); die Bruecke gemessen am
     * Erzeugnis wie im Waechter (Entwurf gemeinsam 2.11), dazu ihre Einrichtungspruefung (--pruefen). Aus (Haken)
     * ist ein Punkt, kein Kreuz. */
    list($wp_nok, $wp_ntext) = wp_mqtt_namen_probe();
    $z[] = wp_pruefzeile($wp_nok, wp_t('TEST.F_NAMEN'), $wp_ntext);
    /* Nachtwelle N6 (0.9.37): stehen unter MQTT-Gateway V2 die Haken der Hakenliste mit dem richtigen Noncached?
       Liest config/system/subscriptions.json; unter V1 und bei ausgeschaltetem MQTT ein Hinweis. */
    list($wp_v2s, $wp_v2t) = wp_v2_haken_lage($cfg);
    $z[] = wp_pruefzeile($wp_v2s === 2 ? -1 : $wp_v2s, wp_t('TEST.F_V2_HAKEN'), wp_e($wp_v2t));
    list($wp_bok, $wp_btext) = wp_pruef_bruecke();
    $z[] = wp_pruefzeile($wp_bok, wp_t('TEST.F_BRUECKE'), $wp_btext);
    $wp_bpz = wp_bruecke_pruefzeilen();
    if (!$wp_bpz) {
        $z[] = wp_pruefzeile(-1, wp_t('TEST.F_BRUECKE_PRUEFEN'), wp_t('TEST.A_BRUECKE_PRUEFEN_KEINE'));
    } else {
        $wp_bfehl = count(preg_grep('/^\[FEHL\]/', $wp_bpz));
        $z[] = wp_pruefzeile($wp_bfehl ? 0 : 1, wp_t('TEST.F_BRUECKE_PRUEFEN'),
            '<span class="sm-mono">' . implode('<br>', array_map('wp_e', $wp_bpz)) . '</span>');
    }

    /* ---- Vorlage wohlgeformt? ---- */
    // Gehoert hierher, nicht erst in die Pruefung vor dem Ausliefern: eine
    // kaputte Vorlage merkt der Anwender sonst erst in Loxone Config, und
    // dort sucht er den Fehler bei sich.
    /* Erst fragen, ob es die Funktion gibt. simplexml und libxml stecken in
     * php-xml; dpkg/apt fordert das Paket an, aber ein Aufruf ohne diese
     * Wache waere auf einem System ohne das Paket ein "Call to undefined
     * function" - ein Fataler Fehler, der die ganze Oberflaeche anhaelt, und
     * zwar wegen einer Nebenpruefung. Fehlt es, ist die Antwort ein Hinweis
     * und kein Haken: nicht geprueft ist nicht in Ordnung. */
    if (!function_exists('simplexml_load_string')) {
        $z[] = wp_pruefzeile(-1, wp_t('TEST.F_VORLAGE'), wp_t('TEST.A_VORLAGE_UNPRUEFBAR'));
    } else {
        $gut = true;
        foreach (array(wp_vorlage_ein(), wp_vorlage_aus()) as $v) {
            $alt = libxml_use_internal_errors(true);
            if (simplexml_load_string($v[1]) === false) { $gut = false; }
            libxml_clear_errors();
            libxml_use_internal_errors($alt);
        }
        $z[] = wp_pruefzeile($gut ? 1 : 0, wp_t('TEST.F_VORLAGE'),
            $gut ? wp_t('TEST.A_VORLAGE_OK') : wp_t('TEST.A_VORLAGE_KAPUTT'));
    }

    /* ---- Verdichtertakt: wird er ueberhaupt gezaehlt, und wie fein? ----
     *
     * Der Zaehler kostet keinen zusaetzlichen Abruf, aber er sieht genauer aus,
     * als er ist: gezaehlt wird im Abruftakt, und ein Verdichterlauf, der
     * kuerzer ist als dieser Takt, faellt zwischen zwei Abrufe. TAKTE ist
     * deshalb eine Untergrenze. Das gehoert vor die Augen des Anwenders und
     * nicht in eine Fussnote - sonst hielte er die Zahl fuer eine Messung. */
    $kandidaten = wp_kandidaten('KOMPRESSOR', $cfg);
    if (!$kandidaten) {
        $z[] = wp_pruefzeile(-1, wp_t('TEST.F_TAKT_ZAEHLER'),
            sprintf(wp_t('TEST.A_TAKT_KEIN_FELD'), wp_e($info['name'])));
    } elseif (!isset($stand['werte']['KOMPRESSOR'])) {
        $z[] = wp_pruefzeile(0, wp_t('TEST.F_TAKT_ZAEHLER'), wp_t('TEST.A_TAKT_NOCH_NICHTS'));
    } else {
        $t = isset($stand['takt_zaehler']) && is_array($stand['takt_zaehler'])
            ? $stand['takt_zaehler'] : array();
        $z[] = wp_pruefzeile(1, wp_t('TEST.F_TAKT_ZAEHLER'),
            sprintf(wp_t('TEST.A_TAKT_OK'),
                (int) (isset($t['starts']) ? $t['starts'] : 0),
                (int) $cfg['takt'],
                (int) round((int) $cfg['takt'] / 60)));
    }

    /* ---- Reiterleiste, Bereiche und Positivliste stimmen ueberein? ----
     *
     * Diese Zeile ist der Ersatz fuer eine Pruefung, die es nicht mehr gibt:
     * Leiste und Bereiche werden in index.php aus EINEM Feld erzeugt, und
     * hausstandard_pruefen.py findet die Reiter deshalb nicht mehr - es meldet
     * "trifft nicht zu" statt "geprueft". Ein Kreuz an der ersten Stelle einer
     * Pruefkette, das nichts bedeutet, ist schlimmer als keine Pruefung.
     *
     * Die Aufloesung nach REGELN_1, Abschnitt 11, lautet: ausschreiben ODER die
     * Uebereinstimmung im Reiter Test pruefen lassen. Hier steht das Zweite. */
    $quelle = @file_get_contents(__DIR__ . '/index.php');
    if ($quelle === false) {
        $z[] = wp_pruefzeile(0, wp_t('TEST.F_REITER'), wp_t('TEST.A_REITER_UNLESBAR'));
    } else {
        $liste = array();
        if (preg_match('/\$wp_reiter_ids\s*=\s*array\(([^)]*)\)/', $quelle, $m)) {
            preg_match_all("/'([a-z0-9]+)'/", $m[1], $mm);
            $liste = $mm[1];
        }
        preg_match_all('/id="tab-([a-z0-9]+)"/', $quelle, $mb);
        $bereiche = array_values(array_unique($mb[1]));

        /* Seit 0.9.20 ist die Leiste ausgeschrieben. Gelesen wird je Eintrag
         * dreierlei, und alles muss zusammenpassen: data-ziel, die Adresse
         * index.php?form=... und der Sprachschluessel der Beschriftung. Ein
         * Eintrag, dessen Adresse auf einen anderen Reiter zeigt als sein
         * data-ziel, landet beim Neuladen im falschen Bereich. */
        $schluessel = array();
        $leiste = array();
        preg_match_all('/data-ziel="tab-([a-z0-9]+)"\s+href="index\.php\?form=([a-z0-9]+)"><\?= wp_e\(wp_t\(\'(REITER\.[A-Z0-9_]+)\'\)\) \?><\/a>/',
                       $quelle, $ms, PREG_SET_ORDER);
        foreach ($ms as $m3) {
            if ($m3[1] === $m3[2]) { $leiste[] = $m3[1]; $schluessel[$m3[1]] = $m3[3]; }
        }
        $fehlend = array();
        foreach ($liste as $r) {
            if (!isset($schluessel[$r]) || wp_t($schluessel[$r]) === $schluessel[$r]) {
                $fehlend[] = $r;
            }
        }
        sort($liste); sort($bereiche); sort($leiste);
        $gleich = $liste && $liste === $bereiche && $liste === $leiste && !$fehlend;
        $z[] = wp_pruefzeile($gleich ? 1 : 0, wp_t('TEST.F_REITER'),
            $gleich ? sprintf(wp_t('TEST.A_REITER_OK'), count($liste))
                    : sprintf(wp_t('TEST.A_REITER_ABWEICHUNG'),
                        wp_e(implode(', ', $liste)), wp_e(implode(', ', $leiste)),
                        wp_e(implode(', ', $bereiche)),
                        wp_e($fehlend ? implode(', ', $fehlend) : '-')));
    }

    /* ---- Stoerungen in Folge ---- */
    $folge = (int) (isset($stand['fehler_folge']) ? $stand['fehler_folge'] : 0);
    if ($folge === 0) {
        $z[] = wp_pruefzeile((int) $stand['zeit'] > 0 ? 1 : -1, wp_t('TEST.F_STOERUNG'),
            (int) $stand['zeit'] > 0 ? wp_t('TEST.A_STOERUNG_KEINE')
                                     : wp_t('TEST.A_STOERUNG_NOCH_NICHTS'));
    } else {
        /* Gemessene Zeiten, keine gerechneten. Bis 0.9.19 stand hier
         * Folge mal Takt ("rund 12245 Minuten ohne neue Werte", am Geraet
         * 17.09.2026) - auf einer Anlage, die NIE Werte hatte. */
        $seit = (int) (isset($stand['fehler_seit']) ? $stand['fehler_seit'] : 0);
        if ((int) $stand['zeit'] <= 0) {
            $wann = wp_t('TEST.A_STOERUNG_NIE');
        } else {
            $wann = sprintf(wp_t('TEST.A_STOERUNG_LETZTE'), wp_e(date('d.m.Y H:i', (int) $stand['zeit'])),
                wp_e(wp_zeitspanne(time() - (int) $stand['zeit'])));
        }
        $z[] = wp_pruefzeile(0, wp_t('TEST.F_STOERUNG'),
            sprintf(wp_t('TEST.A_STOERUNG'), $folge,
                wp_e((string) (isset($stand['fehler_letzt']) ? $stand['fehler_letzt'] : '?')),
                $seit > 0 ? wp_e(date('d.m.Y H:i', $seit)) : wp_e(wp_t('TEST.A_STOERUNG_SEIT_UNBEKANNT')),
                $wann));
    }

    /* ---- Ansagen (Nr. 36 b): Ausgabeart, Anlaesse, letzte Ansage. Alexa-NG/Chromecast werden
     * gefragt (selftest=1, spricht nicht) - wp_pruefungen() laeuft nur bei offenem Reiter Test. ---- */
    list($wp_ast, $wp_atext) = wp_pruefe_ansage(true);
    $z[] = wp_pruefzeile($wp_ast, wp_t('DURCHSAGE.PRUEF'), $wp_atext);

    /* ---- Token ---- */
    $gut = preg_match('/^[A-Za-z0-9]{24,}$/', (string) $cfg['aktionstoken']) ? 1 : 0;
    $z[] = wp_pruefzeile($gut, wp_t('TEST.F_TOKEN'),
        $gut ? wp_t('TEST.A_TOKEN_OK') : wp_t('TEST.A_TOKEN_FEHLT'));

    /* ---- Tragen alle Formulare das Merkmal? (Bauliste O11, Regeln/04) ----
     * Gezaehlt am Quelltext der Oberflaeche: jedes Formular braucht ein Merkmal. */
    $wp_q = @file_get_contents(__DIR__ . '/index.php');
    if ($wp_q === false || $wp_q === '') {
        $z[] = wp_pruefzeile(-1, wp_t('TEST.F_FORMULARE'), wp_t('TEST.A_REITER_UNLESBAR'));
    } else {
        $wp_nform = preg_match_all('/<form\b/', $wp_q);
        $wp_nfmt = substr_count($wp_q, 'echo wp_fmt();');
        $z[] = wp_pruefzeile(($wp_nform > 0 && $wp_nform === $wp_nfmt) ? 1 : 0, wp_t('TEST.F_FORMULARE'),
            sprintf(wp_t('TEST.A_FORMULARE'), $wp_nfmt, $wp_nform));
    }

    /* ---- Steht der Cron-Eintrag? (Bauliste O11, Regeln/04 Raumklima 0.11.8) ----
     * An ALLEN Cron-Orten gesucht; ein Eintrag muss eine Datei sein. */
    $wp_pp = wp_paths();
    if ($wp_pp['home'] === '') {
        $z[] = wp_pruefzeile(-1, wp_t('TEST.F_CRON'), wp_t('TEST.A_CRON_KEINE_WURZEL'));
    } else {
        $wp_treffer = glob($wp_pp['home'] . '/system/cron/cron.*/' . $wp_pp['plugin']);
        $wp_treffer = is_array($wp_treffer) ? $wp_treffer : array();
        $wp_dateien = array_values(array_filter($wp_treffer, 'is_file'));
        if ($wp_dateien && count($wp_dateien) === count($wp_treffer)) {
            $z[] = wp_pruefzeile(1, wp_t('TEST.F_CRON'),
                sprintf(wp_t('TEST.A_CRON_OK'), wp_e(implode(', ', $wp_dateien))));
        } elseif ($wp_treffer) {
            $z[] = wp_pruefzeile(0, wp_t('TEST.F_CRON'),
                sprintf(wp_t('TEST.A_CRON_KEINE_DATEI'), wp_e(implode(', ', $wp_treffer))));
        } else {
            $z[] = wp_pruefzeile(0, wp_t('TEST.F_CRON'),
                sprintf(wp_t('TEST.A_CRON_FEHLT'), wp_e($wp_pp['home'] . '/system/cron/cron.01min/' . $wp_pp['plugin'])));
        }
    }

    /* ---- Antwortet der eigene Endpunkt? (Bauliste O11) ---- */
    if (preg_match('/^[A-Za-z0-9]{24,}$/', (string) $cfg['aktionstoken'])) {
        list($wp_kann, $wp_code, $wp_rumpf) = wp_endpunkt_probe();
        if (!$wp_kann) {
            $z[] = wp_pruefzeile(-1, wp_t('TEST.F_ENDPUNKT'), wp_t('TEST.A_ENDPUNKT_UNPRUEFBAR'));
        } elseif ($wp_code === 0) {
            $z[] = wp_pruefzeile(-1, wp_t('TEST.F_ENDPUNKT'), wp_t('TEST.A_ENDPUNKT_KEINE_VERBINDUNG'));
        } elseif ($wp_code === 200 && strpos($wp_rumpf, 'SELFTEST;OK=1') === 0) {
            $z[] = wp_pruefzeile(1, wp_t('TEST.F_ENDPUNKT'), wp_t('TEST.A_ENDPUNKT_OK'));
        } else {
            $z[] = wp_pruefzeile(0, wp_t('TEST.F_ENDPUNKT'), sprintf(wp_t('TEST.A_ENDPUNKT_FALSCH'),
                $wp_code, wp_e(trim(substr($wp_rumpf, 0, 80)))));
        }
    }

    /* ---- Selbsttest des Endpunkts ----
     *
     * Die Adresse gehoert sichtbar hierher, nicht nur in die Hilfe: sie ist der
     * einzige Weg, die im Miniserver eingetragene Adresse zu pruefen, OHNE die
     * Waermepumpe zu schalten. */
    if ($gut) {
        /* Hinweis, kein Haken. Hier wird NICHTS gemessen - die Zeile zeigt
         * nur die Adresse an. Ob der Miniserver sie erreicht, weiss allein
         * der Miniserver. Bis 0.9.16 stand hier ein gruener Haken und hat
         * eine Pruefung behauptet, die nie stattgefunden hat. */
        /* WP-k1 (08.10.2026): Die Adresse traegt das Aktionstoken. Bis 0.9.26 stand es hier im Klartext
         * und landete beim Kopieren aus der Seite in Nachrichten (02.10. geschehen). Jetzt maskiert; die
         * ganze Adresse holt der Knopf "Adresse kopieren" in die Zwischenablage. Der Reiter "Einbindung in
         * Loxone" zeigt sie zum Abschreiben weiter vollstaendig (Hausstandard). */
        $wp_sa = wp_endpunkt('status') . '&selftest=1';
        $wp_sm = str_replace('token=' . $cfg['aktionstoken'], 'token=' . wp_maske($cfg['aktionstoken']), $wp_sa);
        $z[] = wp_pruefzeile(-1, wp_t('TEST.F_SELFTEST'),
            sprintf(wp_t('TEST.A_SELFTEST'), wp_e($wp_sm))
            . ' <button data-role="none" type="button" class="sm-btn sm-b-lesen" data-adresse="' . wp_e($wp_sa)
            . '" data-ok="' . wp_e(wp_t('TEST.ADRESSE_KOPIERT')) . '" data-fehl="' . wp_e(wp_t('TEST.ADRESSE_NICHT_KOPIERT'))
            . '" onclick="return wpAdresseKopieren(this);">' . wp_e(wp_t('TEST.K_ADRESSE_KOPIEREN')) . '</button>');
    }

    /* Gemeinsames Uhrmodul (Frage 95): Systemuhr gegen die Kopfzeile Date der Cloud - nur melden (i = nicht gezaehlt). */
    list($uhr_s, $uhr_t) = uhr_pruefzeile(array('ordner' => wp_paths()['datadir'], 'dienst' => 'Cloud', 't' => 'wp_t'));
    $uhr_z = wp_pruefzeile($uhr_s === 1 ? 1 : -1, htmlspecialchars(uhr_frage(array('t' => 'wp_t')), ENT_QUOTES, 'UTF-8'), htmlspecialchars($uhr_t, ENT_QUOTES, 'UTF-8'));
    $uhr_z[3] = $uhr_s;
    $z[] = $uhr_z;

    return $z;
}

function wp_zeitspanne($s)
{
    $s = (int) $s;
    if ($s < 90) { return $s . ' s'; }
    if ($s < 5400) { return round($s / 60) . ' min'; }
    return round($s / 3600, 1) . ' h';
}

/**
 * Die Knopf-Aktionen des Reiters Test.
 * Rueckgabe: array(ok, Meldung)
 */
function wp_test_aktion($was, $zusatz = '')
{
    $cfg = wp_config();

    switch ($was) {

        case 'geraete':
            $l = wp_geraete_suchen($cfg['hersteller']);
            if (!$l) { return array(0, wp_t('TEST.M_GERAETE_KEINE')); }
            $stand = wp_stand();
            $stand['geraete'] = $l;
            wp_stand_write($stand);
            $t = array();
            foreach ($l as $d) {
                $t[] = wp_e($d['name']) . ' &mdash; <span class="sm-mono">' . wp_e($d['id']) . '</span>'
                     . ($d['system'] !== '' ? ' (' . wp_e($d['system']) . ')' : '');
            }
            return array(1, sprintf(wp_t('TEST.M_GERAETE_OK'), count($l)) . '<br>' . implode('<br>', $t));

        case 'abruf':
            list($ok, $grund) = wp_abrufen(true);
            if (!$ok) { return array(0, sprintf(wp_t('TEST.M_ABRUF_FEHL'), wp_e($grund))); }
            $stand = wp_stand();
            return array(1, sprintf(wp_t('TEST.M_ABRUF_OK'), count($stand['werte'])));

        case 'zeile':
            return array(1, '<span class="sm-mono">' . wp_e(wp_zeile(wp_stand(), $cfg)) . '</span>');

        case 'wege':
            // Zeigt je Feld, welcher Kandidatenpfad gegriffen hat. Das ist die
            // wichtigste Auskunft dieses Plugins, solange die genaue Gestalt
            // der Antwort vom Geraetemodell abhaengt.
            $stand = wp_stand();
            $t = array('<table class="sm-tbl"><tr><th>' . wp_e(wp_t('TEST.T_FELD')) . '</th><th>'
                     . wp_e(wp_t('TEST.T_WEG')) . '</th><th>' . wp_e(wp_t('TEST.T_WERT')) . '</th></tr>');
            foreach (wp_felder() as $name => $d) {
                $kand = wp_kandidaten($name, $cfg);
                if (!$kand) { continue; }
                $weg = isset($stand['wege'][$name]) ? $stand['wege'][$name] : '';
                $wert = isset($stand['werte'][$name]) ? $stand['werte'][$name] : null;
                $t[] = '<tr><td><span class="sm-mono">' . wp_e($name) . '</span></td>'
                     . '<td>' . ($weg !== '' ? '<span class="sm-mono">' . wp_e($weg) . '</span>'
                                             : '<span class="sm-aus">' . wp_e(wp_t('TEST.KEIN_WEG')) . '</span>') . '</td>'
                     . '<td>' . ($wert === null ? '&mdash;' : wp_e($wert)) . '</td></tr>';
            }
            $t[] = '</table>';
            return array(1, implode('', $t));

        case 'roh':
            $stand = wp_stand();
            if (!is_array($stand['roh'])) { return array(0, wp_t('TEST.M_ROH_KEINE')); }
            $js = json_encode($stand['roh'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (strlen($js) > 20000) { $js = substr($js, 0, 20000) . "\n... (gekuerzt)"; }
            return array(1, '<div class="sm-pre"><pre>' . wp_e($js) . '</pre></div>');

        case 'befehle':
            /* Fragt das Gateway, WAS es schreiben kann - statt es zu raten.
             *
             * Das ist der Vorteil dieser Anbindung gegenueber den drei
             * Wolken: die Liste kommt vom Geraet selbst und stimmt deshalb
             * auch bei einem Modell, das dieses Plugin nie gesehen hat. Wer
             * einen anderen Hebel fuer die SG-Ready-Nachbildung braucht,
             * findet ihn hier und nicht in einem Forum. */
            if ($cfg['hersteller'] !== 'emsesp') {
                return array(0, wp_t('TEST.M_BEFEHLE_NUR_EMS'));
            }
            $t = array();
            $summe = 0;
            foreach (array('boiler', 'thermostat') as $ger) {
                list($liste, $grund) = wp_ems_befehle($cfg, $ger);
                if (!$liste) {
                    $t[] = '<b>' . wp_e($ger) . '</b>: ' . wp_e(wp_meld($grund));
                    continue;
                }
                $summe += count($liste);
                $t[] = '<b>' . wp_e($ger) . '</b> (' . count($liste) . '):<br><span class="sm-mono">'
                     . wp_e(implode(', ', $liste)) . '</span>';
            }
            if ($summe === 0) { return array(0, implode('<br>', $t)); }
            return array(1, sprintf(wp_t('TEST.M_BEFEHLE_OK'), $summe) . '<br>' . implode('<br>', $t));

        case 'sg1':
        case 'sg2':
        case 'sg3':
        case 'sg4':
            $stufe = (int) substr($was, 2);
            $cfg['sg_stufe'] = $stufe;
            $cfg['sg_angefordert'] = 1;   // ein Knopfdruck ist eine Anforderung
            wp_config_write($cfg);
            list($ok, $grund, $getan) = wp_sg_durchsetzen($cfg);
            if (!$ok) {
                // wp_meld() macht aus dem Grund einen Satz. Ohne den Aufruf
                // stand hier der nackte Schluessel - bei der Vorschau drei
                // Zweige weiter unten war er von Anfang an dabei.
                return array(0, sprintf(wp_t('TEST.M_SG_FEHL'), $stufe, wp_e(wp_meld($grund))));
            }
            return array(1, sprintf(wp_t('TEST.M_SG_OK'), $stufe,
                wp_e(wp_t('SG.STUFE' . $stufe)), wp_e($getan)));

        case 'ww_ein':
        case 'ww_aus':
            if (!wp_ww_moeglich($cfg['hersteller'])) {
                $wpi = wp_hersteller_info($cfg['hersteller']);
                return array(0, sprintf(wp_t('TEST.M_WW_NICHT'), wp_e($wpi ? $wpi['name'] : '?')));
            }
            $ein = ($was === 'ww_ein');
            list($ok, $grund, $wastext) = wp_ww_boost($cfg, $ein);
            if (!$ok) {
                return array(0, sprintf(wp_t('TEST.M_WW_FEHL'),
                    wp_t($ein ? 'TEST.WW_EIN' : 'TEST.WW_AUS'), wp_e(wp_meld($grund))));
            }
            wp_log('Warmwasser-Zwangsladung ueber den Reiter Test ' . ($ein ? 'ein' : 'aus'));
            return array(1, sprintf(wp_t('TEST.M_WW_OK'),
                wp_t($ein ? 'TEST.WW_EIN' : 'TEST.WW_AUS'), wp_e($wastext)));

        case 'probe1':
        case 'probe2':
        case 'probe3':
        case 'probe4':
            /* Vorschau: was WUERDE dieser Zustand an dieser Anlage ausloesen?
             *
             * Es wird derselbe Weg gegangen wie im Ernstfall - wp_sg_anwenden()
             * baut die Beschreibung wie immer -, nur geben die acht
             * Schreibstellen "PROBE" zurueck, statt zu senden. Die Konfiguration
             * wird NICHT angefasst: sg_stufe und sg_angefordert bleiben, wie sie
             * sind, sonst waere die Vorschau selbst eine Anforderung.
             *
             * try/finally, damit der Schalter auch dann zurueckfaellt, wenn in
             * der Tiefe eine Ausnahme fliegt. Bliebe er stehen, wuerde der
             * naechste echte Schaltbefehl im selben Prozess still nichts tun -
             * ein Befehl, der genau dann nichts tut, wenn er gebraucht wird. */
            $stufe = (int) substr($was, 5);
            $ok = 0; $grund = 'AUSNAHME'; $getan = '';
            wp_probe(true);
            try {
                list($ok, $grund, $getan) = wp_sg_anwenden($cfg, $stufe, wp_stand());
            /* Throwable, nicht Exception: ein TypeError oder ein
             * ArgumentCountError ist ein Error und damit KEINE Exception. Der
             * waere hier vorbeigelaufen - der finally-Zweig haette den
             * Probeschalter zwar noch zurueckgesetzt, die Seite waere aber
             * mit einem Fatalen Fehler stehengeblieben. */
            } catch (Throwable $e) {
                $grund = $e->getMessage();
            } finally {
                /* IMMER zuruecksetzen. Bliebe der Schalter stehen, taete der
                 * naechste echte Schaltbefehl im selben Prozess still nichts -
                 * ein Befehl, der genau dann nichts tut, wenn er gebraucht
                 * wird, ist schlimmer als keiner. */
                wp_probe(false);
            }
            if (!$ok) {
                return array(0, sprintf(wp_t('TEST.M_PROBE_FEHL'), $stufe, wp_e(wp_meld($grund))));
            }
            $wpi = wp_hersteller_info($cfg['hersteller']);
            return array(1, sprintf(wp_t('TEST.M_PROBE_OK'), $stufe,
                wp_e(wp_t('SG.STUFE' . $stufe)), wp_e($wpi ? $wpi['name'] : '?'),
                wp_e($getan !== '' ? $getan : wp_t('TEST.PROBE_NICHTS')),
                wp_t(wp_sg_echt($cfg['hersteller']) ? 'TEST.PROBE_ECHT' : 'TEST.PROBE_NACHBILDUNG')));

        case 'token':
            $neu = wp_config();
            $neu['aktionstoken'] = wp_token();
            if (wp_config_write($neu)) {
                wp_log('Zugriffstoken neu erzeugt');
                return array(1, wp_t('TEST.M_TOKEN_OK'));
            }
            return array(0, wp_t('TEST.M_TOKEN_FEHL'));
    }
    return array(0, wp_t('TEST.M_UNBEKANNT'));
}
