# KoenighausSmartDual – 0.1.0 Build 1

Erste Integrationsversion für IP-Symcon 9.0. Tuya 3.5 über PHP/OpenSSL, ohne Python/Middleware/Cloud im Betrieb. Die native Leseabfrage wurde am Zielgerät durch ein separates Diagnoseskript bestätigt. Dieses Modul selbst muss noch auf der SymBox installiert und getestet werden. Schreibbefehle und DHCP-Adresswechsel wurden noch nicht am echten Gerät erprobt.

## Installation

1. Die Dateien in ein eigenes GitHub-Repository übernehmen, sodass `library.json` im Hauptverzeichnis und `KoenighausSmartDual/module.json` im Unterordner liegt. Keine Zugangsdaten veröffentlichen.
2. In IP-Symcon unter Module / Modulverwaltung die Repository-URL hinzufügen.
3. Eine Instanz `KoenighausSmartDual` anlegen und MAC, letzte lokale IP, Tuya-Geräte-ID und Local Key in der Instanzkonfiguration eintragen. Schlüssel nur dort eingeben (Passwortfeld, kein Klartext im Repository; Symcon-Konfigurationsbackups schützen).
4. Abfrageintervall 30 s und DHCP-Erkennung aktiv lassen. Schreibfreigabe zunächst AUS lassen. Übernehmen. Nach dem ersten erfolgreichen Lesezugriff erscheinen die bestätigten Werte. Schaltflächen der Kachel sind bis zur Schreibfreigabe deaktiviert.
5. Unter Konfiguration „Status jetzt lesen“ oder „Senden an ChatGPT (Diagnose kopieren)“ drücken und den Bericht prüfen. Die Diagnose enthält keinen Local Key.

Die Bibliothek hat genau vier Statusvariablen: Heizung (DP 1), Solltemperatur (DP 2), Isttemperatur (DP 3), Online. Weitere DP-Werte sind als interne Attribute gespeichert. Ein Modul-Timer übernimmt die Statusabfrage. Keine Hilfsinstanz oder Benutzerskripte erforderlich. Die eingebaute HTML-SDK-Kachel ist für die Kachelvisualisierung vorgesehen; in Standard-WebFront stehen die vier normalen Variablen zur Verfügung.

## Sicherheit und Tests

- DP 11 kann `heating` melden, obwohl DP 1 false ist. Anzeige daher ausschließlich „Heizung freigegeben“/„Standby“, keine Aussage zur tatsächlichen Leistungsaufnahme.
- Keine automatische Einschaltung, keine Sollwert-Wiederherstellung nach Ausfall, keine automatischen Schreibwiederholungen. Vor einem expliziten Schreibbefehl erfolgt eine frische, authentifizierte Abfrage. Status wird danach separat gelesen. Ein unbestätigter Befehl kann trotzdem wirksam geworden sein.
- Schreibfreigabe erst aktivieren, wenn die konkrete Heizungsvariante für den Aufstellort geeignet ist und eine beaufsichtigte Funktionsprüfung erfolgen kann. Der vorläufige Software-Sollbereich 5–30 °C ist nicht als Herstellerfreigabe zu verstehen. Keine Änderung von Sicherheitsfunktionen oder ECO/Timer in dieser Version.
- DHCP: IP-Hinweis und MAC-Tabelle; bei Nichterreichbarkeit begrenzte ICMP-Abfragen im angegebenen privaten /24, ausschließlich wenn Suche aktiviert ist. Die Suche kann mehrere Minuten dauern und benötigt eine direkt erreichbare Layer-2-Nachbarschaft sowie IPS_Ping. Eine MAC-basierte DHCP-Reservierung ist weiterhin vorzuziehen. Die Geräte-ID ist Konfigurationsreferenz, die aktive Authentifizierung erfolgt mit dem Local Key und überprüfter MAC.
- Offline: Werte bleiben als letzter bekannter Stand erhalten, Online=false; keine Aussage über den physischen Zustand. Keine Schutzfunktion oder sicherheitsrelevante Frostüberwachung.
- PHP-Syntax geprüft; Symcon-Laufzeit, DHCP-Wechsel, Schreibbefehle und Kacheldarstellung müssen praktisch geprüft werden.

## Protokollreferenzen

- https://github.com/jasonacox/tinytuya/blob/master/PROTOCOL.md
- https://github.com/jasonacox/tinytuya/blob/master/tinytuya/core/header.py
- https://www.symcon.de/de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/html-sdk/
