<?php

namespace App\Services\Mail;

use DOMDocument;
use DOMElement;
use DOMXPath;
use TijsVerkoyen\CssToInlineStyles\Css\Processor;
use TijsVerkoyen\CssToInlineStyles\CssToInlineStyles;

/**
 * Staff-written e-mail HTML, made ready for inboxes once, when it is saved or imported:
 * reusable classes and <style> rules become inline styles, anything that could run script is removed,
 * and the result is minified. Sending only swaps {placeholders} in the stored string (no CSS or DOM work).
 */
class EmailHtml
{
    /** Gmail clips messages over ~102 KB; warn well before that. */
    public const WARN_BYTES = 90 * 1024;

    /** Brand palette used by every e-mail. */
    public const COLORS = [
        'purple' => '#771095',
        'indigo' => '#1B1356',
        'violet' => '#402B99',
        'lavender' => '#EFE3F6',
        'soft' => '#F6F3FB',
        'line' => '#E4DCEF',
        'muted' => '#5E5679',
        'success' => '#13804A',
        'alert' => '#D3263F',
    ];

    /**
     * Reusable classes staff can put on any element. They are inlined on save, so they work in every inbox.
     * Buttons: sf-btn (main action), sf-btn-secondary, sf-btn-drive (Google Drive), sf-btn-success, sf-btn-alert.
     * Blocks: sf-box, sf-creds (login details), sf-note, sf-alert, sf-success, sf-divider.
     * Text: sf-h1, sf-h2, sf-label, sf-muted, sf-small, sf-code, sf-link.
     */
    public const CLASSES = [
        'sf-btn' => 'display:inline-block;background:#771095;color:#FFFFFF;text-decoration:none;font-weight:600;font-size:15px;line-height:20px;padding:12px 22px;border-radius:4px;border:1px solid #771095',
        'sf-btn-secondary' => 'display:inline-block;background:#FFFFFF;color:#1B1356;text-decoration:none;font-weight:600;font-size:15px;line-height:20px;padding:11px 20px;border-radius:4px;border:1px solid #CDBFE0',
        'sf-btn-drive' => 'display:inline-block;background:#241A66;color:#FFFFFF;text-decoration:none;font-weight:600;font-size:14px;line-height:18px;padding:10px 16px;border-radius:4px;border:1px solid #241A66',
        'sf-btn-success' => 'display:inline-block;background:#13804A;color:#FFFFFF;text-decoration:none;font-weight:600;font-size:15px;line-height:20px;padding:12px 22px;border-radius:4px;border:1px solid #13804A',
        'sf-btn-alert' => 'display:inline-block;background:#D3263F;color:#FFFFFF;text-decoration:none;font-weight:600;font-size:15px;line-height:20px;padding:12px 22px;border-radius:4px;border:1px solid #D3263F',
        'sf-box' => 'background:#F6F3FB;border:1px solid #E4DCEF;border-radius:4px;padding:16px 18px;margin:0 0 18px',
        'sf-creds' => 'background:#FFFFFF;border:1px solid #E4DCEF;border-left:3px solid #771095;border-radius:4px;padding:14px 16px;margin:0 0 18px',
        'sf-note' => 'background:#F6F3FB;border-radius:4px;padding:12px 14px;margin:0 0 18px;font-size:13px;line-height:20px;color:#5E5679',
        'sf-alert' => 'background:#FDF0F2;border:1px solid #F3C4CC;border-left:3px solid #D3263F;border-radius:4px;padding:14px 16px;margin:0 0 18px;color:#1B1356',
        'sf-success' => 'background:#EEF8F2;border:1px solid #BFE3CD;border-left:3px solid #13804A;border-radius:4px;padding:14px 16px;margin:0 0 18px;color:#1B1356',
        'sf-divider' => 'border:0;border-top:1px solid #E4DCEF;margin:22px 0;height:0',
        'sf-h1' => 'margin:0 0 12px;font-size:22px;line-height:30px;font-weight:700;color:#1B1356',
        'sf-h2' => 'margin:0 0 10px;font-size:16px;line-height:24px;font-weight:700;color:#1B1356',
        'sf-label' => 'margin:0 0 8px;font-size:12px;line-height:16px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#771095',
        'sf-muted' => 'color:#5E5679',
        'sf-small' => 'font-size:13px;line-height:20px',
        'sf-code' => 'font-family:Consolas,Menlo,monospace;font-size:14px;background:#F6F3FB;border:1px solid #E4DCEF;border-radius:3px;padding:2px 6px;color:#1B1356',
        'sf-link' => 'color:#771095;text-decoration:underline',
    ];

