<?php

namespace Tests\Feature;

use App\Health\EventChecks;
use App\Messaging\Messenger;
use App\Models\Guardian;
use App\Models\OutboundMessage;
use App\Models\Registration;
use App\Models\User;
use App\Sms\SmsSender;
use App\Support\ContentSync;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/** DECISIONS 83: email is the main channel for parents and adults while SMS is switched off. */
class EmailMessagingTest extends TestCase
{
    use RefreshDatabase;

    private function teen(array $overrides = []): array
    {
        return array_merge([
            'role' => 'teen', 'first_name' => 'Amani', 'age' => 15, 'county' => 'Nairobi', 'joining_mode' => 'in_person',
            'kca_rep' => '0', 'guardian_name' => 'Grace Wanjiru', 'guardian_email' => 'Grace.W@Gmail.com', 'guardian_phone' => '0712 345 678',
        ], $overrides);
    }

    /** @return list<Email> */
    private function sentMail(): array
    {
        return collect(app('mailer')->getSymfonyTransport()->messages())->map(fn ($m) => $m->getOriginalMessage())->all();
    }

    public function test_the_parent_email_is_required_and_valid(): void
    {
        ContentSync::run();
        $this->post('/register', $this->teen(['guardian_email' => '']))->assertSessionHasErrors('guardian_email');
        $this->post('/register', $this->teen(['guardian_email' => 'not-an-email']))->assertSessionHasErrors('guardian_email');
        $this->assertSame(0, Registration::count());
    }

    public function test_the_consent_link_goes_to_the_parent_by_email_and_the_screen_masks_it(): void
    {
        ContentSync::run();
        $this->post('/register', $this->teen())->assertRedirect('/register/sent');

        $g = Guardian::first();
        $this->assertSame('grace.w@gmail.com', $g->email);
        $message = OutboundMessage::where('purpose', 'consent_link')->sole();
        $this->assertSame('email', $message->driver);
        $this->assertSame('grace.w@gmail.com', $message->to);

        $mail = $this->sentMail();
        $this->assertCount(1, $mail);
        $this->assertSame('grace.w@gmail.com', $mail[0]->getTo()[0]->getAddress());
        $this->assertStringContainsString('T-0001', $mail[0]->getSubject());
        $this->assertStringNotContainsString('Amani', $mail[0]->getSubject(), 'Subject lines carry the code, not the name');
        $this->assertStringContainsString('/consent/', $mail[0]->getTextBody());

        $this->get('/register/sent')->assertInertia(fn ($p) => $p->component('Public/CheckPhone')
            ->where('channel', 'email')->where('maskedEmail', 'g•••@gmail.com'));
        $this->assertStringNotContainsString('grace.w@gmail.com', $this->get('/register/sent')->getContent());
    }

    public function test_the_email_is_stored_encrypted(): void
    {
        ContentSync::run();
        $this->post('/register', $this->teen());
        $raw = \DB::table('guardians')->value('email');
        $this->assertStringNotContainsString('gmail', (string) $raw);
    }

    public function test_sample_and_test_addresses_are_never_mailed(): void
    {
        foreach (['someone@example.org', 'a@b.invalid', 'x@school.test'] as $to) {
            $m = app(Messenger::class)->send($to, null, 'Subject', 'Body', 'test');
            $this->assertSame('logged', $m->status);
        }
        $this->assertCount(0, $this->sentMail());
    }

    public function test_the_sms_channel_is_used_only_when_switched_on_or_there_is_no_email(): void
    {
        $messenger = app(Messenger::class);
        $this->assertSame('email', $messenger->send('p@gmail.com', '+254712345678', 'S', 'B')->driver);
        $this->assertSame('log', $messenger->send(null, '+254712345678', 'S', 'B')->driver, 'No email: falls back to the SMS log');
        $this->assertNull($messenger->send(null, null, 'S', 'B'));

        config(['services.messages.channel' => 'sms']);
        $this->assertSame('log', $messenger->send('p@gmail.com', '+254712345678', 'S', 'B')->driver);
        $this->assertSame('email', $messenger->send('p@gmail.com', null, 'S', 'B')->driver);
    }

    public function test_a_failed_email_is_marked_failed_and_alerts_organisers(): void
    {
        $this->seed(DemoSeeder::class);
        DatabaseNotification::query()->delete();
        Mail::shouldReceive('raw')->andThrow(new \RuntimeException('550 rejected'));
        config(['mail.default' => 'sendmail']);

        $m = app(Messenger::class)->send('parent@gmail.com', null, 'S', 'B', 'consent_link');
        $this->assertSame('failed', $m->status);
        $organiser = User::withRole('organiser')->first();
        $this->assertSame(1, $organiser->notifications()->count());
        $this->assertStringContainsString('message did not send', $organiser->notifications()->first()->data['title']);
    }

