# Heizungsanlage – technischer Bestand und Auswertung

Stand: 24. Dezember 2026 · IPSAdaptiveHeating 0.32 (Build 33)

Diese Dokumentation erfasst den beobachteten Bestand der Beispielanlage (Fotos vom 23.12.2026, ECL-Tool/Leanheat-Daten, bestehende Symcon- und UVR-Zuordnung, Angaben des Eigentümers). Sie ist **kein Ausführungs-, Rohrleitungs- oder elektrischer Anschlussplan**. Ein Foto beweist das Vorhandensein eines Bauteils, aber nicht seine Verdrahtung, Laufrichtung oder Rückmeldung. Die Software bleibt ausschließlich lesend; keine Änderungen an Sicherheitsfunktionen, Stellgliedern oder bestehenden Archiven.

## Funktionsschema

Das Danfoss-Funktionsschema P330.15 ist Grundlage, nicht die vollständig verifizierte Installation. Die dokumentierte S4-Messstelle liegt nach der FBH-Mischgruppe/Pumpe. Die physische Pumpe an der mit „Rücklauf Fernwärme“ beschrifteten Leitung ist noch keinem Ausgang sicher zugeordnet. Deshalb ist die P1-Position im Funktionsschema nicht als tatsächliche Einbaulage zu verstehen.

```mermaid
flowchart TB
    NET["Fernwärmenetz"] -->|"Primär-Vorlauf"| HX["Plattenwärmetauscher"]
    HX -->|"Primär-Rücklauf"| M1["M1? Danfoss Stellventil"]
    M1 --> WMZ["SONOMETER 1100 · Rücklauf"]
    WMZ --> NET
    HX -->|"Sekundär-Vorlauf · S3 (Reglerrolle)"| DIST["Führungskreis · P1-Ausgang, Einbau offen"]
    DIST --> M2["M2? Dreiwegemischer"]
    M2 --> P2["FBH-Pumpe P2?"]
    P2 --> S4["S4 / STB 50 °C Aufschrift"]
    S4 --> FBH["Fußbodenheizung"]
    FBH -->|"S6 kein gültiger Istwert"| RET["Sekundär-Rücklauf"]
    RET --> M2
    RET --> HX
    DIST -.-> P5["P5? Speicherladezweig"]
    P5 -.-> WW["PC 1500 · Schichtspeicher 1490 l · S10 Lage offen"]
    WW -.-> RET
    WW --- COIL["Trinkwasser-Wärmetauscher (getrenntes Medium)"]
    COIL -.-> CIRC["Grundfos COMFORT · P8? Zirkulation"]
    CIRC -.-> COIL
    BO["Solar Balkon"] --> A1["A1 Pumpenausgang"]
    ROOF["Solar Dach Ost / West"] --> A2["A2 / A3 / A4 Ausgänge"]
    A1 --> SOL["Solar-Sphärentauscher am PC 1500"]
    SOL -.-> WW
    A2 --> SOL
    SOL -->|"Solar-Rücklauf"| BO
    SOL -->|"Solar-Rücklauf"| ROOF
    AFD["Hafnertec AFD / Kachelofen"] --> ROOM["EG Gang · Küche · Wohnzimmer"]
    ROOM -.-> WINT["Wintergarten (offener Durchgang Küche)"]
```

Die gestrichelten hydraulischen Verbindungen sind nur funktional angenommen; Es gibt nur einen gemeinsamen Pro-Clean PC 1500 mit 1490 l (Herstellerangabe), integriertem Trinkwasser-Wärmetauscher und seitlichem Solar-Sphärentauscher, keinen zweiten Pufferspeicher. Genaue Anschlusspositionen und der S5-Einbauort sind nicht verifiziert. Der Kachelofen ist als Raumwärmequelle berücksichtigt, nicht als bestätigt wasserführender Wärmeerzeuger.

## Steuerung und historischer Umbau

Der Eigentümer hat bestätigt: **Nopro wurde durch Danfoss ECL Comfort 310 ersetzt** (Applikation P330.15, im ECL-Tool v1.59). Der alte Nopro-Klemmenplan dokumentiert die frühere Funktionsplanung, nicht die heutige elektrische Verdrahtung.

