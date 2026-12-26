# IPSAdaptiveHeating 0.38 (Build 39)

Lokale Heizungsanalyse für IP-Symcon ab 8.1. Die bestehende KNX-Grundregelung bleibt unverändert. Dieses Projekt liest Messwerte, erstellt Wochenplanentwürfe und diagnostische Empfehlungen, steuert aber keine Heizungsaktoren, Pumpen, Mischer oder Wärmeerzeuger an.

## Installation

1. Unter **Kerninstanzen → Modules** die Git-Bibliothek dieses Repositorys auf dem Branch main hinzufügen bzw. aktualisieren.
2. Instanz IPSAdaptiveHeating anlegen oder die bestehende Instanz öffnen. Das Heizungs-Elternobjekt auswählen und übernehmen. Die eigene Instanz einschließlich Unterobjekten und Links wird vom Scan ausgeschlossen.
3. Raumprofile und Wochenplan prüfen; vorhandene IDs und Zeitpläne nicht durch fiktive Beispiele ersetzen.
4. Unter **Kachelofen, Wärmeverbund und Raumflächen (Analyse)** die lokale Wärmeverbund-JSON-Konfiguration einfügen. Für Hafnertec AFD die Snapshot-Instanz wählen oder die eindeutige lokale Topic-Suche nutzen.
5. Übernehmen und die Archiv-Analyse starten.

## Funktionen

- Raumzuordnung mit Sensorqualität, Stellgrößen, tatsächlichen Regler-Sollwerten, Wochenplanvorschau, Mindesttemperatur und Komfortwunsch.
- Zeitgewichtete Archiv-Analyse, Datenabdeckung, Heizpausen, Temperaturtrend, thermische Modellvalidierung und flächengewichtete Beobachtung.
- Trennung von Fernwärme, Fußbodenheizung, Warmwasser und Solarthermie, Messquellen und Regelkreise, Speicherverhalten und Live-Anlagenschema.
- Kachelofen-Monitoring über bestehenden dekodierten MQTT-Snapshot; zeitlich qualifizierte AFD-Abbrandbeobachtungen mit Raumtemperaturvergleichen.
- HTML-Raumübersicht, Live-Schema, Gesamtanalyse als verlustfreies JSON mit Größenbegrenzung und separate kompakte AFD-Brücke.
- Keine API-Aufrufe, keine KI-Kosten, keine Fremdvariablen-Schreibzugriffe.

## Neu in Version 0.38

- Interaktion direkt in `Anlagenschema – Live` (Widget Heizung & Solarthermie): SVG-Hover-Vorschau, lokale Fragmentlinks und native aufklappbare Komponenten-Messwerte, auch ohne JavaScript.
- Die HTML-SDK-Kachel nutzt dieselben interaktiven SVG-Flächen, zeigt Details im Inspector und verknüpft die private Dokumentation. Bei normalen Webinhalten kann ein Update der HTML-Variable den offenen Zustand zurücksetzen. Die SDK-Kachel hält die Auswahl über Live-Updates.
- Explizite Textfarben für die Regelkreis- und Anlagenbestandskarten in dunkler Visualisierung.

## Neu in Version 0.37

- HTML-SDK: Live-Daten als JSON-String übergeben, um den Typkonvertierungsfehler beim Übernehmen zu vermeiden.
- Zeitfenster direkt neben der Zirkulationspumpe im Hydraulikschema, aktuell gültiges Fenster grün markiert (Symcon-Uhr; tatsächlicher Lauf unbekannt). Bei vielen Fenstern bleibt die vollständige Liste unter dem Schema verfügbar.
- Helles Zifferblatt mit kontrastreicher großer Uhrzeit und grünen Zeitsegmenten.

## Neu in Version 0.35

- Hydraulik mit drei gezeichneten Kollektorfeldern, durchgängigen orthogonalen Leitungen, einem gemeinsamen Speicher und getrennten Trinkwasser-/Heizwasser-/Solarpfaden.
- Trinkwasserzirkulation mit eigenem Programm: kein P8-Laufstatus. Das ECA32-Relais bleibt ein separat zu prüfender Ausgang.
- Optionale private Anlagendetails (JSON) in der Instanz: Heizkreisnummern, Verteiler, Kanäle, Rohrlängen, Reserve, Raumhöhen, Kontext und offene Fragen. Keine privaten Bestandsdaten im Modulcode.
- Gesamtanalyse: `Analysis.PlantDetails`, inklusive Kreis-/Raumgruppen, bekannter Rohrlängen, nicht zugeordneter Räume, Kandidaten für Stellgrößen-IDs und näherungsweiser Planvolumina; Zusammenfassung in `Summary`. Das bestehende Wärmeverbundmodell bleibt erhalten.
- Keine Aktorsteuerung, keine Annahme eines gemessenen Kreisflusses und keine Änderung von Sicherheitsgrenzen.

