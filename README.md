# IPSAdaptiveHeating 0.32

Lokale Heizungsanalyse für IP-Symcon ab 8.1. Die KNX-Grundregelung bleibt unverändert. Dieses Projekt liest Werte, erstellt Wochenplanentwürfe und diagnostische Empfehlungen, steuert aber keine Heizungsaktoren, Pumpen, Mischer oder Wärmeerzeuger an.

## Anlagendokumentation

[Technischer Bestand, Hydraulik, Messstellen und Foto-Erkenntnisse (v0.32)](docs/Anlagendokumentation.md) – inklusive bestätigtem Nopro-Umbau, STB-Aufschrift, S4, Wärmezähler, getrennten Speichern und offenen Zuordnungen.

## Installation

In Symcon unter Kerninstanzen → Modules die Git-Bibliothek dieses Repositorys auf dem Branch main hinzufügen. Instanz IPSAdaptiveHeating innerhalb oder außerhalb des Heizungszweigs anlegen. Die eigene Instanz mit allen Unterobjekten und Links auf ihre Variablen wird beim Scan ausgeschlossen. Die Instanz selbst oder eines ihrer Unterobjekte darf nicht als Heizungs-Elternobjekt ausgewählt werden. Heizungs-Elternobjekt auswählen, Änderungen übernehmen, dann Räume automatisch ergänzen und die Konfiguration neu öffnen. Alternativ eine lokale JSON-Profil-Datei über die Import-Aktion auswählen. Die Datei enthält RoomProfiles, SchedulePoints und optional RootID, OutdoorID, FlowID, ReturnID, FlowTargetID, PumpID, PumpRequestID sowie LearningStart. Sie wird nicht an GitHub gesendet.

Die Erkennung unterstützt die Zweige Ist, Soll, Basissollwert, SollwertTaster, Stellgröße, Zentral und Status. Links werden auf die Zielvariablen aufgelöst. Nicht eindeutige Zuordnungen bleiben sichtbar. Die Profilfelder erlauben individuelle Sensor- und Stellgrößen-Auswahl, Heizungsart, Reglerprofil (ABB extern, MDT .02, MDT .03), Bodenbelag, Komfortwunsch, Tagzeiten und Mindest-Sollwert. Die Reglerprofile kennzeichnen die Topologie; es gibt keine aktorspezifischen Schreibbefehle.

## Wochenpläne

Die Liste der Sollwertwechsel gilt als Entwurf. Wochentage 1–7; Uhrzeit HH:MM; Modus Comfort, Eco, Standby oder Fixed. Die Modi verwenden die Werte des jeweiligen Raumprofils, Fixed den expliziten Target-Wert. Ein aktivierter Mindest-Sollwert begrenzt den Vorschauwert auch nachts. Ohne Planpunkt gibt es keinen neuen Sollwert. Die bestehende Zeitsteuerung bleibt unverändert.

## Analyse

- Optionaler Live-Scan alle fünf Minuten, Archiv-Analyse alle 30 Minuten oder manuell.
- Rollierend maximal sieben Tage; optional späterer Lernbeginn. Keine Daten vor dem ersten belegten Archivintervall.
- Zeitgewichtete Archivwerte, Datenabdeckung, Heizpausen, Temperaturtrend und zentrale Vorlauf-/Rücklaufwerte. Unplausible Werte werden verworfen. Ein Sollwert- oder Stellgrößenkandidat ist keine bestätigte Stellwertvorgabe.
- HTML-Raumübersicht, JSON-Diagnose und Planvorschau. Empfehlungen sind heuristisch, nicht selbstlernende automatische Ansteuerung. Ohne Bodenfühler ist keine tatsächliche Bodenoberflächentemperatur bekannt.
- Keine API-Aufrufe, keine KI-Kosten. Keine Änderungen an vorhandenen Wochenplänen oder Fremdvariablen.

## Tests und Grenzen

`php tests/test.php` prüft die isolierten Berechnungen. Integration mit einer realen Symcon-Instanz ist separat zu verifizieren. Vor einer späteren aktiven Regelung sind Reglerquellen, vorhandene Wochenpläne, Sensoraktualität, Schutzfunktionen und zulässige Bodenoberflächentemperaturen fachlich zu prüfen. Der technische Temperaturbegrenzer wird nicht verändert oder durch Software ersetzt.

Persönliche Anlagenkonfigurationen, Skript-Backups, ETS-Berichte, IDs und Zugangsdaten gehören nicht in dieses öffentliche Repository.

## Anlagenkonfiguration übernehmen (v0.7)

Wenn eine lokale Datei `config/Anlagenkonfiguration.json` im Modulordner existiert, kann sie mit der gleichnamigen Aktion in die Instanz übernommen werden. Vorher ungespeicherte Änderungen übernehmen. Die Aktion ergänzt fehlende Raumprofile, deren Wochenplanentwürfe und noch nicht konfigurierte Zentralvariablen; bereits vorhandene Raumprofile, Wochenplanentwürfe und Zuordnungen bleiben bestehen. Die Instanzkonfiguration wird neu geladen. Nicht vorhandene Variablen werden gemeldet. Die erkannten Zuordnungen sind in der Diagnose zu prüfen. Es erfolgen keine Schreibzugriffe auf KNX oder bestehende Heizungswochenpläne. Keine persönlichen Konfigurationsdateien in öffentlichen Repositories speichern.

Der Regressionstest `php tests/scan_exclusion.php` verwendet einen simulierten Objektbaum für die Platzierung innerhalb und außerhalb des Heizungszweigs, den Ausschluss eigener Unterobjekte und Links sowie die Ablehnung eines ungültigen Scan-Roots.

## Ein-Klick-Import (v0.9)

