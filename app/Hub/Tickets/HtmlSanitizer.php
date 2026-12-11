<?php

namespace App\Hub\Tickets;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Oczyszcza HTML z edytora i z przychodzących maili: lista dozwolonych znaczników, bez skryptów,
 * stylów, atrybutów on*, obrazków (zdalne obrazki śledzą odczyt) i linków innych niż http(s)/mailto.
 */
final class HtmlSanitizer
{
    private const ALLOWED = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li', 'a', 'blockquote', 'h1', 'h2', 'h3', 'h4',
        'h5', 'h6', 'pre', 'code', 'hr', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'caption', 'div', 'span', 'sub', 'sup'];

    /** Usuwane razem z zawartością. */
    private const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'option',
        'head', 'title', 'meta', 'link', 'svg', 'math', 'template', 'noscript', 'audio', 'video', 'canvas', 'frame', 'frameset', 'applet', 'base'];

    public static function clean(string $html): string
    {
        return self::split($html, false)[0];
    }

    /**
     * Oczyszczony HTML i — gdy $extractQuote — osobno cytat poprzedniej wiadomości (Gmail, Outlook, Thunderbird, Apple Mail).
     *
     * @return array{0: string, 1: ?string}
     */
    public static function split(string $html, bool $extractQuote = true): array
    {
        if (trim($html) === '') {
            return ['', null];
        }
        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>', LIBXML_NONET | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $body = $doc->getElementsByTagName('body')->item(0);
        if (! $body) {
            return ['', null];
        }

        $quote = null;
        if ($extractQuote) {
            $marker = (new DOMXPath($doc))->query('//body//*[contains(concat(" ", normalize-space(@class), " "), " gmail_quote ")'
                .' or contains(@class, "moz-cite-prefix") or @type="cite" or @id="divRplyFwdMsg" or @id="appendonsend"'
                .' or contains(@class, "yahoo_quoted") or @name="quote" or @class="helpdesk-quote"][1]')->item(0);
            if ($marker) {
                $moved = [$marker];
                for ($cur = $marker; $cur && ! $cur->isSameNode($body); $cur = $cur->parentNode) {
                    for ($sib = $cur->nextSibling; $sib; $sib = $sib->nextSibling) {
                        $moved[] = $sib;
                    }
                }
                $wrap = $doc->createElement('div');
                foreach ($moved as $node) {
                    $wrap->appendChild($node);
                }
                self::walk($wrap);
                $quote = self::inner($wrap);
                $quote = trim(strip_tags($quote)) === '' ? null : $quote;
            }
        }

        self::walk($body);
        $main = self::inner($body);

        return [trim(strip_tags($main, '<hr>')) === '' && $quote !== null ? '' : $main, $quote];
    }

    /** Do zapisu maila przychodzącego: oczyszczony HTML z cytatem w znaczniku helpdesk-quote (zwijany w wątku). */
    public static function forStorage(string $html): string
    {
        [$main, $quote] = self::split($html, true);

        return $main.($quote !== null ? '<div class="helpdesk-quote">'.$quote.'</div>' : '');
    }

    /** Zwykły tekst z pola bez edytora (np. przeglądarka bez JS) → akapity HTML. */
    public static function fromPlainText(string $text): string
    {
        $paragraphs = preg_split('/\R{2,}/', trim(str_replace("\r\n", "\n", $text)));

        return implode('', array_map(fn ($p) => '<p>'.nl2br(e($p), false).'</p>', array_filter($paragraphs, fn ($p) => trim($p) !== '')));
    }

    /** Pole z edytora: HTML albo zwykły tekst → oczyszczony HTML. */
    public static function fromEditor(string $input): string
    {
        return $input === strip_tags($input) ? self::fromPlainText($input) : self::clean($input);
    }

    private static function walk(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE || $child->nodeType === XML_CDATA_SECTION_NODE) {
                $node->removeChild($child);

                continue;
            }
            if (! $child instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if (in_array($tag, self::DROP, true)) {
                $node->removeChild($child);

                continue;
            }
            if ($tag === 'img') {
                $alt = trim((string) $child->getAttribute('alt'));
                $node->replaceChild($child->ownerDocument->createTextNode($alt !== '' ? "[obrazek: {$alt}]" : ''), $child);

                continue;
            }
            self::walk($child);
            if (! in_array($tag, self::ALLOWED, true)) {
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);

                continue;
            }
            self::attributes($child, $tag);
        }
    }

    private static function attributes(DOMElement $el, string $tag): void
    {
        $keep = [];
        if ($tag === 'a') {
            $href = trim(html_entity_decode((string) $el->getAttribute('href'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ((preg_match('#^(https?://|mailto:)#i', $href) || preg_match('/^\{[a-z_]+\}$/', $href)) && ! preg_match('/[\x00-\x1F\s]/', $href)) {
                $keep = ['href' => $href, 'rel' => 'noopener noreferrer nofollow'];
            }
        } elseif (in_array($tag, ['td', 'th'], true)) {
            foreach (['colspan', 'rowspan'] as $a) {
                if (ctype_digit((string) $el->getAttribute($a)) && (int) $el->getAttribute($a) > 1) {
                    $keep[$a] = (string) min(50, (int) $el->getAttribute($a));
                }
            }
        } elseif ($tag === 'ol' && ctype_digit((string) $el->getAttribute('start'))) {
            $keep['start'] = $el->getAttribute('start');
        } elseif ($tag === 'div' && $el->getAttribute('class') === 'helpdesk-quote') {
            $keep['class'] = 'helpdesk-quote';
        }
        foreach (iterator_to_array($el->attributes) as $attr) {
            $el->removeAttribute($attr->nodeName);
        }
        foreach ($keep as $k => $v) {
            $el->setAttribute($k, $v);
        }
    }

    private static function inner(DOMNode $node): string
    {
        $html = '';
        foreach ($node->childNodes as $child) {
            $html .= $node->ownerDocument->saveHTML($child);
        }

        // libxml koduje „{pole}” w href jako %7Bpole%7D; pola szablonu maila muszą zostać czytelne.
        return trim(preg_replace('/href="%7B([a-z_]+)%7D"/', 'href="{$1}"', $html));
    }
}
