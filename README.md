# KoenighausSmartDual – 0.2.1 Build 3

Erste Integrationsversion für IP-Symcon 9.0. Tuya 3.5 über PHP/OpenSSL, ohne Python/Middleware/Cloud im Betrieb. Die native Leseabfrage wurde am Zielgerät durch ein separates Diagnoseskript bestätigt. Dieses Modul selbst muss noch auf der SymBox installiert und getestet werden. Schreibbefehle und DHCP-Adresswechsel wurden noch nicht am echten Gerät erprobt.

## Installation

1. Die Dateien in ein eigenes GitHub-Repository übernehmen, sodass `library.json` im Hauptverzeichnis und `KoenighausSmartDual/module.json` im Unterordner liegt. Keine Zugangsdaten veröffentlichen.
2. In IP-Symcon unter Module / Modulverwaltung die Repository-URL hinzufügen.
3. Eine Instanz `KoenighausSmartDual` anlegen und MAC, letzte lokale IP, Tuya-Geräte-ID und Local Key in der Instanzkonfiguration eintragen. Schlüssel nur dort eingeben (Passwortfeld, kein Klartext im Repository; Symcon-Konfigurationsbackups schützen).
4. Abfrageintervall 30 s und DHCP-Erkennung aktiv lassen. Schreibfreigabe zunächst AUS lassen. Übernehmen. Nach dem ersten erfolgreichen Lesezugriff erscheinen die bestätigten Werte. Schaltflächen der Kachel sind bis zur Schreibfreigabe deaktiviert.
5. Unter Konfiguration „Status jetzt lesen“ oder „Senden an ChatGPT (Diagnose kopieren)“ drücken und den Bericht prüfen. Die Diagnose enthält keinen Local Key.

Die Bibliothek hat fünf Statusvariablen: Heizung (DP 1), Solltemperatur (DP 2), Isttemperatur (DP 3), Online und Frostschutz (AUS/AUTOMATIK). Weitere DP-Werte sind als interne Attribute gespeichert. Ein Modul-Timer übernimmt die Statusabfrage. Keine Hilfsinstanz oder Benutzerskripte erforderlich. Die eingebaute HTML-SDK-Kachel ist für die Kachelvisualisierung vorgesehen; in Standard-WebFront stehen die vier normalen Variablen zur Verfügung.

## Frostschutz (ab 0.2.0)

- Nach Update standardmäßig AUS. Bei eingeschalteter Schreibfreigabe kann Frostschutz in der Kachel oder über die Variable aktiviert werden.
- AUTOMATIK: frischer DP 3 <= 1 °C fordert Heizen an; >= 3 °C beendet die Anforderung. Dazwischen bleibt die Anforderung gespeichert. Bei erstmaliger Aktivierung im Zwischenbereich wird nicht geheizt. Die Anforderung übersteht einen normalen Neustart bei unveränderter Geräteidentität. Ohne Schreibfreigabe wird Automatik deaktiviert.
- Vor automatischem Einschalten wird der interne Gerätesollwert auf 5 °C gesetzt und durch Rücklesen bestätigt. Dies soll bei Kommunikationsausfall die Temperatur durch den geräteeigenen Thermostat begrenzen, ersetzt aber keine unabhängige Sicherheits- oder Frostschutzfunktion.
- Modus AUS beendet nur die Automatik; er sendet keinen Ein-/Aus-Befehl. Der zuletzt bestätigte Gerätezustand und Sollwert bleiben bestehen, manuelle Bedienung ist wieder möglich. Der vorherige Sollwert wird nicht automatisch wiederhergestellt.
- Im Automatikmodus sind manuelle Symcon-Schreibaktionen gesperrt; externe Tuya-App-Änderungen werden bei der nächsten erfolgreichen Abfrage anhand des Reglerzustands korrigiert, soweit für die Automatik erforderlich. Bei Kommunikationsfehlern keine Schaltung auf Basis alter Messwerte. Beim nächsten gültigen Poll neu auswerten. Status lesen kann bei aktiver Automatik Schaltbefehle auslösen; Diagnose allein nicht.
- Die praktische Messbarkeit von 1 °C durch den eingebauten Sensor, das tatsächliche Verhalten des Gerätesollwerts 5 °C sowie die Eignung für den Aufstellort müssen vor unbeaufsichtigtem Frostschutz überprüft werden. Ganzzahlige Temperaturwerte und Abfrageintervall begrenzen die Genauigkeit. Keine Garantie für Frostfreiheit.

## Sicherheit und Tests

- DP 11 kann `heating` melden, obwohl DP 1 false ist. Anzeige daher ausschließlich „Heizung freigegeben“/„Standby“, keine Aussage zur tatsächlichen Leistungsaufnahme.
- Im Modus AUS keine automatische Einschaltung, keine Sollwert-Wiederherstellung nach Ausfall, keine automatischen Wiederholungen eines manuellen Schreibbefehls. Vor einem expliziten Schreibbefehl erfolgt eine frische, authentifizierte Abfrage. Status wird danach separat gelesen. Ein unbestätigter Befehl kann trotzdem wirksam geworden sein.
- Schreibfreigabe erst aktivieren, wenn die konkrete Heizungsvariante für den Aufstellort geeignet ist und eine beaufsichtigte Funktionsprüfung erfolgen kann. Der vorläufige Software-Sollbereich 5–30 °C ist nicht als Herstellerfreigabe zu verstehen. Keine Änderung von Sicherheitsfunktionen oder ECO/Timer in dieser Version.
- DHCP: IP-Hinweis und MAC-Tabelle; bei Nichterreichbarkeit begrenzte ICMP-Abfragen im angegebenen privaten /24, ausschließlich wenn Suche aktiviert ist. Die Suche kann mehrere Minuten dauern und benötigt eine direkt erreichbare Layer-2-Nachbarschaft sowie IPS_Ping. Eine MAC-basierte DHCP-Reservierung ist weiterhin vorzuziehen. Die Geräte-ID ist Konfigurationsreferenz, die aktive Authentifizierung erfolgt mit dem Local Key und überprüfter MAC.
- Offline: Werte bleiben als letzter bekannter Stand erhalten, Online=false; keine Aussage über den physischen Zustand. Keine Schutzfunktion oder sicherheitsrelevante Frostüberwachung.
- Die native Statusabfrage und die grundlegende manuelle Bedienung wurden für 0.1.0 am Zielgerät bestätigt. Version 0.2.0: Frostschutz, DHCP-Wechsel und Kacheldarstellung müssen praktisch geprüft werden.

## Protokollreferenzen

- https://github.com/jasonacox/tinytuya/blob/master/PROTOCOL.md
- https://github.com/jasonacox/tinytuya/blob/master/tinytuya/core/header.py
- https://www.symcon.de/de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/html-sdk/

## 0.2.1 – Kachelgestaltung

Kompakte Heizungszeile im Stil der Heiz-/Kühlübersicht: türkisfarbener Sollwertregler, Minus/Plus, Soll und Ist rechts, schmale Schalterzeilen und Trennlinien. Der Regler sendet erst bei Abschluss der Änderung einen Sollwert. Bei aktivem Frostschutz bleiben manuelle Bedienelemente gesperrt. Kommunikation und Frostschutzlogik unverändert. Die Darstellung auf der SymBox ist noch praktisch zu prüfen.
