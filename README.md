# IPSAdaptiveHeating 0.15

Lokale Heizungsanalyse für IP-Symcon ab 8.1. Die KNX-Grundregelung bleibt unverändert. Dieses Projekt liest Werte, erstellt Wochenplanentwürfe und diagnostische Empfehlungen, steuert aber keine Heizungsaktoren, Pumpen, Mischer oder Wärmeerzeuger an.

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
