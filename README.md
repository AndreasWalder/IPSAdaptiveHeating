# IPSAdaptiveHeating 0.34 (Build 35)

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

## Neu in Version 0.34
- Ein gemeinsamer PC 1500 (1490 l laut Produktunterlage), hygienischer Trinkwasser-Wärmetauscher und seitlicher Solar-Sphärentauscher; unbestätigte Anschlüsse bleiben gestrichelt.
- AFD-Betriebszähler als unabhängige Archivbeobachtung; Zähleränderungen sind keine nachgewiesenen vollständigen Abbrände. Phasenfragmente bleiben Diagnose, nicht Heizstartzählung.
- Live-Anlagenschema: 5 Sekunden Standard auch bei bestehenden Installationen (neues Intervallfeld; 5–60 s), AFD-Status aus lokalen MQTT-Variablen alle 5 Sekunden; keine Änderung der ESP32-Abfrage. Kleines Zählerarchiv bei Änderung (frühestens nach 60 s), ansonsten alle 15 Minuten; historische Phasenauswertung weiterhin separat. Keine Geräteaktionen.

## Neu in Version 0.33

Wärmeverbund als konfigurierbarer Graph: direkte Wärmequelle, indirekte offene Verbindung, Tür mit unbekanntem Zustand und reine Vergleichsräume. Gebäudegeometrie mit bestätigten, gemeinsamen oder noch ungeklärten Planflächen. Flächengewichtete Live- und Archivwerte je Geschoss und Verbindungsart; keine erfundene Einzelraumfläche, Heizlast, Raumtemperaturprognose oder Wärmeleistung. Teilabbrände erhalten zusätzlich einen Raumtemperaturvergleich innerhalb der tatsächlich beobachteten Phase.

[Wärmeverbund – Konfiguration, Auswertung und Grenzen](docs/Waermeverbund.md)

**Wichtig bei der Migration:** Eine leere Wärmeverbund-Konfiguration enthält ab 0.33 keine voreingestellte private Gebäudestruktur. Lokale Raumverbindungen und Planflächen explizit konfigurieren. Ein bestehender eigener gültiger Override bleibt erhalten. Der AFD-Snapshot wird bei eindeutiger Topic-Struktur lokal gefunden; sonst manuell auswählen.

Frühere Versionsstände und die jeweilige Dokumentation sind in der Git-Historie erhalten. Persönliche Grundrisse, Anlagenkonfigurationen, Skript-Backups, ETS-Berichte, IDs und Zugangsdaten gehören nicht in öffentliche Dokumentation.

## Tests und Grenzen

Die PHP-Tests im Ordner `tests/` prüfen die isolierten Berechnungen und gemockten Modulfunktionen. Eine Installation muss in der jeweiligen Symcon-Umgebung separat kontrolliert werden. Ohne bestätigte Fühler und hinreichende Archivabdeckung keine Ursache oder Einsparung ableiten. Sicherheitsfunktionen der Heizungsanlage bleiben unverändert.