| Nopro-Funktion (Altplan) | Aktuelle ECL-Rolle, mögliche Zuordnung |
|---|---|
| T1 Außentemperatur | S1 |
| T2 Rücklauftemperatur | S5? |
| T3 Sekundärvorlauf | S3? |
| T4 Vorlauf Kreis 2 | S4? |
| T5 Vorlauf Kreis 3 | offen |
| T6 Boilerfühler 1 oben | S10? |
| T7 Boilerfühler 2 unten | S2? |

Altplan: Pt1000-Fühler; Pumpengruppen P1–P4/PB1, Stellglieder M1–M4; M-Bus-Wärmezähler vorgesehen. Nur ein Rücklauffühler ist aufgeführt. Das ist eine plausible Erklärung für den fehlenden FBH-Rücklauf, nicht der Nachweis der Verdrahtung. Keine alten Klemmenbezeichnungen zur Neuverdrahtung verwenden.

## Komponenten und Prüflage

| Komponente | Beobachtung / Rolle | Verifikation |
|---|---|---|
| Übergabestation / Plattenwärmetauscher | Indirekte Fernwärmeübertragung; vier Thermometer, Schmutzfänger, Absperrungen | Foto; Anschlussfolge offen |
| M1 | Danfoss Motorstellventil mit Membran-/Kapillarbaugruppe | Bauteil fotografiert; ECL-Zuordnung und genauer Typ plausibel/offen |
| M2 | Motorischer Dreiwegemischer im FBH-Zweig | Foto; elektrische Zuordnung offen |
| P1 | Grundfos-Pumpe an Leitung „Rücklauf Fernwärme“ | Pumpe vorhanden, Ausgang und hydraulische Seite offen |
| P2 | Grundfos im FBH-Vorlauf EG/OG | Foto; Regler/KNX-Meldung keine Drehzahl |
| P5 | Speicherladepumpen-Ausgang | physische Pumpe offen |
| P8 | Grundfos COMFORT, Leitung Zirkulation | Foto; externe Ansteuerung und Eigenregelung offen |
| STB FBH | Aufschrift 50 °C, separates analoges Thermometer | Foto; kein digitaler Auslösekontakt bekannt |
| S4 | Fühler am gemischten Vorlauf nach der Pumpe | Foto mit S4-Beschriftung |
| S6 | FBH-Rücklauf | Regler zeigt keinen Istwert; unbrauchbare Quelle ausgeschlossen |
| SONOMETER 1100 | Wärmezähler Gesamtstation | Modell und Seriennummer mit Leanheat übereinstimmend |
| Solar | UVR610/C.M.I., drei Kollektorfelder, zwei Pumpen- und zwei Ventilausgänge | Bestandsdaten; kein bestätigter mechanischer Lauf |
| Speicher | Ein Pro-Clean PC 1500 mit Solar-Sphärentauscher; fünf sichtbare Fühler | Eigentümer / Produktunterlage; Zuordnung und Messhöhen offen |
| Kachelofen | Hafnertec AFD per ESP32/MQTT, Wärmeverbund EG | Messdaten und Eigentümerangaben |

Die Beschriftung „S3“ am großen Speicher darf nicht mit ECL S3 gleichgesetzt werden; der Regler des fotografierten Fühlers ist nicht eindeutig festgestellt. Die visuellen Hinweise „Heizung“ und „Solar“ dokumentieren weitere Messstellen, ohne ihnen automatisch eine Variable zuzuweisen.

## Messstellen und Quellen

