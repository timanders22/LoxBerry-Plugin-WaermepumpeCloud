# LoxBerry-Plugin Wärmepumpe

Bindet moderne Wärmepumpen an den Miniserver an und übersetzt **SG-Ready-Zustände
aus Loxone** dorthin — über die **herstellereigene Cloud** oder, bei Bosch und
seinen Marken, über ein **Gateway im eigenen Netz**.

Gedacht für die verbreitete Lage, dass kein Modbus-TCP-Modul verbaut ist,
sondern nur das WLAN-Modul des Herstellers — und der Miniserver deshalb an der
Wärmepumpe vorbeiregelt.

> **Zum Namen:** der Ordner heißt weiterhin `WaermepumpeCloud`. Mit EMS-ESP ist
> das nicht mehr ganz wahr — ein Umbenennen bräche aber jede bestehende
> Installation (der Ordnername ist die Plugin-Kennung). Der Titel in der
> Plugin-Verwaltung nennt seit 0.9.4 alle fünf Wege.

| Hersteller | Schnittstelle | SG Ready | Was zu beachten ist |
|---|---|---|---|
| **myUplink** (Nibe) | offiziell, OAuth2 (`client_credentials`) | **echt** | Lesen frei, **Schreiben verlangt ein kostenpflichtiges myUplink-Abo** |
| **Daikin Onecta** | offiziell, OAuth2 (Autorisierungscode) | nachgebildet | **200 Aufrufe je Tag**, gleitendes Fenster |
| **MELCloud** (Mitsubishi) | inoffiziell, ContextKey | nachgebildet | **Mindesttakt 180 s** — häufiger sperrt das Konto für Stunden |
| **myVAILLANT** (Vaillant, Saunier Duval, Bulex, Glow-worm, DemirDöküm) | inoffiziell, OpenID Connect mit PKCE | nachgebildet | **Anmeldung einmalig im Browser:** die Anmeldeseite verlangt seit 2026 eine Bot-Prüfung (ALTCHA), die der Mensch selbst ankreuzt — siehe „Neu in 0.9.22" |
| **EMS-ESP** (Bosch, Buderus, Junkers, Nefit, Worcester, Sieger) | **lokal**, HTTP/JSON über ein Gateway am EMS-Bus | nachgebildet, echt mit zwei Relais | **Kein Konto, keine Ratenbegrenzung.** Braucht ein Gateway (z. B. BBQKees); Lesen geht ohne alles, Schreiben mit einem Zugriffsmerkmal |

### EMS-ESP im Besonderen

Der einzige Weg in diesem Plugin, der ohne fremden Dienst auskommt. Damit
fallen die drei Dinge weg, an denen die Cloud-Anbindungen hängen: Anmeldung,
Aufrufbudget und die Möglichkeit, dass der Hersteller die Schnittstelle
abschaltet.

Drei Dinge, die man vorher wissen sollte:

* **Eine Bosch-Wärmepumpe meldet sich als `boiler`**, nicht als `heatpump`.
  Unter `heatpump` läuft ein anderes Modul. Wer dort sucht, findet nichts.
* **SG Ready lässt sich über den Bus nicht setzen.** Die Klemmen 1 und 4 kann
  das Gateway nur *lesen* (`hpin1` … `hpin4` sind schreibgeschützt). Die
  Nachbildung schaltet stattdessen `boiler.heatingactivated` ab bzw. hebt
  `thermostat.hc<n>.seltemp` an. Wer die echten Klemmen fahren will, legt zwei
  GPIO des Gateways als *Digital out* an und führt sie über je ein Relais oder
  einen Optokoppler an die Eingänge — der Gateway-Hersteller weist dabei
  ausdrücklich darauf hin, dass die Platinen dafür nicht gebaut sind.
* **Die Arbeitszahl kommt aus zwei Gesamtzählern** (`nrgtotal` erzeugte Wärme,
  `metertotal` eingesetzter Strom, beide nur bei den neueren Modellen). Das
  Plugin schreibt stündlich einen Stand fort und rechnet über die Differenz —
  der Quotient der Gesamtstände wäre die Arbeitszahl seit Inbetriebnahme und
  im Februar so hoch wie im Juli.

Ein Knopf im Reiter *Test* fragt das Gateway, **was sich schreiben lässt**
(`/api/<gerät>/commands`). Das ist der Vorteil gegenüber den vier Wolken: die
Liste kommt vom Gerät und stimmt auch bei einem Modell, das dieses Plugin nie
gesehen hat.

### Ansagen über die gemeinsame Sprachausgabe (seit 0.9.27, ab Werk aus)

Bis zu drei Ereignisse sagt das Plugin auf Wunsch an – über den Loxone Music Server, MusicServer4Home, eine
eigene Adressvorlage, Alexa-NG oder Google-Lautsprecher (Chromecast 4 Lox NG): **die Herstellercloud
weist die Anmeldung ab** und **seit mehr als 30 Minuten (mindestens dem Dreifachen des Abruftakts)
kommen keine Werte** sowie – nur bei myVAILLANT – **die Wärmepumpe meldet eine Störung** (Liste der
Diagnosecodes nicht leer; angesagt wird die Anzahl). Jedes Ereignis einzeln abwählbar, angesagt wird nur
der Beginn, höchstens einmal je Ereignis und Stunde; ein einzelner misslungener Abruf löst nichts aus.
Adresse und Vorlage müssen im Heimnetz liegen; die Sprechtoken stehen in keiner Sicherung. Testansage und
Prüfzeile im Reiter Test; dort zeigt die Prüfadresse das Aktionstoken nur noch maskiert (Knopf „Adresse
kopieren“).

## Neu in 0.9.58

- **Kein falscher Ausfall nach dem Hochfahren:** War der LoxBerry eine Weile aus, meldete das Plugin nach zwei Fehlversuchen sofort, seit so und so vielen Minuten kämen keine Werte. Jetzt wartet es nach dem Hochfahren dieselbe Zeit ab wie im laufenden Betrieb (30 Minuten, mindestens das Dreifache des Abruftakts), so wie es der Healthcheck schon tat. Ein schon gemeldeter Ausfall wird nach einem Neustart nicht wiederholt.
- **Kein Ausfall bei offener Einrichtung:** Solange Angaben fehlen oder die Anmeldung bei Daikin Onecta noch aussteht, gibt es keine Ausfallmeldung. Nach dem Abschluss der Einrichtung beginnt die Frist neu, auch im Healthcheck. Kommt trotz vollständiger Angaben nie ein Wert, meldet das Plugin den Ausfall nach derselben Frist. Fehlt bei MELCloud nur die Gebäude-ID und kamen auch ohne sie schon Werte, bleibt ein Ausfall ein Ausfall.
- **Wechsel des Herstellers:** Nach dem Wechsel zählen Zeitpunkt und Fehlversuche des bisherigen Herstellers nicht mehr mit. Sobald das Plugin den neuen Hersteller zum ersten Mal abfragt, gelten die alten Werte nicht mehr; bis zum ersten gelungenen Abruf antwortet es „noch keine Daten“.
- **Ansagen und SignalBot:** Steht dieselbe Meldung mehrfach in der Warteliste, geht sie nur einmal hinaus. Was während einer laufenden Ansage dazukommt, geht gleich danach hinaus und bleibt nicht liegen. Tritt dieselbe Störung nach einer Entwarnung bald wieder ein und hält an, kommt die zweite Meldung, sobald die eingestellte Sperre („Dieselbe Meldung frühestens wieder nach“) vorbei ist; bisher blieb sie aus. Wird eine Meldung eingeschaltet, während die Störung schon besteht, kommt sie nach der üblichen Wartezeit einmal; bisher blieb sie aus. Wer die Ansage ausschaltet, während eine Meldung noch auf das Ende der Sperre wartet, bekommt sie über SignalBot, sofern das eingeschaltet ist. Ist der MQTT-Broker gerade nicht erreichbar, geht die Meldung an SignalBot hinaus, sobald er wieder da ist; bisher ging sie verloren.
- **Zurückgestellte Uhr:** Wurde die Uhr des LoxBerry zurückgestellt, fragte das Plugin die Wärmepumpe erst wieder ab, als die alte Uhrzeit erreicht war; ein Ausfall blieb so lange unbemerkt. Jetzt läuft der Abruf im eingestellten Takt weiter.
- **Volle Speicherkarte:** Lässt sich der Datenordner nicht beschreiben, kommen eine abgewiesene Anmeldung, eine Störung der Wärmepumpe und ein Ausfall des Abrufs jetzt trotzdem einmal als Ansage und Meldung. Bisher blieben sie in diesem Fall aus. Außerdem fragte das Plugin den Hersteller dann jede Minute ab statt im eingestellten Takt, sendete eine neu angeforderte SG-Ready-Stufe jede Minute erneut, und die Statuszeile für Loxone blieb auf dem alten Stand. Jetzt führt es den Stand so lange in einem Zwischenordner weiter, ohne Zugangsdaten und ohne die Rohantwort des Herstellers, und der Healthcheck warnt vor dem Datenordner.

## Neu in 0.9.57

- **Neu – Zustand im Healthcheck des LoxBerry:** Das Plugin meldet dem LoxBerry selbst, ob es arbeitet. Geprüft wird: ob alle Angaben für den gewählten Hersteller eingetragen sind, ob die Anmeldung noch gilt, wie alt der letzte gelungene Abruf ist und ob eine SG-Ready-Stufe länger steht als erlaubt. Zu sehen ist das in LoxBerry unter *Healthcheck*.
- Fehlt in der `general.json` die Angabe, ob das MQTT-Gateway von selbst startet (LoxBerry 3.0), gilt es jetzt wie bei LoxBerry selbst als eingeschaltet. Bisher meldete das Plugin dort zu Unrecht, das Gateway sei aus.
- Fehlen die Zugangsdaten oder sind sie beschädigt, kommen sie jetzt unverändert aus der Zweitschrift zurück – beim Öffnen der Seite oder spätestens nach einer Minute, nicht erst beim nächsten Abruf –, und der Healthcheck meldet, solange sie fehlen.
- Ist die Datei mit den Zugangsdaten beim Update leer oder beschädigt, bleibt die Zweitschrift erhalten und die Zugangsdaten kommen aus ihr zurück. Bisher überschrieb das Update die Zweitschrift mit der leeren oder beschädigten Datei.
- Wird eine abgebrochene Aktualisierung wiederholt, etwa nach einem Stromausfall, kommen Einstellungen und Daten auf den Stand davor zurück.
- Springt die Uhr des LoxBerry während einer Aktualisierung zurück, ruht der Hintergrundlauf trotzdem bis zu ihrem Ende. Bisher konnte er mitten in der Aktualisierung anlaufen.

## Neu in 0.9.56

- Zufallswerte für die Anmeldung kommen ausschließlich aus `random_bytes()`.
- **Berichtigt – ungültige Angaben zur Sprachausgabe:** Steht in der Konfigurationsdatei ein ungültiger Wert (etwa der Port 0 nach einer Bearbeitung von Hand), gilt die Ansage als ausgeschaltet. Bisher arbeitete das Plugin mit dem ungültigen Wert weiter. Der gelbe Kasten über den Reitern nennt das Feld und den Stand, der wirklich gilt.
- Das Entfernungsskript erkennt das LoxBerry-Verzeichnis nur noch an, wenn darin `config/system/general.json` liegt.
- **Neuer Reiter „Schaubild“:** Er zeigt Vorlauf, Warmwasserspeicher und Raum mit ihren Sollwerten, bei Daikin Onecta auch die noch freien Abrufe, dazu eine Zeitleiste der SG-Ready-Zustände und die Temperaturen bei jedem Wechsel. SG-Ready-Zustand und Warmwasser-Zwangsladung lassen sich dort erst schalten, wenn „Regler im Schaubild dürfen schalten“ angehakt ist (ab Werk aus); der Probelauf zeigt vorher, was gesendet würde, und darunter stehen die letzten 20 Befehle.
- Beschriftungen sind mit ihrem Eingabefeld verbunden: Ein Klick auf den Text setzt den Cursor in das Feld, und ein Vorleseprogramm nennt es.
- Kommt ein Eingabewert als Liste statt als Text, antwortet das Plugin mit „400“ und einer Erklärung statt mit einer PHP-Meldung.
- Reiter *Test*: Ist ein Eintrag der Sprachausgabe ungültig, nennt die Prüfzeile ihn samt Grund. Bisher stand dort nur, dass die Ansage aus ist.

## Neu in 0.9.55

