<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Support\Settings;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    public function test_defaults_are_returned_until_overridden(): void
    {
        $this->assertSame('bn', setting('locale.default'));
        $this->assertFalse(setting('features.membership'));

        app(Settings::class)->setGroup('features', ['membership' => true]);

        $this->assertTrue(setting('features.membership'));
        $this->assertTrue(feature('membership'));
    }

    public function test_saving_one_key_keeps_the_others(): void
    {
        $settings = app(Settings::class);
        $settings->setGroup('general', ['support_email' => 'a@shebafile.com', 'support_phone' => '0170']);
        $settings->setGroup('general', ['support_phone' => '0180']);

        $this->assertSame('a@shebafile.com', setting('general.support_email'));
        $this->assertSame('0180', setting('general.support_phone'));
    }

    public function test_secrets_are_encrypted_at_rest_and_kept_when_left_blank(): void
    {
        $settings = app(Settings::class);
        $settings->setGroup('auth', ['google_client_id' => 'id-1', 'google_client_secret' => 'top-secret']);

        $raw = Setting::where('key', 'auth')->value('value');
        $this->assertStringNotContainsString('top-secret', $raw);
        $this->assertStringContainsString('id-1', $raw);
        $this->assertSame('top-secret', setting('auth.google_client_secret'));

        // The admin form sends an empty secret when the field is left untouched.
        $settings->setGroup('auth', ['google_client_id' => 'id-2', 'google_client_secret' => '']);
        $this->assertSame('top-secret', setting('auth.google_client_secret'));
        $this->assertSame('id-2', setting('auth.google_client_id'));
    }
}