| Signal | ID / Bereich | Bedeutung |
|---|---|---|
| ECL S1 | 43819 | Außen |
| ECL S3 | 23818 | Führungs-Vorlauf (Reglerrolle) |
| ECL S4 | 46944 | FBH-Vorlauf |
| ECL S4 Soll | 28247 | FBH-Vorlaufsoll |
| ECL S5 | 58268 | Führungs-Rücklauf, niemals mit S4 als FBH-Spreizung verrechnen |
| ECL S6 | 24303 | unbrauchbar: zuvor 192 °C, Anzeige ohne Istwert |
| ECL S10 | 39785 | Warmwasser |
| Wärmezähler gesamt | 55983 | kWh Gesamtstation |
| Fernwärme heute / gestern | 59458 / 12046 | bestehende berechnete Zählerdifferenzen |
| FBH Pumpenstatus | 51099 | KNX, alternativ ECL-Meldung, nicht mechanische Drehzahl |
| Solar | 30381 / 57300 | Solar Anlage / C.M.I. |
| UVR Speicher oben / Mitte / unten | 51345 / 33936 / 45013 | drei logische Speicherwerte; physische Zuordnung offen |
| UVR Durchfluss Solar | 42059 | gemeinsamer Solar-Durchfluss |
| AFD | 18485 | MQTT-Snapshot, eigene Qualitätsprüfung |

