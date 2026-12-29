# Easy CMS 1.1: Seiteneditor, Themen und eigene Bausteine

Status: freigegeben am 28. Dezember 2026. Ergänzt `2026-12-28-easy-cms-design.md`; dessen Regeln gelten weiter.

## Wozu
- Claude soll das Aussehen nicht nur auswählen, sondern gestalten: Themen anlegen, Designs bearbeiten, eigene Bausteine bauen.
- Seiten sollen sich direkt auf der Seite bearbeiten lassen: Text anklicken und tippen, Bausteine ziehen.

## Entscheidungen des Auftraggebers
- Eigene Bausteine dürfen **auch JavaScript** enthalten.
- Bausteine liegen **untereinander und in Spalten** (2 bis 4), nicht frei platziert.
- Der bisherige Formular-Editor **bleibt**; man schaltet um.

## Nicht-Ziele
Plugins mit PHP, Marktplatz, freie Platzierung, Code-Editor für Menschen, eigene Schriftdateien,
externe Skripte oder Datenquellen in Bausteinen.

**Wäre ein Scheitern:** Ein Baustein kommt an Anmeldung, Admin-Bereich oder Formulardaten; ein Thema macht
Text unlesbar oder die Seite unbedienbar, ohne dass man zurückkommt; Seiten sehen im Editor anders aus als online.

## Ansätze
| Frage | Gewählt | Verworfen |
|---|---|---|
| Seiteneditor | Bearbeiten in der echten Vorschau (gleicher Renderer, gleiches CSS) | Fertige Bibliothek wie GrapesJS: speichert eigenes HTML, bricht Prüfung, Versionen und Claude-Zugriff. Nachgebaute Leinwand: weicht vom Ergebnis ab. |
| JavaScript | Eigener abgeschotteter Rahmen je Baustein | Direkt in der Seite: Zugriff auf Anmeldung und Formulare. |
| Themen | Werte plus geprüftes CSS in der Datenbank | Dateien mit PHP-Vorlagen: ausführbarer Code, von Claude aus zu gefährlich. |

## 1. Seiteneditor
- Umschalter **Seite / Formular**; die Wahl merkt sich der Browser, neu ist „Seite“. Beide arbeiten auf denselben Daten, mit demselben automatischen Speichern, Veröffentlichen und Konfliktschutz.
- **Schreiben auf der Seite:** Überschriften und Texte anklicken und tippen. Bei Fließtext erscheint eine Leiste (fett, kursiv, Überschrift, Liste, Link). Bilder anklicken zum Tauschen.
- **Ziehen:** Jeder Baustein hat einen Griff; eine Linie zeigt, wo er landet. Neue Bausteine zieht man aus der Leiste auf die Seite oder fügt sie per Klick ein. Funktioniert mit Maus und Finger.
- **Ohne Ziehen:** Nach oben/unten, in Spalte verschieben, duplizieren und löschen gibt es auch als Knöpfe und per Tastatur.
- **Seitenleiste:** zeigt die übrigen Felder des gewählten Bausteins (Anordnung, Linkziele, Karten …).
- **Rückgängig/Wiederholen** im Editor (Strg+Z).
- **Spalten** sind ein Baustein mit 2 bis 4 Spalten und wählbarer Aufteilung. Darin liegen alle Bausteine außer Titelbereich und weiteren Spalten. Auf dem Handy untereinander.

## 2. Themen
- Ein Thema hat Name, Ausgangsstil (klar, warm, magazin, nacht), Farben, Schriften (aus den mitgelieferten), Ecken, Abstände, Schriftgrößen und optional zusätzliches CSS.
- Die vier eingebauten Stile bleiben unverändert. Eigene Themen stehen auf der Design-Seite daneben, mit Vorschau vor dem Übernehmen. Farben, Schriften, Ecken und Abstände lassen sich dort auch von Hand ändern.
- **Lesbarkeit:** Zu schwacher Kontrast zwischen Text und Grund wird abgelehnt, mit dem gemessenen Wert, damit Claude nachbessern kann.
- **CSS** wird geprüft: kein Nachladen von fremden Adressen. Es gilt nur für die öffentliche Website, nie für den Admin-Bereich.
- Das aktive Thema lässt sich nicht löschen.

## 3. Eigene Bausteine
- Bestandteile: Name, Beschreibung, Felder (dieselben Feldarten wie eingebaute), HTML-Vorlage mit Platzhaltern, CSS, optional JavaScript. Sie erscheinen im Editor wie eingebaute, samt Formular.
- Platzhalter werden immer maskiert; Vorlagen haben nur Einsetzen, Wiederholen und Wenn. HTML läuft durch eine Positivliste, CSS gilt nur innerhalb des Bausteins.
- **Ohne JavaScript** ist der Baustein normaler Teil der Seite und auf der Seite beschreibbar.
- **Mit JavaScript** läuft er in einem Rahmen ohne Zugriff auf Website, Cookies, Anmeldung und Netz; die Höhe passt sich an. Inhalte bearbeitet man dort über die Seitenleiste. Folge: keine Daten von anderen Diensten, Suchmaschinen ordnen den Inhalt schlechter zu.
- Ändert Claude Felder, bleiben passende Inhalte erhalten. Verwendete Bausteine lassen sich nicht löschen.
- Neue Admin-Seite **Eigene Bausteine**: Vorschau, wo verwendet, Code ansehen, löschen.

## 4. Claude
- Neue Werkzeuge: Thema anlegen/ändern/löschen, Baustein-Art lesen/anlegen/ändern/löschen. Die Übersicht nennt eigene Themen und Bausteine; Seitenwerkzeuge verstehen Spalten.
- **Nur mit Administrator-Rechten.** Redakteure und deren Claude verwenden Themen und Bausteine, ändern sie aber nicht.
- Ein neues Thema geht erst mit dem Übernehmen online. Änderungen am aktiven Thema und an verwendeten Bausteinen wirken sofort. Alles steht im Protokoll und lässt sich zurücknehmen.

## Technischer Rahmen
Weiter PHP ≥ 8.1, SQLite, keine Laufzeit-Abhängigkeiten, kein Build. Die Datenbank bestehender Installationen
aktualisiert sich selbst. Version 1.1.0. Oberfläche Deutsch und Englisch.

## Fertig, wenn
- Browsertests: Baustein ziehen (auch in eine Spalte, auch per Tastatur und Touch), Text auf der Seite ändern, zurücknehmen, umschalten, veröffentlichen; online sieht es gleich aus.
- Claude-Ablauf: Thema und Baustein anlegen, verwenden, ändern, zurücknehmen; als Redakteur abgelehnt.
- Angriffstests: Baustein-Skript kommt nicht an Cookies, Seite, Admin-Bereich oder Netz; HTML- und CSS-Ausbrüche scheitern.
- Eine Installation von 1.0.0 läuft nach dem Darüberladen mit allen Inhalten weiter.
- Ein unabhängiger Agent hat Anforderungen und Sicherheit geprüft.