- Gemeinsames Sprachmodul 1.5.1 (Beitrag von Liver64, AWM-Abfuhr PR #4): Ist das Plugin Sonos4Lox auf demselben LoxBerry installiert und sind dort Zonen eingerichtet, wird die Sonos-Zone (Sprachausgabe und weitere Ausgabeziele) aus einer Liste gewählt statt von Hand eingetippt. Ohne Sonos4Lox bleibt das Eingabefeld. Ein gespeicherter Zonenname, den Sonos4Lox nicht mehr kennt, bleibt erhalten und wählbar.
- Interne Verweise in Kommentaren vereinheitlicht; am Verhalten ändert sich nichts.

## Neu in 0.9.53

- **Themen-Präfix auf einem gemeinsamen Bereich (Entscheidung des Hausherrn 23.11.2026 „Nur gemeinsame Bereiche“):** Ein MQTT-Präfix, das einer der gemeinsamen Bereiche unter `haus/` ist oder darin beginnt (`haus/<bereich>` bzw. `haus/<bereich>/…` für abfahrt, abfuhr, alarm, ansage, anwesenheit, energie, fahrzeug, kalender, klima, pv, raumklima, sonne, speicher, strompreis, szene, tag, tuer, usv, wetter), weisen Speichern im Reiter *MQTT* und das Zurückspielen einer Sicherung jetzt mit Namen ab: Dort liefern die Plugins einander Zustände ohne eigenes Präfix. `haus` allein und andere Präfixe unter `haus/` (etwa `haus/fenster`) bleiben erlaubt; Groß und Klein zählen wie bei MQTT. Ist ein solches Präfix schon gespeichert, ändert sich am Betrieb nichts – das Plugin sendet weiter darunter, nennt es einmal im Protokoll, und der Reiter *Test* zeigt die Zeile „Liegt das Themen-Präfix außerhalb der gemeinsamen Bereiche unter haus/?“ rot. Liste und Texte kommen aus dem gemeinsamen Modul `haus_bereiche.php`.
- **Gespeicherte Einstellungen, die beim Laden nicht gelten (Entscheidung des Hausherrn 23./24.11.2026, Regeln/05 „Lade-Beanstandungen“):** Trägt die Datei `waermepumpe.json` einen ungültigen Wert (von Hand bearbeitet oder aus einer alten Fassung), arbeitet das Plugin weiter mit einem Wert in seinen Grenzen, sagt es aber jetzt: ein gelber Kasten über den Reitern nennt jedes Feld mit gespeichertem und verwendetem Wert, der Reiter *Test* zeigt die Zeile „Gelten die gespeicherten Einstellungen beim Laden so, wie sie gespeichert sind?“ rot, und das Protokoll nennt die Namen einmal je Änderung. Bis 0.9.52 geschah das still, und ein Aktionstoken außerhalb des Musters wurde beim Öffnen der Oberfläche durch ein neues ersetzt und samt aller bereinigten Werte in die Datei geschrieben (jede Adresse im Miniserver bekam danach 403). Jetzt bleibt die Datei, wie sie ist: Speichern behält bei einem genannten Feld, das Sie nicht ändern, den gespeicherten Wert; die angezeigten Werte übernimmt nur der Knopf „Angezeigte Werte übernehmen“ mit gesetztem Haken. Ein vorhandenes Aktionstoken wird nie mehr ersetzt (ein neues entsteht nur, wenn es fehlt), und der Abruf vervollständigt die Datei auch mit einem formwidrigen Token. Token und Zugangsdaten erscheinen in keiner Meldung mit ihrem Wert, das Protokoll nennt keinen Wert. Gemeinsames Sicherungsmodul 1.3.0.
- **Statusmeldungen an SignalBot (Auftrag des Hausherrn 23.11.2026):** Im Reiter *Einstellungen* steht unter den Sprachansagen der neue Block „Meldungen an SignalBot“, ab Werk aus. Eingeschaltet schickt das Plugin dieselben Anlässe, die es ansagen kann – je Anlass eigener Haken, auch ohne eingerichtete Ansage – als Nachricht über MQTT an das Plugin SignalBot (Thema `haus/meldung/<ordner>`, nie retained; SignalBot ab 0.9.44 mit „Meldungen unter haus/meldung annehmen“ und diesem Ordner unter „Meldungen anderer Plugins annehmen von“). Dieselbe Meldung frühestens wieder nach der eingestellten Sperre (Vorgabe 60 Minuten), „wieder da“ nur nach einer gemeldeten Störung, höchstens 10 Nachrichten je Stunde, darüber eine Sammelzeile; die Nachtruhe stellt SignalBot. Ein Text, der wie ein Zugangsdatum aussieht, geht nicht hinaus. Der Knopf „Testmeldung senden“ prüft den Weg mit Quittung, die Zeile darunter nennt die letzte. Gemeinsames Modul `meldung.php`, Texte im Abschnitt `[SIGNALMELDUNG]`.

## Neu in 0.9.52

- Gemeinsames Sprachmodul 1.5.0 (Entscheidung des Hausherrn 22.11.2026): Die Nachtruhe der Ansagen kann an Nicht-Schultagen (Samstag, Sonntag, Feiertage, Ferien) später enden. Neues Feld „Nachtruhe an Nicht-Schultagen bis“ bei „Wann gesprochen wird“, ab Werk leer: Dann gilt die Zeit, die im Plugin Ferien und Feiertage eingestellt ist (MQTT-Thema `haus/ansage/nachtruhe_frei_bis`); ohne sie endet die Nachtruhe wie an Schultagen. Ob heute ein Schultag ist, sagt `haus/kalender/heute/frei` (nur bei `haus/kalender/datum` = heute); ohne diese Aussage zählen nur Samstag und Sonntag. Dringende Ansagen übergehen die Nachtruhe wie bisher. Ohne Vorgabe und ohne eigene Zeit ändert sich nichts.
- Reiter Test: neue Zeile zum Ende der Nachtruhe an Nicht-Schultagen (Quelle der Zeit, Art des heutigen Tages).
- Nach einer Beanstandung zeigt das Formular auch das neue Feld mit dem eingegebenen Wert wieder an.

## Neu in 0.9.51

- Die Kopfzeile zeigt jetzt die installierte Fassung, einheitlich in allen Plugins.

## Neu in 0.9.50

- **Neu – Prüfzeile „Ist die Systemuhr synchron?“ (gemeinsames Uhrmodul):** Der Reiter „Test“ vergleicht die Systemuhr des LoxBerry mit der Kopfzeile Date der Antworten von der Hersteller-Cloud und meldet nur: Haken bis 30 s Abweichung, gelber Punkt darüber, ohne Messung „nicht feststellbar“. `timedatectl` steht nur als Hinweis dabei. Die letzte Abweichung liegt in `data/plugins/waermepumpe/uhr.json`; dafür liest das Plugin bei den Abrufe über curl die Kopfzeile Date mit, am Abruf selbst ändert sich nichts. Ob eine falsche Uhr die Anmeldung bricht, ist nicht gemessen. Gemessen auf dem Arbeitsrechner: Selbsttest des Moduls unter PHP 7.4, 8.4 und 8.5 und mit Python, Kreuzprobe PHP/Python, Syntax aller geänderten Dateien; die Messung gegen die echte Cloud und am Gerät ist nicht gemessen.

## Neu in 0.9.49

- **Behoben – Takt lief während des Updates:** Während einer Aktualisierung ruht jetzt der Minutentakt. Bis 0.9.48 lief er in der Lücke zwischen dem Löschen der alten Fassung und `postupgrade.sh` und legte `waermepumpe.json` mit Vorgabewerten und deren Zweitschrift neu an, dazu `befehle/` im Datenordner. Ist die Marke eine Stunde oder älter, liegt sie in der Zukunft oder enthält sie keine Unixzeit, gilt sie nicht, damit eine abgebrochene Aktualisierung den Takt nicht dauerhaft stilllegt. Alle Plugins dieser Reihe fragen die Marke mit demselben Block ab. Es wirkt schon beim Update auf diese Fassung, denn der Installer legt die Takte der neuen Fassung vor der Lücke an, und das `preupgrade.sh` der neuen Fassung legt die Marke an. Gemessen in einer Nachstellung des Update-Ablaufs auf dem Arbeitsrechner (WSL); am Gerät nicht gemessen.
- **Geändert – Befehlsbrücke 1.0.3:** Während einer Aktualisierung legen Wächter und Start der Befehlsbrücke nichts mehr an. Bis 1.0.2 entstanden in der Lücke `befehle/`, die Optionsdateien und die Sperrdatei, bevor die Marke den Start abwies. Gemessen in einer Nachstellung auf dem Arbeitsrechner (WSL); am Gerät nicht gemessen.
- **Gemeinsames Sprachmodul 1.4.4:** Das Modul bringt einen gemeinsamen Weg mit, die Einstellungen der Sprachausgabe in der Konfiguration zu prüfen: unbekannte Einträge verwerfen, jeden ungültigen Eintrag einzeln nennen und alles mit denselben Sätzen melden. Dieses Plugin ruft diesen Weg nicht auf; an seinem Verhalten ändert sich dadurch nichts. Gemessen auf dem Arbeitsrechner: Abschrift byte-gleich mit der Stammfassung 1.4.4, Abschnitt [ANSAGE] der Sprachdateien um die drei Sätze dieses Wegs ergänzt und gleich der Textdatei 1.4.4 (317 Schlüssel), Syntax unter PHP 7.4 und 8.4; am Gerät nicht gemessen.

## Neu in 0.9.48

- **Verhalten geändert – Einstellungen sichern und zurückspielen nach der gemeinsamen Vorlage:** Die Knöpfe im Reiter *Einstellungen* arbeiten jetzt mit demselben Sicherungsmodul (1.2.11) wie die übrigen Plugins dieser Reihe. Die Sicherung trägt weiter alle Einstellungen samt Aktionstoken und die Zugangsdaten der Herstellercloud (`geheim_…`), die Sprechtoken der Sprachausgabe nie. Für den Anwender ändert sich:
  - Die Sicherungsdatei trägt im Kopf das Kennzeichen des Plugins (`_plugin`, `LoxBerry-Plugin-WaermepumpeCloud`) und die Fassung (`_fassung`). Eine Datei eines anderen Plugins und eine Datei ohne Kennzeichen werden als Ganzes abgewiesen; es ändert sich dann nichts. Sicherungen dieses Plugins von 0.9.20 bis 0.9.47 tragen noch kein Kennzeichen; sie werden an ihrem Kopf `_hinweis` erkannt und weiter angenommen, und die Meldung sagt das. Sicherungen von 0.9.19 und früher hatten gar keinen Kopf; sie lassen sich von einer fremden Datei nicht sicher unterscheiden und werden seit dieser Fassung abgewiesen (bis 0.9.47 wurden sie angenommen, ohne Zugangsdaten).
  - Eine Einstellung, die diese Fassung nicht kennt, wird nicht übernommen und mit ihrem Namen gemeldet, nie mit ihrem Wert – oben in der Datei, im Block der Sprachausgabe und in den Ansage-Regeln. Die übrigen Einstellungen werden zurückgespielt. Bis 0.9.47 wies ein unbekannter Name die ganze Datei ab.
  - Steht in den geltenden Einstellungen ein Eintrag, den diese Fassung nicht kennt (etwa aus einer Bearbeitung von Hand), fällt er beim Zurückspielen weg, und die Meldung nennt seinen Namen. Bis 0.9.47 blieb er still stehen.
  - Ein leerer Wert in der Sicherung überschreibt keinen bestehenden; der bisherige Wert bleibt, und die Meldung nennt den Namen. Das gilt jetzt auch für die Zugangsdaten: bis 0.9.47 leerte ein leeres Feld `geheim_…` der Sicherung die geltende Angabe. Ein Aktionstoken in falscher Form (nicht leer) weist die Datei jetzt ab; bis 0.9.47 blieb dann still das geltende.
  - Einstellungen, die erst nach 0.9.20 dazukamen („Anhebung höchstens“, Sprachausgabe und ihre drei Anlässe, Ansage-Regeln), behalten ihren geltenden Wert, wenn sie in einer älteren Sicherung fehlen; die Meldung nennt sie. Die beiden Haken der Befehlsbrücke ergeben bei einer Sicherung vor 0.9.35 wie bisher „aus“, und die Meldung nennt sie. Ein einzelnes fehlendes Feld der Zugangsdaten behält ebenso seinen Wert. **Fehlt dagegen eine Einstellung, die jede Sicherung seit 0.9.20 trägt** (etwa Hersteller, Takt oder das Aktionstoken), wird die Datei abgewiesen und es ändert sich nichts. Bis 0.9.47 behielt jede fehlende Einstellung ihren bisherigen Wert.
  - Eine halb gültige Datei ändert weiterhin nichts, und alle Beanstandungen werden genannt.
  - Beim Speichern einer zurückgespielten Sicherung werden zuerst die Zugangsdaten (`geheim.json`) und danach die Einstellungen (`waermepumpe.json`) geschrieben; lassen sich die Einstellungen nicht schreiben, werden die Zugangsdaten auf den Stand davor zurückgeschrieben, sodass die Meldung „nichts gespeichert“ dann stimmt. Bis 0.9.47 kamen die Einstellungen zuerst, und scheiterten danach die Zugangsdaten, waren die Einstellungen schon geändert.
- **Einstellungen vervollständigt:** Die Regeln der Sprachansage (`ansage_regeln`) und der Vermerk, woher die Sprechtoken stammen (`ansage_token_herkunft`), gehören jetzt zu den Vorgaben des Plugins, wie bei Spotpreis-Octopus und Spotpreis-Tibber. Fehlen sie in `waermepumpe.json`, trägt der Minutentakt sie einmal leer ein und nennt sie im Protokoll; es gilt derselbe Wert wie bisher.
- **Verhalten geändert – Zurückspielen nur mit Haken:** Zwischen dem Feld für die Sicherungsdatei und dem Knopf „Einstellungen zurückspielen“ steht ein Haken „Ja, die geltenden Einstellungen durch die Sicherung ersetzen“, ab Werk aus. Ohne ihn wird die Datei nicht gelesen und nichts geändert, und die Meldung sagt es. Haken, Text und die Prüfung der hochgeladenen Datei (über das Formular gekommen, höchstens 256 KB) kommen aus dem gemeinsamen Sicherungsmodul und sind in allen Plugins dieser Reihe gleich.
- **Meldung nach dem Zurückspielen:** Die Zweitschriften beider Dateien neben dem Konfigordner (Einstellungen und Zugangsdaten) werden danach nachgemessen; weicht eine ab, sagt die Meldung es. Wie bisher sagt sie, dass der Minutentakt die Einstellungen beim nächsten Lauf liest; geänderte Zugangsdaten verwerfen die zwischengespeicherten Anmeldungen.
- **Knopf „Dokumentation“:** `plugin.cfg` nennt jetzt `WEBSITE=` mit diesem Repository; LoxBerry übernimmt die Adresse bei der Installation und zeigt sie in der Plugin-Verwaltung als Knopf.
- Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4, der über einen Webserver die echten Knöpfe drückt, und mit Sicherungen aller 33 Vorfassungen im Arbeitsordner (0.9.15 bis 0.9.47: 28 mit Kopf angenommen, 5 ohne Kopf abgewiesen); am Gerät nicht gemessen.
- **Sicherungsmodul 1.2.11:** Wandelt ein Plugin beim Zurückspielen eine Sicherung aus einer Textdatei um, sagt die Meldung das jetzt mit einem gemeinsamen Satz, und Mängel darin werden in allen Plugins mit denselben Bezeichnungen genannt. Dieses Plugin wandelt keine Textdateien um; an seinem Verhalten ändert sich dadurch nichts. Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4. Am Gerät nicht gemessen.

## Neu in 0.9.47

- **Konfiguration wird vervollständigt:** Fehlen in `waermepumpe.json` Einstellungen, die eine neuere Fassung mitbringt, trägt der Minutenlauf (`bin/wp_abruf.php`) sie jetzt einmal mit ihrer Vorgabe in die Datei ein; die Zweitschrift zieht mit. Das Protokoll nennt die ergänzten Namen in einer Zeile, nie die Werte. Bisher ergänzte das Plugin fehlende Einstellungen nur beim Lesen; in die Datei kamen sie erst beim nächsten Speichern im Formular. Die Vorgaben sind die Werte, die das Plugin bisher ohnehin angenommen hat; am Verhalten ändert sich nichts.
- Geschrieben werden die Werte, die in der Datei stehen, plus die fehlenden Vorgaben; Werte, die das Plugin beim Lesen nur begrenzt, bleiben so in der Datei, wie sie dort stehen. Unbekannte Schlüssel bleiben stehen, geschrieben wird nur, wenn etwas fehlt. Eine fehlende, leere oder beschädigte Datei und eine Datei ohne gültiges Aktionstoken werden nicht angefasst, ebenso wenig während einer Aktualisierung. Die Zugangsdaten bleiben in `geheim.json`. Gemessen ist das im Prüfstand unter PHP 7.4 und 8.4 auf dem Arbeitsrechner, an einer Datei in der Gestalt der Fassung 0.9.20 (sieben fehlende Einstellungen), nicht am Gerät.
- Leere Objekte (`{}`) in der Datei bleiben beim Vervollständigen erhalten, auch verschachtelte und solche unter unbekannten Schlüsseln; sie werden dabei nicht zu leeren Listen (`[]`).

## Neu in 0.9.46

- Gemeinsames Sprachmodul 1.4.3: Als LoxBerry-Wurzel aus `LBHOMEDIR` gilt für die Sprachausgabe nur noch ein Ordner mit `config/plugins`, `data/plugins` und `config/system/general.json`; bis 1.4.2 genügte `config/system`, und ein Prüfstand oder Rest mit diesem Ordner wurde wie ein LoxBerry gelesen. Auf einem LoxBerry ändert sich nichts.

## Neu in 0.9.45

- **EMS-ESP 3.8:** Der Abruf liest die Werte jetzt unter `/api/<gerät>/values`. Bis 0.9.44 las er `/info`; dort stehen ab EMS-ESP 3.8 ausgeschriebene Namen wie „outside temperature (outdoortemp)“, und am Thermostat fehlt der Zweig des Heizkreises, sodass kein Wert mehr ankam. Kennt eine ältere Firmware `/values` nicht (Antwort 404), liest das Plugin weiter `/info` und führt ausgeschriebene Namen auf den Kurznamen in Klammern zurück. Tragen zwei Namen denselben Kurznamen, behält der erste ihn, der zweite bleibt ausgeschrieben stehen. Dieser Rückfall ist an Firmware bis 3.7 nicht gemessen.
- **Nachfassen bei 429:** Weist das Gateway eine Abfrage mit 429 ab, weil kurz zuvor andere Abfragen kamen, fragt das Plugin nach je einer Sekunde bis zu zweimal erneut. Geschrieben wird dabei nichts doppelt; die Wiederholung gilt nur für lesende Abfragen.
- **Selbsttest:** Antwortet das Gateway unter `boiler` mit einem Fehler, nennt der Reiter *Test* jetzt den Grund, statt zu melden, unter `boiler` stehe nichts. Die Firmwarefassung wird auch bei EMS-ESP 3.8 angezeigt, wo sie unter `system` steht.
- Beitrag von Markus-Ende (PR #2).

## Neu in 0.9.44

- Gemeinsames Sprachmodul 1.4.2: Wird eine Ansage bewusst nicht gesprochen (gerade eben schon gesagt, gesperrt oder Ruhezeit), steht das im Protokoll jetzt so – und nicht mehr als Fehler.

## Neu in 0.9.43

- **Update:** Scheitert die Sicherung oder die Marke, bricht das Update ab und die bisherige Fassung bleibt.
- **Sprechtoken:** Ein von Hand eingetragenes Alexa- oder Google-Token wird nicht mehr vom Token des Nachbar-Plugins überschrieben.
- **Formular:** Tafel- und HomePod-Felder gehören jetzt zu den Feldern, die eine Beanstandung im Formular mitführt und markiert. Ein beanstandeter Tafel- oder HomePod-Name bleibt zur Korrektur im Feld stehen.

## Neu in 0.9.42

- Vor einem Download wird jeder offene Ausgabepuffer geleert: PHP-Warnungen oder Reste landen nicht mehr in der heruntergeladenen Datei.

## Neu in 0.9.41

* **Ansagen auch auf den offenen Dashboard-Tafeln, ab Werk an.** Mit Dashboard ab 0.9.40 und einer offenen Tafel kommt jede Ansage dieses Plugins auch dort an: Gong, Sprache und der Text groß. Ohne Dashboard oder ohne offene Tafel wird das Ziel ohne Fehler übergangen. Ausschalten: Reiter *Einstellungen*, Haken „Auch auf offenen Dashboard-Tafeln ansagen“; ein gespeichertes Aus bleibt. Es gelten dieselben Regeln wie für die Lautsprecher.
* **Gemeinsame Sprachausgabe 1.4.0.** Einstellungen und ein gespeichertes Aus bleiben, wie sie sind; am Gerät ist nichts einzurichten.

## Neu in 0.9.40

**Ab dieser Fassung sind die Sprachansagen ab Werk an, auch nach einem Update, wenn Sie die Ausgabeart nie gespeichert haben.** Eine gespeicherte Einstellung bleibt, wie sie ist, auch „aus“. **Ausschalten:** Reiter *Einstellungen*, Abschnitt Ansagen, Ausgabeart **„aus“** wählen und speichern; das bleibt auch nach jedem weiteren Update aus.

* **Was angesagt wird:** Anmeldung gescheitert, Ausfall und Störung der Anlage (Störung dringend, also auch nachts), jeder Anlass mit eigenem Haken.
* **Wohin:** ab Werk zugleich Loxone Music Server (braucht seine Adresse), Google-Lautsprecher über Chromecast4lox (braucht dort ein Standardgerät oder hier den Namen) und Amazon Echo über Alexa-NG. Ein Ziel, das nicht bereitsteht, wird ohne Fehler übergangen; der Reiter *Test* sagt, was ihm fehlt. Das Sprechtoken der beiden Plugins müssen Sie nicht abschreiben: Es wird übernommen, in der Konfiguration gespeichert und nachgezogen; ein von Hand eingetragenes bleibt.
* **Wann nicht:** Nachtruhe 22 bis 7 Uhr (einstellbar, wird nicht nachgeholt; Dringendes spricht trotzdem), dieselbe Ansage höchstens einmal in 30 Minuten (einstellbar) und solange Loxone das retained MQTT-Thema `haus/ansage/ruhe` auf 1 setzt (das gilt auch für Dringendes). Die Testansage im Reiter *Test* spricht immer.
* **Der Minutenlauf wartet nicht auf Lautsprecher:** Gesprochen wird in einem eigenen Vorgang.
* **Berichtigt:** Die Zeilen der Befehlsbrücke im Protokoll tragen das Wort „Befehlsbruecke“ nur noch einmal. Der Leser der Haus-Themen hat jetzt auch beim Lesen eines Pakets eine feste Frist.


## Neu in 0.9.39

Betriebsart Heizen und zwei myVAILLANT-Werte (Befund vom 01.11.2026 an einer aroTHERM plus mit myVAILLANT).

* **Neues Feld `BETRIEBSART`:** die Betriebsart Heizen der ersten Zone als Zahl – 0 = aus, 1 = manuell,
  2 = Zeitprogramm, −1 = keine Aussage. MQTT-Thema `waermepumpe/BETRIEBSART` (im Gateway
  `waermepumpe_BETRIEBSART`), HTTP `WP_BETRIEBSART`. Quelle bei myVAILLANT
  `configuration.zones.0.heating.operationModeHeating`; ein unbekannter Text ergibt −1, nichts wird geraten. Der Wert
  geht zurückbehalten (retained) hinaus wie die Sollwerte. Die übrigen Hersteller liefern das Feld nicht. Gemessen ist
  nur „Zeitprogramm“; „aus“ und „manuell“ sind die übrigen Werte der Schnittstelle.
* **`WWZWANG` bei myVAILLANT:** Warmwasser ohne Sonderfunktion (`REGULAR`) ergibt jetzt 0. Bis 0.9.38 stand der Wert
  bei Vaillant im Normalbetrieb immer auf −1.
* **`EIN` bei myVAILLANT:** kommt jetzt aus `state.system.systemOff`, umgekehrt gelesen (System nicht aus = 1). Bis
  0.9.38 hatte das Feld bei Vaillant keinen Pfad und stand auf −1. Für eigene Zuordnungen heißt die neue Pfadform
  `!pfad`: sie kehrt einen Ja/Nein-Wert um.
* **Einbindung:** Namenstabelle, Gateway-V2-Hakenliste und HTTP-Vorlage im Reiter *Einbindung in Loxone* sowie die
  Baustein-Liste der Seite „WaermepumpeCloud Werte“ (Zeile 46) nennen das neue Feld. Wer es nutzen will, legt einen
  Virtuellen Eingang `waermepumpe_BETRIEBSART` an und hakt ihn im Gateway V2 an. Bestehende Eingänge bleiben, wie sie
  sind.

## Neu in 0.9.38

Bilder der Einbindung erneuert: Die Bilder der Seiten „WaermepumpeCloud“ und „WaermepumpeCloud Werte“ zeigen die neu angeordneten Seiten. Sonst keine Änderung gegen 0.9.37.

## Neu in 0.9.37

Pflegefassung der Nachtwelle (29.10.2026): die gemeinsamen Module auf dem Hausstand. Werte, Themen und Befehle bleiben,
wie sie sind; neu sind mehrere Lautsprecher gleichzeitig für die Ansagen.

* **Befehlsbrücke 1.0.2** (bisher 1.0.0): die Vorlage der MQTT-Befehle hat Windows-Zeilenenden wie die Ausfuhren der
  Loxone Config; `stop` legt als root nichts mehr an, `befehle_start.log` wird gekappt, eine leere Uhr startet den
  Dienst nicht, der Befehlsordner ist nur für das Plugin lesbar (0700).
* **Gemeinsame Sprachausgabe 1.2.1** (bisher 1.1.2) und als Ausgabeart neu **Sonos4Lox** und **SonoX** (ab Werk nicht
  gewählt, ungemessen – kein Sonos im Haus). Das Formular zeigt Zone bzw. Raum, Lautstärke und (SonoX) Sprache; der
  Reiter Test prüft, ob das Plugin installiert ist und die Zone bzw. den Raum kennt. **SonoX schickt den Ansagetext an
  Google** (Sprachausgabe dort) und antwortet erst nach der Wiedergabe (bis 30 s).
* **Mehrere Lautsprecher gleichzeitig (Sprachmodul 1.2.1):** Unter der Ausgabeart (jetzt „Ziel 1“) nimmt die Tabelle
  *Weitere Ausgabeziele (gleichzeitig)* bis zu fünf weitere Ziele auf – etwa Google-Lautsprecher (Chromecast 4 Lox NG)
  in einem Raum und Amazon Echo (Alexa-NG) in einem anderen neben dem Loxone Music Server. Die Ansage geht an alle
  eingeschalteten Ziele zugleich (eine Ansage dauert so lange wie das langsamste Ziel, höchstens 10 s, mit Sonos 30 s);
  scheitert eines, sprechen die anderen. Protokoll und Reiter Test nennen jedes Ziel, im Reiter Test gibt es je Ziel
  eine Testansage. Die bestehende Einstellung ist unverändert Ziel 1; ohne weitere Ziele verhält sich alles wie in
  0.9.36. Antwort an Loxone, MQTT-Themen und Brückenbefehl `ansage` bleiben, wie sie sind.
* **Vor einem Zurückgehen** auf 0.9.36 oder älter die weiteren Ziele entfernen: ältere Fassungen kennen die Liste nicht
  und fielen beim Laden auf die Werkseinstellung der Sprachausgabe zurück.
* **Reiter Test:** *Testansage* spricht wie bisher an alle Ziele; die Knöpfe *Testansage an Ziel n* daneben sprechen
  den Testsatz nur an diesem Ziel.
* **Reiter Test, neue Zeile „Gateway V2: sind alle Datenpunkte der Hakenliste angehakt?“** Unter MQTT-Gateway V2
  liest das Plugin `config/system/subscriptions.json` und nennt jeden Datenpunkt der Hakenliste, der dort nicht
  angehakt ist, und jeden, bei dem „Noncached“ nicht stimmt. Unter Gateway V1 und bei ausgeschalteter
  MQTT-Veröffentlichung heißt die Zeile „trifft nicht zu“.
* **Hakenliste mit Spalte „Noncached“:** `status/ok` und `status/befehle` brauchen „Noncached“ – sonst reicht Gateway V2 einen gleichbleibenden
  Wert nach einem Neustart des Miniservers nicht neu weiter. Wer schon angehakt hat, setzt dort den Haken nach.

## Neu in 0.9.36

* **HTTP-Vorlage:** KOMPRESSOR, WWZWANG und EIN sind jetzt Analogeingänge mit MinVal −1, denn ein Digitaleingang liest −1 (keine Aussage) als 1. Bestehende Anlagen mit der alten Vorlage behalten ihre Digitaleingänge, bis die Vorlage neu importiert wird.

## Neu in 0.9.35

Werte und Befehle über MQTT – der Weg des [LoxBerry-Plugins Musterprojekts](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt).
Der Weg über HTTP (Vorlagen, Wortzeichen, Endpunkt) wirkt weiter.

* **SG Ready und Warmwasser über MQTT (Befehlsbrücke):** `waermepumpe/befehl/sgready` (1, 2, 3 oder 4) und
  `waermepumpe/befehl/ww_boost` (1 = ein, 0 = aus). Sie wirken nur mit zwei Haken im Reiter **MQTT**:
  „Befehle über MQTT annehmen“ und „Wärmepumpe über MQTT steuern“ – beide ab Werk aus; für SG Ready gilt
  daneben weiter „SG Ready aus Loxone annehmen“. Geprüft und ausgeführt wird wie über den Endpunkt: eine Stufe,
  die schon gilt, geht nicht noch einmal in die Cloud, derselbe Warmwasser-Wert binnen 60 s ebenso nicht, ein
  gescheiterter Befehl nur nach der Wiederholregel. Bei Nibe lehnt die Brücke `ww_boost` mit
  `NICHT_UNTERSTUETZT` ab. Quittung auf `…/befehl/<name>/quittung`, Lebenszeichen `waermepumpe/status/befehle`.
  Neuer Knopf „Vorlage MQTT-Befehle“.
* **Neues Lebenszeichen `status/ok`** in jedem Cron-Lauf (1 = letzter Abruf gelungen und jünger als dreimal der
  Abruftakt). Damit kommt „keine frischen Werte“ auch bei leerem Tagesbudget oder hängendem Abruf über MQTT an.
* **−999 bzw. −1 statt nichts – auch in der HTTP-Statuszeile:** Felder, die der Hersteller nicht liefert,
  senden −999 (Temperaturen und Spreizung) bzw. −1 (alle übrigen), STUFE −1 statt „-“, solange noch kein
  Zustand gesetzt ist; ebenso verschwundene Zustände und unbekannte Texte. BUDGET behält −1 = „kein
  Tagesbudget“. **Wer in einer bestehenden HTTP-Anlage auf „= 0“ prüft, sieht künftig −999 bzw. −1.**
  Die HTTP-Vorlage nimmt die Fehlwerte an (MinVal −999 bzw. −1); KOMPRESSOR, WWZWANG und EIN legt sie seit
  0.9.36 als Analogeingänge an (siehe dort).
* **Reiter Einbindung in Loxone:** MQTT zuerst – Gateway V1/V2 mit Hakenliste (26 Datenpunkte), Namenstabelle
  mit Kopierknopf statt Werte-Vorlage, Befehle, Ausfallerkennung am Lebenszeichen `status/zaehler` (Tmc 300 s);
  die drei Musterseiten mit Virtuellen Eingängen und den Befehlen am Ausgang „LoxBerry MQTT-Gateway“, Sperre und
  Normalbetrieb werden alle 15 min aufgefrischt. Der Weg über HTTP steht zugeklappt darunter.
* Deinstallation: tut nichts, wenn LoxBerry sie für ein anderes Plugin aufruft (dessen Name ein Anfang von
  „waermepumpe“ ist); sie hält zuerst die Befehlsbrücke an und entfernt deren Optionsdateien.
* Geprüft unter PHP 7.4, 8.4 und 8.5 mit Attrappen, nicht am Gerät.

## Neu in 0.9.34

Textnachzug zum Musterprojekt, Reiter **Einbindung in Loxone**, Seite „WaermepumpeCloud“: Spotpreis aWATTar liefert die
Werte jetzt über MQTT. Nr. 31 ist deshalb ein Virtueller Eingang `spot_awattar_rank` (bisher Virtueller HTTP-Eingang-Befehl
`SPOT_RANK` aus der Vorlage „Spotpreis aWATTar“): Virtuellen Eingang mit dem Namen aus der Namenstabelle im Reiter ‚Einbindung in Loxone‘ des Plugins Spotpreis aWATTar (ab 1.2.38) anlegen.
Kasten, Hinweise und Bild der Seite sind nachgezogen. Das Plugin selbst und seine Vorlagen sind unverändert.

## Neu in 0.9.33

Hinweis zur Analogwertvalidierung berichtigt.

## Neu in 0.9.32

Einbindung in Loxone: Eingang En der Analogwertvalidierung nicht negieren (Hinweis und Bild); ohne diese
Korrektur löste die Ausfallmeldung nie aus. Wer die Seite schon gebaut hat: Haken bei ‚En‘ entfernen.

## Neu in 0.9.31

Vollausstattung aus dem [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt): Der Reiter „Einbindung in
Loxone“ zeigt drei Baustein-Listen mit drei Bildern und je einer Schritt-für-Schritt-Anleitung –
„SG Ready, Sperre und Energiemanager“ (40 Zeilen), „Ausfallmeldung“ (3 Zeilen, Nr. 3, 4 und 43) und
„Werte und Hinweise“ (45 Zeilen) statt bisher einer Liste mit 11 Zeilen.

* **Seite „WaermepumpeCloud“:** Sperre durch den Netzbetreiber oder von Hand (höchstens 2 h), Anlauf bei
  PV-Überschuss über den Energiemanager oder von Hand, Einschaltempfehlung bei günstigem Strom
  (`SPOT_RANK` aus dem Plugin Spotpreis aWATTar), Warmwasser-Zwangsladung (`WP_WW_BOOST`, nicht bei
  Nibe), Auffrischung alle 15 Minuten und ein Status, der den angeforderten neben dem gemeldeten Zustand
  zeigt. Die bisherigen Zeilen 1–11 bleiben; fünf davon hängen jetzt anders (Energiemanager #5, Anlauf
  #6, `WP_SGREADY_4` #7, Sperre #8, Normalbetrieb #10).
* **Seite „WaermepumpeCloud Werte“:** die übrigen 24 Eingänge der Vorlage mit fünf Status, der Meldung
  „LoxBerry antwortet nicht“, einem Betriebshinweis (Takten, Spreizung) und der Meldung „Arbeitszahl
  niedrig“. Die Liste nennt zwei offene Punkte: Bei Daikin liest das Plugin für den Rücklauf bisher
  denselben Wert wie für den Vorlauf (Spreizung dort immer 0), und bei myVAILLANT ist die Einheit von
  `WP_STROM`/`WP_WAERME` noch nicht am Gerät geprüft (möglicherweise Wh statt kWh). Das Verhalten ist
  unverändert.
* **Vorlagen:** Der Kommentar im Kopf beider Vorlagen kommt jetzt aus der Sprachdatei (englische
  Oberfläche: englischer Kommentar). Die Titel der Vorlagen und Befehle bleiben fest – an den Namen in
  Loxone ändert sich nichts.
* Kein anderes Verhalten geändert. Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 0.9.30

Reiter „Einbindung in Loxone“ zeigt ein Bild der Bausteine aus dem gemeinsamen Musterprojekt und
verlinkt die Projektdatei; die Baustein-Liste ist die dort in Loxone Config gebaute.

* Unter der Baustein-Liste steht das Bild der Seite „WaermepumpeCloud“ aus dem
  [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt); das Bild liegt im Plugin,
  nachgeladen wird nichts. Config kürzt lange Bausteinnamen, die vollen Namen stehen in der Tabelle.
* **Baustein-Liste neu (11 statt 9 Zeilen):** eine Zeile = ein Baustein, nur die Hauptvariante, so
  wie im Musterprojekt gebaut und verbunden. Die Ausfallmeldung ist ein Schwellwertschalter auf
  `WP_ALTER` (#3, Ein 900 / Aus 600 s) mit der Benachrichtigung dahinter (#4). Der Anlauf (#6) hängt
  am Ausgang OL1 des Energiemanagers (#5; in Config „L1“). Die drei SG-Ready-Ausgänge stehen jetzt
  als eigene Zeilen da: `WP_SGREADY_4` (#7), `WP_SGREADY_1` hinter dem Monoflop (#8, #9) und
  `WP_SGREADY_2` hinter dem UND „WP Normalbetrieb“ (#10, #11).
* Neue Hinweise unter der Tabelle: Gpwr, Ppwr, Spwr und Soc kommen aus der eigenen Energiemessung
  (z. B. EVCC), den Auslöser der Sperre wählt der Anwender, OL1 heißt in Config L1. Die übrigen
  Hinweise nennen die neuen Nummern.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 0.9.29

Baustein-Liste in der Schreibweise des Leitungswerkzeugs, gemeinsame Sprachausgabe 1.1.2.

* **Baustein-Liste (Reiter Einbindung in Loxone):** Die Spalte „Eingänge verbinden mit“ nennt die
  Quellen in fester Form: am Statusbaustein `V1 = Ausgang von WP_STUFE (#1)`, am Anlauf
  `I1 = Ausgang IL von #5`, am Normalbetrieb `I1 = #6 (negiert), I2 = #8 (negiert)`. Das ODER vor der
  Benachrichtigung (#4) und das UND vor WP_SGREADY_2 (#9) stehen jetzt im Typ („ODER → Benachrichtigung“,
  „UND → Virtueller Ausgang WP_SGREADY_2“) – beide standen schon im Text. Was aus der eigenen Anlage
  kommt (Zähler am Energiemanager, PV-Überschuss-Schwelle, weitere Meldungen), bleibt in Worten.
  Gleiche Bausteine, gleiche Verbindungen.
* **Sprachausgabe 1.1.2:** gemeinsames Modul und Abschnitt [ANSAGE] mit 157 Sätzen. Den Satz zu einem
  unbekannten Eintrag im Block der Sprachausgabe bringt jetzt das Modul mit; die eigene Umlenkung ist
  gestrichen (gleicher Wortlaut). Dazu aus dem Modul: Zeichenzahl bei kaputtem UTF-8 in Zeichen, die
  Meldung „Port abgewiesen“ nennt das Feld nicht mehr doppelt.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 0.9.28

Kopf wie alle Hausplugins: Statusübersicht über den Reitern, Zusammenfassung oben im ersten Reiter.

* **Statusübersicht über den Reitern** als Tabelle: Dienst (ohne – Abruf per Cron, mit Takt), Hersteller,
  Alter der Daten, SG-Ready-Zustand und, wo es eines gibt, das Tagesbudget. Die vier Werte standen bisher
  als Kacheln oben im Reiter Einstellungen; dort sind sie entfallen.
* **Zusammenfassung** des Plugins in einem grünen Kasten oben im Reiter Einstellungen.
* Nur Oberfläche; gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Stand der Messungen

Anmeldung am echten myVAILLANT-Konto an einer aroTHERM plus getestet, Abruf und SG Ready an der Anlage ungemessen.

## Neu in 0.9.27

Ansagen über die gemeinsame Sprachausgabe (Modul 1.1.1), ab Werk aus (Entscheidung 36/40); Störungsansage bei
myVAILLANT (WP-Ansage-1, Entscheidung 02.10.); Prüfadresse im Reiter Test maskiert (WP-k1).
Gemessen unter PHP 7.4 und 8.5 gegen Attrappen (Music Server, Alexa-NG, Herstellerdienste, EMS-ESP); nicht am Gerät,
nicht an einem echten Lautsprecher, nicht an einer echten Herstellercloud. Die Diagnosecode-Adresse ist am Konto des
Hausherrn gemessen (200, leere Liste); einen echten Eintrag gab es noch nicht.

* **Neu: Ansagen bei bis zu drei Ereignissen (ab Werk aus).** Reiter Einstellungen, Abschnitt „Ansagen“: Loxone
  Music Server, MusicServer4Home, eine eigene Adressvorlage, Alexa-NG oder Google-Lautsprecher (Chromecast 4 Lox NG).
  Angesagt wird, wenn die Herstellercloud die Anmeldung abweist (abgelaufen oder Zugangsdaten abgelehnt), wenn seit
  mehr als 30 Minuten (mindestens dem Dreifachen des Abruftakts) keine Werte kommen und mindestens zwei Abrufe in Folge
  scheiterten, und – nur bei myVAILLANT – wenn die Wärmepumpe eine Störung meldet. Jedes Ereignis lässt sich einzeln
  abwählen.
* **Störung (myVAILLANT):** Nach jedem gelungenen Abruf fragt das Plugin die Liste der Diagnosecodes ab – nur mit
  gewählter Ausgabeart und gesetztem Haken, sonst geht keine zusätzliche Anfrage hinaus. Angesagt wird die Anzahl,
  sobald die Liste nicht mehr leer ist („myVAILLANT meldet eine Störung“). Die übrigen Hersteller liefern dem Plugin
  keinen Fehlercode.
* Angesagt wird nur der Beginn eines Ereignisses, höchstens einmal je Ereignis und Stunde; ein einzelner
  misslungener Abruf und ein Netzfehler beim Anmelden lösen nichts aus. Der Satz kommt aus der Sprachdatei
  (deutsch/englisch).
* Adresse des Music Servers und Adressvorlage müssen im Heimnetz liegen – eine andere Adresse wird beim Speichern
  abgewiesen und vor jedem Senden erneut geprüft. Lautstärke 0 und Zonen wie `1,2,` oder `2~0` werden abgewiesen.
* Testansage per Knopf im Reiter Test; die Zeile „Ansagen“ zeigt Ausgabeart, gewählte Ereignisse, die letzte Ansage
  und bei myVAILLANT die zuletzt gelesene Zahl der Diagnosecodes.
* **Reiter Test:** Die Prüfadresse des Endpunkts zeigt das Aktionstoken nur noch maskiert; die ganze Adresse kopiert
  der Knopf „Adresse kopieren“. Der Reiter „Einbindung in Loxone“ zeigt sie weiter vollständig zum Abschreiben.
* Die Sprechtoken für Alexa-NG und Chromecast 4 Lox NG stehen nie in der Seite, im Protokoll oder in einer
  Sicherung; eine Sicherungsdatei, die eines trägt, wird abgewiesen, das gespeicherte bleibt.
* Statuszeile, MQTT und Protokoll des Abrufs bleiben unverändert; die Ansage läuft im Minutentakt danach.
* Einbindung in Loxone: kein neuer Baustein nötig (Satz unter der Baustein-Liste).

**In Loxone:** nichts zu tun; wer die Ansagen will, wählt im Reiter Einstellungen eine Ausgabeart.

## Neu in 0.9.26

Durchgang mit vier Prüfern (Befunde: `Pruefung-Durchgang-2026-09-29/WaermepumpeCloud_BEFUNDE_UND_VERBESSERUNGEN.md`, Entscheidungen 1, 4, 5, 8, 16, 19, 26 und 31).
Gemessen mit Attrappen für die Herstellerdienste, Broker und Gateway unter PHP 7.4, 8.3 und 8.5 sowie im Installer-Prüfstand. Anmeldung am echten myVAILLANT-Konto an einer aroTHERM plus getestet, Abruf und SG Ready an der Anlage ungemessen.

* **SG Ready:**
  * Der Rückfall aus der Sperre gelingt auch ohne gemerkten Grundsollwert (Stufe 2 schaltet dann nur ein). Bisher blieb die Heizung bei MELCloud unbegrenzt aus.
  * **Neu: Höchstdauer auch für die Anhebung** (Stufe 3/4, einstellbar, ab Werk wie die Sperre).
  * `STUFE` meldet die wirklich gesetzte Stufe: `-` vor dem ersten Schalten, nach Ablauf der myVAILLANT-Schnellabweichung 2.
  * Gescheiterte Schaltbefehle werden höchstens im Abruftakt wiederholt, bei Daikin nur aus der Schreibreserve.
  * Gleicher Wert binnen 60 s → `UNVERAENDERT=1`, es wird nichts geschrieben.
* **Ehrliche Werte:**
  * `OK=0` ab dem Dreifachen des Abruftakts; `ALTER -1` vor dem ersten Abruf.
  * Ein Feld, das ein Abruf nicht mehr liefert, steht als `-`.
  * `EIN`, `KOMPRESSOR` und `WWZWANG` kommen als 1/0.
* **Anmeldung:**
  * Browser-Anmeldung und Code-Einlösung melden Erfolg nur, wenn das Merkmal gespeichert ist.
  * Ein abgelaufenes Merkmal wird nie benutzt.
  * Der Anmeldezeitpunkt übersteht ein Update.
* **Speichern:**
  * Bei einer Beanstandung wird nichts gespeichert; die Eingaben kommen markiert zurück; nichts wird still gekappt.
  * Leerer Grundsollwert = das Plugin merkt ihn sich selbst.
  * Zurückspielen prüft jeden Wert, ein leeres Token behält das geltende; „Einstellungen sichern“ warnt.
  * Der Reiter Test zeigt von Geheimnissen nur die Länge.
* **Installer:**
  * Eine Neuinstallation legt Reste nach `.alt`, statt alte Zugangsdaten einzuspielen.
  * Die Deinstallation wartet auf einen laufenden Abruf.
  * postinstall prüft curl.
* **MQTT:**
  * Präfixwechsel, „MQTT aus“ und Deinstallation räumen die zurückbehaltenen Themen ab.
  * Neue Lebenszeichen `status/ts` und `status/zaehler`.
* Die README sagte bisher, das Plugin sei ohne Wärmepumpe entstanden; das war falsch und ist berichtigt.
* **In Loxone:** Die Ausfallerkennung auf `OK` prüfen. Wer `STUFE` auswertet: vor dem ersten Schalten steht jetzt `-`.

## Neu in 0.9.25

Sammelnachzug vom 30.09.2026, sonst keine Änderung: `curl_close()` wird nur
noch unter PHP 7 aufgerufen. Ab PHP 8.0 wirkt der Aufruf nicht mehr, und
PHP 8.5 meldet ihn zur Laufzeit als veraltet. Bei eingeschalteter
Fehleranzeige konnte diese Meldung vor einer Antwort an Loxone landen. Am
LoxBerry mit PHP 7.4 ändert sich nichts.

## Neu in 0.9.24

Die Rückfrage beim Broker, ob ein früher zurückbehaltener Wert (`OK`, `STOERUNG`,
`COP`, `STROM`, `WAERME`) noch dasteht, liest jetzt die Antwort auf das Abonnement
(SUBACK). Lehnt der Broker das Lesen ab (Rückgabe 0x80, etwa durch eine
Zugriffsregel) oder antwortet er nicht zu jedem Thema, gilt er als „nicht zu
fragen“: kein Merker „vom Broker bestätigt“, der Altwert wird weiter unmittelbar
vor dem gültigen Wert gelöscht, das Protokoll sagt es, und die Deinstallation meldet
nicht mehr „der Broker bestaetigt“, sondern dass sie nicht nachlesen konnte. Bis
0.9.23 galt eine Ablehnung als „nichts belegt“ (gemessen in WSL,
`Pruefung-WaermepumpeCloud-0.9.24`, Fälle S3, S4, S7, S9, S11).

## Neu in 0.9.23

**MQTT: was das Plugin über sich selbst sagt, wird nicht mehr
zurückbehalten.** `OK` (hat der letzte Abruf Werte gebracht?) und `STOERUNG`
(fehlgeschlagene Abrufe in Folge) stellt das Plugin aus seinem eigenen Abruf
fest, nicht die Wärmepumpe. Gingen sie retained hinaus, stand nach einem
Absturz des Plugins und einem Neustart von Broker oder Gateway für immer
„OK=1, 0 Störungen" in Loxone. Ebenso gehen `COP`, `STROM` und `WAERME` jetzt
ohne Retain hinaus: sie gelten für die letzten Tage **bis jetzt**, und ein
zurückbehaltener Wert beschreibt schon am nächsten Tag einen anderen Zeitraum.
Zurückbehalten bleiben die Zustände und Sollwerte der Anlage (`STUFE`,
`SOLL`, `VLSOLL`, `WWSOLL`, `HEIZKURVE`, `KOMPRESSOR`, `WWZWANG`, `EIN`); die
Spalte im Reiter *MQTT* zeigt es je Thema. Eine Störung, die die Wärmepumpe
selbst meldet, liest dieses Plugin nicht aus — deshalb gibt es kein
Gerätethema, das daneben retained stehen müsste.

Die Altwerte aus 0.9.20 bis 0.9.22 räumt das Plugin einmal ab: es fragt den
Broker der Anlage (Anmeldedaten aus der `general.json`, nur lesend), ob unter
`<Präfix>/OK` usw. noch ein zurückbehaltener Wert steht, schickt in dem Fall
eine leere `retain`-Nutzlast unmittelbar vor dem gültigen Wert und merkt sich
ein Thema erst dann als erledigt, wenn der Broker es bestätigt. **Grenze:**
gesendet wird weiterhin über den UDP-Eingang des MQTT-Gateways, und der
verwirft unter Last Datagramme. Ist der Broker nicht zu fragen (andere
Anmeldung, kein Broker am Ort), wird bei jedem Senden erneut abgeräumt — ein
Merker entsteht dann nie.

**Bei einem Fehlschlag geht über MQTT nur noch das Signal hinaus** (`OK`,
`STOERUNG`, `ALTER`, `BUDGET`, `STUFE`). Bis 0.9.22 schickte jeder
fehlgeschlagene Abruf auch die Messwerte des letzten Erfolgs noch einmal —
ohne Retain, also als frische Messung. Ein virtueller Eingang in Loxone fiel
damit nie auf seinen Fehlwert zurück, obwohl seit Stunden nichts gemessen war.
Die Statuszeile des HTTP-Endpunkts ist unverändert; dort steht `ALTER` in
derselben Zeile.

**Die Deinstallation räumt den Broker ab.** Alle Themen, die das Plugin je
retained gesendet hat, bekommen unter dem eingestellten Präfix eine leere
`retain`-Nutzlast; danach wird beim Broker nachgelesen, höchstens drei
Runden. Was dann noch steht, nennt das Deinstallationsprotokoll.

**Wurzel und Archiv.** Die LoxBerry-Wurzel ist nur noch ein Verzeichnis mit
`config/plugins`, `data/plugins` **und** `config/system/general.json` (oder
ein gesetztes `LBHOMEDIR` mit den beiden Ordnern). Ohne Wurzel bildet das
Plugin keine Pfade mehr ab der Laufwerkswurzel (`/config/plugins/…`,
`/templates/…`, `/config/system/general.json`). Ein ausgepacktes Archiv
arbeitet nur noch im eigenen Ordner, auch wenn es unter einer Anlage liegt
oder `LBHOMEDIR` gesetzt ist — es sei denn, `LBHOMEDIR` **und** `LBPPLUGINDIR`
sind ausdrücklich gesetzt. `bin/wp_abruf.php` aus einem Archiv ruft nichts ab,
schaltet nichts und sendet nichts. Die Bibliothek sucht der Abrufdienst und
der Endpunkt nach ihrem eigenen Ablageort statt über eine Kandidatenliste. Der
Zwischenspeicher auf der Ramdisk heißt jetzt wie der Pluginordner — eine
Zweitinstallation teilt sich die Zugriffsmerkmale der Herstellercloud nicht
mehr mit der ersten. Die Hakenskripte und `uninstall` suchen die Wurzel nach
derselben Regel und brechen ohne sie ab, statt zu handeln.

**Update.** `postinstall.sh` zeigt die Erstanleitung nur noch, wenn wirklich
kein Hersteller eingetragen ist und auch die Update-Sicherung keinen trägt;
nach einem Upgrade kündigt es die Rückholung an. `postupgrade.sh` spielt nach
**Inhalt** zurück (lesbare Datei mit Hersteller bzw. mit Zugangsdaten), nicht
nach Form: eine abgeschnittene `waermepumpe.json` und eine Konfiguration, die
der Minutentakt in der Lücke des Updates ohne Zweitschrift neu angelegt hat,
werden jetzt ersetzt (der verdrängte Stand bleibt als
`<datei>.verdraengt.<zeit>` daneben); ein in der Lücke erneuertes
Erneuerungsmerkmal in `geheim.json` bleibt. Der Rückfallweg der Sicherung wird
nur gelöscht, wenn die Rückholung gelang, und die Schlusszeile sagt, was
nachgelesen wurde.

**Daikin-Tagesbudget übersteht das Update.** Die Liste der verbrauchten
Aufrufe (`budget_*.json`) lag im Datenordner, den LoxBerry bei jedem Upgrade
leert — danach zählte das Budget wieder bei null, obwohl die Aufrufe des Tages
beim Hersteller verbraucht waren. Sie liegt jetzt neben dem Datenordner
(`data/plugins/<ordner>.bestand/`); eine Liste am alten Ort wird einmal
hinübergezogen, und die Deinstallation räumt den Ordner mit ab.

**Protokoll.** Sechs gebremste Meldungen trugen einen festen Einmal-Schlüssel
bei wechselndem Grund (`mu_token`, `oc_token`, `ml_login`, `va_homes`,
`abo_fehler`, `mqtt_tot`); ein neuer Grund blieb bis zu einer Stunde
unsichtbar. Der Schlüssel trägt jetzt den Grund.

Gemessen in WSL (`Pruefung-WaermepumpeCloud-0.9.23`, 59 Fälle, an 0.9.22
gemessen 39 rot, nachher 0 rot; jede Korrektur einzeln zurückgebaut), nicht
am Gerät.

## Neu in 0.9.22

**myVAILLANT: Anmeldung einmalig im Browser.** Seit 2026 trägt die
Anmeldeseite von Vaillant eine Bot-Prüfung (ALTCHA) — ein Kontrollkästchen,
das ausdrücklich angeklickt werden muss (`type="checkbox"`, `auto="off"`).
Das Plugin kreuzt es nicht an und rechnet die Aufgabe dahinter nicht aus.
Stattdessen meldet **Sie** sich einmal im eigenen Browser an; das Plugin
tauscht danach nur den Code gegen die Merkmale und erneuert sie selbst über
den Token-Endpunkt, der keine Bot-Prüfung verlangt. E-Mail und Passwort
braucht dieser Weg nicht.

So geht es (Reiter *Einstellungen*, Abschnitt *Anmeldung im Browser*):

1. *Anmeldeadresse erzeugen* — sie gilt 30 Minuten.
2. **Vor** dem Anmelden im Browser die Entwicklerwerkzeuge öffnen (`F12`),
   Reiter *Netzwerk*, *Log beibehalten* ankreuzen.
3. Die Adresse öffnen, anmelden, die Bot-Prüfung ankreuzen. Danach passiert
   scheinbar nichts.
4. In der Netzwerkliste die Zeile `authenticate` anklicken und unter
   *Antwort-Header* den Wert von `location` kopieren (beginnt mit
   `enduservaillant.page.link://login`).
5. Einfügen und **sofort** einlösen — der Code gilt nur etwa eine Minute.

**Warum der Umweg über die Entwicklerwerkzeuge.** Gemessen am 17.09.2026
ohne Zugangsdaten: der Anmeldedienst nimmt für diese App **nur** die
App-Adresse `enduservaillant.page.link://login` als Ziel; `http://localhost`,
eine https-Adresse und `oob` lehnt er mit HTTP 400 ab. Ein Browser kann diese
App-Adresse nicht öffnen. Mit einer Attrappe in Chromium gemessen: nach der
Umleitung bleiben Adresszeile und Konsole leer — sichtbar ist das Ziel nur in
der Netzwerkliste.

**Wie lange trägt die Anmeldung?** Das ist gegen ein echtes Konto noch nicht
gemessen. Der Reiter *Test* zeigt es ab der ersten Anmeldung in einer eigenen
Zeile („gültig bis …, angemeldet …, Art …"); gelesen werden dafür nur Ablauf
und Art aus dem Merkmal, nie das Merkmal selbst. Läuft es ab, meldet die
Selbstprüfung `BOTPRUEFUNG` mit dem Hinweis auf diesen Weg.

Im Prüfstand (Linux, echter Anmeldedienst, keine Zugangsdaten) gemessen: die
erzeugte Adresse liefert das Anmeldeformular samt Bot-Prüfung, ein Code aus
einer älteren Adresse wird als `ALTE_ANMELDEADRESSE` erkannt, ein erfundener
Code kommt als `TOKEN_ABGELEHNT_invalid_grant` zurück, ein Fehlschlag lässt
eine bestehende Anmeldung unberührt, und ohne Formularmerkmal wird nichts
erzeugt.

## Neu in 0.9.21

**myVAILLANT: ehrliche Meldung statt „Zugangsdaten abgelehnt".** Am
17.09.2026 wurde 0.9.20 am LoxBerry des Hauses mit einem echten
myVAILLANT-Konto gemessen. Die Anmeldung scheiterte — nicht an den
Zugangsdaten: Die Anmeldeseite von `identity.vaillant-group.com` trägt
inzwischen ein ALTCHA-Feld, eine Bot-Prüfung per Rechenaufgabe. Ohne deren
Lösung schickt der Anmeldedienst die Seite einfach noch einmal, und 0.9.20
deutete das als falsches Passwort.

Das Plugin löst diese Prüfung nicht und wird es nicht tun: sie ist vom
Anbieter bewusst gegen maschinelle Anmeldungen gesetzt. 0.9.21 erkennt sie,
**schickt das Passwort dann gar nicht erst ab** (schont das Konto vor einer
Sperre) und sagt es:

* Reiter *Test*, Zeile „Antwortet die Cloud?": „Nein. Die
  myVAILLANT-Anmeldeseite verlangt eine Bot-Prüfung (ALTCHA), die das Plugin
  nicht löst. An den Zugangsdaten liegt es nicht; das Passwort wurde nicht
  abgeschickt."
* Protokoll: `myVAILLANT: Anmeldung fehlgeschlagen (BOTPRUEFUNG) - …`

Gemessen am Gerät: 0.9.20 meldete `ZUGANGSDATEN_ABGELEHNT`, 0.9.21 unter
derselben Bedingung `BOTPRUEFUNG`. Nimmt Vaillant die Prüfung wieder heraus,
läuft die Anmeldung wie bisher; dieser Fall ließ sich am 17.09.2026 nicht
mehr nachstellen.

**Protokoll: ein neuer Grund wird nicht mehr verschluckt.** Fehlgeschlagene
myVAILLANT-Anmeldungen werden höchstens einmal je Stunde protokolliert. Bis
0.9.20 galt diese Sperre für alle Gründe gemeinsam — ein geänderter Grund
blieb bis zu einer Stunde hinter dem alten unsichtbar. Jetzt gilt sie je Grund.

## Neu in 0.9.20

Diese Fassung ist das Ergebnis einer Messung **am installierten 0.9.19** auf
dem LoxBerry des Hauses (17.09.2026, SSH und Browser) und eines Durchgangs
gegen die seit dem 02.09.2026 fortgeschriebenen Hausregeln. Jeder Punkt unten
ist gemessen — am Gerät, am nachgebauten Gerät oder über einen echten
Webserver —, und zwar 0.9.19 und 0.9.20 unter derselben Bedingung.

### Am Gerät gefunden

* **Die Zweitschrift der Konfiguration war für jeden lesbar.**
  `waermepumpe.backup.waermepumpe.json` lag mit `-rw-rw-r--` neben dem
  Ordner, Stand 17.08.2026, mit dem Aktionstoken darin. Die Schreibfunktion
  setzt seit 0.9.17 zwar 0600 — aber nur, wenn sie die Datei neu schreibt,
  und das war seither nicht geschehen. Jetzt ziehen `postinstall.sh`,
  `postupgrade.sh` und die Lesefunktion die Rechte beider Zweitschriften und
  beider Originale nach und melden, was sie **nachgelesen** haben.
  Im Sandkasten am Gerät gemessen: 664 → 600; 0.9.19 blieb bei 664.
* **Eine aus der Zweitschrift geheilte Konfiguration entstand mit 644.**
  `copy()` nimmt die umask. Jetzt unteilbar mit 0600 (gemessen: 0.9.19 644,
  0.9.20 600).
* **Die Zugangsdaten hatten keine Zweitschrift, und eine unlesbare
  `geheim.json` wurde stumm zu leeren Feldern.** Jetzt dieselben drei Lagen
  wie bei der Konfiguration: heil bleibt heil, leer wird aus der Zweitschrift
  `waermepumpe.backup.geheim.json` geheilt, unlesbar wird als
  `geheim.json.kaputt` beiseitegelegt und geheilt — mit einer Protokollzeile.
* **Eine Altlast aus Fassungen bis 0.9.10** lag flach in `config/plugins`:
  `waermepumpe.json`, 3 Byte `{}`, vom 16.08.2026. `postinstall.sh` und die
  Deinstallation räumen sie weg, **aber nur, wenn sie genau `{}` enthält**;
  mit Inhalt wird sie genannt und bleibt liegen.
* **Das Installationsprotokoll sagte bei jedem Update „angelegt"** und riet,
  einen Hersteller zu wählen — auf einer Anlage mit eingetragenem Hersteller.
  Jetzt steht dort, was wirklich angelegt wurde, und der Rat nur, solange die
  Konfiguration leer ist.
* **Die Statuszeile nannte vor dem ersten Abruf `ALTER=86400`**, dieselbe
  Anfrage mit `aktion=werte` `"alter":-1`. Jetzt antworten beide mit
  **HTTP 503** und `GRUND=NOCH_KEINE_DATEN;FEHLER=…` (Hausregel: vor den
  ersten Daten 503 mit Grund). Nach dem ersten Erfolg bleibt es bei 200.
* **Die Selbstprüfung rechnete „rund 12245 Minuten ohne neue Werte"** als
  Folge mal Takt — auf einer Anlage, die nie Werte hatte. Jetzt steht dort,
  seit wann die Folge läuft (gemessen, ab dieser Fassung) und wann die letzten
  Werte kamen, oder dass nie welche kamen.
* **„Antwortet die Cloud? Nein. Zugangsdaten prüfen"** stand direkt unter
  „keine Zugangsdaten hinterlegt". Ohne Zugangsdaten wird die Cloud nicht
  gefragt; die Zeile sagt jetzt „nicht geprüft".
* **Bei myVAILLANT hießen die Felder „MELCloud-E-Mail" und
  „MELCloud-Passwort".**

### Das MQTT-Abo trägt das Plugin selbst ein

Entscheidung des Hausherrn am 17.09.2026. Das Archiv liefert
`config/mqtt_subscriptions.cfg` mit `waermepumpe/#` aus; das MQTT-Gateway
liest diese Datei und abonniert daraus (im Quelltext des Gateways und am
laufenden Gateway V1 belegt, Regeln/07). Bis 0.9.19 musste das Abo von Hand
unter *System → MQTT Gateway → Abonnements* stehen — am Gerät stand es nicht,
es kam also nichts am Miniserver an. Wer das Themenpräfix ändert, bekommt die
Datei beim Speichern und im Minutentakt nachgezogen (nach einem Update
liefert das Archiv wieder die Vorgabe); ist MQTT aus, bleibt sie leer. Eine
Prüfzeile im Reiter *Test* sagt, ob sie stimmt. Ein zusätzlicher Eintrag von
Hand schadet nicht.

### Gegen die Hausregeln

* **MQTT: Zustände gehen jetzt zurückbehalten hinaus** (Hausstandard seit
  03.09.2026). Am Gerät gemessen: `--retained-only` auf `waermepumpe/#`
  lieferte null Themen. Die Entscheidung steht je Thema in einer Tabelle
  (`wp_retain_tabelle()`), die Oberfläche zeigt sie als Spalte, und eine
  Prüfzeile hält sie in beide Richtungen gegen die gesendeten Themen.
  Zurückbehalten: `OK`, `STUFE`, `STOERUNG`, die Sollwerte, `HEIZKURVE`,
  `KOMPRESSOR`, `WWZWANG`, `EIN`, `COP`, `STROM`, `WAERME`. Nicht: `ALTER`
  (das Lebenszeichen), `BUDGET`, die Messwerte, `SPREIZUNG`, `TAKTE`,
  `LAUFZEIT`, `LAUFANTEIL`. Ein leerer Wert geht nie zurückbehalten hinaus.
  Über einen UDP-Horcher gemessen: 0.9.19 0 retain / 13 publish, 0.9.20
  6 retain / 7 publish bei derselben Wertemenge. Ein Vollversand nach dem
  Update ist nicht nötig: das Plugin sendet bei jedem Durchlauf alle Werte.
* **5 ms Pause zwischen den Datagrammen.** Der UDP-Eingang des Gateways
  verwirft unter Last; ein Abstand hilft messbar, hebt den Verlust aber nicht
  auf.
* **Die Sicherungsdatei trägt jetzt die Zugangsdaten** (Hausstandard seit
  03.09.2026: ohne sie ist die Sicherung für den Umzug wertlos). Eine
  Sicherung aus 0.9.19 oder früher bleibt zurückspielbar; die jetzigen
  Zugangsdaten bleiben dann stehen, und das wird gesagt. Wer Konto oder
  Kennwort tauscht, verliert jetzt auch die zwischengespeicherte Anmeldung
  des alten Kontos — bis 0.9.19 lieferte sie bis zu ihrem Ablauf weiter.
* **Jeder POST endet mit einer Umleitung (303)**, das Ergebnis erscheint
  genau einmal. Bis 0.9.19 wiederholte ein Neuladen die Handlung — bei den
  orangen Knöpfen im Reiter *Test* ein weiterer Schaltbefehl.
* **Die Reiterleiste ist ausgeschrieben**, nicht mehr eine Schleife. Das
  Hauswerkzeug für die Reiter brach an der Schleife mit „nichts gemessen" ab.
* **Zwei neue Prüfzeilen** im Reiter *Test*: ob `waermepumpe.json` und
  `geheim.json` beim Lesen heil waren — der Zustand wird beim ersten Lesen
  festgehalten, bevor die Selbstheilung ihn beseitigt.
* **Die Eingangsvorlage** bekommt kurze Kachelnamen (sechs Kommentare waren
  über 40 Zeichen, der längste 69) und Einheiten an den analogen Eingängen.
  Titel, Suchtexte und Grenzen sind **byteweise unverändert** (149 Felder
  gegen 0.9.19 verglichen) — ein erneuter Import legt also nichts doppelt an,
  und wer nicht neu importiert, verliert nichts.
* **`mkdir()` auf ein vorhandenes Verzeichnis** und vier Dateien mit CRLF
  (`plugin.cfg`, `release.cfg`, `prerelease.cfg`, `htmlauth/index.php`) —
  beides jetzt nach Hausregel.

### Nicht gemessen

* Es hängt weiterhin **keine Wärmepumpe und kein Herstellerkonto** am
  Prüfstand; auf dem Gerät des Hauses ist myVAILLANT ohne Zugangsdaten
  eingetragen. Alle Cloud-Wege sind also so ungemessen wie zuvor.
  *Überholt:* am 17.09.2026 wurde 0.9.20 am LoxBerry des Hauses mit einem
  echten myVAILLANT-Konto gemessen (siehe „Neu in 0.9.21“); den heutigen
  Stand nennt der Abschnitt „Stand der Messungen“ oben.
* Ob der Zustand nach einem Neustart des Miniservers dank Retain wirklich
  sofort ansteht, ist erst messbar, wenn das Plugin Werte hat.

## Neu in 0.9.18

Die erzeugten Loxone-Vorlagen nannten das Plugin „Waermepumpe"; in der
Plugin-Verwaltung hieß es längst „Wärmepumpe Cloud". Jetzt sagen beide
dasselbe.

## Neu in 0.9.17

Diese Fassung ist das Ergebnis einer zeilenweisen Durchsicht der 0.9.16. Sie
behebt **acht Fehler, die im Betrieb Schaden anrichten**, und dazu eine Reihe
kleinerer Punkte. Jeder Befund unten ist an einem Prüfstand nachgemessen —
mit einem grünen Kontrollfall und einer Gegenprobe, die zeigt, dass die
Korrektur nicht bloß durchwinkt. Was **nicht** gemessen werden konnte, steht
am Ende dieses Abschnitts.

> Für 0.9.13 bis 0.9.16 gibt es hier keine Abschnitte. Das ist kein Versehen
> dieser Fassung: ein Abschnitt je Fassung ist im Hausbestand nicht die Regel
> (von 105 Plugin-Ständen tragen 88 überhaupt einen, 17 keinen einzigen), und
> nachträglich zu beschreiben, was ich nicht gebaut habe, hieße raten.

### Acht Fehler, die repariert werden mussten

**Eine beschädigte Konfiguration hat still alles zurückgesetzt.** Stand in
`waermepumpe.json` etwas, das kein gültiges JSON ist — ein abgebrochener
Schreibvorgang, ein Dateisystemfehler —, lieferte `wp_config()` die
Werkseinstellungen, erzeugte ein **neues Aktionstoken** und überschrieb damit
die Zweitschrift, in der der alte Stand noch lag. Danach war der alte Stand
fort, sämtliche Adressen im Miniserver zeigten ins Leere, und in keinem
Protokoll stand ein Wort darüber. Gemessen unter PHP 7.4 und 8.4, beide
gleich. Jetzt kennt die Funktion drei Lagen statt zwei: *heil* bleibt
unangetastet, *leer* wird aus der Zweitschrift geheilt, *unlesbar* legt die
kaputte Datei als `waermepumpe.json.kaputt` beiseite, holt den Stand aus der
Zweitschrift zurück und schreibt zwei Zeilen ins Protokoll.

**Der Rückfallweg beim Aktualisieren zeigte in den Ordner, den der Installer
abräumt.** `preupgrade.sh` legte seine Sicherung nach
`$LBPCONFIG/<ordner>/.upgrade`, falls das Skript ohne sechstes Argument
aufgerufen wird. Genau dieses Verzeichnis löscht `plugininstall.pl` in
`purge_installation` (Zeilen 1629/1631, aufgerufen im Upgrade-Zweig bei 886).
Nachgestellt: **mit** sechstem Argument überlebt alles, **ohne** es gingen das
Aktionstoken und `geheim.json` — also die Zugangsdaten der Herstellercloud —
verloren, während `waermepumpe.json` sich über die Zweitschrift wieder
einfand. Die Sicherung liegt jetzt **neben** dem Ordner
(`<ordner>.upgrade`), `postupgrade.sh` holt sie von dort und räumt sie weg;
beide Wege sind gemessen und grün.

**Die Deinstallation konnte einen fremden Ordner löschen und `<OK>` melden.**
Die Wache davor verglich `basename` mit sich selbst und war damit immer wahr.
Mit einem um eine Ebene verschobenen `LBPDATA` — genau der Fall, den die
Fassung 0.9.11 an dieser Datei schon einmal behoben hat — löschte das Skript
einen fremden Plugin-Ordner, ließ die eigene Tokendatei stehen und meldete
Erfolg. Jetzt müssen **beide** Bäume vorhanden sein und die Elternpfade
wörtlich auf `config/plugins` und `data/plugins` enden; am Ende wird
nachgezählt, und was übrig bleibt, führt zu `<FAIL>` mit Rückgabewert 1.

**Der unangemeldete Endpunkt hat geschrieben.** Er ruft `wp_config()` auf; die
Selbstheilung darin legte bei vorhandener Zweitschrift Dateien an. Gemessen:
mit Zweitschrift wuchs der Baum bei einem Aufruf **ohne Token** von 9 auf 11
Einträge, ohne Zweitschrift blieb er bei 8 — deshalb war der erste Messversuch
grün und der Befund erst in der Gegenprobe zu sehen. Die Selbstheilung hängt
jetzt an `wp_config($token_anlegen)`, und der Endpunkt ruft sie mit `false`
auf. Er liest, er schreibt nicht, er legt nichts an.

**Die Taktbremse hing am letzten *Erfolg*.** Damit war sie ausgerechnet im
Störfall wirkungslos: sobald ein Abruf scheiterte, blieb die Marke stehen, die
Bedingung war dauerhaft falsch, und `cron.01min` schickte **jede Minute** eine
echte Anfrage hinaus — gegen eine Gegenstelle, die gerade nicht antwortet.
Gemessen (EMS-ESP auf 192.0.2.1, Takt 300 s, vier Cron-Läufe): 4 von 4 gingen
ins Netz. Jetzt trägt eine zweite Marke die Bremse — `versuch`, der letzte
Durchlauf überhaupt, vor dem Abruf gesetzt und sofort geschrieben. Dieselbe
Messung: **1 von 4**, und das ist der richtige Wert (der erste Lauf war
fällig). Der Kontrollfall — letzter Erfolg 10 s her — bleibt in beiden
Fassungen bei 0 von 4.

**Zustand 3 und 4 meldeten Erfolg, ohne etwas getan zu haben.** Bei Daikin und
Mitsubishi wird SG Ready nachgebildet, indem der Sollwert angehoben wird —
dafür braucht es den gemerkten Grundsollwert. Fehlte er, wurde nichts
angehoben und trotzdem Erfolg gemeldet. Das ist eine Sackgasse: die
Lernbedingung für den Grundsollwert verlangt `stufe_gesetzt === 2`, und den
erreicht die Anlage nach einem gemeldeten Erfolg nicht mehr von selbst. Jetzt
antworten beide Zweige mit `KEIN_GRUNDSOLLWERT`.

**Das Zurückspielen einer Sicherung setzte 31 von 33 Einstellungen zurück.**
Grundlage war `wp_vorgaben()` statt des jetzigen Standes: alles, was die Datei
nicht kannte, fiel auf die Werkseinstellung — einschließlich des
Aktionstokens, also sämtlicher Adressen im Miniserver. Gemeldet wurde
„übernommen". Jetzt ist der jetzige Stand die Grundlage, fehlende Schlüssel
behalten ihren Wert und werden benannt, unbrauchbare Werte werden abgewiesen
statt übernommen, und Schlüssel mit führendem `_` werden übersprungen.

**Die Texte zur Sicherung behaupteten das Gegenteil der Wahrheit.** Dort stand
„Die Datei enthält Ihre Zugangsdaten" — sie enthält sie **nicht**; die liegen
in `geheim.json` und werden nicht ausgegeben. Sie enthält aber das
**Aktionstoken**, und damit kann jeder, der die Datei hat, über den
unangemeldeten Endpunkt SG-Ready-Zustände setzen. Beide Sätze sind
richtiggestellt, in beiden Sprachen.

### Weitere Korrekturen

* **Die Selbstprüfung lief bei jedem Seitenaufbau** und ging dabei ins Netz —
  Anmeldung, Geräteliste, Werte. Alle Reiter entstehen im selben Durchlauf,
  die Reiterleiste schaltet nur im Browser um; wer den Reiter *Einstellungen*
  sehen wollte, wartete trotzdem. Gemessen: **30,9 s** für `?form=settings`.
  Jetzt läuft sie nur auf dem Reiter *Test*; wer von woanders kommt, bekommt
  einen Knopf. Nachgemessen: 0,96 s statt 30,9 s, und der Knopf löst die
  Prüfung wirklich aus (30,15 s, Tabelle da).
* **Die Zeile „Selbsttest des Endpunkts" stand fest auf einem grünen Haken**,
  obwohl dort nichts gemessen wird — sie zeigt nur die Adresse an. Sie ist
  jetzt ein Hinweis. Ebenso zählt die Zusammenfassung Hinweise nicht mehr als
  bestanden.
* **Der Herstellerwechsel löschte die Gatewayadresse.** Das Feld `ems_url`
  steht im Formular nur, wenn EMS-ESP bereits gespeichert ist; beim Wechsel
  von einem anderen Hersteller kam es als leer an und überschrieb den Wert —
  ohne eine einzige Meldung. Gemessen über `emsesp → onecta → emsesp`.
  Dieselbe Ursache meldete beim Wechsel auf Vaillant „Diese Marke gibt es bei
  myVAILLANT nicht", obwohl nach der Marke nie gefragt wurde. Beide Felder
  werden nur noch ausgewertet, wenn sie auch abgeschickt wurden; die
  Formprüfung greift unverändert, sobald sie da sind.
* **`simplexml` wurde ohne Wache aufgerufen.** Fehlt `php-xml`, wäre das ein
  „Call to undefined function" — ein fataler Fehler, der die ganze Oberfläche
  anhält, wegen einer Nebenprüfung. Jetzt fragt der Code erst nach der
  Funktion, und `dpkg/apt` fordert das Paket an.
* **Der unangemeldete Endpunkt druckte absolute Pfade in den Rumpf**, wenn er
  die Bibliothek nicht fand — vor jeder Tokenprüfung. Sie gehen jetzt an
  `error_log()`.
* **Die Fehlerausgabe des Cron ging nach `/dev/null`.** Damit wäre jede
  Meldung fort, die vor `wp_log()` anfällt — genau die Klasse Fehler, die das
  EVCC-Plugin eine Fassung lang unbemerkt lahmgelegt hat. Sie landet jetzt in
  `cron.err` neben dem Protokoll.
* **Die Fassungsnummer stand doppelt.** `WP_FASSUNG` war fest auf `0.9.12`
  verdrahtet, während `plugin.cfg` 0.9.16 trug; die Konstante ging als
  User-Agent hinaus. Die Nummer kommt jetzt aus
  `data/system/plugindatabase.json`, also aus einer Quelle.
* **Das Merkwort wurde erst gefüllt und dann geschützt.** Zwischen Anlegen und
  `chmod` lag ein Fenster, in dem es für alle lesbar war — der Kommentar
  darüber versprach genau das Gegenteil. Jetzt: leer anlegen, Rechte, füllen.
  Der Name trägt zusätzlich die Prozessnummer, weil Cron, Oberfläche und
  Endpunkt dieselbe Datei schreiben können.
* **Eine Fehlerliste von Daikin wurde als Geräteliste gelesen** und ergab eine
  Geisterzeile `{"id":"","name":"Daikin"}`. Jetzt entscheidet der Statuscode,
  und Einträge ohne `id` fallen heraus.
* **Der Bausteinliste fehlte der Rückweg.** Die vier SG-Ready-Ausgänge haben
  bewusst keinen Aus-Befehl — jeder sendet nur, wenn er auf 1 geht. Die Liste
  verdrahtete `WP_SGREADY_4` und `WP_SGREADY_1`, aber `WP_SGREADY_2` kam nicht
  vor: wer sie von oben nach unten abarbeitet, baut eine Einbahnstraße. Neuer
  Baustein **#9**.
* **Kleineres:** `catch (Exception)` fing keinen `Error` (jetzt `Throwable`);
  eine SG-Meldung zeigte den nackten Schlüssel statt eines Satzes; `?stufe[]=`
  und `?aktion[]=` bekommen dieselbe `is_array`-Wache wie die Klemmen; die
  Auswahlfelder bekommen den Pfeil des Hausstandards, und `.sm-breit` fehlte
  als einzige Klasse des Hausblocks.
* **Texte:** Zählfehler („die drei Schnittstellen" bei fünf Wegen, „drei
  Wolken" bei vier), ein Tippfehler, der Reitername *Logdateien*, ein
  Suchmuster mit Umlaut, das ohne `/u` nie traf, und drei Stellen zur
  Nachbildung, die Vaillant und das EMS-Gateway verschwiegen. Zwei tote
  Schlüssel entfernt, vier neue aufgenommen.

### Was in dieser Fassung *nicht* gemessen ist

Das gehört genauso hierher wie der Rest:

* **`retain` am laufenden MQTT-Gateway** und das **Mithören fremder Themen am
  Broker** sind ungemessen. Auf dem LoxBerry dieses Hauses läuft **MQTT
  Gateway Version 1**; über das Verhalten einer anderen Fassung steht hier
  nichts.
* Es hing bei dieser Durchsicht **keine Wärmepumpe und kein Herstellerkonto**
  am Prüfstand. Alle Messungen laufen gegen `192.0.2.1` (RFC 5737) oder gegen
  nachgestellte Antworten. Was die echten Clouds tatsächlich zurückgeben,
  bleibt unverändert das, was die früheren Fassungen dazu sagen.
* **Bewusst nicht geändert**, weil es eine Entscheidung des Betreibers ist und
  nicht die einer Durchsicht: der Probemodus prüft weiterhin nicht die ganze
  Kette, bevor er das Senden unterlässt; `wp_ml_setzen()` schreibt weiterhin
  auch bei noch unbekanntem Gerätetyp; die Zugangsdaten bleiben aus der
  Sicherungsdatei heraus; und die Loxone-Vorlage bietet weiterhin Felder an,
  die nicht jeder Hersteller liefert.

## Neu in 0.9.12

**Die Bedienoberfläche war auf dem Gerät nicht erreichbar.** Jeder Aufruf von
`/admin/plugins/waermepumpe/` endete mit **HTTP 500 und leerem Rumpf** — in
0.9.11 und in allen Fassungen davor.

`webfrontend/htmlauth/index.php` nannte seine Pfadvariable `$p`:

```php
$p = wp_paths();
if (file_exists($p['home'] . '/libs/phplib/loxberry_system.php')) {
    require_once $p['home'] . '/libs/phplib/loxberry_system.php';
    require_once $p['home'] . '/libs/phplib/loxberry_web.php';   // <- scheiterte
}
```

`require_once` bindet im **gleichen Gültigkeitsbereich** ein, und die
LoxBerry-Bibliothek legt unter genau diesem Namen etwas eigenes ab. Am Gerät
gemessen (LoxBerry 4.0.0.14):

```
$p vorher : array("home" => "/opt/loxberry")
$p nachher: array("", "libs", "phplib", "loxberry_system.php")
```

Danach gibt es kein `$p['home']` mehr. Die **zweite** Zeile suchte deshalb
unter `/libs/phplib/loxberry_web.php` — ab dem Wurzelverzeichnis. Tückisch ist
die Reihenfolge: `file_exists()` und das erste `require_once` gehen noch mit
richtigem Pfad durch, erst das zweite scheitert. Wer die Meldung liest, sucht
bei Zeile 18; der Fehler steckt in Zeile 15.

**Behoben, zweifach abgesichert:** die Variable heißt jetzt `$wp_p` — so machen
es 38 von 41 Plugins im Bestand —, **und** der Heimatpfad wird vor dem
Einbinden in eine eigene Zeichenkette gerettet. Damit trägt es auch, wenn eine
künftige Bibliotheksfassung wieder etwas anderes überschreibt.

**Warum das keine Prüfung gefunden hat**, und was daraus folgt: die
LoxBerry-Attrappe der Prüfkette setzte `$p` nicht. Die Oberfläche rendert
dagegen grün — in allen sechs Reitern, unter PHP 7.4 und 8.4. Die Attrappe
wurde deshalb nachgezogen; sie überschreibt jetzt dieselben globalen Namen wie
das Original. Der erste Lauf danach hat die 0.9.11 sofort rot gemeldet — **und
dazu einen zweiten Fehler gefunden**, den ich beim Beheben selbst eingebaut
hatte: die Vorschau-Knopfreihe im Reiter *Test* benutzte `$wp_pv` noch als
`$wp_p` und überschrieb damit den Pfad für den Reiter *Logdateien*. Beides ist
korrigiert.

Sonst ändert diese Fassung nichts. Alle Funktionen aus 0.9.11 sind unverändert.

## Neu in 0.9.11

Diese Fassung behebt **vier Fehler, die im Betrieb Schaden anrichten**, und
nimmt sieben Funktionen auf. Alles darunter ist nachgemessen, nicht abgeleitet —
einschließlich des einen Punktes, der bis zuletzt offen war und am Gerät selbst
beantwortet wurde (siehe *Die MELCloud-Bitmaske* am Ende dieses Abschnitts).

### Vier Fehler, die repariert werden mussten

**Die Deinstallation hat den Datenordner *aller* Plugins gelöscht.**
`uninstall/uninstall` bildete `DATADIR="${LBPDATA:-…}"` ohne Pluginordner.
`LBPDATA` ist die Umgebungsvariable des *Installers* und zeigt auf
`<home>/data/plugins` — ohne den Ordnernamen. Das `rm -rf` traf damit das
gemeinsame Verzeichnis: Zwischenstände, Token-Dateien und Anmeldemarken jedes
installierten Plugins. `2>/dev/null` verschluckte jede Meldung, und das Skript
meldete danach `<OK>`. In einer Attrappe nachgestellt: vier Plugins drin, vier
Plugins weg. Dieselbe Verwechslung steckte in `postinstall.sh`, `preupgrade.sh`
und `postupgrade.sh` — die Sicherung vor einem Update sicherte deshalb zwei
Streudateien und meldete dafür Erfolg. Alle vier Stellen hängen den Ordner
jetzt an, und vor dem `rm -rf` steht eine Prüfung, die abweist statt zu raten.

**Der Loxone-Endpunkt hat auf keiner Installation je funktioniert.**
`webfrontend/html/index.php` suchte seine Bibliothek über
`dirname(__DIR__) . '/htmlauth/wp_lib.php'`. Im entpackten Archiv geht das auf,
auf dem installierten LoxBerry liegen `html/` und `htmlauth/` in getrennten
Bäumen — der Aufruf endete dort mit einem fatalen Fehler, Rückgabewert 255 und
**leerer** Antwort, weil `display_errors` zwei Zeilen vorher abgeschaltet wird.
Betroffen waren beide Richtungen: die Statuszeile *und* das Schalten über die
vier virtuellen Ausgänge. Der virtuelle Eingang behielt seinen letzten Wert, und
in der App sah alles normal aus. Dieselbe Zeile hatte bis 0.9.8 den Abrufdienst
lahmgelegt und wurde dort mit 0.9.9 berichtigt — die zweite Stelle blieb stehen.
Jetzt gilt dieselbe Kandidatenliste; findet keiner die Bibliothek, antwortet der
Endpunkt mit `WP;OK=0;GRUND=BIBLIOTHEK_FEHLT` und nennt die gesuchten Pfade.

**Der Menüeintrag zeigte `ARRAY(0x…)`.** Der `TITLE` in `plugin.cfg` enthielt
Kommas. `plugininstall.pl` liest die Datei mit Config::Simple, und dessen
`parse_ini_file` zerlegt jeden Wert an `\s*,\s*` zu einer Liste; `param()` gibt
eine mehrelementige Liste im skalaren Kontext als Referenz zurück. Die landete
als Titel in der Plugin-Datenbank, und `plugininstall.cgi` brach mit
*„attempt to set parameter 'plugindb_title' with an array ref"* ab. Der Titel
heißt jetzt **Wärmepumpe Cloud** — kommafrei und unter der Grenze von 25
Zeichen, ab der der Installer kürzt.

**Drei virtuelle Eingänge bekamen nie einen Wert, und MQTT schwieg bei
Störungen.** Die Loxone-Vorlage und die Themen-Tabelle liefen über
`wp_statusfelder()`, die Statuszeile aber über `wp_felder()` — `COP`, `STROM`
und `WAERME` standen deshalb in der Importdatei und kamen in der Zeile nie vor.
Umgekehrt fehlte `ALTER` über MQTT, und der MQTT-Block stand innerhalb von
`if ($erg['ok'])`: auf dem Weg, den dieses Plugin selbst den Regelweg nennt, kam
bei einer Störung **nichts** an. Beides hat jetzt **eine** Quelle,
`wp_ausgabewerte()`.

### Sieben neue Funktionen

| Funktion | Was sie beantwortet |
|---|---|
| **Verdichtertakt** (`WP_TAKTE`, `WP_LAUFZEIT`, `WP_LAUFANTEIL`) | Wie oft startet der Verdichter, wie lang läuft er? Häufiges Takten ist der teuerste Betriebsfehler und in keiner Hersteller-App zu sehen |
| **Spreizung** (`WP_SPREIZUNG`) | Vorlauf minus Rücklauf — die Zahl für Volumenstrom und Pumpe |
| **Störungszähler** (`WP_STOERUNG`) | Fehlgeschlagene Abrufe **in Folge**: trennt „hakt kurz" von „seit Stunden tot" |
| **`?selftest=1`** | Prüft das Token, **ohne zu schalten** |
| **Wirksamkeitsnachweis** | Was Vorlauf und Leistungsaufnahme vor einem SG-Ready-Wechsel waren — und 15 Minuten danach |
| **Vorschau** | Was Zustand 1 bis 4 an *dieser* Anlage auslösen würde, ohne etwas zu senden |
| **Warmwasser-Zwangsladung** (`WP_WW_BOOST`) | Speicher aus PV-Überschuss laden, ohne den Heizkreis anzufassen |

**Zum Verdichtertakt gehört eine Einschränkung, und sie steht auch in der
Oberfläche:** gezählt wird im Abruftakt. Ein Verdichterlauf, der kürzer ist als
dieser Takt, fällt zwischen zwei Abrufe. `WP_TAKTE` ist deshalb eine
**Untergrenze**, keine genaue Zahl. Wer genau zählen will, legt den
Verdichterkontakt auf einen Digitaleingang des Miniservers.

**Die Vorschau geht denselben Weg wie der Ernstfall.** Nicht eine zweite
Beschreibungsfunktion — die liefe früher oder später auseinander, und dann
zeigte die Vorschau etwas anderes an, als der Ernstfall tut. Statt dessen geben
die acht Schreibstellen im Probemodus `PROBE` zurück. Gemessen gegen ein
Gerät, das Zugriffe mitschreibt: Vorschau **0** Zugriffe, Ernstfall **3** — bei
wortgleicher Beschreibung.

**Die Warmwasser-Zwangsladung gibt es nicht bei myUplink.** Für Nibe ist in
diesem Plugin kein belegter Parameter dafür hinterlegt. Der Endpunkt antwortet
dort mit `HTTP 501 … GRUND=NICHT_UNTERSTUETZT`, und die Importdatei enthält den
Ausgang gar nicht erst — ein Baustein, der nur Absagen erntet, wäre schlimmer
als keiner. Eine geratene Parameternummer stünde in Loxone und sähe aus wie eine
Funktion.

### Fünf weitere Korrekturen

* **Der unangemeldete Endpunkt schrieb.** Ein Aufruf ganz ohne Token legte zwei
  Dateien an und erzeugte das Aktionstoken. Er liest jetzt nur.
* **Eingaben wurden still zurechtgebogen.** Aus `wärmepumpe/haus` wurde
  `wrmepumpe/haus`, und der Benutzer las „Einstellungen gespeichert." Dasselbe
  traf Geräte-, Gebäude- und System-Kennung. Wird jetzt abgewiesen und benannt.
* **Eine Beanstandung verhinderte das Speichern *aller* Felder.** Ein Heizkreis
  von 99 warf den im selben Formular gültig geänderten Takt weg. Gemeldet wird
  weiter, blockiert nicht mehr.
* **Der Reiter Logdateien zeigte alles in einer Zeile**, weil `implode('')`
  zusammenklebte, was `rtrim` von den Zeilenenden befreit hatte.
* **Der Ersatzweg ohne `php-curl` folgte Umleitungen** und schickte
  `Authorization: Bearer …` an das Umleitungsziel erneut mit. Gemessen gegen
  einen Server, der `/a` auf `/b` umleitet.

Dazu: die Nebendatei beim atomaren Schreiben trägt jetzt die Prozessnummer
(drei Prozesse schreiben dieselben Dateien), die Rechte werden **vor** dem
Inhalt gesetzt, der Knopf *Token neu erzeugen* ist orange statt grau, und die
Zweitschrift der Konfiguration überlebt die Deinstallation nicht mehr — sie
holte bisher bei einer Neuinstallation den alten Stand samt Token zurück.

### Die MELCloud-Bitmaske — nachgemessen, kein Befund

`wp_ml_flags()` führt zwei Werte, die oberhalb von `PHP_INT_MAX` einer
**32-Bit**-Ganzzahl liegen (`SetTemperatureZone1` = 8 589 934 592 und
`SetTankWaterTemperature` = 281 474 976 710 688). Auf einem 32-Bit-PHP würde der
Übersetzer daraus Gleitkommazahlen machen, und die `EffectiveFlags` wären dann
womöglich falsch — MELCloud übernähme das betroffene Feld stillschweigend nicht,
und der Schreibbefehl meldete trotzdem HTTP 200.

**Am Gerät gemessen (16.08.2026, LoxBerry 4.0.0.14):**

```
$ php -r 'echo PHP_INT_SIZE, "\n";'
8
```

Damit ist `PHP_INT_MAX` = 9 223 372 036 854 775 807 — vier Größenordnungen über
dem größten Flaggenwert. Gegengerechnet unter PHP 7.4.33 und 8.4.24: alle fünf
Flaggen bleiben `integer`, und die Masken, die dieses Plugin tatsächlich bildet,
kommen als Ganzzahlen heraus:

| Fall | `EffectiveFlags` |
|---|---|
| Sperre (Zustand 1) | `1` |
| Warmwasser-Zwangsladung | `65536` |
| Anheben (Zustand 3 und 4) | `8589934593` |
| Anheben mit Warmwasser | `281483566710817` |

**Der Verdacht hat sich damit aufgelöst.** Er stünde hier trotzdem, wenn jemand
dieses Plugin auf einem 32-Bit-System betreibt — dort wäre die Rechnung erneut
zu führen.

## Neu in 0.9.9

**Der Abrufdienst konnte nie starten.** `bin/wp_abruf.php` suchte seine Programmbibliothek
ueber `dirname(__DIR__) . '/webfrontend/htmlauth/…'`. Im entpackten Archiv
liegen `bin/` und `webfrontend/` nebeneinander, auf dem installierten
LoxBerry in getrennten Baeumen — der Aufruf endete dort bei jedem Cron-Lauf
mit `Failed opening required`. Weil die Cron-Zeile nach `/dev/null` schreibt,
stand das nirgends. Damit wurden seit der Einfuehrung des Dienstes keine Werte geholt.

Die Bibliothek wird jetzt ueber eine Kandidatenliste gesucht; findet keiner
sie, schreibt der Dienst auf die Fehlerausgabe, **welche Datei er wo gesucht
hat**, und endet mit Rueckgabewert 1 statt stillschweigend.

Nach dem Update einmal von Hand pruefen:

```bash
php <LoxBerry-Wurzel>/bin/plugins/<ordner>/wp_abruf.php; echo "Rueckgabewert: $?"
```

## Was das Plugin ehrlich nicht kann

Diese drei Punkte stehen hier, weil sie die Erwartung „Plug-and-Play" begrenzen.
Alle drei sind belegt, keiner ist vermutet, und alle drei werden im Reiter
*Test* als eigene, benannte Prüfzeile geführt — sie scheitern nicht
stillschweigend.

**Echtes SG Ready gibt es nur bei Nibe.** Neuere Firmware macht die beiden
SG-Ready-Register über die Schnittstelle erreichbar: `3032` schaltet die
Bedienung frei, `6008` trägt den Zustand (0 Sperre, 1 normal, 2 günstiger
Strom, 3 Überschuss). Das Plugin *prüft*, ob das Gerät diese beiden Punkte
wirklich anbietet, statt es anzunehmen — ältere Firmware kennt sie nicht.

**Bei Daikin und Mitsubishi ist SG Ready nachgebildet.** Deren Clouds haben
keinen SG-Ready-Eingang. „Sperre" heißt dort **aus**, und *aus* ist nicht
dasselbe wie die EVU-Sperre, die eine Wärmepumpe selbst kennt: sie fährt
Frostschutz und Legionellenschaltung nicht in gleicher Weise weiter. Wer eine
echte Sperre braucht, kommt an den beiden Klemmen am Gerät nicht vorbei. Der
Reiter *SG Ready* sagt je Zustand und je Hersteller, was tatsächlich geschieht.

**Das Daikin-Tagesbudget bestimmt den Takt, nicht der Nutzer.** 200 Aufrufe am
Tag sind ein Aufruf alle 7,2 Minuten. Ein Fünf-Minuten-Takt wären 288 — das
Kontingent wäre vor dem Abend leer, und dann ließe sich auch nichts mehr
schalten. Das Plugin führt deshalb eine Aufrufbuchhaltung über ein gleitendes
24-Stunden-Fenster, hält eine einstellbare Zahl Aufrufe fürs Schalten zurück
und rechnet den kleinstmöglichen Abruftakt daraus aus.

## myVAILLANT im Einzelnen

**Es gibt keine offene Schnittstelle.** Angemeldet wird **einmal im eigenen
Browser**: die Anmeldeseite verlangt seit 2026 eine Bot-Prüfung (ALTCHA), die
der Mensch selbst ankreuzt — das Plugin löst sie nicht. Danach tauscht es den
Code aus der Umleitungsadresse gegen ein Erneuerungsmerkmal und erneuert von da
an selbst, über einen OpenID-Connect-Fluss mit PKCE gegen einen Keycloak unter
`identity.vaillant-group.com`. Alles, was das Plugin
dafür tut, ist der quelloffenen Bibliothek
[myPyllant](https://github.com/signalkraft/myPyllant) entnommen — Adressen,
Kopfzeilen, Feldnamen. Nichts davon ist geraten, und Vaillant kann es
jederzeit ändern.

Der frühere Anmeldefluss mit E-Mail und Passwort läuft in drei Schritten und
scheitert heute an der Bot-Prüfung (Meldung `BOTPRUEFUNG`); zwei Fallstricke
stehen als Kommentar im Quelltext, weil sie beide lautlos scheitern:

* **Kekse.** Der erste Schritt setzt Sitzungskekse, der zweite gelingt nur mit
  ihnen. Ohne Keksglas antwortet der Keycloak mit einer neuen Anmeldeseite
  statt mit einer Umleitung — was von außen wie ein falsches Passwort
  aussieht. Deshalb braucht dieser Weg `curl`; der Rückfallweg über
  Datenströme führt keine Kekse.
* **Umleitungen.** Der Code steht in der Kopfzeile `Location`. Wer curl folgen
  lässt, sieht ihn nie.

**Marke und Land bestimmen den Anmeldebereich** (`vaillant-germany-b2c` und so
fort). Ein falsches Land meldet kein falsches Passwort, sondern ein
unbekanntes Konto — deshalb sind beide Listen vollständig hinterlegt und
werden nicht frei eingetippt.

**Der Warmwasserkreis zählt ab 255**, nicht ab 0. Das ist kein Tippfehler und
der erste Verdächtige, wenn die Warmwasser-Aufheizung wirkungslos bleibt.

### Angehoben wird über die Schnellabweichung, nicht über den Sollwert

Für die Zustände 3 und 4 setzt das Plugin eine *Schnellabweichung* (Quick
Veto) mit Laufzeit, keinen Handbetriebs-Sollwert. Der Unterschied ist eine
dritte Sicherung neben den beiden weiter unten: **die Schnellabweichung läuft
von selbst ab.** Bleibt der Miniserver hängen, während gerade angehoben ist,
fällt die Anlage nach der eingestellten Zeit von allein zurück, statt das Haus
unbegrenzt weiterzuheizen. Das Zeitprogramm der Anlage bleibt unangetastet.

### Gesperrt wird nicht

Zustand 1 beendet nur, was das Plugin selbst angehoben hat, und schreibt sonst
**nichts**. Die Anlage ließe sich über diese Schnittstelle zwar ausschalten,
aber *aus* ist keine EVU-Sperre: Frostschutz und Legionellenschaltung laufen
dann nicht in gleicher Weise weiter. Wer wirklich sperren will, nimmt die
beiden Klemmen am Gerät — bei einer aroTHERM plus ist ohnehin der
Multifunktionseingang der vom Hersteller vorgesehene Weg.

### Arbeitszahl

Aus den Energiezählern der Anlage: **abgegebene Wärme geteilt durch
aufgenommenen Strom**, also `HEAT_GENERATED / CONSUMED_ELECTRICAL_ENERGY`.
Genauso rechnet die offizielle Home-Assistant-Anbindung. Der Zeitraum ist
einstellbar — 1 Tag ist die Tagesarbeitszahl, 365 kommt der Jahresarbeitszahl
nahe.

Gerechnet wird höchstens **einmal je Stunde**, weil jede Zählreihe eine eigene
Anfrage kostet und sich Tageswerte ohnehin kaum bewegen. Und: **liefert die
Anlage nur eine der beiden Reihen, wird nichts gerechnet.** Der Grund steht
dann im Reiter Einstellungen im Klartext. Eine erfundene Zahl wäre schlimmer
als keine — sie stünde in Loxone und sähe richtig aus.

> **Nicht gemessen:** ob eine bestimmte Anlage beide Reihen überhaupt
> herausgibt. Das entscheidet das Gerät, nicht das Plugin. Der erste Handgriff
> nach dem Einrichten ist deshalb ein Blick in den Reiter Einstellungen: steht
> dort eine Arbeitszahl, gibt es beide Reihen.

## Zwei Sicherungen gegen eine kalte Wohnung

**Die Sperre läuft von selbst ab.** SG Ready sieht für den Sperrzustand
höchstens zwei Stunden vor. Bleibt der Miniserver hängen, während gerade
gesperrt ist, stünde die Heizung sonst unbegrenzt still. Nach der eingestellten
Zeit fällt das Plugin von sich aus auf Normalbetrieb zurück und schreibt es ins
Protokoll. Die Baustein-Liste im Reiter *Einbindung in Loxone* führt dieselbe
Begrenzung ein zweites Mal in Loxone — sie greift auch, wenn der LoxBerry steht.

**Ohne Grundsollwert wird nicht angehoben.** Die Nachbildung hebt den Sollwert
an; ohne gemerkten Ausgangswert würde sich die Anhebung bei jedem Durchlauf
weiter aufaddieren. Das Plugin merkt sich den Wert beim ersten Abruf im
Normalbetrieb und hebt vorher gar nicht an.

## Feldzuordnung mit mehreren Kandidaten

Die genaue Gestalt der Antwort hängt am Modell, und ein geratener Pfad
scheitert still. Gemessen ist bisher nur die Anmeldung an einem echten
myVAILLANT-Konto, nicht die Antwort einer Anlage. Deshalb:

* je Feld **mehrere Kandidatenpfade**, der erste Treffer gewinnt
* der Reiter *Test* sagt für **jedes** Feld, welcher Kandidat gegriffen hat —
  oder dass keiner gegriffen hat
* die Rohantwort lässt sich ansehen
* wer den richtigen Pfad darin findet, trägt ihn von Hand nach; eine eigene
  Zuordnung **ersetzt** die Kandidaten, statt sie zu ergänzen (sonst griffe bei
  einem Tippfehler still wieder die Vorgabe)

Pfadformen: `a.b.c`, `a[embeddedId=climateControl].b`, bei myUplink `#40004`
für eine Parameternummer oder `~aussen|outdoor` für eine Namenssuche, jeweils
optional mit Faktor: `#2305|0.0001`. Ein `!` davor kehrt einen Ja/Nein-Wert um
(`!state.system.systemOff`, seit 0.9.39).

## Zwei Richtungen

| Richtung | Weg |
|---|---|
| Wärmepumpe → Loxone | MQTT (Regelweg) und ein virtueller HTTP-Eingang mit einer Statuszeile |
| Loxone → Wärmepumpe | Token-Endpunkt, fünf virtuelle Ausgänge: einer je SG-Ready-Zustand, dazu die Warmwasser-Zwangsladung |

Der HTTP-Eingang **löst keinen Cloud-Abruf aus** — er liest nur den
Zwischenstand. Ein zu häufig fragender Eingang kann damit weder das
Daikin-Budget leeren noch das MELCloud-Konto aussperren.

## Einrichten

1. *Einstellungen* → Hersteller wählen, Zugangsdaten eintragen.
   Bei Daikin zusätzlich die einmalige Anmeldung über den Browser.
2. *Test* → **Geräte suchen**, Kennung übernehmen, speichern.
3. *Test* → **Jetzt abrufen**, dann **Feldwege zeigen**.
4. *SG Ready* → ansehen, was die vier Zustände hier bewirken; Grenzen setzen.
5. *MQTT* → nachsehen, dass das Abo bereitsteht. Seit 0.9.20 trägt das
   Plugin es über `mqtt_subscriptions.cfg` selbst ein; von Hand
   (System → MQTT Gateway → Reiter *Abonnements*) nur nötig, wenn die
   Prüfzeile im Reiter *Test* rot ist.
6. *Einbindung in Loxone* → beide Vorlagen herunterladen und einlesen.

Die Bausteine der drei Baustein-Listen aus dem Reiter *Einbindung in Loxone* stehen fertig verbunden auf
den Seiten „WaermepumpeCloud“, „WaermepumpeCloud Ausfall“ und „WaermepumpeCloud Werte“ im
[LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt),
einer gemeinsamen Projektdatei mit allen Plugin-Seiten und Vorlagen.

## Zugangsdaten

Liegen in einer **eigenen Datei** unter `config/plugins/waermepumpe/geheim.json`
mit Rechten `0600` — getrennt von der Konfiguration, die die Oberfläche
anzeigt. Seit 0.9.20 liegt daneben eine Zweitschrift
`config/plugins/waermepumpe.backup.geheim.json` (0600), und die Datei aus
*Einstellungen sichern* trägt sie mit. Im Protokoll und in der
Selbstprüfung erscheinen sie nur maskiert: Länge ja, Inhalt nein. Beim
Deinstallieren werden Datei und Zweitschrift überschrieben und gelöscht.

## Verzeichnis

```
bin/wp_abruf.php                   Abrufdienst (aus cron.01min)
webfrontend/htmlauth/index.php     Bedienoberflaeche, sieben Reiter
webfrontend/htmlauth/wp_lib.php    Konfiguration, fuenf Hersteller-Adapter,
                                   SG-Ready-Uebersetzer, Vorlagen
webfrontend/htmlauth/wp_test.php   Selbstpruefung und Test-Aktionen
webfrontend/html/index.php         Token-Endpunkt fuer den Miniserver
```

## Fassung 0.9.2 — myVAILLANT als vierter Hersteller

Neu: **myVAILLANT** mit Anmeldung, Zustand, SG-Ready-Nachbildung über die
Schnellabweichung und **Arbeitszahl** aus den Energiezählern. Dazu zwei neue
Messwerte für alle Hersteller, sofern sie sie liefern: **Vorlauf-Sollwert**
und **Heizkurve**.

Geprüft wurde ohne Anlage, gegen die echten PHP-Parser 7.4 und 8.2:
Anmeldebereiche für alle fünf Marken, PKCE (128 Zeichen, Prüfwert
nachgerechnet, URL-sicher), das Herauslösen des Codes aus der App-Umleitung
`enduservaillant.page.link://login?code=…` — ein eigenes Schema mit Punkten,
an dem eine naive Zerlegung scheitert —, die Feldzuordnung gegen eine
nachgebaute Antwort, die Erkennung der Zählreihen und die Oberfläche einmal je
Reiter ohne JavaScript. Dass Passwort und Erneuerungsmerkmal in **keiner**
Ausgabe auftauchen, ist eine eigene Prüfzeile.

**Was damit nicht geprüft ist:** alles, was eine Anlage braucht. Ob die
Anmeldung durchgeht, ob die Pfade zu *dieser* Antwort passen und ob die
Zählreihen vorhanden sind, sagt erst das Gerät. Genau dafür führt der Reiter
Test je Feld auf, welcher Kandidat gegriffen hat.

## Fassung 0.9.1 — nachgemessen und korrigiert

### Der Plugin-Ordner wird ermittelt, nicht nur geraten

`wp_paths()` nahm `LBPPLUGINDIR` und fiel andernfalls sofort auf den festen
Namen `waermepumpe` zurück. Hängt LoxBerry bei einer Zweitinstallation einen
Zähler an (`waermepumpe_01`), zeigten deren Pfade damit auf die **erste**
Installation — gemeinsame `geheim.json` mit den Erneuerungsmerkmalen dreier
Herstellerclouds, gemeinsames Protokoll, gemeinsamer Datenordner.

Zwischen beiden steht jetzt der Ablageort dieser Datei: installiert liegt sie
unter `htmlauth/plugins/<ordner>/`. Der feste Name greift erst, wenn auch das
nachweislich keinen Plugin-Ordner ergibt.

Dreizehn Punkte aus einer Durchsicht. Sieben trafen zu, drei teilweise, drei
nicht. Alles wurde nachgestellt, bevor etwas geändert wurde.

### Die Sicherung beim Upgrade wurde nie zurückgespielt

Trifft zu, und zwar deutlicher als beschrieben. `preupgrade.sh` legte
`geheim.json.vorher` **neben das Original in denselben Ordner**, und
`postupgrade.sh` löschte die Kopie anschließend nur wieder. Eine Sicherung,
die angelegt und dann weggeworfen wird, ist keine — sie ist eine zweite
Ausfertigung der Zugangsdaten, die eine Weile herumliegt. Die
Hauptkonfiguration `waermepumpe.json` wurde gar nicht erst gesichert.

Jetzt werden beide Dateien gesichert und zurückgespielt, und zwar nur, wenn
die Datei im Ziel fehlt oder leer ist — eine vorhandene, gefüllte
Konfiguration ist die aktuellere. Beide Wege nachgestellt (mit und ohne
Arbeitsordner), Ergebnis jeweils: beide Dateien wiederhergestellt, Rechte
0600, kein Merker und keine `.vorher`-Altlast übrig.

Zum Sicherungsort eine Berichtigung: der übliche Zusatz, man solle `$1`
nehmen, das sei der Pfad des Installers, trifft nicht zu. `$1` ist eine
zehnstellige Zufallskennung (`&generate(10)` in `plugininstall.pl`); der
absolute Arbeitsordner kommt als **sechstes** Argument.

### `Undefined array key` im Webhook

Trifft zu. Die Prüfschleife arbeitete mit einem Ersatzwert, die Zeile danach
griff unmittelbar auf `$_GET['k1']` und `$_GET['k2']` zu. Da die Bedingung
darüber ausdrücklich zulässt, dass nur **eine** Klemme genannt wird, war das
leicht zu treffen. Gemessen, jeweils bisher gegen jetzt:

| Aufruf | bisher | jetzt |
|---|---|---|
| nur `k1=1` | `k1=1 k2=0` + **Notice/Warning** | `k1=1 k2=0`, keine Meldung |
| nur `k2=1` | `k1=0 k2=1` + **Notice/Warning** | `k1=0 k2=1`, keine Meldung |
| `k1[]=1` | abgewiesen + **Array to string conversion** | sauber abgewiesen |

Beides landete mitten in der Klartextantwort, die Loxone einliest.

### Weitere zutreffende Punkte

**Keine Log-Rotation.** `wp_log()` hängte unbegrenzt an — bei einem Lauf je
Minute rund eine halbe Million Zeilen im Jahr. Jetzt wird ab 512 kB auf die
letzten 300 Zeilen gekürzt.

**Token-Dateien nicht atomar.** Fünf Stellen schrieben mit
`file_put_contents`, obwohl `wp_json_schreiben()` (temp + rename) daneben
liegt: die drei Token-Dateien, die MELCloud-Schlüsseldatei und die
Zustandsdatei. Dazu kam eine, die die Durchsicht nicht nannte — die
**Budgetliste**. In der steht, wie viele Abrufe des Tagesbudgets verbraucht
sind; eine halb geschriebene Datei lässt den Zähler auf null zurückfallen,
und dann wird munter weiter abgerufen, bis der Hersteller sperrt.

**`strlen()` bei UTF-8.** Zählt Bytes; Parameternamen mit Umlauten wurden
früher abgewiesen, als die Grenze es hergibt. Gezählt wird jetzt mit PCRE
(`/./us`) — **nicht** mit `mb_strlen`: mbstring ist eine eigene Erweiterung,
die dieses Plugin nirgends anmeldet und sonst nicht benutzt.

**Unvollständige Bereinigung beim Deinstallieren.** Jetzt geht der ganze
Datenordner weg (dort liegen auch die erneuerbaren Anmeldemarken der drei
Herstellerclouds — ohne Passwort ein gültiger Zugang), dazu die
Arbeitsdateien auf der Ramdisk. Der Hinweis nannte `/tmp/abruf.lock`; die
Datei liegt tatsächlich in `/run/shm/waermepumpe/` — `wp_tmpdir()` legt seit
jeher einen eigenen Unterordner an.

**`try ... finally` um die Sperre.** Eingebaut, allerdings mit anderer
Begründung als angegeben: das Betriebssystem gibt eine Sperre beim
Prozessende immer frei, auch beim Absturz. Der Block hilft für den Fall, der
*nicht* das Prozessende ist — seit PHP 7 sind die meisten früheren fatalen
Fehler `Error`-Ausnahmen, und die laufen durch `finally`.

**`ARCHITECTURE=raspberry,x86`.** Auf `false` gesetzt, weil das Plugin reines
PHP ist. Die Begründung stimmt allerdings nicht: der aktuelle Installer liest
`SYSTEM.ARCHITECTURE` zwar aus (`$parch`), benutzt den Wert danach an **keiner
einzigen Stelle** — eine Installation hat er also nie verhindert. Geändert
wurde, weil der Eintrag schlicht unwahr war.

### Was nicht zutraf

**Fehlende cURL-Zeitgrenzen.** `CURLOPT_TIMEOUT` und `CURLOPT_CONNECTTIMEOUT`
sind gesetzt, und der Ersatzweg über `file_get_contents` bekommt `timeout` im
Stromkontext. Beide Pfade waren schon begrenzt.

**`php-json` in `dpkg/apt` ergänzen.** Seit PHP 8.0 ist JSON fest in den Kern
eingebaut und nicht mehr abwählbar; ein Paket dieses Namens ist dort
bestenfalls ein Übergangspaket. Ein Paket zu verlangen, das es auf dem
Zielsystem womöglich nicht gibt, lässt den ganzen apt-Lauf mit einer Warnung
enden — für nichts. **`php-curl`** ist dagegen ergänzt: das ist die
Erweiterung, die `wp_http()` tatsächlich benutzt.

**`TypeError` bei `?form[]=test`.** Es gibt keinen. Gemessen in 7.4 und 8.1:
es gibt „Array to string conversion" (Notice bzw. Warning), `preg_match`
liefert 0, und der Reiter fällt korrekt auf Einstellungen zurück. Der
vorgeschlagene Guss `(string) $_GET['form']` **hilft auch nicht** — eine
Array-in-Zeichenkette-Umwandlung meldet genau dasselbe. Nur eine
`is_array()`-Prüfung schweigt; die steht jetzt dort.

### Nebenbefund: Reiter nur mit JavaScript

Die sechs Flächen bekamen `sm-active` ausschließlich vom Skript — ohne
JavaScript war keine sichtbar, obwohl der Kommentar darüber das Gegenteil
versprach. Reihenfolge, Positivliste und Beschriftung kommen jetzt aus einem
einzigen Feld, und der Server setzt die Klasse selbst; alle sechs Reiter sind
über `?form=…` erreichbar, unbekannte Werte fallen auf *Einstellungen*
zurück.

## Lizenz

**GPL-3.0**. Dieses Plugin steht in keiner Verbindung zu Nibe, Daikin Europe
oder Mitsubishi Electric. MELCloud ist eine inoffizielle Schnittstelle, die von
Mitsubishi Electric weder zugesagt noch geprüft ist.
