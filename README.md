# Easy CMS

Einfaches CMS für die Erstellung von Webseiten mit KI-Assistent. Es läuft auf normalem Webhosting: Dateien hochladen, Adresse im Browser öffnen, fünf Felder ausfüllen.

- **Seiten aus Bausteinen:** links ausfüllen, rechts die Live-Vorschau. Gespeichert wird laufend als Entwurf, online geht es mit „Veröffentlichen“.
- **Claude arbeitet mit:** Du verbindest dein Claude-Konto und sagst im Chat, was sich ändern soll. Claude veröffentlicht direkt, jede Änderung lässt sich zurücknehmen.
- **Dazu:** Beiträge, Kontaktformular, mehrere Benutzer mit Rollen, mehrsprachige Website, Mediathek, vier Stile, Versionen, Papierkorb und Sicherung.
- **Admin-Bereich** auf Deutsch oder Englisch.

## Was der Webspace braucht

- PHP 8.1 oder neuer mit `pdo_sqlite`, `mbstring`, `dom` und `gd` (bei fast allen Hostern vorhanden; die Einrichtung prüft es)
- Apache oder LiteSpeed mit `.htaccess` ([Beispiel für nginx](docs/nginx.conf))
- https, wenn du Claude verbinden möchtest
- Eine Datenbank musst du nicht anlegen. Alles liegt in einer SQLite-Datei im Ordner `data`.

## Installieren

1. Lade das ZIP unter [Releases](https://github.com/jessehaemmerle/easy-cms/releases) herunter und entpacke es. Gibt es dort noch keines, baust du es mit `bin/build-release.sh` selbst.
2. Kopiere den **Inhalt** des Ordners `easy-cms` per FTP in das Hauptverzeichnis deiner Domain. Achte darauf, dass auch die versteckten Dateien `.htaccess` und `.user.ini` mitkommen.
3. Öffne deine Domain im Browser und fülle die fünf Felder aus.

Mach Schritt 3 gleich nach dem Hochladen: Wer die Einrichtung zuerst abschließt, ist Administrator.

Eine eigene Domain oder Subdomain ist am besten. In einem Unterordner läuft die Website auch, nur die Verbindung mit Claude hängt dort vom Hoster ab.

## Claude verbinden

1. Öffne im Admin-Bereich **Claude** und kopiere die Adresse (`https://deine-domain.de/mcp`).
2. Öffne in Claude die [Einstellungen für Konnektoren](https://claude.ai/customize/connectors), klicke auf „Hinzufügen“ und „Benutzerdefinierten Konnektor hinzufügen“ und füge die Adresse ein.
3. Klicke auf „Verbinden“ und stimme auf deiner Website zu.

Dann schreibst du zum Beispiel: „Ändere auf meiner Website die Öffnungszeiten: samstags jetzt bis 14 Uhr.“

In Claude Code geht es so:

```bash
claude mcp add --transport http meine-website https://deine-domain.de/mcp
```

Klappt etwas nicht, zeigt **Claude → Verbindung testen**, woran es liegt.

**Was Claude darf:** Claude handelt mit den Rechten der Person, die verbunden hat. Bei Redakteuren sind das Seiten, Beiträge und Bilder, bei Administratoren auch Name, Fußzeile und Design. Nachrichten, Benutzer, Passwörter und endgültiges Löschen bleiben immer Menschen vorbehalten. Es ist kein API-Schlüssel nötig, und auf deinem Webspace liegt kein Zugang zu deinem Claude-Konto.

## Aktualisieren

1. Lade unter **Einstellungen → Sicherung** eine Sicherung herunter.
2. Ersetze per FTP `index.php`, `.htaccess`, `.user.ini` und die Ordner `app` und `assets`. Lass `data` und `uploads` unangetastet.

## Sichern und zurückspielen

Die Sicherung enthält alle Inhalte, Bilder, Nachrichten und Benutzer. Zum Zurückspielen entpackst du sie und kopierst `data` und `uploads` über die vorhandenen Ordner. Auf einem neuen Webspace lädst du zuerst Easy CMS hoch, dann die Sicherung. Hat sich die Adresse geändert, meldest du dich an und klickst auf „Neue Adresse übernehmen“.

## Passwort vergessen

„Passwort vergessen?“ auf der Anmeldeseite schickt einen Link. Kommt keine E-Mail an, lege per FTP die Datei `data/passwort-zuruecksetzen.txt` an. Hinein kommt nur der Code, den die Seite „Passwort vergessen?“ unter „Es kommt keine E-Mail an“ zeigt. Fordere den Link dann im selben Browser noch einmal an.

## Hinter einem Proxy

Läuft die Website hinter einem Proxy und sieht PHP nur dessen Adresse, trage sie in `data/config.php` ein, zum Beispiel `'proxies' => ['10.0.0.1'],`. Sonst teilen sich alle Besucher die Begrenzung für Anmeldeversuche und Nachrichten. Trage nur Proxys ein, die den Kopf `X-Forwarded-For` selbst setzen.

## Entwickeln

```bash
composer install
```

```bash
vendor/bin/phpunit
```

Eine Kopie zum Ausprobieren unter http://127.0.0.1:8080:

```bash
php -S 127.0.0.1:8080 -t . tests/router.php
```

Durchlauf im Browser (braucht Node und Playwright):

```bash
node tests/e2e/run.js
```

`bin/build-release.sh` baut das ZIP aus dem letzten Commit. Ein Tag wie `v1.0.0` veröffentlicht es über GitHub Actions als Release.

## Lizenz

[GPL-3.0](LICENSE). Die mitgelieferten Schriften stehen unter der SIL Open Font License, siehe `assets/fonts`.
