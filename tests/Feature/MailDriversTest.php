<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings\MailSettings;
use App\Mail\MarketingEmail;
use App\Mail\Transports\PhpMailTransport;
use App\Services\Mail\EmailProviders;
use App\Services\Mail\MailSetup;
use App\Support\Settings;
use Filament\Facades\Filament;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class MailDriversTest extends TestCase
{
    protected function useDriver(array $settings): void
    {
        app(Settings::class)->setGroup('mail', $settings + ['from_address' => 'hello@shebafile.com', 'from_name' => 'ShebaFile']);
        app()->forgetInstance('mail.manager');
        Mail::clearResolvedInstances();
    }

    protected function sendWithPdf(): void
    {
        Mail::raw('Your files are ready.', fn (Message $m) => $m->to('rina@example.com', 'Rina')->subject('Order 1001')
            ->attachData('%PDF-1.4 test', 'invoice.pdf', ['mime' => 'application/pdf']));
    }

    public function test_brevo_api_sends_with_sender_attachment_and_api_key(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response(['messageId' => '<abc@smtp-relay.brevo.com>'], 201)]);
        $this->useDriver(['driver' => 'providers', 'brevo_key' => 'xkeysib-123', 'reply_to' => 'support@shebafile.com']);

        $this->sendWithPdf();

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.brevo.com/v3/smtp/email'
            && $r->hasHeader('api-key', 'xkeysib-123')
            && $r['sender'] === ['email' => 'hello@shebafile.com', 'name' => 'ShebaFile']
            && $r['to'] === [['email' => 'rina@example.com', 'name' => 'Rina']]
            && $r['replyTo']['email'] === 'support@shebafile.com'
            && $r['subject'] === 'Order 1001'
            && $r['attachment'][0]['name'] === 'invoice.pdf' && base64_decode($r['attachment'][0]['content']) === '%PDF-1.4 test');
        $this->assertStringNotContainsString('xkeysib-123', (string) DB::table('settings')->where('key', 'mail')->value('value'));
        $this->assertSame(1, EmailProviders::usage('brevo')['daily']);
        $this->assertSame(1, EmailProviders::usage('brevo')['contacts']);
    }

    public function test_old_brevo_and_sendlayer_drivers_become_the_provider_chain(): void
    {
        $this->useDriver(['driver' => 'sendlayer', 'marketing_driver' => 'brevo']);

        $this->assertSame('providers', MailSetup::driver());
        $this->assertSame('providers', MailSetup::marketingMailer());
        $this->assertArrayNotHasKey('sendlayer', EmailProviders::PROVIDERS);
    }

    public function test_mail_moves_to_the_next_provider_at_the_daily_limit(): void
    {
        Http::fake([
            'api.brevo.com/*' => Http::response(['messageId' => 'b'], 201),
            'api.mailjet.com/*' => Http::response(['Messages' => [['Status' => 'success', 'To' => [['MessageID' => 77]]]]]),
        ]);
        $this->useDriver(['driver' => 'providers', 'brevo_key' => 'B', 'mailjet_key' => 'MJ', 'mailjet_secret' => 'MS', 'providers' => [
            'brevo' => ['enabled' => true, 'priority' => 1, 'daily_limit' => 1],
            'mailjet' => ['enabled' => true, 'priority' => 2],
        ]]);

        $this->sendWithPdf();
        $this->sendWithPdf();

        Http::assertSentCount(2);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.mailjet.com/v3.1/send'
            && $r->hasHeader('Authorization', 'Basic '.base64_encode('MJ:MS'))
            && $r['Messages'][0]['To'] === [['Email' => 'rina@example.com', 'Name' => 'Rina']]
            && $r['Messages'][0]['Attachments'][0]['Filename'] === 'invoice.pdf');
        $this->assertSame(1, EmailProviders::usage('brevo')['daily']);
        $this->assertSame(1, EmailProviders::usage('mailjet')['daily']);
        $this->assertSame('limit', EmailProviders::status(EmailProviders::all()['brevo']));
    }

    public function test_a_quota_error_pauses_the_provider_and_the_next_one_sends(): void
    {
        Http::fake([
            'api.resend.com/*' => Http::response(['message' => 'Daily quota exceeded'], 429),
            'send.api.mailtrap.io/*' => Http::response(['success' => true, 'message_ids' => ['mt-1']]),
        ]);
        $this->useDriver(['driver' => 'providers', 'resend_key' => 're_1', 'mailtrap_key' => 'MT', 'providers' => [
            'resend' => ['enabled' => true, 'priority' => 1],
            'mailtrap' => ['enabled' => true, 'priority' => 2],
        ]]);

        $this->sendWithPdf();

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.resend.com/emails' && $r->hasHeader('Authorization', 'Bearer re_1')
            && str_contains($r['to'][0], 'rina@example.com') && $r['attachments'][0]['filename'] === 'invoice.pdf');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://send.api.mailtrap.io/api/send' && $r->hasHeader('Authorization', 'Bearer MT')
            && $r['to'] === [['email' => 'rina@example.com', 'name' => 'Rina']]);
        $this->assertSame('paused', EmailProviders::status(EmailProviders::all()['resend']));
        $this->assertSame(1, EmailProviders::usage('resend')['failed_today']);

        // Paused for the rest of the day: the next e-mail goes straight to Mailtrap.
        $this->sendWithPdf();
        Http::assertSentCount(3);
    }

    public function test_sender_net_skips_attachments_and_sends_plain_mail(): void
    {
        Http::fake(['api.sender.net/*' => Http::response(['success' => true, 'emailId' => 's-1'])]);
        $this->useDriver(['driver' => 'providers', 'sender_key' => 'SN', 'providers' => ['sender' => ['enabled' => true, 'priority' => 1]]]);

        Mail::raw('Hi', fn (Message $m) => $m->to('rina@example.com', 'Rina')->subject('Hello'));
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.sender.net/v2/message/send' && $r->hasHeader('Authorization', 'Bearer SN')
            && $r['to'] === ['email' => 'rina@example.com', 'name' => 'Rina'] && $r['text'] === 'Hi');

        $this->expectExceptionMessage('Sender.net cannot send attachments');
        $this->sendWithPdf();
    }

    public function test_contact_limit_counts_only_new_addresses(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response(['messageId' => 'b'], 201)]);
        $this->useDriver(['driver' => 'providers', 'brevo_key' => 'B', 'providers' => ['brevo' => ['enabled' => true, 'priority' => 1, 'contact_limit' => 1]]]);

        $this->sendWithPdf();
        $this->sendWithPdf(); // same person again: allowed

        $this->expectExceptionMessage('contact_limit');
        Mail::raw('Hi', fn (Message $m) => $m->to('new@example.com')->subject('Hello'));
    }

    public function test_dashboard_shows_limit_once_the_contact_limit_is_used_up(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response(['messageId' => 'b'], 201)]);
        $this->useDriver(['driver' => 'providers', 'brevo_key' => 'B', 'providers' => ['brevo' => ['enabled' => true, 'priority' => 1, 'contact_limit' => 1]]]);
        $this->assertSame('active', EmailProviders::status(EmailProviders::all()['brevo']));

        $this->sendWithPdf();

        // Before the fix it said "active" here although the next new address would be refused.
        $this->assertSame('limit', EmailProviders::status(EmailProviders::all()['brevo']));
    }

    public function test_marketing_mail_can_use_another_driver_with_one_click_unsubscribe_header(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response(['messageId' => 'x'], 201)]);
        $this->useDriver(['driver' => 'env', 'marketing_driver' => 'providers', 'brevo_key' => 'k']);
        config(['mail.default' => 'array']);
        $this->assertSame('providers', MailSetup::marketingMailer());

        Mail::mailer(MailSetup::marketingMailer())->to('rina@example.com')->send(new MarketingEmail(
            subjectLine: 'Eid offer', bodyHtml: '<p>20% off</p>', openPixel: 'https://shebafile.com/m/o/1', unsubscribeUrl: 'https://shebafile.com/m/unsubscribe/1',
        ));

        Http::assertSent(fn (HttpRequest $r) => $r['headers']['List-Unsubscribe'] === '<https://shebafile.com/m/unsubscribe/1>'
            && $r['headers']['List-Unsubscribe-Post'] === 'List-Unsubscribe=One-Click' && str_contains($r['htmlContent'], '20% off'));
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages()); // order mail driver untouched
    }

    public function test_php_mail_like_wordpress_sets_the_envelope_sender(): void
    {
        $calls = [];
        $transport = new PhpMailTransport(function (...$args) use (&$calls) {
            $calls[] = $args;

            return true;
        });
        $email = (new Email)->from(new Address('hello@shebafile.com', 'ShebaFile'))->to('rina@example.com')->bcc('owner@shebafile.com')
            ->subject('অর্ডার ১০০১ রেডি')->text('Hello');
        $transport->send($email, new Envelope(new Address('hello@shebafile.com'), [new Address('rina@example.com'), new Address('owner@shebafile.com')]));

        [$to, $subject, $body, $headers, $params] = $calls[0];
        $this->assertSame('rina@example.com', $to);
        $this->assertStringStartsWith('=?utf-8?', strtolower($subject));
        $this->assertStringNotContainsString("\r\n", $subject);
        $this->assertStringContainsString('Hello', $body);
        $this->assertStringNotContainsString("\r\nTo:", "\r\n".$headers);
        $this->assertStringContainsString('Bcc: owner@shebafile.com', $headers);
        $this->assertStringContainsString('From: ShebaFile <hello@shebafile.com>', $headers);
        $this->assertSame('-fhello@shebafile.com', $params);

        $this->useDriver(['driver' => 'php']);
        Mail::getFacadeRoot()->mailer(); // resolve with settings applied
        $this->assertSame('phpmail', config('mail.default'));
    }

    public function test_spam_check_lists_the_missing_records_for_hostinger_and_brevo(): void
    {
        $this->useDriver(['driver' => 'smtp', 'host' => 'smtp.hostinger.com', 'username' => 'hello@shebafile.com', 'marketing_driver' => 'providers', 'brevo_key' => 'k']);
        $dns = [
            'shebafile.com:'.DNS_MX => [['target' => 'mx1.hostinger.com']],
            'shebafile.com:'.DNS_TXT => [['txt' => 'v=spf1 include:_spf.mail.hostinger.com ~all']],
            'hostingermail1._domainkey.shebafile.com:'.DNS_CNAME => [['target' => 'hostingermail1._domainkey.mail.hostinger.com']],
        ];
        $rows = collect((new MailSetup(fn ($name, $type) => $dns[$name.':'.$type] ?? []))->check('shebafile.com', true))->keyBy('key');

        $this->assertTrue($rows['mx']['ok']);
        $this->assertFalse($rows['spf']['ok']); // Brevo is missing from SPF
        $this->assertSame('v=spf1 include:_spf.mail.hostinger.com include:spf.brevo.com ~all', $rows['spf']['add'][2]);
        $this->assertTrue($rows['dkim']['ok']);
        $this->assertFalse($rows['dmarc']['ok']);
        $this->assertStringStartsWith('v=DMARC1; p=quarantine', $rows['dmarc']['add'][2]);
        $this->assertTrue($rows['from']['ok']);
    }

    public function test_admin_mail_settings_page_saves_and_sends_a_test(): void
    {
        Mail::fake();
        $admin = $this->makeUser('admin');
        $admin->toggleEmailAuthentication(true);
        $this->actingAs($admin, 'admin');
        Filament::setCurrentPanel('admin');

        Livewire::test(MailSettings::class)
            ->fillForm(['driver' => 'providers', 'resend_key' => 'RE-SECRET', 'from_address' => 'hello@shebafile.com', 'marketing_driver' => 'same',
                'providers' => ['resend' => ['enabled' => true, 'priority' => 1, 'daily_limit' => '50'], 'brevo' => ['enabled' => false, 'priority' => 1]]])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('providers', MailSetup::driver());
        $this->assertSame('RE-SECRET', setting('mail.resend_key'));
        $this->assertSame('resend', array_key_first(EmailProviders::chain()));
        $this->assertSame(50, EmailProviders::all()['resend']['daily']);

        Livewire::test(MailSettings::class)->callAction('test', ['to' => 'me@example.com', 'which' => 'orders'])->assertHasNoActionErrors()->assertNotified();
        $this->get('/admin/settings/mail')->assertOk()->assertSee('Spam check')->assertSee('Resend')->assertSee('Primary');
        $this->get('/admin')->assertOk()->assertSee('E-mail providers');
    }
}