Die Aktion „Alles automatisch aus Objektbaum übernehmen“ liest den aktuellen Heizungszweig und die bestehenden Wochenplanereignisse. Bekannte Bodenbeläge, Reglerprofile, Tag-/Nachtzeiten und Komfortvorgaben aus der lokalen Anlagenkonfiguration korrigieren zuvor leer erkannte Raumprofile. Gespeicherte plausible Komfortwerte aus dem Heizungszweig haben Vorrang; ein gesetztes Minimum wird berücksichtigt. Die Aktion erneuert Raumprofile und Wochenplanentwürfe; manuell bearbeitete Entwürfe können dabei überschrieben werden. Nicht eindeutig übertragbare Wochenpläne werden gemeldet, vorhandene Entwürfe dieser Räume bleiben bestehen. Die originalen Heizungsereignisse bleiben unverändert. Eine erfolgreiche Übernahme startet einen Live-Scan und lädt das Formular neu. Archivanalysen laufen weiterhin über den konfigurierten Timer. Die anderen Importaktionen sind nicht mehr im Formular sichtbar.

## Diagnose v0.10

Nach der Übernahme wird eine neue Archivanalyse angefordert. Das Dashboard wird auch bei Live-Scans aktualisiert und kennzeichnet den Archivstand. Reine Statusobjekte sind keine Räume. Bei fehlender Archivabdeckung ist die längste Pause unbekannt. Der aktuelle Wochenplanstatus wird separat vom Entwurf angezeigt; Abweichungen werden gemeldet, nicht korrigiert. Die Heizungssteuerung bleibt unverändert.

## Gesamtanalyse v0.11

„Alles aktualisieren und Gesamtanalyse (JSON) herunterladen“ erstellt einen frischen Live-Scan und eine 7-Tage-Auswertung im selben Durchlauf. Die Datei `IPSAdaptiveHeating_Analyse.json` enthält Modulversion, Zeitstempel, Status, Heizungs-Einstellungen, Raumprofile, Wochenplanentwürfe, Zuordnung, Vorschau, Archivstatistiken, Live-Werte und zusammengefasste Warnungen. Sie wird über die Symcon-Konsole lokal heruntergeladen; keine externe Übermittlung. Der gleiche Export steht nach jeder erfolgreichen Archivanalyse unter der String-Variable „Gesamtanalyse für ChatGPT (JSON)“ zur Verfügung. Das Formular verwendet den seit Symcon 7.0 dokumentierten Data-URL-Download. Bei einem Fehler wird kein alter Bericht als frisch heruntergeladen. Die Aktualisierung ändert keine gespeicherten Profile, keine Heizungsereignisse und keine KNX-Werte. Die separate Importaktion dient weiterhin der bewussten Neueinrichtung und ist für reguläre Analysen nicht erforderlich. Vor der Aktualisierung noch nicht gespeicherte Änderungen übernehmen. Der Bericht enthält keine vollständigen Backups, Skripte oder Zugangsdaten, aber anlagenspezifische Diagnosedaten; vor Weitergabe prüfen. Test: `php tests/diagnostic_report.php`.

## Thermische Beobachtungen v0.12

Das Archiv meldet jetzt den tatsächlichen Logging-Status der relevanten Kandidaten und Zentralvariablen. Ein vor dem Auswertungsfenster gespeicherter Änderungswert wird nur für seine von Symcon gemeldete Dauer innerhalb des Fensters berücksichtigt (BoundaryRecordUsed); kein Schreiben oder künstliches Auffüllen historischer Daten. Ein expliziter Lernbeginn begrenzt auch die Abfrage dieses Randwerts. Bei Lernbeginn 0 ist kein Einzugsdatum bekannt. Das Modell bildet stündliche, mindestens zu 90 % abgedeckte Zeitmittel und vergleicht aufeinanderfolgende Stunden mit Heizanforderung (>=5 %), nach einem Rückgang auf nahezu 0 %, und während drei Stunden ohne Anforderung. Außentemperatur und Vorlauf werden als begleitende Mittelwerte erfasst; es ist keine kausale Regression oder Vorhersage. Temperaturanstiege ohne Anforderung sind Hinweise, keine Beweise für Fremdwärme. Die Qualitätsstufen beruhen auf heuristischen Mindeststichproben; keine Garantie der Modellgüte. Kein Bodenfühler, keine automatische Regelung. JSON-Export und Dashboard enthalten die Beobachtungen. Test: php tests/thermal_model.php.

## Erweiterte Diagnose v0.13

Der Archiv-Assistent listet fehlende oder nicht bestätigte Logging-Zuordnungen im JSON und zählt sie im Dashboard. Er ändert keine Archiveinstellungen. Sollwertarchive werden, sofern vorhanden, als separate Zeitreihe ausgewertet. Das Prognoseexperiment verwendet stündliche Mittelwerte, vergangene Stellgrößen, Raum-/Außen-/Vorlaufwerte und den vergangenen Temperaturtrend; die letzten 25 % der chronologischen Stichproben bleiben zum Test zurück. Sollwerte fließen nur bei vollständiger Abdeckung der verwendeten Stichproben ein. MAE, RMSE, Bias, Vergleich mit konstantem Temperaturwert und Trend sowie letzte Testwerte werden exportiert. Das ist kein validiertes Steuerungsmodell. Die Komfortsimulation vergleicht ausschließlich bereits gemessene Tagtemperaturen mit Komfortreferenzen und historischen Sollwerten; sie simuliert keine tatsächliche Änderung der Heizleistung. Die Wochenplanprüfung liest die aktiven Originalereignisse erneut, trennt aktuellen Status, live erwarteten Modus und Entwurf und meldet nicht eindeutig interpretierbare Ereignisse. Eine Ursache für Abweichungen wird nicht behauptet. Bodenkomfortzustände beruhen auf Raumtemperatur und Heizanforderung, nicht auf einer gemessenen Bodentemperatur. Dashboard nach Stockwerken mit Archiv-Minitrend, Modellgüte und Prognosefehler. Keine Änderung von KNX, Ereignissen, Profilen, Sollwerten oder Logging beim Analyse-Export. Test: php tests/advanced_analysis.php.

## Diagnose v0.14