Vorhandene Quellen und Modbus-Instanzen bleiben unverändert. Die automatische Anlagenzuordnung gilt nur für die bekannte Symcon-Anlage. Angaben zur PNU/Modbus-Skalierung und zu weiteren Signalen stehen in der bestehenden Modulkonfiguration und im Registerplan von [IPSDanfossECL](https://github.com/AndreasWalder/IPSDanfossECL).

## Wärmezähler

Danfoss SONOMETER 1100, Baujahr 2013, DN15, PN25, Pt500, Klasse 2. Foto: Zählerstand 139,009 MWh (= 139.009 kWh), Einbau auf Niedertemperaturseite laut Typenschild. Nenn-/Grenzwerte: qi 15 l/h, qp 1.500 l/h, qs 3.000 l/h. 230-V-Versorgung laut Foto. Werte sind Typenschilddaten, keine eingestellten Regelgrenzen. Die momentane Primärleistung ist gemessen; eine Verteilung auf Warmwasser/FBH ist ohne weitere Messung nicht möglich. Der Nopro-Plan nennt M-Bus, die aktuell konkrete elektrische Schnittstelle wird nicht aus dem Foto abgeleitet.

V0.31 zeigt getrennt:
- Primärspreizung aus frischen, zeitlich vergleichbaren Primär-Vorlauf-/Rücklaufmessungen (maximal 120 s Zeitversatz, unterschiedliche Quellen).
- Durchfluss relativ zu qi/qp/qs; ein niedriger oder hoher Wert ist ein Prüfhinweis, kein Defektnachweis.
- Die bisherige historische Zählerdifferenz und Solar-/Ofenbeobachtung bleiben erhalten.

## FBH-Sicherheit und Archiv

Der ECL-Konfigurationssnapshot vom 20.12.2026 enthält ein FBH-Vorlauf-Sollmaximum von 42 °C. Am installierten STB steht 50 °C. Das sind **zwei verschiedene Referenzen**, keine zwei bestätigten Schutzschwellen. Die Analyse zählt S4-Archivintervalle über dem ECL-Sollmaximum weiterhin separat. Neu: belegte Dauer, Episoden, Spitze, längste Episode und Abdeckung für S4 >= 50 °C. Lücken werden nicht aufgefüllt; ohne Archivabdeckung bleiben die Resultate unbekannt. Die Auslösetemperatur und der tatsächliche STB-Zustand sind nicht gemessen. Keine Empfehlung zum Verstellen, Überbrücken oder Zurücksetzen des Begrenzers. Überschreitungen fachlich abklären.

## Speicheranalyse

Die WebFront zeigt den gemeinsamen Schichtspeicher, die drei vorhandenen UVR-Schichtmessungen und den Warmwasserwert S10. Zeitlich vergleichbare Temperaturdifferenzen werden aus validierten Livequellen berechnet. Der Archivbericht erfasst Temperaturmittel, Bereich und Abdeckung für vorhandene identitätsgeprüfte Quellen, stündlich gepaarte Schichtung, nicht-monotone Schichtung, Anstiege und nächtliche Temperaturänderungen. Nacht ist 22–05 Uhr; aufeinanderfolgende Stundenmittel mit jeweils mindestens 90 % Archivabdeckung, keine Interpolation über Lücken. Ein Temperaturanstieg ist kein bestätigter Ladezyklus; nächtliche Abkühlung kann auch durch Entnahme oder Durchmischung entstehen. Keine Berechnung von gespeicherter Wärme in kWh bis Messstellenhöhen und hydraulischer Aufbau bekannt sind. Keine automatische Archivierung.

## Visualisierung und Export

- Anlagenschema – Live: tatsächliche Komponentenbezeichnungen, S4 nach P2, STB-Aufschrift, SONOMETER, gemeinsamer Speicher mit seitlichem Solarwärmetauscher, Übersicht zu offenen Zuordnungen. Animation zeigt gemessenen gemeinsamen Durchfluss (weiß) oder erwarteten Fluss bzw. EIN-Meldung (gelb); Drehrichtung/Drehzahl sind symbolisch.
- Gesamtanalyse: `Analysis.InstallationEvidence`, `Analysis.PlantVisualization.InstallationLive`, `Analysis.Danfoss.ExtendedAnalysis.STBLabelExposure`, `Analysis.StorageDiagnostics`.
- Die v0.30 AFD-Abbrandhistorie, Abkühlung, Raumreaktionen, Lernfenster und M2/P5-Vergleiche bleiben erhalten. Die statische Inventardokumentation setzt keine Lernhistorie zurück.
- Die Veröffentlichung enthält keine Anlagenfotos, privaten Netzwerkadressen, Kennwörter oder Zugriffsdaten. Geräte-IDs dienen der Kompatibilität der bestehenden Installation.

## Noch zu klären

1. Anschlusspositionen und genaue Schichtladung am PC 1500 bestätigen; [Produktunterlage](https://www.hsh-installateur.com/fileadmin/user_upload/Heizung_Klima_Energie/Sonnenenergie/Hygienische_Warmwasserbereitung/Pro-Clean_Schichtenspeicher.pdf).
2. Fühler am großen Speicher zu ECL/UVR und den tatsächlichen Messhöhen zuordnen.
3. Physische Lage und Funktion der Haupt- und Speicherladepumpe P1/P5; Grundfos-COMFORT-Steuerung und Statusquelle P8.
4. Hydraulikplan der Übergabestation, Zuordnung der Armaturen und Fühler S3/S5 durch Fachbetrieb / vorhandene Originaldokumentation.
5. STB-Schutzfunktion fachlich prüfen; keine Eingriffe an elektrischen Anschlüssen.

## Hersteller- und Entwicklerunterlagen

- [Danfoss ECL Comfort 310, P330 Betriebsanleitung (P330.15, S. 28)](https://assets.danfoss.com/documents/latest/238551/AQ120086463710de-000601.pdf)
- [Danfoss SONOMETER 1100, Datenblatt](https://assets.danfoss.com/documents/latest/75300/AI148886478504de-000801.pdf)
- [Symcon Dokumentation für Agenten / SDK](https://www.symcon.de/de/llms.txt)

## Version 0.32 – Regelkreisdiagnose, Ereignisse und AFD-Teilbeobachtungen (24.12.2026)

Die Ergebnisse bleiben **rein lesend**. Ein Heizungsfachbetrieb muss insbesondere die STB-Funktion, Motorlaufzeiten und die Sollwertweitergabe des umgebauten Systems prüfen.

### Führungsregelkreis
Der ECL-Export vom 24.12. enthält 831 Parameterdatensätze (828 unterschiedliche PNUs). Gegenüber 21.12. gibt es keine Änderung schreibbarer Nicht-Uhrzeit-Parameter. Der neue lokale Vergleich `python tools/compare_ecl.py alt.ecl neu.ecl` unterscheidet veränderte Einstellungen, Uhrzeit, Read-only-Messwerte und strukturelle Unterschiede. Nur ausgewählte numerische Regelparameter zeigen Werte; keine Originaldateien oder Netzwerkdaten werden publiziert.

| PNU | Export 24.12. | Rolle |
|---|---:|---|
| 11500 | 0 | Heizkreis sendet T-Soll |
| 12500 | 1 | Warmwasser sendet T-Soll |
| 15017 | 5 K | Bedarfserhöhung |
| 15052 | 1 | Warmwasservorrang |
| 11184 / 11185 / 11187 | 80 K / 30 s / 3 K | M2 Xp / Tn / Nz |
| 11186 / 15186 | 120 s / 75 s | eingestellte Motorlaufzeiten, vor Ort unbestätigt |

[Danfoss P330.15, Betriebsanleitung S. 28](https://assets.danfoss.com/documents/latest/238551/AQ120086463710de-000601.pdf#page=28) beschreibt die Sollweitergabe und eine Bedarfserhöhung von 3 K als Empfehlung für das Standardschema. Abweichungen sind Prüfhinweise, keine Änderungsvorschläge. Die exportierten Werte werden als datierter Vergleich angezeigt, **nie als aktuelle Werte ausgegeben**. Livewerte kommen nur aus vorhandenen, eindeutig passenden Modbus-Variablen mit bekannter Skalierung. Wenn eine PNU fehlt, erscheint „–“. Keine automatische Registeranlage, Konfiguration oder Archivaktivierung.

### Neue Diagnosefelder
- `Danfoss.ControlStudy`: S4- und S3-Soll gleichzeitig (max. 120 s Versatz), Live-/Exportparameter und Sollwertdifferenz.
- `Danfoss.ExtendedAnalysis.TransitionStudy`: Zahl auf-/abwärts beobachteter Änderungen von S3, Sollwerten, M1/M2 und P1/P2/P5. S4-Änderungen in den Zeitfenstern −5/0/+2/+5 min, ausschließlich bei lückenloser S4-Abdeckung. Mehrere Wechsel können sich überlagern; Kausalität und tatsächliche Positionen sind nicht bestätigt.
- `STBLabelExposure.Episodes`: bis zu 24 jüngste Ereignisse, Zeitpunkt, Spitze, belegte Dauer. S4 ab 50 °C ist ein Vergleich mit der Aufschrift, keine Auslöserückmeldung.
- `StorageDiagnostics.NightContext`: Temperaturänderung pro gepaartem Stundenmittel (22–05 Uhr), Gruppen nach gemeinsam beobachtetem Solar-Durchfluss und P5-Ausgang, Zählerdifferenz der Gesamtstation. Stundenmittel mit mindestens 90 % Archivabdeckung; unbekannte Quellen getrennt. Keine Speicherenergie oder Wärmeflussursache ableitbar.
- `HafnertecAFD.ArchiveHistory.PartialObservations`: Fragmente mit erster/letzter beobachteter Probe, Peak und beobachteten Phasen, wenn Beginn nicht durch den bisherigen Abbrandalgorithmus bestätigt ist. Nicht zu Heizstarts addieren. Mehrere Fragmente können einem Abbrand angehören. Keine erfundene Dauer oder Zündzeit.
- Vorhandene Raumhistorie, Abkühlkurven und 6-h-Zählervergleich bleiben erhalten; kein Nachweis einer Fernwärmeeinsparung. Stattdessen werden belegte Vergleichsdaten mit Außen- und Archivkontext bereitgestellt.

Das Live-Schema stellt die neuen Sollwerte und Parameter zusätzlich zum animierten Rohrnetz dar. Die vorhandene Animation bleibt abhängig von gültigen Pumpenmeldungen bzw. gemessenem gemeinsamen Durchfluss. Die Alexa-Brücke bleibt abwärtskompatibel.

## Version 0.34 – gemeinsamer Speicher, Live-Zähler und Visualisierung

- Betriebszähler `operationCycles`: zeitlich beobachtete Erhöhungen, Sprünge und Rücksetzungen getrennt; keine exakten Abbrandzeiten, keine Gleichsetzung mit rekonstruierten Phasenstarts. Archivfragmente nicht als Abbrände zählen. Kleines Zählerarchiv wird bei Änderung (frühestens nach 60 s) bzw. alle 15 Minuten aktualisiert; archivierte Phasen weiter über Gesamtanalyse.
- `HafnertecAFD.CounterHistory` (leichte Zählerhistorie) und `HafnertecAFD.ArchiveHistory.CycleCounter` (Gesamtanalyse) ergänzen den bestehenden Vertrag.
- Neues Live-Intervall standardmäßig 5 s; 5–60 s einstellbar. AFD-MQTT-Werte lokal alle 5 s lesen, keine zusätzlichen Abfragen am Ofen. SVG/CSS bleiben rein visuell.