Vor dem Update die lokale Anlagenkonfiguration sichern. Nach Update einmalig den privaten JSON-Datensatz in **Private Anlagenkonfiguration (JSON)** einfügen (oder lokal als config/Anlagenkonfiguration.private.json speichern). Explizite bestehende Wärmeverbund- und Anlagendetails-Einstellungen haben Vorrang. Die aktuelle öffentliche Modulstruktur enthält keine private Anlagenkonfiguration.

- SVG/SMIL-Pumpenrotation, laufende Flusspunkte, Zustandsanzeige der Solarventile und M1/M2-Zeiger mit Übergang nur bei tatsächlich veränderter Regler-Schätzung. Alternative CSS-Animation und statischer Modus. Speicherfarben folgen den Fühlerwerten.
- [Private Anlagenkonfiguration und Hydraulik](docs/Anlagendokumentation.md).

## Neu in Version 0.34
- Ein gemeinsamer konfigurierter Schichtspeicher, hygienischer Trinkwasser-Wärmetauscher und seitlicher Solar-Sphärentauscher; unbestätigte Anschlüsse bleiben gestrichelt.
- AFD-Betriebszähler als unabhängige Archivbeobachtung; Zähleränderungen sind keine nachgewiesenen vollständigen Abbrände. Phasenfragmente bleiben Diagnose, nicht Heizstartzählung.
- Live-Anlagenschema: 5 Sekunden Standard auch bei bestehenden Installationen (neues Intervallfeld; 5–60 s), AFD-Status aus lokalen MQTT-Variablen alle 5 Sekunden; keine Änderung der ESP32-Abfrage. Kleines Zählerarchiv bei Änderung (frühestens nach 60 s), ansonsten alle 15 Minuten; historische Phasenauswertung weiterhin separat. Keine Geräteaktionen.

## Neu in Version 0.33

Wärmeverbund als konfigurierbarer Graph: direkte Wärmequelle, indirekte offene Verbindung, Tür mit unbekanntem Zustand und reine Vergleichsräume. Gebäudegeometrie mit bestätigten, gemeinsamen oder noch ungeklärten Planflächen. Flächengewichtete Live- und Archivwerte je Geschoss und Verbindungsart; keine erfundene Einzelraumfläche, Heizlast, Raumtemperaturprognose oder Wärmeleistung. Teilabbrände erhalten zusätzlich einen Raumtemperaturvergleich innerhalb der tatsächlich beobachteten Phase.

[Wärmeverbund – Konfiguration, Auswertung und Grenzen](docs/Waermeverbund.md)

**Wichtig bei der Migration:** Eine leere Wärmeverbund-Konfiguration enthält ab 0.33 keine voreingestellte private Gebäudestruktur. Lokale Raumverbindungen und Planflächen explizit konfigurieren. Ein bestehender eigener gültiger Override bleibt erhalten. Der AFD-Snapshot wird bei eindeutiger Topic-Struktur lokal gefunden; sonst manuell auswählen.

Frühere Versionsstände und die jeweilige Dokumentation sind in der Git-Historie erhalten. Persönliche Grundrisse, Anlagenkonfigurationen, Skript-Backups, ETS-Berichte, IDs und Zugangsdaten gehören nicht in öffentliche Dokumentation.

## Tests und Grenzen

Die PHP-Tests im Ordner `tests/` prüfen die isolierten Berechnungen und gemockten Modulfunktionen. Eine Installation muss in der jeweiligen Symcon-Umgebung separat kontrolliert werden. Ohne bestätigte Fühler und hinreichende Archivabdeckung keine Ursache oder Einsparung ableiten. Sicherheitsfunktionen der Heizungsanlage bleiben unverändert.

## Neu in Version 0.36 – Interaktive Anlagenzentrale

Im Konfigurator **Interaktive Anlagenvisu & Dokumentation** aktivieren und die lokale Markdown-Datei per Dateiauswahl auswählen (UTF-8, max. 500 KB). Änderungen übernehmen. In der Kachel-Visualisierung die Modulinstanz hinzufügen oder deren Kachel öffnen. Die bisherige Live-HTML-Variable und alle Datenzuordnungen bleiben bestehen. Die optionale Instanzdarstellung nutzt das Symcon HTML-SDK und empfängt die bereits vorhandenen Live-Momentaufnahmen. Dokumentation, ausgewählte Komponente und Register bleiben beim Live-Update erhalten. Markdown wird nur in einem eingeschränkten, vollständig escapten Format dargestellt; keine externen Bilder, Skripte oder Befehle werden geladen. Die Datei enthält ausschließlich Informationen; sie wird nicht als Anlagenkonfiguration interpretiert.

Die Trinkwasserzirkulation kann mit einem manuell erfassten 24-Stunden-Programm in 30-Minuten-Schritten dargestellt werden. Mintgrüne Flusspunkte bedeuten ausschließlich Zeitfreigabe laut Symcon-Uhr, keine gemessene Bewegung. Die Pumpenuhr ist nicht synchronisiert. Der Wasserhahn ist das Symbol der Warmwasserentnahme ohne eigene Durchflussmessung. Das Zeitprogramm wird im JSON unter `PlantVisualization.CirculationProgram` ausgegeben; keine Ansteuerung.