Mehrhorizont-Tests 1/2/4/6 h: chronologische 60/20/20-Zeitabschnitte für Training, Modellauswahl und unabhängigen Abschlusstest, mit Ausschluss grenzüberschreitender Zielwerte. Auswahl zwischen Konstanz, Trend und Ridge ausschließlich anhand des Auswahlabschnitts, nicht des Abschlusstests. Historische Tests mit bekannten Eingängen, keine Freigabe zur Steuerung. Mindeststichproben 36/12/12; fehlende Daten bleiben fehlend. Die bisherigen Ein-Stunden-Statistiken bleiben zum Vergleich erhalten. Tages-/Nachtmittel und beobachtete Erwärmungen ohne Heizanforderung, Pausensegmente (an Fensterrändern ggf. abgeschnitten), keine gemessene Bodentemperatur. Konstantwert-Hinweis ab 24 belegten Stunden ist kein Fehlernachweis. Pumpenlaufzeit und Anforderung nur aus vorhandenen booleschen/0–1-Archivwerten; unbekannte Zeiten bleiben unbekannt. Wochenplanprüfung zeigt Alter und ID des Statuswerts sowie weitere Moduskandidaten, ohne die Ursache zu behaupten. Dashboard zeigt Archivcheckliste, zentrale Auffälligkeiten und Auswahl-/Testresultate. Keine Fremdvariablen oder Archiveinstellungen werden geschrieben. Tests: php tests/multi_horizon.php.

## Automatischer Wochenplan-Entwurf v0.15

Bei ApplyChanges, jedem Scan und jeder Archivanalyse wird der Plan aus den gespeicherten Raumprofilen neu erzeugt. Keller ohne Sauna: keine zusätzliche Komfortheizung vorgeschlagen (Target null, keine Abschaltung und keine Veränderung des Schutzbetriebs). Keller Sauna: ganztägiges Mindestziel 22 °C bzw. höheres vorhandenes Minimum. Übrige Fußbodenheizungsräume: vorhandener Komfortwert am Tag, 0,5 K weniger in der Nacht, vorhandene Mindestziele berücksichtigt. Tag-/Nachtzeiten aus Raumprofilen. Beobachtungsräume erhalten keine Schaltpunkte. Dies ist eine feste, nachvollziehbare Planungsheuristik, keine auf Stellgrößen optimierte Regelung. Automatischer Entwurf getrennt vom importierten Vergleichsplan, der für die Wochenplan-Diagnose unverändert erhalten bleibt. Keine Änderungen an KNX-Werten, Heizungsereignissen oder Schutzfunktionen. Der Entwurf enthält bewusst keine ausführbaren Befehle. Anzeige im Dashboard, Variable WeeklyRecommendation und Gesamtanalyse. Test: php tests/weekly_draft.php.

## JSON-Download v0.16

Der Gesamtexport wird ohne Einrückungen und ohne Verlust von Feldern als kompaktes JSON erzeugt. Das reduziert auch die Base64-Datenmenge im Konsolendownload. Vor der Ausgabe wird die Länge einschließlich Data-URL-Präfix gegen eine Sicherheitsgrenze von 1.000.000 Bytes geprüft (unter dem beobachteten 1-MiB-Konsolenlimit). Falls ein zukünftiger Bericht dennoch zu groß wird, erfolgt keine abgeschnittene Ausgabe; der vollständige frisch erzeugte Bericht bleibt in der Variable DiagnosticReport gespeichert. Die ursprüngliche Analyse und die Wochenplanlogik sind unverändert. Test: php tests/download_size.php.

## Langzeitdiagnose v0.17

Das Formular zeigt automatisch generierte Planwerte (Mo–So), Regler-Soll, Differenz, Minimum und Archiv-Checkliste als nicht editierbare Tabellen. Der Download bleibt kompakt; die Anzeige wird beim Öffnen und manuellen Download aktualisiert. Gespeicherte Einstellungen sind die Grundlage, nicht noch ungespeicherte Formulareingaben. Kelleranalyse liest einmal pro Kalendertag bis zu 28 Tage aus vorhandenen Temperatur- und Stellgrößenarchiven (7/14/28 Tage, tatsächliche Abdeckung, Lernbeginn beachten), ohne Messwerte zu ergänzen oder die Heizstrategie auszuführen. Ein lokales Modul-Attribut speichert maximal 56 Tages-Snapshots mit Modellfehlern; der Export enthält maximal 8 nicht überlappende historische Vergleichsfenster pro Raum, keine rückwirkend erfundenen Modelltests. Die Signatur trennt geänderte Variablenzuordnungen und Lernbeginn. Der laufende Sieben-Tage-Test bleibt erhalten. Mindestziel und Reglerabweichung, mögliche Fremdwärme ohne Ursachenzuordnung, stündliche Pumpen-/Anforderungsvergleiche sowie Vorlauf/Rücklauf-Differenz und priorisierte Hinweise ergänzen die Diagnose. Fehlende Archive bleiben unbekannt. Keine Änderungen an KNX, fremden Variablen, Ereignissen, Logging oder Schutzfunktionen. Test: php tests/progress.php.

## Umgebungsdiagnose v0.18

Relative Feuchte wird im Heizungszweig und optional einem ausgewählten zusätzlichen Sensorzweig anhand eindeutiger Raumzuordnung und Feuchtebezeichnung gesucht. Mehrdeutige Sensoren werden nicht automatisch gewählt. Es gibt keine Änderung der Sensorquelle. Taupunkt (Magnus, 0–50 °C, 0 < RH <=100 %) nur bei frischen plausiblen Werten; keine Oberflächenmessung, keine Schimmel- oder Kondensationsfreigabe. 60 % relative Feuchte ist ein momentaner Prüfhinweis. Temperaturfühler werden hinsichtlich Alter, plausibler Werte und Abweichung (>=1 K) bewertet. Raumtemperatur minus automatisches Planziel, Heizanforderungspausen und Trend werden getrennt angezeigt. Tages-/Nacht-Erwärmungsraten ohne Anforderung sind Hinweise, keine Solarzuordnung. Langfristige Modellpräferenz nutzt mindestens zwei ältere nicht überlappende Fenster mit allen Kandidatenfehlern; aktuelle Testdaten sind nicht an der Auswahl beteiligt. Ältere v0.17 Snapshots bleiben erhalten, haben aber noch keine vollständigen Kandidatenfehler. Keine Änderung der Heizungssteuerung, Archivierung oder Schutzfunktionen. Test: php tests/environment.php.

### v0.18 Build 19 – Pumpenbetrieb

