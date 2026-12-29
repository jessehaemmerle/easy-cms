<?php
declare(strict_types=1);

namespace EasyCms;

final class Contact
{
    public function __construct(private App $app)
    {
    }

    /** Signierter Zeitstempel im Formular: Programme schicken meist sofort oder mit erfundenem Wert ab. */
    public function stamp(?int $at = null): string
    {
        $at ??= time();
        return $at . '.' . substr(hash_hmac('sha256', "contact:$at", (string) $this->app->config('secret')), 0, 24);
    }

    private function age(string $stamp): ?int
    {
        $at = (int) strstr("$stamp.", '.', true); // nicht (int) $stamp: "123.4e5" wäre eine andere Zahl
        return hash_equals($this->stamp($at), $stamp) ? time() - $at : null;
    }

    public function handle(Request $req): Response
    {
        $c = $this->app->content();
        $lang = $req->str('lang');
        $entry = $c->entry((int) $req->str('page'));
        $text = $entry && $entry['trashed_at'] === null ? $c->text($entry['id'], $lang) : null;
        $doc = $text['published'] ?? null;
        if (!$doc || !in_array('contact', array_column(Blocks::flat($doc['blocks']), 'type'), true)) {
            throw new NotFound('Formular nicht gefunden');
        }
        $path = $c->path($entry, $lang);
        $done = Response::redirect($this->app->url($path) . '?sent=1#contact');
        $age = $this->age($req->str('ts'));
        if ($req->str('website') !== '') {
            return $done; // Spam: so tun, als hätte es geklappt.
        }
        $line = static fn(string $s, int $max) => mb_substr(trim((string) preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $s)), 0, $max);
        $form = ['name' => $line($req->str('name'), 120), 'email' => trim($req->str('email')), 'phone' => $line($req->str('phone'), 60), 'message' => mb_substr(trim($req->str('message')), 0, 8000)];
        $error = match (true) {
            $form['name'] === '' || $form['message'] === '' => 'error_required',
            Util::email($form['email']) === null => 'error_email',
            // Programme schicken sofort ab und versuchen es nicht noch einmal. Ein Mensch sieht die Meldung und verliert nichts.
            $age === null || $age < 2 || $age > 86400 => 'error_again',
            default => null,
        };
        $status = 422;
        if ($error === null && !$this->app->throttle()->allow("contact:{$req->ip}", 5, 3600)) {
            [$error, $status] = ['error_many', 429];
        }
        if ($error !== null) {
            return $this->app->renderer()->page($entry, $lang, $doc, ['form' => $form, 'form_error' => I18n::site($lang, $error)], $status);
        }
        $db = $this->app->db();
        $id = $db->insert('messages', $form + ['page' => $path, 'created_at' => time()]);
        $site = $this->app->settings();
        if ($site->get('contact_email') !== '') {
            $ok = $this->app->mailer()->send($site->get('contact_email'), $site->text('site_name', $lang) . ': ' . $form['name'],
                "{$form['name']} <{$form['email']}>" . ($form['phone'] !== '' ? "\n{$form['phone']}" : '') . "\n\n{$form['message']}\n\n-- \n" . $this->app->absolute($path), $form['email']);
            $db->run('UPDATE messages SET mailed = ? WHERE id = ?', [(int) $ok, $id]);
        }
        return $done;
    }
}
