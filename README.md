# KoenighausSmartDual – 0.2.2 Build 4

Lokale Tuya-3.5-Anbindung für IP-Symcon 9.0. PHP/OpenSSL, ohne Python/Middleware/Cloud im Betrieb. Leseabfrage und grundlegende Bedienung wurden am Zielgerät mit früheren Versionen bestätigt.

## Installation / Update

- Repository in der Modulverwaltung hinzufügen bzw. aktualisieren. Bestehende Instanzen und Konfiguration bleiben erhalten.
- MAC, letzte lokale IP, Tuya-Geräte-ID und Local Key in der Instanzkonfiguration hinterlegen. Schlüssel nicht veröffentlichen; lokale Konfigurationsbackups schützen.
- Abfrageintervall 30 s und DHCP-Erkennung empfohlen. Schreibfreigabe ist Voraussetzung für manuelle Bedienung und Frostschutz. Erst nach Eignungsprüfung des Geräts freigeben.
- Fünf Variablen: Heizung (DP 1), Solltemperatur (DP 2), Isttemperatur (DP 3), Online, Frostschutz (AUS/AUTOMATIK). Keine weiteren Variablen oder Hilfsinstanzen. Interne Zustände als Attribute.
- Diagnose ist rein lesend. Der Button „Status lesen / aktive Automatik ausführen“ führt einen regulären Poll aus, der bei aktiver Frostautomatik schalten kann.

## Frostschutz parallel zum Heizbetrieb (0.2.2)

- AUTOMATIK überwacht frische, authentifizierte DP-3-Messwerte. Bei <= 1 °C schaltet sie eine ausgeschaltete Heizung ein. Bei >= 3 °C schaltet sie nur einen durch die Automatik bestätigten eigenen Heizzyklus aus. Zwischen den Grenzen bleibt der Zyklus bestehen. Eine bereits eingeschaltete manuelle Heizung wird nicht beansprucht.
- Kein Schreibzugriff auf DP 2 durch Frostschutz. Kein Blockieren von manuellen Aktionen. Expliziter manueller Power-Befehl, auch EIN bei bereits EIN, oder eine tatsächliche manuelle Sollwertänderung gibt die interne Zykluszuordnung frei. „Manuell übernehmen“ ermöglicht EIN bei laufendem Frostzyklus ohne Aus-/Einschalten.
- Eine bei der Abfrage beobachtete externe Sollwertänderung oder ausgeschaltete Heizung beendet die Zuordnung ebenfalls. Die Tuya-Schnittstelle liefert keine Befehlsherkunft; nicht beobachtete externe AUS/EIN-Wechsel oder ein externes EIN bei bereits EIN sind nicht sicher erkennbar. Für eindeutige Übernahme den Symcon-Button verwenden.
- Manuell AUS bei <= 1 °C ist möglich; solange AUTOMATIK aktiv ist, darf der nächste Poll Frostschutz erneut einschalten. Bei Frostschutz AUS erfolgen keine automatischen Schaltbefehle; Gerätezustand und Sollwert bleiben unverändert.
- Keine Schaltung aus alten Messwerten. Nur bestätigte automatische OFF->ON-Befehle begründen Besitz. Ein nicht bestätigter Einschaltbefehl könnte dennoch wirksam sein; die spätere ON-Beobachtung wird konservativ nicht der Automatik zugerechnet. Nach Kommunikationsausfall neu lesen; der Gerätezustand bleibt während des Ausfalls unbekannt. Die Heizung kann bei bestehendem hohem Gerätesollwert weiterheizen; keine Begrenzung auf 5 °C mehr. Unabhängige geeignete Schutzmaßnahmen sind erforderlich, wenn Frostfreiheit oder Temperaturbegrenzung sicherheitskritisch sind.
- Migration: bestehender Frostmodus bleibt erhalten. Alte Heizanforderung wird nicht als Eigentum übernommen, um eine bereits laufende Heizung nicht versehentlich auszuschalten. Ein durch alte Versionen auf 5 °C geänderter Sollwert wird nicht automatisch zurückgesetzt.
- Sensor muss Temperaturen <= 1 °C tatsächlich melden; Aufstellort/Einsatzfreigabe und unbeaufsichtigter Betrieb vor praktischer Verwendung prüfen. Ganzzahlige Temperaturen und Pollintervall begrenzen die Genauigkeit.

## Visualisierung

Die Heizungszeile nutzt die Original-CSS-Regeln für native Range-Inputs, Theme-Farben, Zeilenhöhen, Spaltenbreiten und mobile Breakpoints aus dem LCNClimateControl-Modul. Die tatsächliche Breite hängt zusätzlich von der durch Symcon zugewiesenen Kachelgröße ab. Ein Sollwert wird erst bei Abschluss der Slider-Änderung übertragen.

## Kommunikation

MAC-Prüfung und Local-Key-Authentifizierung, DHCP-Suche im lokalen /24 nach Fehlern, keine Dauerscans. Bei Offline werden letzte bekannte Werte angezeigt. DP 11 ist kein Nachweis für aktuelle Leistungsaufnahme. Schreibbefehle werden rückgelesen; manuelle Befehle werden nicht automatisch wiederholt. Sollbereich 5–30 °C vorläufig, keine Herstellerfreigabe. Keine Änderung von Sicherheitsfunktionen/ECO/Timer.

## Tests

`php tests/frost_policy.php` prüft die reine Reglerlogik. Integration, Verhalten am physischen Gerät sowie Anzeige auf der SymBox müssen praktisch geprüft werden.

## Protokollreferenzen

- https://github.com/jasonacox/tinytuya/blob/master/PROTOCOL.md
- https://www.symcon.de/de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/html-sdk/