Die Anlagenvorgabe ist Dauerbetrieb der Zentralpumpe. Die neue Option PumpContinuousExpected ist standardmäßig aktiv und betrifft ausschließlich die Diagnose. Dauerbetrieb allein erzeugt keine Warnung; Laufzeiten und Messwerte bleiben sichtbar. Ein aktuell gemeldetes Aus bei vorgesehenem Dauerbetrieb wird als Prüfhinweis behandelt. Pumpenanforderung, fehlende Archivierung und Rücklaufdiagnose bleiben getrennt. Keine Pumpenansteuerung.

## v0.19 – Umwelt- und Langzeitkomfortdiagnose

Automatische lokale Suche nach expliziten relativen Luftfeuchte-, Lux- und Wetterstationsmessgrößen außerhalb des Heizungszweigs; keine Raumzuordnung aus beliebigen Prozentprofilen. Mehrdeutige Feuchte-/Wetterquellen bleiben ungeklärt, mehrere Raumlichtmessungen werden getrennt verglichen (maximal drei je Raum). Solar-Einstrahlung in Lux bleibt ein Lichtproxy, keine Umrechnung in Wärmeleistung. Stündliche Licht-/Temperaturassoziation bei geringer Heizanforderung, keine Solarursache bestätigt. Tages-/Nachtreferenz und Minimum aus heutigen Entwürfen werden gegen historische stündliche Raumtemperaturmittel verglichen. 7/14/28 Tage für alle konfigurierten Räume, Feuchte und Taupunkt bei eindeutiger Zuordnung und Archivdaten. Fehlende Stunden werden nicht ergänzt. Langzeitcache täglich bzw. bei geänderten Zuordnungen/Profilen. Häufige Tagabweichung: mindestens 48 belegte Stunden und >=75 % mehr als 0,5 K in gleicher Richtung. Heizpausenstatistik beschreibt beobachtete Temperaturänderungen, keine physikalische Zeitkonstante. Wochenplandiagnose zeigt zusätzlich Basis-/Effektiv-Soll und Statusalter, ohne Ursachenbehauptung. Datenqualität, Sollwertarchiv-Fortschritt und kompakte Handlungshinweise. Alle Heizungs- und Schutzfunktionen unverändert; keine Archivänderungen. Test: php tests/long_diagnostics.php.

## v0.20 – Danfoss P330.15 / optionaler Rücklauf

- Bei dieser Anlagenkonfiguration (Heizungszweig 22841) wird die bekannte ungültige Quelle S6 (24303, 192 °C im ECL-Tool-Export, zuvor 19,2 °C durch fehlerhafte Skalierung) automatisch ausgeschlossen. Die ID bleibt zur Dokumentation und zur Kompatibilität der bisherigen Lernfenster erhalten. Keine Archivabfrage, keine Spreizung und kein Fehler wegen eines absichtlich fehlenden Sensors. Bei einer anderen Anlage kann „Ohne Rücklauffühler auswerten“ gewählt werden. Eine später korrekt angeschlossene, neu zugeordnete Rücklaufvariable darf ausgewertet werden.
- S4 (46944) und S4-Soll (28247) sind der Fußbodenheizkreis; S3 (23818) und S5 (58268) sind der Führungskreis. Niemals S4 mit S5 verrechnen. P330.15-Unterlagen: https://assets.danfoss.com/documents/latest/238551/AQ120086463710de-000601.pdf
- Der Bericht trennt den datierten ECL-Konfigurationssnapshot von frischen IP-Symcon-Werten. Er enthält Vorlauf-Ist/Soll-Abweichung (zeitlich vergleichbare Live-Werte bzw. gepaarte stündliche Mittel), Pumpenstatus und die simultan beobachteten Raum-Stellgrößen. Fernwärmezähler-Snapshot bezieht sich auf die Gesamtstation. Kein Rückschluss auf FBH-Wärmeleistung aus Stellgröße oder Führungskreis, keine automatische Heizkurvenänderung.
- Sauna: Anlagenpräferenz 21–22 °C, Mindestziel 21 °C und konstanter Plan 21,5 °C. Genau das alte Profil (22/22 °C) wird im Analyseentwurf entsprechend interpretiert; bewusst abweichende Profile bleiben erhalten. Bei Bedarf Raumeinstellungen auch in der Konsole auf 21/21,5 °C setzen. Kein KNX-Schreiben.
- Test: `php tests/plant_context.php` sowie bisherige Tests.
- Zusätzlich werden vorhandene, anhand des Elternobjekts verifizierte Variablen (39785 Warmwasser S10, 48770 ECL Heizmodus, 52494 Heizstatus, 55983 Wärmemengenzähler) ausschließlich gelesen. Der Wärmemengenzähler bleibt ein Gesamtstations-Zählerstand, keine FBH-Verbrauchsberechnung.

## v0.21 – Anlagen-, Energie- und Wochenplananalyse

Weiterhin ausschließlich lesend; keine Änderungen an Danfoss, KNX, Ereignissen, Heizkurve, Archiven oder Raum-Sollwerten.

