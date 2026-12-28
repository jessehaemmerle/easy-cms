# Easy CMS: Entwurf

## Wozu
Menschen ohne Technikkenntnisse sollen auf günstigem Webspace eine Website erstellen und pflegen
können, entweder selbst per Klick oder indem sie Claude im Chat sagen, was sich ändern soll.

## Ziele
1. **Installation auf einfachem Webhosting:** Dateien hochladen, Adresse öffnen, ein Formular ausfüllen.
   Kein SSH, kein Composer, kein Node, keine Datenbank, die man anlegen muss.
2. **Benutzerfreundlich:** Seiten aus Bausteinen mit Live-Vorschau, ohne Fachbegriffe; jede Änderung ist rückgängig zu machen.
3. **Claude-Konto verbinden:** Website in Claude als Connector hinzufügen, einmal anmelden, fertig.
4. Blog/News, Kontaktformular, mehrere Benutzer, mehrsprachige Website.

**Nicht-Ziele (v1):** Plugins, Theme-Marktplatz, Shop, eigener HTML/JS-Code in Seiten, Chat im CMS,
SMTP, Kommentare, zeitgesteuertes Veröffentlichen.

**Wäre ein Scheitern:** Installation braucht eine Kommandozeile; Claude kann etwas unwiederbringlich
zerstören; ein Redakteur kann über Claude mehr als im Admin-Bereich.

## Entscheidungen des Auftraggebers
- Claude-Anbindung als **Connector** (kein API-Schlüssel, kein Chat im CMS).
- Claude **veröffentlicht direkt**; jede Version ist gespeichert und wiederherstellbar.
- **Baustein-Editor**.
- Umfang: Blog/News, Kontaktformular, mehrere Benutzer, mehrsprachige Website.

## Ansätze
| Ansatz | Abwägung |
|---|---|
| **PHP + SQLite (gewählt)** | Läuft auf praktisch jedem Webspace, keine Datenbank-Zugangsdaten, Sicherung = Dateien kopieren. Nicht für mehrere Server gedacht. |
| PHP + MySQL | Der Klassiker, aber die Datenbank-Einrichtung ist die häufigste Hürde bei der Installation. |
| PHP + reine Textdateien | Noch weniger Voraussetzungen, aber Versionen, Rechte, Tokens und gleichzeitige Änderungen müssten von Hand abgesichert werden. |

Die Wahl der Technik wurde dem Umsetzer überlassen.

## Technischer Rahmen
- PHP ≥ 8.1 mit `pdo_sqlite`, `mbstring`, `dom`, `gd`, `json`; `curl`, `zip` optional. Keine Laufzeit-Abhängigkeiten, kein Build-Schritt.
- Apache mit `.htaccess`; Beispielkonfiguration für nginx. Installation auch im Unterordner.
- Alles liegt im Webroot. `app/` und `data/` sind per `.htaccess` gesperrt. Falls ein Server `.htaccess` ignoriert:
  Datenbankdatei mit 128-Bit-Zufallsnamen, `config.php` gibt nichts aus.
- Admin-Oberfläche auf Deutsch und Englisch, je Benutzer umschaltbar. Feste Texte der Website (z. B. „Senden“): de, en, fr, it, es, sonst en.
- Mitgelieferte Schriften, keine externen Aufrufe (DSGVO); Videos laden erst nach Klick.

## Inhaltsmodell
- **Eintrag** (Seite oder Beitrag): Menü-Position (Hauptmenü / Fußzeile / keines), Elternseite (eine Ebene), Reihenfolge, Papierkorb-Zeitpunkt.
- **Sprachfassung** je Eintrag und Sprache: Entwurf und veröffentlichter Stand (JSON: Titel, Adresse, Beschreibung, Vorschaubild, Bausteine), Versionsnummer.
- **Version**: Bei jedem Veröffentlichen gespeichert, mit Person, Zeitpunkt und „von Hand“ / „Claude“. Alte Versionen werden ab 50 je Sprachfassung ausgedünnt; von Hand erstellte Versionen verdrängt Claude dabei nie.
- Standardsprache ohne Präfix, andere unter `/en/…`; `hreflang` und Sprachumschalter. Nicht übersetzte Seiten erscheinen in der anderen Sprache nicht.
- Beiträge unter `/news/…`, Übersicht `/news` mit Blättern, RSS je Sprache.

**Bausteine:** Titelbereich, Text, Bild, Bild + Text, Galerie, Karten, Zitat, Fragen & Antworten, Aufruf mit
Button, Video, Kontaktformular, Neueste Beiträge, Trenner. *Eine* Schema-Definition speist Editor,
Prüfung, Darstellung und die Beschreibung für Claude. Text ist HTML mit fester Positivliste.

