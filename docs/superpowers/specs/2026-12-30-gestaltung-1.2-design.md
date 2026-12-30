# Easy CMS 1.2: Gestaltung

**Ziel:** Mit den mitgelieferten Bausteinen entsteht eine Website, die gestaltet aussieht. Bestehende Websites sehen nach dem Update aus wie vorher.

## Bestandteile

1. **Abschnitt.** Jeder Baustein außer dem Trenner hat vier gemeinsame Felder: `background` (none, soft, accent, dark, image), `background_image`, `space` (normal, tight, airy), `align` (left, center). Eigene Bausteine bekommen sie auch, außer sie benutzen einen dieser Namen selbst.
   - Farben je Hintergrund rechnet `Theme::tones()` aus dem Thema aus: Text, Nebentext und Links haben überall mindestens 4,5:1. Sie stehen als CSS-Variablen `--dark-bg` usw. im Kopf, `site.css` ordnet sie der Fläche zu.
   - Über Bildern liegt ein dunkler Schleier (62 %), auf dem weißer Text selbst über Weiß lesbar bleibt.
   - In einer Spalte wird aus der Fläche ein Kasten.
2. **Titelbereich:** `split`, `cover` wie bisher; neu `full` (Text auf bildschirmfüllendem Bild), `center`, `panel` (Farbfläche mit überstehendem Bild), `collage` (drei Bilder). Zweiter Button.
3. **Neue Bausteine:** `carousel`, `buttons`, `features` (mit Symbolen), `stats`, `testimonials`, `prices`, `steps`, `team`, `logos`. Galerie und Karten haben ein Feld `view`.
   - Karussell: Scroll-Snap, bedienbar durch Wischen, Tasten und Knöpfe, kein automatisches Weiterlaufen. Ohne Skript bleibt es scrollbar.
4. **Stile:** Atelier, Garten, Fest, Salon, Werkstatt, Abend. Je Stil eine empfohlene Akzentfarbe und Schrift; der Admin-Bereich schlägt sie beim Wechsel vor. Sechs Schriften dazu (OFL).
5. **Seitenkopf:** `header` = normal, center, over (über dem ersten Bild).
6. **Vorlagen** beim Anlegen einer Seite, je Sprache Deutsch oder Englisch.

## Entscheidungen

- Alte Inhalte kennen die neuen Felder nicht. `Blocks::adapt()` ergänzt sie beim Lesen, die Datenbank bleibt unverändert.
- Symbole: Auswahl aus Lucide (ISC), als SVG im Code, nichts lädt nach.
- `when` an einem Feld blendet es im Editor aus, solange es nichts bewirkt.
- Keine Einblendungen beim Scrollen, keine Laufschriften.
