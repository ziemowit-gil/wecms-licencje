<?php

namespace App\Hub\Tickets;

/**
 * Prosty parser wiadomości RFC 822 / MIME: nagłówki (z dekodowaniem =?…?=), treść tekstowa (text/plain,
 * a gdy brak — text/html bez znaczników), załączniki. Bez rozszerzeń PHP poza mbstring/iconv.
 */
final class MimeMessage
{
    /** @var array<string, list<string>> nagłówki (małe litery) => surowe wartości */
    public array $headers = [];

    public string $text = '';

    public string $html = '';

    /** @var list<array{filename: string, mime: string, content: string}> */
    public array $attachments = [];

    public static function parse(string $raw): self
    {
        $m = new self;
        [$headers, $body] = self::split($raw);
        $m->headers = $headers;
        $m->walk($headers, $body);
        if (trim($m->text) === '' && $m->html !== '') {
            $m->text = self::htmlToText($m->html);
        }
        $m->text = trim(str_replace("\r\n", "\n", $m->text), "\n");

        return $m;
    }

    public function header(string $name): ?string
    {
        $v = $this->headers[strtolower($name)][0] ?? null;

        return $v === null ? null : self::decodeHeader($v);
    }

    public function subject(): string
    {
        return trim(preg_replace('/\s+/u', ' ', (string) $this->header('subject')));
    }

    /** @return array{email: string, name: ?string} */
    public function from(): array
    {
        $list = self::addresses((string) ($this->header('reply-to') ?: $this->header('from')));
        $from = self::addresses((string) $this->header('from'));

        // Odpowiadamy na Reply-To, ale nazwę bierzemy z From.
        return ['email' => $list[0]['email'] ?? ($from[0]['email'] ?? ''), 'name' => $from[0]['name'] ?? null];
    }

    public function messageId(): ?string
    {
        return self::ids((string) $this->header('message-id'))[0] ?? null;
    }

    /** @return list<string> identyfikatory z In-Reply-To i References (bez nawiasów <>) */
    public function referenceIds(): array
    {
        return array_values(array_unique(array_merge(self::ids((string) $this->header('in-reply-to')), self::ids((string) $this->header('references')))));
    }

    /** Wiadomość automatyczna (autoresponder, odbicie, lista): bez potwierdzenia, by nie zapętlić poczty. */
    public function isAutomated(): bool
    {
        $auto = strtolower((string) $this->header('auto-submitted'));
        $precedence = strtolower((string) $this->header('precedence'));
        $from = strtolower($this->from()['email']);

        return ($auto !== '' && $auto !== 'no')
            || in_array($precedence, ['bulk', 'junk', 'list', 'auto_reply'], true)
            || $this->header('x-autoreply') !== null || $this->header('x-autorespond') !== null
            || $this->header('list-id') !== null
            || preg_match('/^(mailer-daemon|postmaster|no-?reply|do-?not-?reply|bounce)/', $from) === 1;
    }

    /** @return list<array{email: string, name: ?string}> */
    public static function addresses(string $value): array
    {
        $out = [];
        // Przecinki w cudzysłowach nie dzielą adresów.
        foreach (preg_split('/,(?=(?:[^"]*"[^"]*")*[^"]*$)/', $value) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (preg_match('/^(.*)<([^>]+)>\s*$/s', $part, $mm)) {
                $name = trim(trim($mm[1]), '"\' ');
                $email = trim($mm[2]);
            } else {
                $name = null;
                $email = trim($part, '<> ');
            }
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $out[] = ['email' => strtolower($email), 'name' => $name !== '' ? $name : null];
            }
        }

