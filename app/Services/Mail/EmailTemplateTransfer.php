<?php

namespace App\Services\Mail;

use App\Models\EmailTemplate;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Import / export of e-mail templates.
 *
 * Default format: pre-inlined JSON. One template or many, each with key, subject, preheader and HTML body per
 * language. The HTML is already inline-styled, so importing is a native json_decode plus a quick sanitise per body
 * (no CSS work): a full set imports in milliseconds. HTML that still has <style> or classes is compiled once.
 *
 * {"format":"shebafile-email-templates","version":1,"templates":[
 *   {"key":"order_delivery","active":true,"subject":{"bn":"…","en":"…"},"preheader":{"bn":"…","en":"…"},"html":{"bn":"…","en":"…"}}
 * ]}
 */
class EmailTemplateTransfer
{
    public const FORMAT = 'shebafile-email-templates';

    /** @return array{created: int, updated: int, skipped: list<string>} */
    public function importJson(string $json): array
    {
        $data = json_decode(trim($json, "\xEF\xBB\xBF \n\r\t"), true, 64, JSON_BIGINT_AS_STRING);
        if (! is_array($data)) {
            throw new InvalidArgumentException(__('This is not valid JSON: :error', ['error' => json_last_error_msg()]));
        }
        $items = match (true) {
            isset($data['templates']) && is_array($data['templates']) => $data['templates'],
            isset($data['key']) => [$data],
            array_is_list($data) => $data,
            default => [],
        };

        $result = ['created' => 0, 'updated' => 0, 'skipped' => []];
        DB::transaction(function () use ($items, &$result) {
            foreach ($items as $i => $item) {
                $key = is_array($item) ? (string) ($item['key'] ?? '') : '';
                if (! isset(EmailTemplates::KEYS[$key])) {
                    $result['skipped'][] = $key !== '' ? $key : '#'.($i + 1);

                    continue;
                }
                $created = $this->save($key, $item);
                $result[$created ? 'created' : 'updated']++;
            }
        });
        Cache::forget(EmailTemplate::CACHE_KEY);

        return $result;
    }

    /**
     * One HTML body (uploaded .html file or pasted) for one e-mail. $locale 'both' uses it for Bangla and English.
     */
    public function importHtml(string $key, string $html, string $locale = 'both', array $subject = [], array $preheader = []): EmailTemplate
    {
        if (! isset(EmailTemplates::KEYS[$key])) {
            throw new InvalidArgumentException(__('Unknown e-mail: :key', ['key' => $key]));
        }
        $locales = $locale === 'both' ? ['bn', 'en'] : [$locale];
        $template = EmailTemplate::query()->firstOrNew(['key' => $key]);
        $bodies = (array) $template->html;
        foreach ($locales as $l) {
            $bodies[$l] = $html;
        }
        $template->fill([
            'html_mode' => true,
            'is_active' => true,
            'html' => $bodies,
            'subject' => array_filter($subject + (array) $template->subject),
            'preheader' => array_filter($preheader + (array) $template->preheader),
        ])->save();

        return $template;
    }

    /** Pre-inlined JSON of the given templates (all when null), ready to import here or on another site. */
    public function export(?Collection $templates = null): string
    {
        $templates ??= EmailTemplate::query()->orderBy('key')->get();

        return json_encode([
            'format' => self::FORMAT,
            'version' => 1,
            'exported_at' => now()->toIso8601String(),
            'templates' => $templates->map(fn (EmailTemplate $t) => $t->toExport())->values()->all(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Sample file: the branded order e-mails as pre-inlined JSON, to edit and import back. */
    public function sample(): string
    {
        $templates = collect(EmailTemplateSamples::all())->map(fn (array $t, string $key) => [
            'key' => $key,
            'active' => true,
            'style' => $t['style'] ?? null,
            'align' => $t['align'] ?? null,
            'theme' => $t['theme'] ?? null,
            'html_mode' => true,
            'subject' => $t['subject'],
            'preheader' => $t['preheader'],
            'html' => array_map(fn ($html) => EmailHtml::compile($html), $t['html']),
        ])->values()->all();

        return json_encode([
            'format' => self::FORMAT,
            'version' => 1,
            'placeholders' => EmailTemplates::GLOBALS,
            'classes' => array_keys(EmailHtml::CLASSES),
            'styles' => array_keys(BrandedMail::STYLES),
            'templates' => $templates,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Returns true when the template was new. */
    protected function save(string $key, array $item): bool
    {
        $lang = function ($value): ?array {
            if (is_string($value)) {
                return trim($value) === '' ? null : ['bn' => $value, 'en' => $value];
            }
            if (! is_array($value)) {
                return null;
            }
            $value = array_filter(array_intersect_key($value, ['bn' => 1, 'en' => 1]), fn ($v) => is_string($v) && trim($v) !== '');

            return $value ?: null;
        };

        $template = EmailTemplate::query()->firstOrNew(['key' => $key]);
        $isNew = ! $template->exists;
        $html = $lang($item['html'] ?? $item['body'] ?? null);
        $fields = [
            'style' => isset(BrandedMail::STYLES[$item['style'] ?? '']) ? $item['style'] : null,
            'align' => isset(BrandedMail::ALIGNS[$item['align'] ?? '']) ? $item['align'] : null,
            'theme' => isset(BrandedMail::THEMES[$item['theme'] ?? '']) ? $item['theme'] : null,
            'is_active' => (bool) ($item['active'] ?? $item['is_active'] ?? true),
            'html_mode' => (bool) ($item['html_mode'] ?? ($html !== null)),
        ];
        foreach (['subject', 'preheader', 'greeting', 'intro', 'outro'] as $field) {
            if (array_key_exists($field, $item)) {
                $fields[$field] = $lang($item[$field]);
            }
        }
        if ($html !== null) {
            $fields['html'] = $html;
        }
        $template->fill($fields)->save();

        return $isNew;
    }
}
