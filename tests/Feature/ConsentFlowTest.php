<?php

namespace Tests\Feature;

use App\Models\ConsentToken;
use App\Models\Registration;
use App\Models\User;
use App\Services\ConsentService;
use App\Support\ContentSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConsentFlowTest extends TestCase
{
    use RefreshDatabase;

    private function register(): array
    {
        ContentSync::run();
        $this->post('/register', [
            'role' => 'teen', 'first_name' => 'Zawadi', 'age' => 14, 'county' => 'Kisumu', 'joining_mode' => 'county_site',
            'kca_rep' => '1', 'guardian_name' => 'Parent One', 'guardian_email' => 'parent.one@example.org', 'guardian_phone' => '+254 711 222 333',
        ]);
        $url = session('registered')['consent_url'];

        return [Registration::first(), substr($url, strrpos($url, '/') + 1)];
    }

    public function test_guardian_consent_confirms_and_issues_pass(): void
    {
        [$r, $token] = $this->register();

        $this->get("/consent/$token")->assertOk()->assertInertia(fn ($p) => $p->component('Public/Consent')->where('teen.firstName', 'Zawadi'));

        $this->post("/consent/$token", ['consent' => 'yes', 'photo_preference' => 'group_only', 'day0_booked' => true])
            ->assertRedirect();

        $r->refresh();
        $this->assertSame('confirmed', $r->status);
        $this->assertNotNull($r->qr_token);
        $this->assertSame('given', $r->guardian->consent_status);
        $this->assertSame('group_only', $r->guardian->photo_preference);
        $this->assertTrue($r->guardian->day0_booked);
        $this->assertNotNull($r->guardian->consent_at);

        $this->get("/pass/{$r->qr_token}")->assertOk();
        $this->get("/pass/{$r->qr_token}/qr.svg")->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
    }

    public function test_consent_link_is_single_use(): void
    {
        [, $token] = $this->register();
        $this->post("/consent/$token", ['consent' => 'yes', 'photo_preference' => 'ok']);
        $this->get("/consent/$token")->assertInertia(fn ($p) => $p->component('Public/ConsentInvalid'));
        $this->post("/consent/$token", ['consent' => 'no'])->assertStatus(410);
    }

    public function test_declining_withdraws(): void
    {
        [$r, $token] = $this->register();
        $this->post("/consent/$token", ['consent' => 'no'])->assertRedirect('/consent/declined');
        $r->refresh();
        $this->assertSame('withdrawn', $r->status);
        $this->assertNull($r->qr_token);
    }

    public function test_photo_choice_required_when_saying_yes(): void
    {
        [$r, $token] = $this->register();
        $this->post("/consent/$token", ['consent' => 'yes'])->assertSessionHasErrors('photo_preference');
        $this->assertSame('pending_consent', $r->fresh()->status);
    }

    public function test_resending_invalidates_the_old_link(): void
    {
        [$r, $old] = $this->register();
        app(ConsentService::class)->sendLink($r->fresh());
        $this->assertNull(ConsentToken::findUsable($old));
        $this->post("/consent/$old", ['consent' => 'yes', 'photo_preference' => 'ok'])->assertStatus(410);
    }

    public function test_pending_teen_has_no_pass_and_cannot_check_in(): void
    {
        [$r] = $this->register();
        $organiser = User::factory()->create(['role' => 'organiser']);
        $this->actingAs($organiser)->post('/admin/check-in', ['value' => $r->code])->assertSessionHas('checkin', fn ($v) => $v['ok'] === false);
        $this->assertSame('pending_consent', $r->fresh()->status);
    }
}
