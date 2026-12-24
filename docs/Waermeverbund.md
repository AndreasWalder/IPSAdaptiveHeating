# Wärmeverbund, Raumflächen und AFD – Version 0.33

## Einrichtung

Im Konfigurationspanel **Kachelofen, Wärmeverbund und Raumflächen (Analyse)** einen vollständigen JSON-Override eingeben, übernehmen und die Archiv-Analyse starten. Eine leere Konfiguration nimmt keine individuelle Gebäudestruktur an. Die Raumbezeichnungen müssen exakt zu den vorhandenen Modul-Raumprofilen passen. Beispiel ausschließlich mit fiktiven Räumen und Größen:

```json
{
  "Stoves": [{"Name":"Ofen A","Rooms":["EG A","EG B"]}],
  "OpenConnections": [{"From":"EG B","To":"OG C"}],
  "ConditionalConnections": [{"From":"EG A","To":"Keller D","Kind":"Door","State":"Unknown"}],
  "ComparisonRooms": ["OG E", "OG F"],
  "RoomAreas": [
    {"Rooms":["EG A"],"AreaM2":10,"Confirmed":true,"Note":"Planfläche"},
    {"Rooms":["OG E","OG F"],"AreaM2":30,"Confirmed":true,"ComponentAreasM2":[12,18],"Note":"Einzelzuordnung offen"},
    {"Rooms":["OG C"],"AreaM2":7,"Confirmed":false,"Note":"Zuordnung prüfen"}
  ],
  "UnassignedAreas": [{"Name":"Planbereich X","AreaM2":4,"Note":"Zuordnung offen"}]
}
```

Offene Verbindungen werden transitiv verfolgt. Eine unbekannte Tür wird nicht als offen angenommen; unbekannte Türen werden nicht verkettet. Vergleichsräume werden separat beobachtet, aber nicht als gesichert verbunden eingestuft. Kein Türzustand wird auf Basis von Temperaturen behauptet. In der Heizkurvenstudie zählen bekannte Wärmeverbindungen nicht als positive Evidenz für eigenständige zentrale Wärmeversorgung.

## Flächengewichtete Beobachtung

- Einzelne bestätigte Flächen zählen mit ihrem tatsächlichen Gewicht, sofern die Temperaturmessung frisch bzw. im Archivzeitfenster belegt ist. Stellgröße und Ist-Soll-Abweichung nur für die entsprechende Teilfläche mit gültigen FBH-Reglerdaten.
- Beobachtungsräume ohne Regler tragen bei gültiger Temperatur zur Temperatur, nicht zum Heizanforderungsmittel bei.
- Gemeinsame Flächen zählen genau einmal; keine willkürliche Aufteilung. Sind einzelne Größen bekannt, die Namenszuordnungen aber nicht, begrenzen optionale `ComponentAreasM2` den möglichen flächengewichteten Mittelwert über alle Zuordnungen. Sie erscheinen nicht als bestätigte individuelle Raumgrößen.
- Ungeprüfte und unzugeordnete Flächen werden separat gezeigt und nicht in die bestätigte Flächengewichtung einbezogen.
- Die archivierten Raumwerte werden aus belegten stündlichen Intervallen in m²·h gewichtet. Die verwendeten Nenner sind explizit ausgewiesen. Bekannte Teilflächen sind niemals automatisch die Gesamtfläche eines Hauses.
- Kein Rückschluss auf Heizlast, Luftstrom, Wärmeleistung oder eingesparte kWh allein aus der Grundfläche.

## Kachelofen und Hafnertec AFD

Der bereits vorhandene dekodierte MQTT-Snapshot bleibt die Quelle der Feuerraumtemperatur und Abbrandphase. Bei Auswahl 0 wird eine eindeutige lokale Instanz mit dem passenden Snapshot-Topic und Topic-Pfad gesucht; bei Mehrdeutigkeit die Instanz explizit auswählen. Keine MQTT-Befehle.

Die direkten, offen verbundenen, bedingten und sonstigen Vergleichsräume werden für Live- und Archivtemperaturtrends aus der gleichen Konfiguration bestimmt. Zeitlich aufeinanderfolgende gültige AFD-Sequenzen sind Voraussetzung für beobachtete Heizstarts. Unvollständige Beobachtungen werden separat angezeigt und können sich auf denselben Abbrand beziehen. Innerhalb eines mindestens fünf Minuten belegten Fragments werden vorhandene Raumtemperaturen am Anfang und Ende verglichen, ohne den Beginn als Zündzeitpunkt auszugeben. Keine Wärmeursache oder Fernwärmeeinsparung daraus bestätigen.

## Ausgaben

- Heizungsübersicht: Flächengruppen, Zonen, Raumtemperaturen, tatsächlicher Ist-Soll-Abstand, Stellgröße, offene und bedingte Verbindungen.
- Anlagenschema: AFD-Raumkontext und zuletzt zeitgestempelte Flächenauswertung, keine veralteten Werte als live bezeichnen.
- Gesamtanalyse: HeatContext.Topology, StoveRelations, Geometry.Scopes, Archive.AreaWeightedArchive und HafnertecAFD.ArchiveHistory.PartialRoomResponse.
- AFD-JSON-Brücke: RoomContext.Direct, Indirect, Conditional, Comparison und Relations.

Alles bleibt rein lesend. Bestehende KNX-/Modbus- und Ofenregelung sowie Archivierung werden nicht verändert. Raumflächen und konkrete Anlagenzuordnungen bleiben lokal.