## Admin-Bereich
- **Seiten / Beiträge:** Liste mit Status, Sprachen, Menü-Position und Reihenfolge.
- **Editor:** links Bausteine mit Formular, rechts Live-Vorschau (Desktop/Handy). Klick in die Vorschau öffnet den Baustein. Entwurf speichert automatisch; „Veröffentlichen“ macht live. Bei gleichzeitiger Änderung Hinweis statt Überschreiben.
- **Bilder:** Hochladen, Alternativtext je Sprache, automatische Verkleinerung. PDF als Download.
- **Nachrichten**, **Design** (Stil, Farbe, Schrift, Logo), **Einstellungen** (Name, Sprachen, Kontakt, Fußzeile, Sicherung herunterladen), **Benutzer**.
- **Claude:** Schritt-für-Schritt-Anleitung mit kopierbarer Adresse, Selbsttest, verbundene Zugänge mit „Trennen“, Protokoll der Claude-Änderungen mit „Rückgängig“.
- **Rollen:** Administrator alles; Redakteur Inhalte, Bilder, Nachrichten und eigene Claude-Verbindung.
- Passwort vergessen: per E-Mail oder, falls der Versand nicht klappt, über eine per FTP angelegte Datei.

## Claude-Connector
- MCP über Streamable HTTP unter `/mcp`, zustandslos, JSON-Antworten, Protokollversionen 2025-03-26 bis 2025-11-25.
- OAuth 2.1: Metadaten, Dynamic Client Registration, PKCE S256, Zustimmungsseite mit Zielhost. Als Rücksprungziele nur Claude und Loopback (Claude Code). Tokens gehasht; Zugriff 1 h, Erneuerung 90 Tage mit Rotation.
- Claude handelt **als der Benutzer, der verbunden hat**, mit dessen Rechten. Gesperrte Benutzer verlieren den Zugang sofort.
- **Werkzeuge:** Überblick, Seite lesen/anlegen/ändern (ganze Seite oder einzelne Bausteine), veröffentlichen, offline nehmen, in Papierkorb/zurückholen, Versionen auflisten/wiederherstellen, Bilder auflisten/von Webadresse übernehmen/Alternativtext, Website- und Design-Einstellungen (nur Admin).
- Änderungen gehen direkt live. **Ausnahme:** Liegt ein unveröffentlichter Entwurf eines Menschen vor, speichert Claude nur in den Entwurf und fragt nach, damit nichts Halbfertiges online geht.
- **Nicht** über Claude: Kontaktnachrichten (personenbezogen), Benutzer, Passwörter, endgültiges Löschen.

## Festlegungen aus der Prüfung (Vorschläge des Umsetzers)
1. **Rückgängig gilt für alles, was Claude ändern kann:** Ein Änderungsprotokoll hält vorher/nachher fest, auch für Menü-Position, Einstellungen, Design und Alternativtexte. Wurde danach weitergearbeitet, überschreibt „Rückgängig“ nichts, sondern verweist auf die Versionen.
2. **Unterordner:** Das CMS läuft überall; der Claude-Connector ist für Domain oder Subdomain zugesichert. Im Unterordner bestmöglich, der Selbsttest sagt, ob es klappt und was fehlt.
3. **Updates:** Neue Dateien darüberladen; `data/` und `uploads/` sind nicht im Paket, die Datenbank aktualisiert sich selbst. Sicherung zurückspielen = Dateien zurückkopieren.
4. **Menschlicher Entwurf:** Claudes Änderung sichert ihn vorher als Version. Claude darf den Entwurf erst veröffentlichen, wenn es die Zustimmung ausdrücklich mitgibt.
5. **Sprachen:** Name, Untertitel und Fußzeilentext je Sprache. Die Standardsprache wird bei der Installation gewählt und bleibt fest.
6. **Kontaktformular:** feste Felder (Name, E-Mail, Telefon optional, Nachricht), ein Empfänger für die ganze Website (nur Admin), Posteingang plus E-Mail per `mail()`, Löschen von Hand.

## Sicherheit
CSRF-Schutz, vorbereitete SQL-Anweisungen, Ausgabe-Escaping, strikte CSP, HttpOnly/SameSite-Cookies,
Anmeldebremse, Bilder werden neu kodiert, SVG verboten, Bildübernahme nur über öffentliche HTTPS-Adressen
(SSRF-Schutz), Formular mit Honeypot, Zeitprüfung und Mengenbremse.

## Fertig, wenn
- Frische Installation unter Apache + PHP gelingt nur per Browser, auch im Unterordner.
- Ein Browsertest legt Seite, Übersetzung und Beitrag an, veröffentlicht sie, stellt eine Version wieder her und sendet das Kontaktformular.
- Ein Test durchläuft den kompletten Claude-Ablauf (Entdeckung, Registrierung, Zustimmung, Token, Änderung live, rückgängig).
- Rechte-Tests: Redakteur kommt weder im Admin noch über Claude an Admin-Funktionen.
- Ein separater Agent hat alle Anforderungen geprüft.
- **Hier nicht prüfbar:** die Verbindung mit dem echten claude.ai; dafür braucht es eine öffentlich erreichbare HTTPS-Installation.

## Dem Umsetzer überlassen
Dateistruktur, Aussehen im Detail, Startinhalte, Testwerkzeuge.
