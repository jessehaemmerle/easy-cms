<?php
// Fertige Seiten auf Deutsch. „{contact}“ wird zur Kontaktseite oder entfällt, wenn es keine gibt.
$cta = static fn(string $heading, string $text = 'Schreib uns, wir melden uns so bald wie möglich.') => ['type' => 'cta', 'background' => 'soft', 'heading' => $heading, 'text' => $text, 'button_label' => 'Kontakt aufnehmen', 'button_link' => '{contact}'];
return [
    'home' => ['blocks' => [
        ['type' => 'hero', 'layout' => 'panel', 'heading' => 'Sag in einem Satz, was du anbietest', 'text' => 'Für wen ist es, und was ist danach besser? Zwei kurze Sätze reichen.', 'button_label' => 'Kontakt aufnehmen', 'button_link' => '{contact}'],
        ['type' => 'features', 'heading' => 'Darauf kannst du dich verlassen', 'items' => [
            ['icon' => 'check', 'title' => 'Erster Vorteil', 'text' => 'Was haben Kundinnen und Kunden davon?'], ['icon' => 'clock', 'title' => 'Zweiter Vorteil', 'text' => 'Zum Beispiel, wie schnell du bist.'], ['icon' => 'heart', 'title' => 'Dritter Vorteil', 'text' => 'Zum Beispiel, was dir wichtig ist.']]],
        ['type' => 'image_text', 'background' => 'soft', 'heading' => 'Wer wir sind', 'text' => '<p>Erzähl, wer hinter der Website steht und wie alles angefangen hat. Ein Foto von dir oder deinem Team schafft Vertrauen.</p>', 'image_side' => 'right'],
        ['type' => 'testimonials', 'heading' => 'Das sagen unsere Kunden', 'items' => [['text' => 'Setz hier eine echte Rückmeldung ein.', 'name' => 'Name', 'role' => 'Ort oder Firma'], ['text' => 'Frag zufriedene Kunden, ob du sie zitieren darfst.', 'name' => 'Name', 'role' => 'Ort oder Firma']]],
        ['type' => 'cta', 'background' => 'dark', 'align' => 'center', 'heading' => 'Lernen wir uns kennen?', 'text' => 'Schreib uns, wir melden uns so bald wie möglich.', 'button_label' => 'Kontakt aufnehmen', 'button_link' => '{contact}'],
    ]],
    'services' => ['blocks' => [
        ['type' => 'hero', 'layout' => 'center', 'heading' => 'Unsere Leistungen', 'text' => 'Ein Überblick in ein, zwei Sätzen: Was machst du, und für wen?'],
        ['type' => 'cards', 'view' => 'boxes', 'heading' => 'Was wir für dich tun', 'items' => [['title' => 'Erste Leistung', 'text' => 'Beschreibe kurz, was dazugehört.'], ['title' => 'Zweite Leistung', 'text' => 'Mit einem Bild wirkt jede Karte lebendiger.'], ['title' => 'Dritte Leistung', 'text' => 'Drei bis sechs Karten sind gut zu überblicken.']]],
        ['type' => 'steps', 'background' => 'dark', 'heading' => 'So läuft es ab', 'items' => [['title' => 'Kennenlernen', 'text' => 'Wir besprechen, was du brauchst.'], ['title' => 'Angebot', 'text' => 'Du weißt vorher, was es kostet.'], ['title' => 'Umsetzung', 'text' => 'Wir legen los und halten dich auf dem Laufenden.']]],
        ['type' => 'faq', 'heading' => 'Häufige Fragen', 'items' => [['question' => 'Was wirst du oft gefragt?', 'answer' => '<p>Antworte so, wie du es am Telefon tun würdest.</p>'], ['question' => 'Wie lange dauert es?', 'answer' => '<p>Nenne einen üblichen Zeitraum.</p>']]],
        $cta('Fragen zu unseren Leistungen?'),
    ]],
    'about' => ['blocks' => [
        ['type' => 'hero', 'layout' => 'collage', 'heading' => 'Wer wir sind', 'text' => 'Menschen kaufen gern bei Menschen. Stell dich in zwei Sätzen vor.'],
        ['type' => 'text', 'text' => '<h2>Unsere Geschichte</h2><p>Wie hat es angefangen? Was treibt dich an? Schreib so, wie du es einem Gast erzählen würdest.</p>'],
        ['type' => 'team', 'background' => 'soft', 'heading' => 'Unser Team', 'items' => [['name' => 'Vorname Nachname', 'role' => 'Aufgabe'], ['name' => 'Vorname Nachname', 'role' => 'Aufgabe'], ['name' => 'Vorname Nachname', 'role' => 'Aufgabe']]],
        ['type' => 'features', 'view' => 'side', 'heading' => 'Was uns wichtig ist', 'items' => [['icon' => 'hand', 'title' => 'Erster Wert', 'text' => 'Woran merkt man ihn im Alltag?'], ['icon' => 'leaf', 'title' => 'Zweiter Wert', 'text' => 'Ein Beispiel sagt mehr als ein großes Wort.']]],
        $cta('Komm vorbei oder schreib uns'),
    ]],
    'prices' => ['blocks' => [
        ['type' => 'hero', 'layout' => 'center', 'heading' => 'Preise', 'text' => 'Klare Pakete, damit du gleich weißt, woran du bist.'],
        ['type' => 'prices', 'items' => [
            ['title' => 'Klein', 'price' => '00 €', 'note' => 'pro Stunde', 'text' => 'Für den Einstieg.', 'features' => "Erster Punkt\nZweiter Punkt", 'button_label' => 'Anfragen', 'button_link' => '{contact}'],
            ['title' => 'Mittel', 'price' => '00 €', 'note' => 'im Monat', 'text' => 'Passt für die meisten.', 'features' => "Alles aus Klein\nDritter Punkt\nVierter Punkt", 'button_label' => 'Anfragen', 'button_link' => '{contact}', 'highlight' => true],
            ['title' => 'Groß', 'price' => '00 €', 'note' => 'im Monat', 'text' => 'Wenn es mehr sein darf.', 'features' => "Alles aus Mittel\nFünfter Punkt\nSechster Punkt", 'button_label' => 'Anfragen', 'button_link' => '{contact}']]],
        ['type' => 'faq', 'heading' => 'Gut zu wissen', 'items' => [['question' => 'Sind die Preise mit Umsatzsteuer?', 'answer' => '<p>Trage hier ein, was für dich gilt.</p>'], ['question' => 'Wie kann ich bezahlen?', 'answer' => '<p>Zum Beispiel per Rechnung oder Karte.</p>']]],
        $cta('Nicht das Richtige dabei?', 'Schreib uns, was du brauchst. Wir machen dir ein Angebot.'),
    ]],
    'portfolio' => ['blocks' => [
        ['type' => 'hero', 'layout' => 'full', 'heading' => 'Ausgewählte Arbeiten', 'text' => 'Dein bestes Bild gehört hierher.'],
        ['type' => 'gallery', 'view' => 'mosaic', 'heading' => 'Projekte'],
        ['type' => 'carousel', 'background' => 'soft', 'view' => 'row', 'heading' => 'Im Einzelnen', 'items' => [['title' => 'Projekt eins', 'text' => 'Was war die Aufgabe, was kam heraus?'], ['title' => 'Projekt zwei', 'text' => 'Zwei Sätze reichen.'], ['title' => 'Projekt drei', 'text' => 'Ein Bild je Projekt genügt.']]],
        ['type' => 'quote', 'align' => 'center', 'text' => 'Setz hier ein, was jemand über deine Arbeit gesagt hat.', 'author' => 'Name'],
        $cta('Ein Projekt im Kopf?'),
    ]],
    'event' => ['blocks' => [
        ['type' => 'hero', 'layout' => 'full', 'heading' => 'Name der Veranstaltung', 'text' => "Wochentag, Datum, Uhrzeit\nOrt", 'button_label' => 'Anmelden', 'button_link' => '{contact}'],
        ['type' => 'text', 'text' => '<h2>Worum es geht</h2><p>Was erwartet die Gäste? Was sollen sie mitbringen?</p>'],
        ['type' => 'steps', 'background' => 'soft', 'heading' => 'Programm', 'items' => [['title' => '14:00 Einlass', 'text' => 'Ankommen und Getränke'], ['title' => '15:00 Beginn', 'text' => 'Was passiert zuerst?'], ['title' => '18:00 Ausklang', 'text' => 'Wie endet der Tag?']]],
        ['type' => 'contact', 'heading' => 'Anmelden', 'text' => 'Schreib uns, mit wie vielen Personen du kommst.'],
    ]],
];
