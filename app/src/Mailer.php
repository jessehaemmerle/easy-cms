<?php
declare(strict_types=1);

namespace EasyCms;

final class Mailer
{
    public function __construct(private App $app)
    {
    }

    public function send(string $to, string $subject, string $text, string $replyTo = ''): bool
    {
        $line = static fn(string $s) => trim((string) preg_replace('/[\x00-\x1f\x7f]+/', ' ', $s));
        $to = Util::email($to);
        if ($to === null) {
            return false;
        }
        $domain = preg_replace('/^www\./', '', (string) parse_url($this->app->settings()->baseUrl(), PHP_URL_HOST)) ?: 'localhost';
        // Viele Webhosts nehmen nur Absender der eigenen Domain an.
        $own = (string) $this->app->settings()->get('contact_email');
        $from = str_ends_with(strtolower($own), "@$domain") ? $own : "noreply@$domain";
        $headers = ['From' => $from, 'MIME-Version' => '1.0', 'Content-Type' => 'text/plain; charset=UTF-8', 'Content-Transfer-Encoding' => 'base64'];
        if ($replyTo !== '' && ($r = Util::email($replyTo)) !== null) {
            $headers['Reply-To'] = $r;
        }
        $subject = $line($subject);
        if ($this->app->config('mailer') === 'log') {
            $head = "To: $to\nSubject: $subject\n";
            foreach ($headers as $k => $v) {
                $head .= "$k: $v\n";
            }
            return (bool) file_put_contents($this->app->dataDir . '/mail.log', "$head\n" . preg_replace('/^/m', '> ', $text) . "\n\n", FILE_APPEND);
        }
        return function_exists('mail') && @mail($to, mb_encode_mimeheader($subject, 'UTF-8', 'B'), chunk_split(base64_encode($text)), $headers);
    }
}
