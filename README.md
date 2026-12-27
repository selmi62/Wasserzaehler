# Wasserzähler für IP-Symcon

Ich wollte Durchfluss, Wasserdruck, Temperatur und Zählerstand auf einen Blick sehen und das Ventil direkt darunter bedienen. Deshalb habe ich diese Kachel nach meinem persönlichen Geschmack gestaltet. Mir war wichtig, dass ein versehentliches Antippen die Wasserzufuhr nicht unterbricht.

![Beispiel mit dunklem und hellem Symcon-Design](themen.png)

*Vorschau mit Beispieldaten. Die Farben richten sich nach dem gewählten Symcon-Thema.*

## Grundlage und Dank

Die Originalvariablen liefert das Modul **[Shelly Gen2+ von Kai Schnittcher](https://www.symcon.de/de/module-store/schnittcher-info-ips-shellyv2/)**. Vielen Dank für die Anbindung an IP-Symcon! Diese eigenständige Kachel ergänzt die vorhandene Geräteinstanz. Das Shelly-Modul wird separat installiert. Das Projekt ist eine private Entwicklung von selmi62.

## Voraussetzungen

- IP-Symcon 10 mit Kachelvisualisierung und funktionierender MQTT-Anbindung
- [Neo Smart Water Valve](https://www.shelly.com/products/neo-smart-water-valve-nas-wv02w) als **Shelly XT1 Device** mit Gerätetyp **Neo Smart Water Valve** (`neo-water-valve-advanced`)
- Für Anzeige der Ventilstellung und Schaltbefehle ein vom Symcon-Server erreichbares Gerät im vertrauenswürdigen lokalen Netz. Die Kachel nutzt HTTP-RPC ohne Anmeldung und die Boolean-Komponente 200. Die MQTT-Kennung muss mit der Geräte-ID übereinstimmen. Angepasste MQTT-Präfixe und Geräte mit erforderlicher RPC-Anmeldung werden nicht unterstützt. Die Gerätesicherheit nicht für diese Kachel herabsetzen.
- Optional Shelly-Flood-Melder, deren boolesche Variable `flood_0_alarm` bei Wasser auf **Ein** wechselt.

## Einrichten

1. Öffne in Symcon **Module Control** und füge über **+** die Bibliothek `https://github.com/selmi62/Wasserzaehler.git` hinzu.
2. Erstelle eine Instanz **Wasserzähler mit Ventil · Shelly Neo**. Wähle die bestehende XT1-Geräteinstanz und trage die lokale IPv4-Adresse des Ventils ein.
3. Lass die beiden Schaltoptionen zunächst aus. Übernimm die Einstellungen und prüfe, ob Messwerte und gemeldete Ventilstellung zum richtigen Gerät gehören.
4. Verlinke die neue Instanz in der Kachelvisualisierung. Der direkte Schalter der Originalinstanz hat eine eigene Bedienung und kann die Rückfrage dieser Kachel umgehen.
5. Aktiviere die Archivierung bei den gewünschten Originalvariablen. Ein Tipp auf das Diagrammsymbol öffnet die jeweilige Variable in Symcon. Die Kachel zeigt den Druck in bar, der Originalwert bleibt in kPa.

## Hintergrund

Ohne Bild übernimmt die Kachel die Farben des aktiven [Symcon-Designs](https://www.symcon.de/de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/html-sdk/), etwa Hell oder Dunkel. Für ein eigenes Motiv lege ein Bild in Symcon an, aktiviere **Eigenes Bild** und wähle das Bildmedium aus. JPEG, PNG oder WebP bis etwa 3 MB sind möglich. Die Deckkraft lässt sich von 0 bis 100 % einstellen. Ohne geeignetes Bild gilt das Symcon-Design. Kein Foto ist vorgegeben.

## Ventil bedienen

Beide Funktionen sind nach der Installation **aus** und werden einzeln freigeschaltet.

| Einstellung | Verhalten |
|---|---|
| Manuelle Bedienung | Öffnen und Schliessen verlangen eine zweite Bestätigung. Die Kachel prüft die Stellung vor dem Schalten erneut. |
| Bei Wasseralarm automatisch schliessen | Schon ein aktiver zugeordneter Melder löst einen Schliessversuch ohne Rückfrage aus, auch nach einem Neustart. Dafür muss die Handbedienung nicht aktiviert sein. |

Füge in der Liste pro Melder die **Wasseralarm-Variable** hinzu. Prüfe die Zuordnung und die Reaktion der Variablen bei ausgeschalteter Automatik. Aktiviere die Automatik erst, wenn die Wasserzufuhr gefahrlos unterbrochen werden darf. Ein bereits aktiver Alarm kann nach dem Übernehmen unmittelbar zur Schliessung führen.

Solange die Automatik einen aktiven Alarm erkennt, blockiert die Kachel das Öffnen. **Nach einer Entwarnung öffnet das Ventil nie von selbst.** Andere Bedienelemente am Gerät und in anderen Programmen sind von dieser Sperre unabhängig.

Die Kachel prüft die Melder bei Aktualisierungen und ungefähr alle 15 Sekunden. Sie arbeitet mit den zuletzt gemeldeten Werten. Stromausfälle, veraltete Sensorwerte, ein Ausfall von Symcon, Netzwerk oder MQTT und mechanische Fehler können eine Schliessung verhindern. Eine gemeldete Stellung garantiert keine dichte Leitung. Die Automatik ist eine zusätzliche Hilfe. Prüfe die Funktion vor Ort und regelmässig im Betrieb.

## Aktualisierung und Test

Die frühere lokale Bibliothek HausWasser und dieses Projekt verwenden dieselben Modul-IDs. Nur eine Kopie installieren. Bei einer Umstellung zuerst sichern und anschliessend Quelle, Adresse, Bild und Schaltfreigaben neu prüfen. Bilder, Konfiguration und Archivdaten gehören in die eigene Symcon-Sicherung.

Der Test `php tests/test.php` prüft die Bedienlogik mit einem simulierten Ventil ohne Netzwerkzugriff. Die veröffentlichte Fassung wurde noch nicht mit einem echten Schaltvorgang erprobt.

[MIT-Lizenz](LICENSE) für den eigenen Modulcode.
