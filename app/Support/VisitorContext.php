<?php

namespace App\Support;

/**
 * What the current request was resolved to: the visitor's country, the
 * language and the display currency, plus why each was chosen. Filled once
 * per request by the ResolveVisitorContext middleware.
 */
class VisitorContext
{
    public ?string $country = null;

    public string $locale = 'bn';

    public string $currency = 'BDT';

    /** user | query | cookie | geo | default */
    public string $localeSource = 'default';

    public string $currencySource = 'default';

    public bool $isBot = false;

    public function isBangladesh(): bool
    {
        return $this->country === 'BD';
    }
}