- **Vorlaufspitzen**: Rohdatenintervalle (statt ausschließlich Stundenmittel), Episodenbeginn/-ende, Dauer, Höchstwert, gepaarter Sollwert, tatsächliche Dauer oberhalb der ECL-Snapshot-Grenze und Abweichung >2 K. Bis zu 20 höchste Episoden im Export und Dashboard. S3 und S10 als zeitlich vergleichbare Zusatzinformationen, nur wenn Archivabdeckung vorhanden. Temperaturanstieg am Speicher ist kein bestätigter Ladevorgang.
- **Fernwärme**: Gesamtstationszähler 55983, Differenz belegter Zählerstände je Stunde (letzte 24), Kalendertag, gleitendem Analysefenster und vier abgeschlossenen Kalenderwochen (28 Tage). Datenlücken, widersprüchliche Werte und Zählerrückgänge ergeben keinen künstlichen Verbrauch. Keine Verteilung auf FBH/Warmwasser, keine interpolierte Leistung; Zeitzuordnung nach den aufgezeichneten Zählerständen, ggf. Teilzeiträume.
- **Zusammenhänge**: Außentemperaturklassen in 5-K-Schritten, zeitgleiche Raum-Stellgrößen aller zugeordneten FBH-Räume, Vorlauf, Pumpensignal und belegte Zählerdifferenzen. Stunden mit geringer Anforderung und warmem Vorlauf getrennt, kein Nachweis geschlossener Ventile oder unnötiger Wärmezufuhr. Speicher-Temperaturanstiegsstunden nur als Indiz.
- **Wochenplan**: letzter berechneter Schaltpunkt, tatsächliche Ereignis-Laufzeiten (soweit verfügbar), Statuszeitstempel, Betriebsart- und Sollwerttaster-Indizien. Ursachen und manuelle Übersteuerung nur bei gesichertem Ursprung belegbar; keine automatische Korrektur.
- **Heizkurvenstudie**: tägliche kompakte Fenster (max. 56 Tage), mindestens zwei voneinander getrennte volle, ausreichend abgedeckte Sieben-Tage-Fenster unter gleicher Zuordnung und Planung. Gemeinsame Außentemperaturklasse, geringere Heizanforderung, vorhandene Komfortdaten und keine Vorlaufspitzen sind Voraussetzungen für einen rein manuellen Optimierungs-Prüfhinweis. Keine automatische Temperatur-/Heizkurvenänderung; keine Bodentemperaturmessung. Beginn der neuen Studienhistorie mit 0.21; bestehende Lernhistorie unverändert.
- Archivierungs-Assistent meldet fehlende Zuordnung/Archivierung bereits vorhandener Danfoss-Kontextwerte. Archivdaten für 28 abgeschlossene Kalendertage werden einmal täglich zwischengespeichert. Aktuelle Analyse und Konfigurationstabellen zeigen neue Diagnosefelder, ohne zusätzlich Geräte anzulegen.
- Tests: `php tests/plant_diagnostics.php` und alle bestehenden Tests.

## v0.22 – Vorlaufmuster, Danfoss-Zusatzsignale und konstanter Wochenplan