    public function test_the_messages_log_masks_emails_for_organisers(): void
    {
        $this->seed(DemoSeeder::class);
        app(Messenger::class)->send('grace.w@gmail.com', null, 'S', 'Toto Tech Fest: hello', 'test');
        $organiser = User::withRole('organiser')->first();
        $organiser->forceFill(['email_verified_at' => now()])->save();

        $res = $this->actingAs($organiser)->get('/admin/messages')->assertOk();
        $res->assertInertia(fn ($p) => $p->component('Admin/Messages')->where('channel', 'email')
            ->where('rows.0.to', 'g•••@gmail.com')->where('rows.0.channel', 'Email'));
        $this->assertStringNotContainsString('grace.w@gmail.com', $res->getContent());
    }

    /** DECISIONS 88: with the SMS backup on, the consent link goes by email and SMS; other messages stay email only. */
    public function test_the_sms_backup_sends_the_consent_link_by_both_channels(): void
    {
        ContentSync::run();
        config(['services.messages.sms_backup' => true]);
        $this->post('/register', $this->teen())->assertRedirect('/register/sent');

        $links = OutboundMessage::where('purpose', 'consent_link')->get();
        $this->assertEqualsCanonicalizing(['email', 'log'], $links->pluck('driver')->all());
        $this->assertSame($links[0]->body, $links[1]->body, 'Both carry the same link');
        $this->assertCount(1, $this->sentMail());

        $this->get('/register/sent')->assertInertia(fn ($p) => $p->where('smsBackup', true)->where('maskedEmail', 'g•••@gmail.com'));

        $messenger = app(Messenger::class);
        $messenger->send('p@gmail.com', '+254712345678', 'S', 'B', 'pass');
        $this->assertSame(0, OutboundMessage::where('purpose', 'pass')->where('driver', 'log')->count(), 'Only the consent link is backed up');
    }

    public function test_the_sms_backup_is_off_by_default_and_never_replaces_the_email(): void
    {
        ContentSync::run();
        $this->post('/register', $this->teen());
        $this->assertSame(['email'], OutboundMessage::where('purpose', 'consent_link')->pluck('driver')->all());
        $this->get('/register/sent')->assertInertia(fn ($p) => $p->where('smsBackup', false));

        config(['services.messages.sms_backup' => true]);
        $this->app->instance(SmsSender::class, new class implements SmsSender
        {
            public function send(string $to, string $body, ?string $purpose = null, ?int $registrationId = null): OutboundMessage
            {
                throw new \RuntimeException('provider down');
            }
        });
        $m = app(Messenger::class)->send('p@gmail.com', '+254712345678', 'S', 'B', 'consent_link');
        $this->assertSame('email', $m->driver, 'A broken SMS provider does not stop the email');
        $this->assertCount(2, $this->sentMail());
    }

    public function test_health_warns_when_the_backup_is_on_but_sms_is_not_live(): void
    {
        config(['services.messages.sms_backup' => true, 'mail.default' => 'smtp']);
        $this->assertSame('warning', EventChecks::messages()->status);
        config(['services.sms.driver' => 'africastalking']);
        $this->assertStringContainsString('SMS backup', EventChecks::messages()->message);
    }

    public function test_a_failed_message_says_why_with_addresses_masked(): void
    {
        $this->seed(DemoSeeder::class);
        OutboundMessage::create(['driver' => 'email', 'to' => 'parent@example.org', 'body' => 'x', 'status' => 'failed',
            'provider_response' => 'Expected response code "250" but got "550" for <parent@example.org>: mailbox unavailable']);
        $rows = $this->actingAs(User::withRole('organiser')->first())->get('/admin/messages')->viewData('page')['props']['rows'];
        $row = collect($rows)->firstWhere('status', 'failed');
        $this->assertStringContainsString('mailbox unavailable', $row['reason']);
        $this->assertStringNotContainsString('parent@example.org', $row['reason']);
    }

    public function test_emails_can_be_replied_to_the_organisers_contact(): void
    {
        $this->seed(DemoSeeder::class);
        app(Messenger::class)->send('grace.w@gmail.com', null, 'Toto Tech Fest: hello', 'Hello', 'test');
        $mail = collect($this->sentMail())->last();
        $this->assertNotNull($mail);
        $this->assertSame(config('event.contact_email'), $mail->getReplyTo()[0]->getAddress());
    }
}
