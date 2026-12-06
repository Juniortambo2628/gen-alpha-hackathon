<?php

namespace Tests\Feature;

use App\Models\OutboundMessage;
use App\Models\Registration;
use App\Support\ContentSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        ContentSync::run();
    }

    private function teen(array $overrides = []): array
    {
        return array_merge([
            'role' => 'teen', 'first_name' => 'Amani', 'age' => 15, 'county' => 'Nairobi', 'joining_mode' => 'in_person',
            'kca_rep' => '0', 'access_needs' => '', 'guardian_name' => 'Grace Wanjiru', 'guardian_email' => 'Grace@Example.org', 'guardian_phone' => '0712 345 678',
        ], $overrides);
    }

    public function test_public_pages_render(): void
    {
        foreach (['/', '/how-it-works', '/parents', '/register'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_teen_registration_stays_pending_and_sends_consent_sms(): void
    {
        $this->post('/register', $this->teen())->assertRedirect('/register/sent');

        $r = Registration::first();
        $this->assertSame('teen', $r->role);
        $this->assertSame('pending_consent', $r->status);
        $this->assertSame('T-0001', $r->code);
        $this->assertNull($r->qr_token, 'No pass before consent');
        $this->assertSame('+254712345678', $r->guardian->phone);
        $this->assertSame(1, OutboundMessage::where('purpose', 'consent_link')->count());

        $this->get('/register/sent')->assertOk()->assertInertia(fn ($p) => $p->component('Public/CheckPhone')->where('code', 'T-0001')->has('consentUrl'));
    }

    public function test_age_outside_13_to_17_is_rejected(): void
    {
        $this->post('/register', $this->teen(['age' => 12]))->assertSessionHasErrors('age');
        $this->post('/register', $this->teen(['age' => 18]))->assertSessionHasErrors('age');
        $this->assertSame(0, Registration::count());
    }

    public function test_first_name_only_and_kenyan_phone_are_enforced(): void
    {
        $this->post('/register', $this->teen(['first_name' => 'Amani Otieno Kamau']))->assertSessionHasErrors('first_name');
        $this->post('/register', $this->teen(['guardian_phone' => '12345']))->assertSessionHasErrors('guardian_phone');
        $this->post('/register', $this->teen(['county' => 'Atlantis']))->assertSessionHasErrors('county');
        $this->post('/register', $this->teen(['guardian_name' => '']))->assertSessionHasErrors('guardian_name');
        $this->assertSame(0, Registration::count());
    }

    public function test_adult_must_accept_briefing_and_code_of_conduct(): void
    {
        $data = ['role' => 'mentor', 'full_name' => 'Jane Doe', 'organisation' => 'Moringa School', 'email' => 'jane@example.org', 'phone' => '0722000000'];
        $this->post('/register', $data)->assertSessionHasErrors(['briefing_ack', 'conduct_ack']);

        $this->post('/register', $data + ['briefing_ack' => true, 'conduct_ack' => true])->assertRedirect('/register/sent');
        $r = Registration::first();
        $this->assertSame('M-0001', $r->code);
        $this->assertFalse($r->cleared);
        $this->assertNotNull($r->qr_token);
    }

    public function test_names_are_encrypted_at_rest(): void
    {
        $this->post('/register', $this->teen());
        $raw = \DB::table('registrations')->value('first_name');
        $this->assertNotSame('Amani', $raw);
        $this->assertNotSame('Grace Wanjiru', \DB::table('guardians')->value('name'));
        $this->assertSame('Amani', Registration::first()->first_name);
    }
}
