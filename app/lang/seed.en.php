<?php
// Starter content in English. Order matters: "contact" first so the home page can link to it.
return [
    'contact' => ['place' => ['nav' => 'main'], 'publish' => true, 'doc' => [
        'title' => 'Contact', 'description' => 'How to reach us.', 'blocks' => [
            ['type' => 'contact', 'heading' => 'Write to us', 'text' => 'We will get back to you as soon as we can.'],
        ]]],
    'home' => ['place' => ['nav' => 'main'], 'publish' => true, 'doc' => [
        'title' => 'Home', 'description' => '', 'blocks' => [
            ['type' => 'hero', 'heading' => 'Welcome to {site}', 'text' => 'Say in a sentence or two what you offer and who it is for.', 'button_label' => 'Get in touch', 'button_link' => '{contact}'],
            ['type' => 'cards', 'heading' => 'What we do', 'items' => [
                ['title' => 'First service', 'text' => 'Describe briefly what your customers get out of it.'],
                ['title' => 'Second service', 'text' => 'Three cards are a good start. You can add more at any time.'],
                ['title' => 'Third service', 'text' => 'A picture makes every card livelier.'],
            ]],
            ['type' => 'text', 'text' => '<h2>About us</h2><p>Tell people who is behind {site}. People like to buy from people.</p>'],
        ]]],
    'imprint' => ['place' => ['nav' => 'footer'], 'publish' => false, 'doc' => [
        'title' => 'Legal notice', 'description' => '', 'blocks' => [
            ['type' => 'text', 'text' => '<p>Enter the details your country requires, for example name, address, contact details and registration number.</p>'],
        ]]],
    'privacy' => ['place' => ['nav' => 'footer'], 'publish' => false, 'doc' => [
        'title' => 'Privacy', 'description' => '', 'blocks' => [
            ['type' => 'text', 'text' => '<p>Describe which data your site processes. This is what Easy CMS does by itself:</p><ul><li>Visitors get no cookies and nothing is loaded from other providers.</li><li>Contact messages are stored on the web space and forwarded by email.</li><li>YouTube and Vimeo videos load only after a click.</li></ul><p>Add who is responsible, your web host and the rights of your visitors.</p>'],
        ]]],
];
