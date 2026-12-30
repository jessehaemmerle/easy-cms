<?php
// Fertige Seiten auf Englisch, für alle Sprachen außer Deutsch.
$cta = static fn(string $heading, string $text = 'Write to us and we will get back to you soon.') => ['type' => 'cta', 'background' => 'soft', 'heading' => $heading, 'text' => $text, 'button_label' => 'Get in touch', 'button_link' => '{contact}'];
return [
    'home' => ['blocks' => [
        ['type' => 'hero', 'layout' => 'panel', 'heading' => 'Say what you offer in one sentence', 'text' => 'Who is it for, and what will be better afterwards? Two short sentences are enough.', 'button_label' => 'Get in touch', 'button_link' => '{contact}'],
        ['type' => 'features', 'heading' => 'What you can count on', 'items' => [
            ['icon' => 'check', 'title' => 'First benefit', 'text' => 'What do customers get out of it?'], ['icon' => 'clock', 'title' => 'Second benefit', 'text' => 'For example, how fast you are.'], ['icon' => 'heart', 'title' => 'Third benefit', 'text' => 'For example, what matters to you.']]],
        ['type' => 'image_text', 'background' => 'soft', 'heading' => 'Who we are', 'text' => '<p>Tell people who is behind this website and how it all began. A photo of you or your team builds trust.</p>', 'image_side' => 'right'],
        ['type' => 'testimonials', 'heading' => 'What our customers say', 'items' => [['text' => 'Put a real piece of feedback here.', 'name' => 'Name', 'role' => 'Town or company'], ['text' => 'Ask happy customers whether you may quote them.', 'name' => 'Name', 'role' => 'Town or company']]],
        ['type' => 'cta', 'background' => 'dark', 'align' => 'center', 'heading' => 'Shall we talk?', 'text' => 'Write to us and we will get back to you soon.', 'button_label' => 'Get in touch', 'button_link' => '{contact}'],
    ]],
    'services' => ['blocks' => [
        ['type' => 'hero', 'layout' => 'center', 'heading' => 'Our services', 'text' => 'An overview in one or two sentences: what do you do, and for whom?'],
        ['type' => 'cards', 'view' => 'boxes', 'heading' => 'What we do for you', 'items' => [['title' => 'First service', 'text' => 'Describe briefly what is included.'], ['title' => 'Second service', 'text' => 'A picture brings every card to life.'], ['title' => 'Third service', 'text' => 'Three to six cards are easy to take in.']]],
        ['type' => 'steps', 'background' => 'dark', 'heading' => 'How it works', 'items' => [['title' => 'First talk', 'text' => 'We discuss what you need.'], ['title' => 'Quote', 'text' => 'You know the cost in advance.'], ['title' => 'Delivery', 'text' => 'We get to work and keep you posted.']]],
        ['type' => 'faq', 'heading' => 'Common questions', 'items' => [['question' => 'What do people often ask you?', 'answer' => '<p>Answer the way you would on the phone.</p>'], ['question' => 'How long does it take?', 'answer' => '<p>Give a usual time frame.</p>']]],
        $cta('Questions about our services?'),
    ]],
    'about' => ['blocks' => [
        ['type' => 'hero', 'layout' => 'collage', 'heading' => 'Who we are', 'text' => 'People like to buy from people. Introduce yourself in two sentences.'],
        ['type' => 'text', 'text' => '<h2>Our story</h2><p>How did it begin? What drives you? Write it the way you would tell a guest.</p>'],
        ['type' => 'team', 'background' => 'soft', 'heading' => 'Our team', 'items' => [['name' => 'First Last', 'role' => 'Role'], ['name' => 'First Last', 'role' => 'Role'], ['name' => 'First Last', 'role' => 'Role']]],
        ['type' => 'features', 'view' => 'side', 'heading' => 'What matters to us', 'items' => [['icon' => 'hand', 'title' => 'First value', 'text' => 'How does it show in everyday work?'], ['icon' => 'leaf', 'title' => 'Second value', 'text' => 'An example says more than a big word.']]],
        $cta('Drop by or write to us'),
    ]],
    'prices' => ['blocks' => [
        ['type' => 'hero', 'layout' => 'center', 'heading' => 'Prices', 'text' => 'Clear packages, so you know where you stand.'],
        ['type' => 'prices', 'items' => [
            ['title' => 'Small', 'price' => '€00', 'note' => 'per hour', 'text' => 'To get started.', 'features' => "First point\nSecond point", 'button_label' => 'Enquire', 'button_link' => '{contact}'],
            ['title' => 'Medium', 'price' => '€00', 'note' => 'a month', 'text' => 'Right for most people.', 'features' => "Everything in Small\nThird point\nFourth point", 'button_label' => 'Enquire', 'button_link' => '{contact}', 'highlight' => true],
            ['title' => 'Large', 'price' => '€00', 'note' => 'a month', 'text' => 'When you need more.', 'features' => "Everything in Medium\nFifth point\nSixth point", 'button_label' => 'Enquire', 'button_link' => '{contact}']]],
        ['type' => 'faq', 'heading' => 'Good to know', 'items' => [['question' => 'Do prices include VAT?', 'answer' => '<p>Say what applies to you.</p>'], ['question' => 'How can I pay?', 'answer' => '<p>For example by invoice or card.</p>']]],
        $cta('Nothing that fits?', 'Tell us what you need and we will send you a quote.'),
    ]],
    'portfolio' => ['blocks' => [
        ['type' => 'hero', 'layout' => 'full', 'heading' => 'Selected work', 'text' => 'Your best picture belongs here.'],
        ['type' => 'gallery', 'view' => 'mosaic', 'heading' => 'Projects'],
        ['type' => 'carousel', 'background' => 'soft', 'view' => 'row', 'heading' => 'In detail', 'items' => [['title' => 'Project one', 'text' => 'What was the task, what came out of it?'], ['title' => 'Project two', 'text' => 'Two sentences are enough.'], ['title' => 'Project three', 'text' => 'One picture per project will do.']]],
        ['type' => 'quote', 'align' => 'center', 'text' => 'Put here what someone said about your work.', 'author' => 'Name'],
        $cta('A project in mind?'),
    ]],
    'event' => ['blocks' => [
        ['type' => 'hero', 'layout' => 'full', 'heading' => 'Name of the event', 'text' => "Weekday, date, time\nPlace", 'button_label' => 'Sign up', 'button_link' => '{contact}'],
        ['type' => 'text', 'text' => '<h2>What it is about</h2><p>What can guests expect? What should they bring?</p>'],
        ['type' => 'steps', 'background' => 'soft', 'heading' => 'Programme', 'items' => [['title' => '2 pm Doors open', 'text' => 'Arrive and have a drink'], ['title' => '3 pm Start', 'text' => 'What happens first?'], ['title' => '6 pm Close', 'text' => 'How does the day end?']]],
        ['type' => 'contact', 'heading' => 'Sign up', 'text' => 'Tell us how many of you are coming.'],
    ]],
];
