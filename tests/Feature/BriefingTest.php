<?php

namespace Tests\Feature;

use App\Models\OutboundMessage;
use App\Models\Registration;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BriefingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function organiser(): User
    {
        return User::where('role', 'organiser')->first();
    }

    public function test_briefing_page_shows_codes_only(): void
    {
        $res = $this->actingAs($this->organiser())->get('/admin/briefing')->assertOk();
        $res->assertInertia(fn ($p) => $p->component('Admin/Briefing')->has('teens.0.code')->missing('teens.0.name'));
        $this->assertStringNotContainsString('Amani', $res->getContent());
        $this->actingAs(User::where('role', 'judge')->first())->get('/admin/briefing')->assertForbidden();
    }

    public function test_reminder_goes_to_booked_guardians_and_adults(): void
    {
        $booked = Registration::where('role', 'teen')->whereIn('status', ['confirmed', 'checked_in'])
            ->whereHas('guardian', fn ($q) => $q->where('day0_booked', true))->count();
        $adults = Registration::whereIn('role', Registration::ADULT_ROLES)->where('status', '!=', 'withdrawn')->whereNotNull('phone')->count();

        $this->actingAs($this->organiser())->post('/admin/briefing/remind', ['details' => '', 'guardians' => true])
            ->assertSessionHasErrors('details');
        $this->actingAs($this->organiser())->post('/admin/briefing/remind', ['details' => 'Starts 18:00.', 'guardians' => false, 'adults' => false])
            ->assertSessionHasErrors('guardians');

        $this->actingAs($this->organiser())->post('/admin/briefing/remind', ['details' => 'Starts 18:00.', 'guardians' => true, 'adults' => false])
            ->assertSessionHasNoErrors();
        $this->assertSame($booked, OutboundMessage::where('purpose', 'day0_reminder')->count());
        $this->assertStringEndsWith('Starts 18:00.', OutboundMessage::where('purpose', 'day0_reminder')->first()->body);

        $this->actingAs($this->organiser())->post('/admin/briefing/remind', ['details' => 'Starts 18:00.', 'guardians' => false, 'adults' => true]);
        $this->assertSame($booked + $adults, OutboundMessage::where('purpose', 'day0_reminder')->count());
    }

    public function test_security_headers(): void
    {
        $this->get('/')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeaderMissing('X-Robots-Tag');
        $this->get('/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }
}