    /** Elements removed with everything inside them. */
    protected const DROP_TAGS = ['script', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'base', 'link', 'form', 'input', 'button', 'select', 'textarea', 'noscript', 'svg', 'math', 'portal'];

    protected const URL_ATTRIBUTES = ['href', 'src', 'action', 'background', 'poster', 'lowsrc', 'dynsrc', 'xlink:href', 'formaction'];

    /** Plain tags get the brand typography too, so simple HTML looks right without classes. */
    public const BASE = 'p{margin:0 0 14px;font-size:15px;line-height:24px;color:#1B1356}'
        .'h1{margin:0 0 12px;font-size:22px;line-height:30px;color:#1B1356}h2{margin:0 0 10px;font-size:17px;line-height:25px;color:#1B1356}'
        .'a{color:#771095}td{font-size:15px;line-height:22px}';

    public static function css(): string
    {
        return self::BASE."\n".collect(self::CLASSES)->map(fn ($rules, $class) => '.'.$class.'{'.$rules.'}')->join("\n");
    }

    /** Pre-inlined HTML (no <style>, no classes) is only sanitised: the fast path for JSON imports. */
    public static function prepare(?string $html): string
    {
        return preg_match('/<style\b|\sclass\s*=/i', (string) $html) ? self::compile($html) : self::sanitize($html);
    }

    /** Inline the reusable classes and the template's own <style> rules, sanitise and minify. */
    public static function compile(?string $html): string
    {
        $html = trim((string) $html);
        if ($html === '') {
            return '';
        }
        [$html, $tokens] = self::protect($html);

        $css = self::css();
        if (preg_match_all('#<style\b[^>]*>(.*?)</style>#is', $html, $m)) {
            $css .= "\n".implode("\n", $m[1]);
            $html = preg_replace('#<style\b[^>]*>.*?</style>#is', '', $html);
        }

        [$doc, $full] = self::load($html);
        $rules = (new Processor)->getRules($css);
        (new class extends CssToInlineStyles
        {
            public function apply(DOMDocument $doc, array $rules): void
            {
                $this->inline($doc, $rules);
            }
        })->apply($doc, $rules);
        self::clean($doc, dropClasses: true);

        return self::restore(self::minify(self::save($doc, $full)), $tokens);
    }

    /** Remove script and unsafe attributes from HTML that is already inlined (fast path for pre-inlined imports). */
    public static function sanitize(?string $html): string
    {
        $html = trim((string) $html);
        if ($html === '') {
            return '';
        }
        [$html, $tokens] = self::protect($html);
        $html = preg_replace('#<style\b[^>]*>.*?</style>#is', '', $html);
        [$doc, $full] = self::load($html);
        self::clean($doc, dropClasses: false);

        return self::restore(self::minify(self::save($doc, $full)), $tokens);
    }

    /** A full document (own <html>/<body>) is sent as it is; a fragment goes inside the branded layout. */
    public static function isDocument(string $html): bool
    {
        return (bool) preg_match('/<(html|body)\b/i', $html);
    }

    /**
     * Fill placeholders: $text values are escaped, $html values (product list, buttons …) are inserted as they are.
     * Unknown placeholders are left out so a typo never shows "{oder_number}" to a customer.
     */
    public static function fill(string $html, array $text, array $blocks = []): string
    {
        $map = [];
        foreach ($text as $key => $value) {
            $map['{'.$key.'}'] = e((string) $value);
        }
        foreach ($blocks as $key => $value) {
            $map['{'.$key.'}'] = (string) $value;
        }

        return preg_replace('/\{[a-z][a-z0-9_]{1,40}\}/', '', strtr($html, $map));
    }

    public static function bytes(?string $html): int
    {
        return strlen((string) $html);
    }

    public static function humanSize(int $bytes): string
    {
        return $bytes < 1024 ? $bytes.' B' : number_format($bytes / 1024, 1).' KB';
    }

    /** {placeholders} become plain tokens so the HTML parser never URL-encodes them inside href/src. */
    protected static function protect(string $html): array
    {
        $tokens = [];
        $html = preg_replace_callback('/\{([a-z][a-z0-9_]{1,40})\}/', function ($m) use (&$tokens) {
            $token = 'sfvar'.count($tokens).'x'.substr(md5($m[1]), 0, 6);
            $tokens[$token] = $m[0];

            return $token;
        }, $html);

        return [$html, $tokens];
    }

    protected static function restore(string $html, array $tokens): string
    {
        return $tokens ? strtr($html, $tokens) : $html;
    }

