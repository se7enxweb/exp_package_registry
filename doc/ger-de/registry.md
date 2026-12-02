# Die Paket-Registrys: packages.exponential.earth und packages.se7enx.com

Die Paket-Registrys von Exponential sind Composer-Repositorys mit einer Weboberfläche: **packages.exponential.earth**
(für die Apps der Exponential Partner und den Store appstore.exponential.earth) und **packages.se7enx.com** (für 7x
Partner und appstore.se7enx.com). Beide laufen mit dieser Erweiterung und funktionieren deshalb gleich. Diese Seite ist
für alle, die daraus installieren, und für alle, die dort Pakete veröffentlichen; den Betrieb einer Registry beschreibt
[hosting.md](../hosting.md) (Englisch).

English: [../registry.md](../registry.md).

## Aus einer Registry installieren

Jede Registry ist ein **Composer-v2-Repository** (`packages.json` und `p2/<vendor>/<name>.json`). Fügen Sie sie einem
Projekt hinzu und verlangen Sie Pakete wie von Packagist:

```bash
composer config repositories.exponential composer https://packages.exponential.earth
composer require vendor/package
```

Für packages.se7enx.com verwenden Sie diesen Host. Der App Store einer Website liest eine Registry als Quelle vom Typ
`composer`, sodass ihre Apps auch im Reiter App Store erscheinen.

Die Weboberfläche einer Registry hat eine Suche (`registry/list`), eine Seite pro Paket
(`registry/package/<vendor>/<name>`) mit Versionen, Readme, Betreuern, Downloads und den Prüfungen jeder Version sowie
die Statistik (`registry/stats`). Dieselben Daten gibt es als API im Format von Packagist (`packages/list.json`,
`search.json`, `packages/<vendor>/<name>.json`), als REST-API unter `/rest/` und als GraphQL unter `/graphql`
([api.md](../api.md), Englisch).

## Signierte Dists