        return $out;
    }

    /** @return list<string> */
    private static function ids(string $value): array
    {
        preg_match_all('/<([^<>\s]+)>/', $value, $mm);
        $ids = $mm[1];
        if (! $ids && trim($value) !== '' && ! str_contains($value, ' ')) {
            $ids = [trim($value)];
        }

        return array_map(fn ($id) => substr($id, 0, 250), $ids);
    }

    public static function decodeHeader(string $value): string
    {
        if (str_contains($value, '=?')) {
            // Sąsiednie słowa zakodowane rozdziela tylko odstęp, który znika.
            $value = preg_replace('/(=\?[^?]+\?[bBqQ]\?[^?]*\?=)\s+(?==\?)/', '$1', $value);
            $decoded = @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
            if ($decoded === false || $decoded === '') {
                $decoded = mb_decode_mimeheader($value);
            }
            $value = $decoded;
        }

        return self::toUtf8($value, null);
    }

    /** @return array{0: array<string, list<string>>, 1: string} */
    private static function split(string $raw): array
    {
        $raw = ltrim($raw, "\r\n");
        $pos = preg_match('/\r?\n\r?\n/', $raw, $mm, PREG_OFFSET_CAPTURE) ? $mm[0][1] : strlen($raw);
        $head = substr($raw, 0, $pos);
        $body = (string) substr($raw, $pos + (isset($mm[0]) ? strlen($mm[0][0]) : 0));
        $head = preg_replace('/\r?\n[ \t]+/', ' ', $head);
        $headers = [];
        foreach (preg_split('/\r?\n/', $head) as $line) {
            if (str_contains($line, ':')) {
                [$k, $v] = explode(':', $line, 2);
                $headers[strtolower(trim($k))][] = trim($v);
            }
        }

        return [$headers, $body];
    }

    /** @return array{0: string, 1: array<string, string>} wartość główna (małe litery) i parametry */
    private static function params(?string $value): array
    {
        $parts = preg_split('/;(?=(?:[^"]*"[^"]*")*[^"]*$)/', (string) $value);
        $main = strtolower(trim(array_shift($parts)));
        $params = [];
        $continued = [];
        foreach ($parts as $p) {
            if (! str_contains($p, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $p, 2);
            $k = strtolower(trim($k));
            $v = trim(trim($v), '"');
            // RFC 2231: name*0*=…, filename*=UTF-8''…
            if (preg_match('/^([a-z-]+)\*(\d+)?\*?$/', $k, $km)) {
                $continued[$km[1]][(int) ($km[2] ?? 0)] = [$v, str_ends_with($k, '*')];

                continue;
            }
            $params[$k] = $v;
        }
        foreach ($continued as $k => $chunks) {
            ksort($chunks);
            $value = '';
            $charset = 'UTF-8';
            foreach ($chunks as $i => [$chunk, $encoded]) {
                if ($encoded && $i === array_key_first($chunks) && preg_match("/^([^']*)'[^']*'(.*)$/", $chunk, $cm)) {
                    $charset = $cm[1] ?: 'UTF-8';
                    $chunk = $cm[2];
                }
                $value .= $encoded ? rawurldecode($chunk) : $chunk;
            }
            $params[$k] = self::toUtf8($value, $charset);
        }

        return [$main, $params];
    }

    private function walk(array $headers, string $body, int $depth = 0): void
    {
        [$type, $params] = self::params($headers['content-type'][0] ?? 'text/plain');
        $type = $type ?: 'text/plain';

        if (str_starts_with($type, 'multipart/') && ! empty($params['boundary']) && $depth < 10) {
            $boundary = preg_quote($params['boundary'], '/');
            $chunks = preg_split('/\r?\n?--'.$boundary.'(?:--)?[ \t]*(?:\r?\n|$)/', "\n".$body);
            array_shift($chunks); // preambuła
            foreach ($chunks as $chunk) {
                if (trim($chunk) === '') {
                    continue;
                }
                [$h, $b] = self::split($chunk);
                $this->walk($h, $b, $depth + 1);
            }

            return;
        }

        if ($type === 'message/rfc822' && $depth < 10) {
            $inner = self::parse($body);
            $this->attachments[] = ['filename' => (trim($inner->subject()) ?: 'wiadomosc').'.eml', 'mime' => 'message/rfc822', 'content' => $body];

            return;
        }

        [$disposition, $dParams] = self::params($headers['content-disposition'][0] ?? '');
        $filename = $dParams['filename'] ?? $params['name'] ?? null;
        $filename = $filename !== null ? self::decodeHeader($filename) : null;
        $content = self::decodeBody($body, strtolower(trim($headers['content-transfer-encoding'][0] ?? '')));

        $isText = in_array($type, ['text/plain', 'text/html'], true);
        if ($isText && $disposition !== 'attachment' && $filename === null) {
            $content = self::toUtf8($content, $params['charset'] ?? null);
            if ($type === 'text/plain' && $this->text === '') {
                $this->text = $content;
            } elseif ($type === 'text/html' && $this->html === '') {
                $this->html = $content;
            }

            return;
        }

        if ($filename !== null || $disposition === 'attachment') {
            $this->attachments[] = ['filename' => $filename ?: 'zalacznik', 'mime' => $type, 'content' => $content];
        }
    }

    private static function decodeBody(string $body, string $encoding): string
    {
        return match ($encoding) {
            'base64' => (string) base64_decode(preg_replace('/[^A-Za-z0-9+\/=]/', '', $body)),
            'quoted-printable' => quoted_printable_decode($body),
            default => $body,
        };
    }

    public static function toUtf8(string $value, ?string $charset): string
    {
        $charset = strtoupper(trim((string) $charset));
        if ($charset !== '' && ! in_array($charset, ['UTF-8', 'UTF8', 'US-ASCII', 'ASCII'], true)) {
            $converted = @mb_convert_encoding($value, 'UTF-8', $charset === 'WINDOWS-1250' ? 'Windows-1250' : $charset);
            if (is_string($converted)) {
                return $converted;
            }
        }
        if (! mb_check_encoding($value, 'UTF-8')) {
            return (string) mb_convert_encoding($value, 'UTF-8', 'ISO-8859-2');
        }

        return $value;
    }

    public static function htmlToText(string $html): string
    {
        $html = preg_replace('#<(style|script|head)\b[^>]*>.*?</\1>#is', '', $html);
        $html = preg_replace_callback('#<a\b[^>]*\bhref\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a>#is', function ($m) {
            $label = trim(strip_tags($m[3]));
            $href = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $plain = preg_replace('#^mailto:#i', '', $href);

            return $label === '' || $label === $plain || ! preg_match('#^(https?://|mailto:|\{[a-z_]+\}$)#i', $href) ? ($label !== '' ? $label : $plain) : $label.' ('.$plain.')';
        }, $html);
        $html = preg_replace('#<blockquote\b[^>]*>#i', "\n> ", $html);
        $html = preg_replace('#<br\s*/?>#i', "\n", $html);
        $html = preg_replace('#</(p|div|li|tr|h[1-6]|blockquote|table)>#i', "\n", $html);
        $html = preg_replace('#<li\b[^>]*>#i', '- ', $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t\x{00A0}]+/u", ' ', $text);
        $text = preg_replace("/ *\n */", "\n", $text);

        return trim(preg_replace("/\n{3,}/", "\n\n", $text));
    }
}