    /** @return array{0: DOMDocument, 1: bool} */
    protected static function load(string $html): array
    {
        $full = self::isDocument($html);
        $doc = new DOMDocument('1.0', 'UTF-8');
        $source = $full
            ? $html
            : '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body><div id="sf-root">'.$html.'</div></body></html>';
        $previous = libxml_use_internal_errors(true);
        // The XML hint makes libxml read the text as UTF-8 (Bangla stays Bangla instead of mojibake).
        $doc->loadHTML('<?xml encoding="UTF-8">'.$source, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        foreach (iterator_to_array($doc->childNodes) as $node) {
            if ($node->nodeType === XML_PI_NODE) {
                $doc->removeChild($node);
            }
        }
        $doc->encoding = 'UTF-8';

        return [$doc, $full];
    }

    protected static function save(DOMDocument $doc, bool $full): string
    {
        if ($full) {
            $html = (string) $doc->saveHTML();
        } else {
            $root = $doc->getElementById('sf-root') ?? (new DOMXPath($doc))->query('//body')->item(0);
            $html = '';
            foreach ($root?->childNodes ?? [] as $child) {
                $html .= $doc->saveHTML($child);
            }
        }

        // libxml writes non-ASCII as numeric entities; turn them back into UTF-8 (a third of the size for Bangla).
        return mb_decode_numericentity($html, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8');
    }

    protected static function clean(DOMDocument $doc, bool $dropClasses): void
    {
        $xpath = new DOMXPath($doc);
        foreach (self::DROP_TAGS as $tag) {
            foreach (iterator_to_array($doc->getElementsByTagName($tag)) as $node) {
                $node->parentNode?->removeChild($node);
            }
        }
        foreach (iterator_to_array($xpath->query('//meta[@http-equiv]')) as $node) {
            $node->parentNode?->removeChild($node);
        }
        foreach (iterator_to_array($xpath->query('//comment()')) as $node) {
            // Outlook conditional comments are kept; other comments only add bytes.
            if (! str_starts_with(trim($node->nodeValue), '[if')) {
                $node->parentNode?->removeChild($node);
            }
        }
        /** @var DOMElement $element */
        foreach ($xpath->query('//*[@*]') as $element) {
            foreach (iterator_to_array($element->attributes) as $attribute) {
                $name = strtolower($attribute->nodeName);
                $value = trim(html_entity_decode((string) $attribute->nodeValue, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $compact = strtolower(preg_replace('/[\s\x00-\x1F]+/', '', $value));
                $unsafe = str_starts_with($name, 'on')
                    || in_array($name, ['srcdoc', 'formaction'], true)
                    || ($dropClasses && $name === 'class')
                    || (in_array($name, self::URL_ATTRIBUTES, true) && preg_match('/^(javascript|vbscript|data:(?!image\/(png|jpe?g|gif|webp);))/', $compact))
                    || ($name === 'style' && preg_match('/expression\(|javascript:|behavior:|-moz-binding/i', $value));
                if ($unsafe) {
                    $element->removeAttribute($attribute->nodeName);
                }
            }
        }
    }

    protected static function minify(string $html): string
    {
        // Whitespace between tags and runs of spaces/newlines are dropped; text inside <pre> is rare in e-mail.
        $html = preg_replace('/>\s+</', '> <', $html);
        $html = preg_replace('/[ \t\r\n]{2,}/', ' ', $html);
        $html = preg_replace_callback('/\sstyle="([^"]*)"/', fn ($m) => ' style="'.rtrim(preg_replace(['/\s*;\s*/', '/\s*:\s+/'], [';', ':'], trim($m[1])), ';').'"', $html);

        return trim(str_replace(['> <tr', '> <td', '> </td', '> </tr', '> <table', '> </table', '> <tbody', '> </tbody'], ['><tr', '><td', '></td', '></tr', '><table', '></table', '><tbody', '></tbody'], $html));
    }

    /** Text part for the same e-mail (multipart/alternative keeps spam scores down). */
    public static function toText(string $html): string
    {
        $html = preg_replace('#<(head|style|title)\b[^>]*>.*?</\1>#is', '', $html);
        $html = preg_replace_callback('#<a\b[^>]*href="([^"]+)"[^>]*>(.*?)</a>#is', fn ($m) => trim(strip_tags($m[2])).' ('.html_entity_decode($m[1]).')', $html);
        $html = preg_replace('#<(br|/p|/tr|/h[1-6]|/div|/li)\b[^>]*>#i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t]+/", ' ', $text);
        $text = preg_replace("/\n\s*\n\s*(\n\s*)+/", "\n\n", $text);

        return trim(implode("\n", array_map('trim', explode("\n", $text))));
    }
}
