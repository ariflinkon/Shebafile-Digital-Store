<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings\MailSettings;
use App\Mail\MarketingEmail;
use App\Mail\Transports\PhpMailTransport;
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
        $this->useDriver(['driver' => 'brevo', 'brevo_key' => 'xkeysib-123', 'reply_to' => 'support@shebafile.com']);

        $this->sendWithPdf();

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.brevo.com/v3/smtp/email'
            && $r->hasHeader('api-key', 'xkeysib-123')
            && $r['sender'] === ['email' => 'hello@shebafile.com', 'name' => 'ShebaFile']
            && $r['to'] === [['email' => 'rina@example.com', 'name' => 'Rina']]
            && $r['replyTo']['email'] === 'support@shebafile.com'
            && $r['subject'] === 'Order 1001'
            && $r['attachment'][0]['name'] === 'invoice.pdf' && base64_decode($r['attachment'][0]['content']) === '%PDF-1.4 test');
        $this->assertStringNotContainsString('xkeysib-123', (string) DB::table('settings')->where('key', 'mail')->value('value'));
    }

    public function test_sendlayer_api_sends_and_reports_errors(): void
    {
        Http::fake(['console.sendlayer.com/*' => Http::sequence()->push(['MessageID' => 'm-1'])->push(['Errors' => ['bad']], 400)]);
        $this->useDriver(['driver' => 'sendlayer', 'sendlayer_key' => 'SL-KEY']);

        $this->sendWithPdf();
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://console.sendlayer.com/api/v1/email'
            && $r->hasHeader('Authorization', 'Bearer SL-KEY')
            && $r['From'] === ['email' => 'hello@shebafile.com', 'name' => 'ShebaFile']
            && $r['To'] === [['email' => 'rina@example.com', 'name' => 'Rina']]
            && $r['ContentType'] === 'Text' && $r['PlainContent'] === 'Your files are ready.'
            && $r['Attachments'][0]['Filename'] === 'invoice.pdf' && $r['Attachments'][0]['Type'] === 'application/pdf');

        $this->expectExceptionMessage('HTTP 400');
        $this->sendWithPdf();
    }

    public function test_marketing_mail_can_use_another_driver_with_one_click_unsubscribe_header(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response(['messageId' => 'x'], 201)]);
        $this->useDriver(['driver' => 'env', 'marketing_driver' => 'brevo', 'brevo_key' => 'k']);
        config(['mail.default' => 'array']);
        $this->assertSame('brevo', MailSetup::marketingMailer());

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
        $this->useDriver(['driver' => 'smtp', 'host' => 'smtp.hostinger.com', 'username' => 'hello@shebafile.com', 'marketing_driver' => 'brevo']);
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
            ->fillForm(['driver' => 'sendlayer', 'sendlayer_key' => 'SL-SECRET', 'from_address' => 'hello@shebafile.com', 'marketing_driver' => 'same'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('sendlayer', MailSetup::driver());
        $this->assertSame('SL-SECRET', setting('mail.sendlayer_key'));

        Livewire::test(MailSettings::class)->callAction('test', ['to' => 'me@example.com', 'which' => 'orders'])->assertHasNoActionErrors()->assertNotified();
        $this->get('/admin/settings/mail')->assertOk()->assertSee('Spam check');
    }
}
