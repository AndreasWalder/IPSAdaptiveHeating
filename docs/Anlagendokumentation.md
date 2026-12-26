# Anlagenkonfiguration und Live-Hydraulik

Der Plan ist eine symbolische Vorlage für Fernwärme, Fußbodenheizkreise, gemeinsamen Schichtspeicher, Trinkwasser und drei Solarkollektorfelder. Nicht jede Installation entspricht dieser Topologie. Physische Anschlüsse sind separat zu prüfen.

## Private Daten

Eine lokale JSON-Datei `config/Anlagenkonfiguration.private.json` oder das Feld `PrivateInstallation` enthält RootID, PlantVisualization mit Source-ID, ParentID, Name und Solar-Zuordnung, PlantKnowledge, optional InstallationEvidence, PlantDetails, HeatTopology sowie ControlSnapshot. Nur eine passende RootID, passende Elternobjekte und geprüfte Variablenidentität erlauben die automatische Quellzuordnung. Eine explizite lokale Konfiguration hat Vorrang. Raumprofile, vorhandene Wochenpläne und expliziter Wärmeverbund werden nicht beim Update überschrieben. Ohne private Quellen wird das Live-Schema nicht aktiviert.

Der Ordner tests/fixtures enthält ausschließlich fiktive Testdaten. Persönliche Konfigurationen nicht in Git einchecken. Vor einem Update von älteren Versionen die bisherige lokale Konfiguration sichern und in das neue Feld übernehmen. Der bisherige öffentliche Konfigurationsstand ist nicht mehr Bestandteil des aktuellen Modulbaums; ältere Git-Historie kann diese Informationen weiterhin enthalten.

## Animation und Datenqualität

- Rotierende Pumpen zeigen nur einen frischen EIN-Status bzw. Reglerausgang; Geschwindigkeit und Richtung sind symbolisch, nicht gemessen.
- Bewegte weiße Punkte: positiver gültiger Gesamtfluss. Gelbe Punkte: erwarteter Fluss ohne Kreismessung. Gemessene Null beendet die Solarflussanimation.
- M1/M2-Zeiger bewegen sich zwischen zwei zeitnahen Schätzwerten desselben Sensors. Kein physischer Stellweg behauptet. A3/A4 zeigen Reglerausgänge.
- Speicherfarben beruhen auf den verfügbaren Temperaturen; Grau bedeutet unbekannt.
- Zirkulation und unbekannte Relaiszuordnung bleiben getrennt; kein fiktiver Pumpenlauf.
- Aktualisierung standardmäßig alle 5 s; SVG-, CSS- und statischer Modus auswählbar.
- Keine Aktorsteuerung, Änderung von Grenzwerten oder Heizungsreglern.

Die Gesamtanalyse enthält InstallationEvidence, PlantDetails inkl. Raumgruppen und Rohrlängen sowie PlantVisualization mit Animations- und Bewegungszuständen. Die Daten bleiben lokal.

## Interaktive Darstellung (ab 0.36)

Die optionale Anlagenzentrale nutzt die HTML-SDK-Instanzdarstellung. Sie ergänzt die bestehende HTML-Variable statt sie zu ersetzen. Im Konfigurator unter Interaktive Anlagenvisu & Dokumentation einschalten und optional eine .md- oder .txt-Datei auswählen. Diese Datei wird Base64-kodiert als lokale Instanzeigenschaft gespeichert, nicht auf GitHub oder an externe Dienste übertragen. Nur UTF-8-Text; einfache Markdown-Überschriften, Tabellen, Listen und Quelltext werden dargestellt. Kein HTML aus der Datei wird ausgeführt. Die privaten Konfigurationsfelder bleiben unverändert. Die Live-Hydraulik liefert unabhängig vom aktiven Register Momentaufnahmen. Bei fehlendem oder veraltetem Snapshot werden keine Werte als aktuell dargestellt. Selektierte Komponenten zeigen die verfügbaren Quellen; sämtliche Interaktionen bleiben rein visuell.

## Trinkwasserzirkulation und Warmwasserentnahme

Im Konfigurator das am Pumpenbedienfeld abgelesene Zeitprogramm eintragen. 48 Halbstunden-Segmente; mehrere Zeitfenster durch Semikolon getrennt, über Mitternacht in zwei Fenster aufteilen. Bei kombinierter Temperaturregelung die entsprechende Checkbox dokumentieren. Die Anzeige vergleicht die Zeitfenster mit der Symcon-Uhr; eine synchronisierte Pumpenuhr, physischer Pumpenlauf und Zapfmenge sind unbekannt. Mintgrüne Flusspunkte zeigen nur programmierte Zeitfreigabe. Der anklickbare Wasserhahn zeigt die vorhandene Warmwassertemperatur, nicht eine gemessene Entnahme. P8 bleibt unabhängig. Die Gesamtanalyse übernimmt das Programm und seine Grenzen unter PlantVisualization.CirculationProgram.
