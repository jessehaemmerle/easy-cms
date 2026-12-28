<?php
// Startinhalte auf Deutsch. Reihenfolge zählt: „contact“ zuerst, damit die Startseite darauf verweisen kann.
return [
    'contact' => ['place' => ['nav' => 'main'], 'publish' => true, 'doc' => [
        'title' => 'Kontakt', 'description' => 'So erreichst du uns.', 'blocks' => [
            ['type' => 'contact', 'heading' => 'Schreib uns', 'text' => 'Wir melden uns so bald wie möglich.'],
        ]]],
    'home' => ['place' => ['nav' => 'main'], 'publish' => true, 'doc' => [
        'title' => 'Start', 'description' => '', 'blocks' => [
            ['type' => 'hero', 'heading' => 'Willkommen bei {site}', 'text' => 'Hier steht in ein, zwei Sätzen, was du anbietest und für wen.', 'button_label' => 'Kontakt aufnehmen', 'button_link' => '{contact}'],
            ['type' => 'cards', 'heading' => 'Was wir machen', 'items' => [
                ['title' => 'Erstes Angebot', 'text' => 'Beschreibe kurz, was Kundinnen und Kunden davon haben.'],
                ['title' => 'Zweites Angebot', 'text' => 'Drei Karten sind ein guter Anfang. Du kannst jederzeit welche hinzufügen.'],
                ['title' => 'Drittes Angebot', 'text' => 'Mit einem Bild wirkt jede Karte lebendiger.'],
            ]],
            ['type' => 'text', 'text' => '<h2>Über uns</h2><p>Erzähl, wer hinter {site} steht. Menschen kaufen gern bei Menschen.</p>'],
        ]]],
    'imprint' => ['place' => ['nav' => 'footer'], 'publish' => false, 'doc' => [
        'title' => 'Impressum', 'description' => '', 'blocks' => [
            ['type' => 'text', 'text' => '<p>Trage hier die Pflichtangaben ein, zum Beispiel:</p><ul><li>Name und Rechtsform</li><li>Anschrift</li><li>E-Mail und Telefon</li><li>Firmenbuch- oder Handelsregisternummer, UID</li><li>Aufsichtsbehörde, falls vorhanden</li></ul><p>Welche Angaben für dich gelten, sagt dir deine Kammer oder eine Rechtsberatung.</p>'],
        ]]],
    'privacy' => ['place' => ['nav' => 'footer'], 'publish' => false, 'doc' => [
        'title' => 'Datenschutz', 'description' => '', 'blocks' => [
            ['type' => 'text', 'text' => '<p>Beschreibe hier, welche Daten deine Website verarbeitet. Das macht Easy CMS von sich aus:</p><ul><li>Besucher bekommen keine Cookies, und es werden keine Inhalte von anderen Anbietern geladen.</li><li>Kontaktnachrichten werden auf dem Webspace gespeichert und per E-Mail weitergeleitet.</li><li>Videos von YouTube oder Vimeo laden erst nach einem Klick.</li></ul><p>Ergänze Name und Anschrift der verantwortlichen Person, deinen Webhoster und die Rechte der Besucher.</p>'],
        ]]],
];
