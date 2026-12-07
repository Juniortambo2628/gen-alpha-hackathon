<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** The server sends through its own exim on 127.0.0.1 over SMTP (the web PHP has no proc_open for sendmail). */
class MailTransportTest extends TestCase
{
    private function transport(?bool $autoTls)
    {
        config(['mail.mailers.smtp' => array_filter([
            'transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 25, 'scheme' => 'smtp', 'local_domain' => 'example.org',
        ]) + ($autoTls === null ? [] : ['auto_tls' => $autoTls])]);
        Mail::purge('smtp');

        return Mail::mailer('smtp')->getSymfonyTransport();
    }

    public function test_mail_auto_tls_false_turns_starttls_off_and_unset_keeps_it(): void
    {
        $this->assertFalse($this->transport(false)->isAutoTls());
        $this->assertTrue($this->transport(null)->isAutoTls());
    }
}
