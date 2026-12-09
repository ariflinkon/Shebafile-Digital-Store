<?php

namespace App\Services\Checkout;

use Illuminate\Support\Str;

/**
 * Which fields the checkout form shows (Admin → Settings → Checkout). Name and e-mail are always asked:
 * the files are sent to the e-mail. Phone, district and note can be required, optional or hidden, and staff
 * can add their own questions; answers are saved on the order (meta.fields).
 */
class CheckoutFields
{
    public const MODES = ['required', 'optional', 'hidden'];

    public static function mode(string $field): string
    {
        $default = match ($field) {
            'phone' => setting('checkout.require_phone', true) ? 'required' : 'optional',
            default => 'optional',
        };
        $mode = setting('checkout.field_'.$field) ?: $default;

        return in_array($mode, self::MODES, true) ? $mode : $default;
    }

    /**
     * Everything the checkout view needs, in order:
     * [['name' => 'phone', 'label' => '…', 'type' => 'tel', 'required' => true, 'options' => [], 'custom' => false], …]
     */
    public static function all(?string $locale = null): array
    {
        $fields = [];
        foreach (['phone' => 'tel', 'district' => 'text', 'note' => 'textarea'] as $name => $type) {
            $mode = static::mode($name);
            if ($mode !== 'hidden') {
                $fields[] = ['name' => $name, 'label' => __('checkout.fields.'.$name, [], $locale), 'type' => $type, 'required' => $mode === 'required', 'options' => [], 'custom' => false];
            }
        }

        foreach (static::custom() as $field) {
            $fields[] = [
                'name' => 'fields['.$field['key'].']',
                'label' => t($field['label'] ?? $field['key'], $locale),
                'type' => $field['type'],
                'required' => (bool) ($field['required'] ?? false),
                'options' => $field['options'],
                'custom' => true,
            ];
        }

        return $fields;
    }

    /** @return list<array{key: string, label: mixed, type: string, required: bool, options: list<string>}> */
    public static function custom(): array
    {
        return collect((array) setting('checkout.custom_fields', []))
            ->filter(fn ($f) => is_array($f) && filled($f['key'] ?? null))
            ->map(fn ($f) => [
                'key' => Str::slug($f['key'], '_'),
                'label' => $f['label'] ?? $f['key'],
                'type' => in_array($f['type'] ?? 'text', ['text', 'textarea', 'select', 'checkbox'], true) ? $f['type'] : 'text',
                'required' => (bool) ($f['required'] ?? false),
                'options' => array_values(array_filter(array_map('trim', explode(',', (string) ($f['options'] ?? ''))))),
            ])->values()->all();
    }

    /** Validation rules for the checkout request. */
    public static function rules(): array
    {
        $rules = [
            'phone' => [static::mode('phone') === 'required' ? 'required' : 'nullable', 'string', 'max:20', 'regex:/^\+?[0-9০-৯\s\-]{10,16}$/u'],
            'district' => [static::mode('district') === 'required' ? 'required' : 'nullable', 'string', 'max:60'],
            'note' => [static::mode('note') === 'required' ? 'required' : 'nullable', 'string', 'max:1000'],
            'fields' => ['nullable', 'array'],
        ];
        foreach (static::custom() as $field) {
            $rule = [$field['required'] ? 'required' : 'nullable'];
            $rule = match ($field['type']) {
                'checkbox' => [...$rule, $field['required'] ? 'accepted' : 'boolean'],
                'select' => [...$rule, 'string', 'in:'.implode(',', array_map(fn ($o) => str_replace(',', '', $o), $field['options']))],
                default => [...$rule, 'string', 'max:1000'],
            };
            $rules['fields.'.$field['key']] = $rule;
        }

        return $rules;
    }

    /** Answers to the custom questions, labelled for the order screen. */
    public static function answers(array $input): array
    {
        $answers = [];
        foreach (static::custom() as $field) {
            $value = $input[$field['key']] ?? null;
            if (filled($value)) {
                $answers[t($field['label'], 'en') ?: $field['key']] = $field['type'] === 'checkbox' ? __('Yes') : Str::limit(strip_tags((string) $value), 1000, '');
            }
        }

        return $answers;
    }
}