Die Registry baut die ZIP-Datei (die „Dist") jeder Version selbst aus dem Git-Repository und bewahrt sie außerhalb des
Web-Roots auf. Jede Version in den Composer-Metadaten trägt:

- `dist.shasum`: den SHA-1 der ZIP-Datei, den Composer prüft;
- `dist-signature`: den SHA-256 der ZIP-Datei und eine **Ed25519**-Signatur,
  `{"sha256": ..., "signature": "ed25519:<key id>:<base64>", "public-key": <url>}`.

Signiert ist der Text `exp-dist-v1:<sha256>:<package>:<version>:<reference>`. Der öffentliche Schlüssel der Registry
liegt unter **`/keys/registry.pub`** (Base64, mit dem Header `X-Key-Id`):

```bash
curl -s https://packages.exponential.earth/keys/registry.pub
```

Die Dateien `.sha256` und `.sig` liegen unter `/dists/` neben jeder ZIP-Datei. Um eine ZIP-Datei von Hand zu prüfen,
auf einer Installation mit dieser Erweiterung:

```bash
./console ext:exp_package_registry:verify <zip> <signature> <vendor/name> <version> <reference> [--key=<base64>]
```

## Private Pakete und Lizenzschlüssel

Ein privates Paket (zum Beispiel eine bezahlte App) wird nur mit einem Lizenzschlüssel ausgeliefert, der es abdeckt:
seine Metadaten, seine Versionen und seine ZIP-Dateien. Ohne Schlüssel antwortet die Registry mit 401, mit einem
Schlüssel, der das Paket nicht abdeckt, mit 403. Geben Sie Composer den Schlüssel als http-basic, mit dem Benutzernamen
`token` und dem Schlüssel als Passwort:

```bash
composer config http-basic.packages.exponential.earth token <Schlüssel>
composer require vendor/private-package
```

Ein Bearer-Token geht ebenfalls: `composer config bearer.packages.exponential.earth <Schlüssel>`. Um den Schlüssel aus
der auth.json herauszuhalten, geben Sie ihn für einen Lauf in `COMPOSER_AUTH` mit; siehe die Lizenzseite von
exp_app_market
([doc/ger-de/licensing.md](https://github.com/se7enxweb/exp_app_market/blob/main/doc/ger-de/licensing.md)). Die
Schlüssel für Käufe erzeugt der Store beim Kauf einer App; die Registry speichert nur ihren SHA-256-Hash. Ein
widerrufener oder abgelaufener Schlüssel wird sofort abgelehnt. Private Pakete haben in den Metadaten keine `source`,
und ihre `p2`-Dateien werden mit `Cache-Control: private` gesendet.

## Ein Paket einreichen

1. Melden Sie sich in der Registry mit einem Konto an, das die Richtlinie `registry/submit` hat, und öffnen Sie
   **Submit a package** (`registry/submit`).
2. Geben Sie die URL des Git-Repositorys des Pakets ein (GitHub, GitLab oder ein anderer Git-Host, https). Sein
   Standard-Branch braucht eine composer.json mit einem `name`.
3. Wählen Sie die Sichtbarkeit: **Public** oder **Private**: nur mit einem Lizenzschlüssel ausgeliefert, die
   ZIP-Dateien aus dem privaten Repository gebaut. Ein privates Repository braucht einen Zugang, den Namen eines Blocks
   `[Credential_<Name>]` der Einstellungen der Registry, dessen Geheimnis im Geheimnisspeicher der Registry liegt;
   fragen Sie das Team der Registry danach.
4. Drücken Sie **Submit**. Ein Auftrag in der Warteschlange liest das Repository: Jedes Tag, das eine Version ist, wird
   ein Release, jeder Branch eine Entwicklungsversion. Die Registry liest das Repository alle paar Stunden erneut, ein
   neues Tag erscheint also von selbst.

Die Anbieternamen `se7enxweb` und `exponential` sind dem Team der Registry vorbehalten. Die Betreuer eines Pakets sehen
es unter **Your packages** (`registry/seller`), mit seinen Lizenzschlüsseln, Downloads und Prüfungen; wie man es
verkauft, beschreibt der Verkäuferleitfaden von exp_app_market
([doc/ger-de/seller-guide.md](https://github.com/se7enxweb/exp_app_market/blob/main/doc/ger-de/seller-guide.md)).

## Die Prüfungen, die eine Version sperren

Nachdem die ZIP-Datei einer Version gebaut ist, führt die Registry ihre Prüfungen darauf aus. Die Ergebnisse stehen auf
der Seite des Pakets, in den APIs und in der Administration der Registry.

| Prüfung | Schlägt fehl, wenn | Sperrt |
|---|---|---|
| php-lint | `php -l` auf einer der unterstützten PHP-Versionen fehlschlägt | ja |
| composer-audit | `composer audit` eine bekannte Schwachstelle in den Abhängigkeiten der Version findet | ja |
| encoded | ionCube oder SourceGuardian, eval dekodierter Zeichenketten, lange kodierte Blöcke | ja |
| license | kein `license` in der composer.json, keine Datei LICENSE oder COPYING, oder (öffentliche Pakete) eine nicht GPL-kompatible Lizenz | ja |
| docs | kein README oder kein Änderungsprotokoll | ja |
| design-rules | die Gestaltungsregeln des Kernels für die Administration auf den Templates: `<style>`, `style=""`, Inline-Handler in Admin-Designs | ja |
| api-rules | die dokumentierten API-Regeln von Exponential | ja |
| codestyle | die phpcs-Regeln des Kernels, wenn die Werkzeuge installiert sind | nein |
| phpstan | phpstan des Kernels, wenn eingeschaltet | ja, wenn es läuft |

Ein sperrender Fehler markiert die Version als **blocked**: Sie bleibt mit den Ergebnissen auf ihrer Seite, fehlt aber
in den Composer-Metadaten, sodass niemand sie installiert. Beheben Sie das Problem und taggen Sie eine neue Version; ein
Administrator der Registry kann die Prüfungen auch erneut ausführen oder eine gesperrte Version mit einer
protokollierten Begründung freigeben.

## Siehe auch (Englisch)

- [api.md](../api.md): die Endpunkte für Composer, Packagist, REST und GraphQL; Lizenzschlüssel; Signaturen
- [ci.md](../ci.md): die Prüfungen einer Version und die Runner
- [commands.md](../commands.md): die Kommandozeile
- [hosting.md](../hosting.md): eine Registry betreiben