- Vollständige Episodenstatistik statt Schlussfolgerungen aus den höchsten 20 Spitzen: lokale Spitzenstunde, tatsächliche Dauer, Schwere und Archivabdeckung. Zeitliche Korrelation mit belegten Modus-/Statuswechseln (±30 min zum Beginn), nicht automatisch Ursache.
- Wechselnde Ist-Soll-Abweichungen von mindestens ±2 K: mindestens sechs alternierende Auslenkungen, 2–30 Minuten zwischen Anfängen, keine Archivlücken. Heuristische Muster, keine Regler- oder Fehlerdiagnose.
- Bestehende Modbus-Adressinstanzen am bekannten Gateway 27526 werden ausschließlich gelesen. PNU 3995/3996 (Adressen 3994/3995, INT16 /100) liefern geschätzte M1/M2-Positionen, keine tatsächliche Ventilrückmeldung. Ferner PNU 4202/4212 (WW-Modus/Status), 4205/4215 (Führung), 15253 (Führung Soll, /100), 4010 (Relais 5, Ausgang, möglicher Ladepumpenbefehl). PNU minus 1 wie in der vorhandenen ECL-Zuordnung. Bei fehlender eindeutiger Quelle oder nicht passender Skalierung: Diagnose statt Änderung. P330.15-Hydraulikschema und elektrische Anschlüsse: [Danfoss Betriebsanleitung](https://assets.danfoss.com/documents/latest/238551/AQ120086463710de-000601.pdf). Die physische Zuordnung und tatsächliche Pumpenladung müssen vor Ort bestätigt werden; Warmwasser-Zeitprogrammstatus ist kein Ladenachweis.
- Alle Signalquellen, Archivstatus, Zeitabdeckung, Spitzenbezug und (wenn belegbar) Relais-Einschaltintervalle im Bericht. Fehlende Archive sind unbekannt. Keine automatische Einrichtung von Adressinstanzen, keine automatische Archivaktivierung.
- Konstante importierte Wochenpläne: tatsächliche Moduswechsel von wiederholten gleichartigen Punkten unterscheiden. Statusabweichungen bleiben sichtbar, sind aber kein Nachweis versäumter Schaltvorgänge.
- Getrennte Beurteilung von Raumkomfort relativ zum Entwurf und zentraler Vorlaufregelung. Balkendarstellung der abgeschlossenen sieben-Tage-Zeiträume und bis zu 28 Kalendertage für den Gesamtstationszähler.
- Lern- und Studienhistorie bleiben erhalten; unveränderte Kernzuordnungs-Signatur. Keine KNX-/Modbus-Schreibaktionen, keine Rücklauffühlerabhängigkeit und keine automatische Heizkurven-/Sollwertänderung.

## v0.27 – Kachelofen, offene Wärmeverbindungen und Ursachenanalyse

- Bei bekannter Anlage: gemeinsamer Kachelofen in EG Gang, Wohnzimmer, Küche;
  offene Verbindung zwischen Küche und Wintergarten. Im Formular kann eine
  andere Raumtopologie als JSON hinterlegt werden (leer = automatische bekannte
  Anlage, `{}` = keine Gruppen). Keine Raumprofile oder Sollwerte ändern.
- Vermutete Ofen-Aufheizphasen aus gemeinsamem Temperaturanstieg von mindestens
  0,25 K über zwei Stunden in mindestens zwei belegten Räumen, gleichzeitig
  sehr geringer FBH-Anforderung (max. 1 % stündliches Mittel in vier Stunden).
  Lücken werden nicht überbrückt; Helligkeit wird nur als Kontext gewertet.
  Stundenmittel zeigen **nicht** den exakten Anzündzeitpunkt. Fremdwärme,
  Restwärme, Personen und andere Einträge bleiben alternative Erklärungen.
- Raumdiagnose zählt belegte Stunden über dem tatsächlichen archivierten
  Reglersoll bei 0 % Stellgröße und längste zusammenhängende Phase. Offene
  Verbindungen werden über Temperaturgefälle und gemeinsames Erwärmen beurteilt,
  ohne Luftstrom, Ventilposition, Fremdwärmeleistung oder Ursachen als gemessen
  zu behaupten. Neue Status-/Formulartabellen und Gesamtanalyse enthalten die
  Beobachtungen. Bekannte Kachelofen-/Verbundräume zählen nicht als positiver
  Nachweis ausreichender Heizkurve; Untertemperatur bleibt relevant.
  Heizkurvenstudie verwendet deshalb eine neue Vergleichssignatur; bisherige
  Raumprognosen und allgemeine Lernsignaturen bleiben erhalten.
- Danfoss: Vorlaufspitzen nach Relaiszustand und M1/M2-Stellungsbereichen gegen
  die gesamte zeitgleich belegte Archivdauer vergleichen; Speicheranstieg bei
  **allen** Episoden auswerten. Abdeckung und kurze Beobachtungen kennzeichnen.
  Zusätzliche Signale: P1/P2-Reglerausgänge und S10-Sollwert; PNU 4205/4215
  bleiben Kreis-5-Kandidaten, nicht als Führungskreis bestätigt.
- Konstante Wochenpläne mit abweichendem Reglerstatus getrennt von
  zeitabhängigen Schaltpunktprüfungen zählen. Keine Diagnose als bestätigter
  Zeitprogrammfehler. Keine automatische Änderung an KNX, Modbus oder Archiven.

## v0.26 – Symcon-Größenlimit für Analyse und Export

- Interne 7-Tage-Analyse und Gesamtanalyse behalten alle Felder; Speicherung als
  kompaktes JSON ohne Einrückungen. Konfiguration und Lernsignaturen bleiben unverändert.
- Größenprüfung in Bytes vor dem Schreiben: höchstens 1.000.000 Bytes je Ausgabe
  (Reserve unter 1 MiB). Bei sehr großen Analysen automatisch verlustfreies,
  per SHA-256 geprüftes gzip/Base64 in einem gültigen JSON-Container.
  Der Live-Scan und die Diagnosetabellen können beide Formate lesen.
- Der Download ist ebenfalls begrenzt; wenn die normale Data-URL zu groß ist,
  wird der vollständige Bericht als komprimierter JSON-Container angeboten.
  Zum Auswerten den Container unverändert übergeben (Schema
  `IPSAdaptiveHeating.CompressedJSON`, Payload gzip+base64).
- Falls auch der komprimierte Bericht die Grenze überschreitet bzw. gzip nicht
  verfügbar ist, wird der alte Bericht nicht überschrieben; der Status meldet
  den Fehler explizit. Keine stillschweigende Kürzung, keine Heizungsänderung.

## v0.25 – Erweiterter Hydraulikplan und Danfoss-Betriebswerte

- Ergänzt die Anlage um Heizungs- und Warmwassermodus, Sollwerte,
  Heizkurve, Sollwertgrenzen, Zählervolumen, den P8-Ausgangskandidaten
  und bestätigte Tagesverbrauchswerte. Zusätzliche Daten kommen aus dem
  qualitätsgeprüften IPSDanfossECL-JSON (eindeutig aktives Modul am selben Gateway).
- SVG-native Animation aktiver Rotoren und Fließpunkte; CSS-Alternative und
  statische Ansicht im Formular wählbar. Kein Pumpendrehen bei unbekanntem
  oder AUS-Zustand, kein Primär- oder Solarfluss bei gemessenem Nullwert.
- Weiterhin keine Steuerbefehle und keine Annahme eines vorhandenen S6-Fühlers.
  Der P8-Ausgangskandidat wird nicht automatisch als Pumpenlauf bestätigt.

## v0.24 – Quellen nach Danfoss-Vollscan

- Automatische Erkennung vorhandener UINT16-Reglerausgänge (P1, P2, P5);
  Relais 5 steht damit auch der Vorlaufdiagnose zur Verfügung. Die Anlagenschema-
  Anzeige unterscheidet Reglerausgang und echte Pumpenstatusmeldung.
- Die Primäranimation und automatisch erkannten M-Bus-Messwerte werden nur
  bei frischem bestätigtem Standard-Datensatztyp (0–3) und gültiger Zähleradresse
  freigegeben. Ein fehlender Zählerstatus wird weiterhin als unbekannt angezeigt.
- P8 bleibt eine manuell zu bestätigende Zuordnung. Kein Rückgriff auf S6.
  Keine Änderung an Heizungsparametern, Adressinstanzen, Archiven oder Raumplänen.

## v0.23 – Animiertes Live-Anlagenschema (Fernwärme und Solarthermie)

- Neue eigenständige Webinhalt-Variable **Anlagenschema – Live** im Modulobjekt. Nach Aktualisierung und Übernehmen der Instanzkonfiguration wird sie automatisch angelegt; in Kachelvisualisierung/WebFront als Webinhalt verlinken. Kein zusätzliches Skript oder externer Webserver nötig. Aktualisierung standardmäßig alle 30 Sekunden, konfigurierbar 15–60 Sekunden. Eigener leichter Timer, keine zusätzliche Archivabfrage.
- P330.15 und UVR610 mit zwei bestätigten getrennten Warmwasser-/Solarspeichern, drei Kollektorfeldern, Reglerausgängen P1/P2/P5/P8/A1/A2, S1/S3/S4/S5/S10, optionalen M1/M2-Schätzpositionen und gemeinsamen Durchflussmessstellen. Ungeklärte hydraulische Verbindung der Speicher nicht eingezeichnet. S6 (#24303) bleibt ausgeschlossen.
- Weiße bewegte Punkte: positiver frischer gemessener Durchfluss in gemeinsamer Leitung; gelbe Punkte: erwarteter Fluss aus frischer Pumpen-/Ausgangsmeldung, nicht nachgewiesene Strömung. Bei Solar-Gesamtdurchfluss 0 keine Fließanimation, selbst wenn eine Pumpe EIN meldet. Bei unklarer Dachventilposition keine Animation des betreffenden Kollektorfelds. Pumpenrotoren drehen bei EIN-Meldung; gekrümmte Richtungspfeile und je Pumpe CW/CCW konfigurierbar. Drehrichtung/Drehzahl und Fließgeschwindigkeit symbolisch, keine Messung. Bei reduzierter Bewegung im Betriebssystem werden Animationen unterdrückt.
- Bekannte Installationsquellen nur bei bestätigt zugeordnetem Heizungszweig, Elternobjekt, Variablennamen und (Solar) Solar-Unterbaum. Optionale vorhandene Modbus-Instanzen am Gateway 27526: FC04, korrekter Typ/Faktor/Byteorder, keine Schreibfunktion, genau eine Quelle. Keine neuen Modbus-Instanzen. Primär-Durchfluss/Leistung und P1/P5 bleiben ohne passendes Signal unbekannt; P8 muss als verifizierte Variable zugeordnet werden. P2 bevorzugt KNX-Status 51099; bei alter Meldung gegebenenfalls frisches vorhandenes ECL-Ausgangssignal. Pumpleistung oder Reglermodus kein Ersatz für Durchfluss.
- In der Konfiguration unter „Live-Anlagenschema“ lassen sich einzelne Quellen durch bereits korrekt skalierte Variablen überschreiben (ID 0 deaktiviert die Quelle) und die sechs symbolischen Drehrichtungen separat einstellen. Normalwerte maximal 300 s alt (Gesamtenergie 600 s; ereignisgesteuerte KNX-P2-Rückmeldung 24 h). Alte, fehlende, inaktive oder widersprüchliche Quellen werden als unbekannt behandelt. Bei gemeldetem M-Bus-Status != 0 keine Messwertanimation der Primärleitung.
- Eigene JSON-Variable **Anlagenschema – Messquellen (JSON)** mit Quellstatus, ID, Zeitstempel, Gültigkeit und Animation. Read-only-Tabelle im Formular zeigt den Stand beim Öffnen. Gesamtanalyse enthält zusätzlich eine getrennt datierte kompakte Live-Momentaufnahme, ohne diese mit Archivdaten gleichzusetzen. Keine Änderung der vorhandenen Lern- und Studien-Signatur, Heizungssteuerung, KNX, Modbus, UVR610, Archivierung oder Wochenplanlogik. Vorhandenes Dashboard bleibt bestehen.
- Tests: `php tests/plant_schema.php`, `php tests/plant_schema_module.php` und bisherige Tests.

## v0.28 – Hafnertec AFD (ESP32 / MQTT)

Die bereits angelegte MQTT Server Device-Instanz `hafnertec/afd/snapshot` wird
lesend übernommen (bekannte Anlage: 18485, unter 10254 / 18760; andernfalls im Modul unter
Kachelofen den **Snapshot-Instanz** auswählen). Erwartet die von Symcon
dekodierten Kinder `measurements`, `raw` und die Metadaten von Firmware 0.3.0.
Keine IP-Adresse, kein WLAN-Kennwort und keine MQTT-Zugangsdaten erforderlich.
Keine zweite MQTT-Verbindung, keine neuen doppelten Messwertvariablen.

* Alle Messwerte, Rohwerte, Zeitstempel und Quell-IDs stehen im kompakten
  `AFDStatus`-JSON (Kachelofen – Status und Historie) und in der Gesamtanalyse.
* Unabhängiger 30-s-Auswertungstimer; MQTT-Gateway-Heartbeat, Messwertalter,
  gültiger Snapshot, Sequenz und expliziter Offline-Status werden geprüft.
* Abbrandbeginn wird nur aus kontinuierlich beobachtetem Übergang von
  Ruhe/Ende zu Start bzw. Abbrand und anschließender Abbrandphase erfasst;
  beim ersten Snapshot in der Schließ-/Glutphase wird kein Start erfunden.
  Lücken, Neustarts und unbekannte Zustände unterbrechen die Beobachtung.
  Gezählt werden beobachtete Starts ab Installation; Zeitauflösung durch
  60-s-ESP32-Abfrage beschränkt. Keine angenommene exakte Zündzeit.
* Aktuelle/letzte beobachtete Spitzentemperatur, Start und Ende, Dauer bei
  vollständiger beobachteter Episode, maximal 128 Start-Ereignisse im
  Modulzustand, die letzten 20 im Export.
* Raumtemperaturänderungen während einer beobachteten Episode werden aus
  den bereits zugeordneten Sensoren aufgenommen (EG Gang, Wohnzimmer, Küche,
  Wintergarten indirekt). Kein kausaler Nachweis und keine erfundene kWh-Einsparung.
* Der Kachelofen erscheint im bestehenden Live-Anlagenschema
  Heizung & Solarthermie und in der Heizungsübersicht. Alte Werte werden
  bei fehlender Aktualität nicht als aktuelle Temperatur ausgegeben.
* Alexa verwendet die separate geprüfte Statusvariable, keine
  direkten Bluetooth-/MQTT-Schreibbefehle. Die vorhandene RoomsCatalog
  Heizungsfreigabe bleibt maßgeblich.

Archivierung: Bevorzugt die vorhandenen **Einzel-Topic-Variablen**
fireRoomTemperature, burnOffStateRaw, operationCycles, statusFlags,
maxFireRoomTemperature und maxBoardTemperature (Liste samt IDs im Status).
Einzel-Topics werden bei neuen erfolgreichen Abfragen aktualisiert, während der
Snapshot auch bei Fehlern mit alten Messwerten aktualisiert werden kann.
Snapshot-Qualität, Gültigkeit, Sequenz und letzter Versuch ergänzen die Auswertung.
Nur ein Archiv je Messsignal, keine parallele Archivierung von measurements/raw.
Archivierung nicht automatisch aktivieren. Die neue Historie beginnt mit der tatsächlichen Beobachtung.

### v0.29 – bestätigte AFD-Objektzuordnung

Snapshot #18485 anhand der vollständigen Objekt-ID-Liste korrigiert; automatische Suche im bekannten MQTT-Zweig #18760. Archivempfehlungen bevorzugen die erfolgreichen Einzel-Topics gegenüber heartbeat-aktualisierten Snapshot-Messfeldern.

## v0.30 – AFD-Archiv, Wärmewirkung und Danfoss-Vertiefung

- Die Gesamtanalyse übernimmt Version und Build aus der installierten
  `library.json`. V0.30/Build 31; bisherige IDs, Lernsignaturen und Regelparameter bleiben erhalten.
- Bei vollständiger Analyse wird die AFD-Historie ab Lernbeginn, maximal ab
  Mitternacht vor 30 Tagen, aus vorhandenen Archiven rekonstruiert.
  **Benötigt** werden Feuerraumtemperatur (41194), Abbrandstatuscode (17255),
  Snapshot-Sequenz (52170), Gültigkeit (23532) und letzter Abfrageerfolg (33808)
  in der bekannten Installation. Die Zuordnung wird zur Laufzeit aus dem lokal
  geprüften MQTT-Baum gewonnen. Archivstatus je empfohlenem Signal steht im
  JSON und der Heizungsübersicht; bereits geloggte dekodierte Temperatur- und
  Statuscodefelder können als Fallback dienen. Keine automatische Archivierung.
- Archivrekonstruktion: nur neue Sequenzwerte mit gültigem Snapshot und
  erfolgreichem letztem Versuch, Zeitlücken und Sequenzsprünge/-reset trennen
  Beobachtungen. Ein Erstwert während eines Abbrands ist kein Heizstart.
  Codierung der AFD-Firmware 0.3.0/Schema 1. Sekundenauflösung des Archivs:
  Zustand zwei Sekunden nach Sequenzzeitpunkt, keine behauptete atomare
  MQTT-Aufzeichnung und kein exakter Anzündzeitpunkt.
- Tages-, Kalenderwochen- und Monatszahlen zeigen **beobachtete** Starts und
  Enden, kontinuierlich belegte Zeit und Abdeckungsgrad; bei fehlender
  Beobachtung unbekannte statt Null-Werte. Live beobachtete Starts bleiben
  getrennt von Archivstarts, nicht addiert. Maximal 24 jüngste Ereignisse
  mit Details, Zählung über alle beobachteten Episoden.
- Grafische Feuerraum-Abkühlkurve nach belegtem Abbrandende sowie vier zugeordnete Räume bei
  Start und +1/2/4/6/8 h; kein Fortschreiben über Lücken oder einen
  weiteren beobachteten Heizstart. Raum/Station-Kontext stammt aus dem
  vorhandenen Sieben-Tage-Archiv. Fernwärme Gesamtstation jeweils sechs
  Stunden vorher/nachher, nur bei belegten Zählergrenzen; Außentemperatur
  und AFD-Abdeckungsgrad als Kontext. Keine kausale Energiebilanz des Ofens.
- Neue gemeinsame, zeitgleiche Vorlaufüberschreitungs-Auswertung nach
  M2-Positionsgruppen und P5-Ausgang, einschließlich belegter Dauer und
  Expositionsanteil. Geschätzte Ventilstellung bzw. Ausgang sind kein
  Nachweis von hydraulischem Durchfluss, Speicherladung oder Ursache.
- Kompakte Historie in der bestehenden Heizungsübersicht, AFDStatus,
  Live-Anlagenschema und Gesamtanalyse, mit Datenstand und ohne separate
  Sensorvariablen. Die 30-s-AFD-/Live-Timer lesen keine langen Archive;
  neuer Archivstand beim vollständigen Lauf (automatisch alle 30 min
  sofern AutoAnalysis aktiv). Bestehende Download-/Größenbegrenzung gilt weiter.
- Regression: `tests/afd_archive.php`, `tests/plant_diagnostics.php`,
  `tests/diagnostic_report.php` und alle vorhandenen Tests.


## v0.31 – Dokumentierter Bestand, Nopro-Umbau und Temperaturreferenzen

- Anlagenfotos und bestätigter Nopro→ECL-Umbau als getrenntes Anlageninventar; keine Übernahme historischer Verdrahtung.
- ECL-Funktionsschema mit S4 nach FBH-Pumpe, STB-Aufschrift 50 °C, SONOMETER 1100, M1/M2/P1/P5/P8 mit offenen Zuordnungen. Primär-/Sekundärkreis getrennt; keine Zuordnung unbekannter Speicherfühler.
- S4 >= 50 °C im Archiv separat von ECL-Sollmaximum (Snapshot). Abdeckung, Dauer, Episoden, Spitze und längste Episode; keine Auslöseerkennung, keine Sicherheitsfunktion in Software.
- Frische zeitlich vergleichbare Primärspreizung und UVR-Schichtdifferenzen, Durchflussvergleich zum Zähler-Typenschild; keine Berechnung einer FBH-Wärmeleistung.
- Solar-/Warmwasser-Archiv: bestehende identitätsgeprüfte Quellen, pro Ebene Mittel/Min/Max/Abdeckung, gepaarte Stundenmittel, beobachtete Temperaturänderungen und Nacht-Trends. Datenlücken und unbekannte Volumina bleiben unbekannt. Keine kausale Zuordnung von Lade-/Verlustleistung.
- Gesamtanalyse und Dashboard erweitert; bestehende IDs, v0.30 AFD-Analyse und Lernsignaturen unverändert. Kein Anlagen-/KNX-/Modbus-Schreiben, kein Archiv-Setup.
- [Online-Anlagendokumentation](docs/Anlagendokumentation.md). Tests: `php tests/plant_inventory.php` und bisherige Regressionen.

## v0.32 – Regelkreisdiagnose und beobachtete Teilabbrände

Build 33. Bestehende Instanzen aktualisieren (keine Neuinstallation), anschließend die 7-Tage-Analyse neu ausführen. Neue Diagnostik für Sollübermittlung PNU 11500/12500, Führungs-Soll, Reglereinstellungen und zeitlich gerichtete Signalwechsel. STB-Ereignisliste, Nacht-Speicher-Kontext mit Gesamtstation und AFD-Teilbeobachtungen. Das animierte Anlagenschema erhält einen eigenen Sollwertvergleich. Alle bisherigen Variablen und Idents bleiben unverändert.

Der lokale ECL-Exportvergleich (`python tools/compare_ecl.py alt.ecl neu.ecl`) gibt keine Verbindungsdaten aus. Details: [Anlagendokumentation](docs/Anlagendokumentation.md). Bei fehlenden Archiv- oder Livewerten keine Ersatzwerte; keine Steuer- oder Sicherheitsfunktionen.
