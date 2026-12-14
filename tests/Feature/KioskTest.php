<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Household;
use App\Models\Kiosk;
use App\Models\Registration;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

/** The walk-in kiosk (ROADMAP-V5 A2, DECISIONS 116). Made-up people only. */
class KioskTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function organiser(): User
    {
        $user = User::where('role', 'organiser')->firstOrFail();
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    /** Makes a kiosk as an organiser and returns its start token. */
    private function startToken(string $name = 'Door 1'): string
    {
        $this->actingAs($this->organiser())->post('/admin/kiosks', ['name' => $name])->assertRedirect('/admin/kiosks');
        $url = session('kiosk_start.url');
        $this->assertNotNull($url);
        $this->assertStringContainsString('data:image/svg+xml', session('kiosk_start.qr'));

        return basename($url);
    }

    /** Starts a kiosk and returns its cookie key. */
    private function started(string $name = 'Door 1'): string
    {
        $token = $this->startToken($name);
        $response = $this->post("/kiosk/start/{$token}")->assertRedirect('/kiosk');
        $this->assertGuest();
        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === Kiosk::COOKIE);
        $this->assertNotNull($cookie);

        // The response holds it encrypted, the way the tablet keeps it; withCookie encrypts again.
        return CookieValuePrefix::remove(Crypt::decrypt($cookie->getValue(), false));
    }

    private function adult(array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'Wanjiru Example', 'age' => 21, 'email' => '', 'phone' => '0712 000 444', 'media_consent' => 'opt_out',
            'participation_ack' => true, 'conduct_ack' => true, 'privacy_ack' => true,
        ], $overrides);
    }

    private function family(array $overrides = []): array
    {
        return array_merge([
            'parent_first_name' => 'Amina', 'parent_last_name' => 'Example', 'parent_phone' => '0712 000 555', 'parent_email' => '',
            'relationship' => 'mother', 'residence' => 'Nairobi',
            'children' => [['name' => 'Zawadi Example', 'age' => 7], ['name' => 'Baraka Example', 'age' => '14']],
            'media_consent' => 'opt_in', 'participation_ack' => true, 'safeguarding_ack' => true, 'privacy_ack' => true,
            'signed_name' => 'Amina Example',
        ], $overrides);
    }

    public function test_the_kiosk_page_asks_for_an_organiser_without_a_key(): void
    {
        $this->get('/kiosk')->assertOk()->assertInertia(fn ($p) => $p->component('Kiosk/Show')->where('kiosk', null)->where('options', null));
        $this->post('/kiosk/self', $this->adult())->assertForbidden();
        $this->post('/kiosk/family', $this->family())->assertForbidden();
        $this->assertSame(0, Registration::where('consent_basis', 'self')->count());
    }

    public function test_only_organisers_make_kiosks(): void
    {
        $this->get('/admin/kiosks')->assertRedirect('/login');
        $mentor = User::where('role', 'mentor')->firstOrFail();
        $mentor->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs($mentor)->post('/admin/kiosks', ['name' => 'Door 1'])->assertForbidden();
        $this->assertSame(0, Kiosk::count());
    }

    public function test_a_start_link_asks_first_works_once_and_signs_out_the_device(): void
    {
        $token = $this->startToken();
        // Opening it (or a chat app previewing it) changes nothing.
        $this->get("/kiosk/start/{$token}")->assertInertia(fn ($p) => $p->component('Kiosk/Start')->where('name', 'Door 1')->where('token', $token));
        $this->get("/kiosk/start/{$token}")->assertInertia(fn ($p) => $p->where('token', $token));
        $this->assertAuthenticated();

        $this->post("/kiosk/start/{$token}")->assertRedirect('/kiosk')->assertCookie(Kiosk::COOKIE);
        $this->assertGuest();
        $kiosk = Kiosk::firstOrFail();
        $this->assertNotNull($kiosk->started_at);
        $this->assertNull($kiosk->start_hash);
        $this->assertSame(64, strlen($kiosk->token_hash));

        // Used: a second device gets nothing.
        $this->get("/kiosk/start/{$token}")->assertInertia(fn ($p) => $p->where('token', null));
        $this->post("/kiosk/start/{$token}")->assertRedirect("/kiosk/start/{$token}")->assertCookieMissing(Kiosk::COOKIE);
    }

    public function test_a_start_link_runs_out(): void
    {
        $token = $this->startToken();
        $this->travel(Kiosk::START_MINUTES + 1)->minutes();
        $this->post("/kiosk/start/{$token}")->assertCookieMissing(Kiosk::COOKIE);
        $this->assertNull(Kiosk::firstOrFail()->started_at);
    }

    public function test_an_adult_registers_at_the_kiosk_without_an_email(): void
    {
        $key = $this->started();
        $this->withCookie(Kiosk::COOKIE, $key)->get('/kiosk')
            ->assertInertia(fn ($p) => $p->where('kiosk.name', 'Door 1')->where('selfOn', true)->has('options.relationships'));

        $this->withCookie(Kiosk::COOKIE, $key)->post('/kiosk/self', $this->adult())->assertRedirect('/kiosk')->assertSessionHasNoErrors();
        $r = Registration::where('consent_basis', 'self')->latest('id')->firstOrFail();
        $this->assertSame('confirmed', $r->status);
        $this->assertSame('self', $r->consent_basis);
        $this->assertNull($r->email);
        $this->assertTrue((bool) $r->no_photos);
        $this->assertSame(['kind' => 'self', 'codes' => [['code' => $r->code, 'track' => null]], 'noPhoto' => true, 'emailed' => false], session('kiosk_done'));

        $this->assertSame(1, Kiosk::firstOrFail()->people);
        $audit = AuditLog::where('action', 'kiosk.registered')->firstOrFail();
        $this->assertSame('Door 1', $audit->meta['kiosk']);
        $this->assertSame('kiosk', AuditLog::where('action', 'consent.self')->firstOrFail()->meta['source']);
    }

    public function test_an_adult_kiosk_form_still_checks_age_and_consent(): void
    {
        $key = $this->started();
        $this->withCookie(Kiosk::COOKIE, $key)->post('/kiosk/self', $this->adult(['age' => 15, 'conduct_ack' => false]))
            ->assertSessionHasErrors(['age', 'conduct_ack']);
        $this->assertSame(0, Kiosk::firstOrFail()->people);
    }

    public function test_a_parent_registers_children_at_the_kiosk(): void
    {
        $key = $this->started();
        $this->withCookie(Kiosk::COOKIE, $key)->post('/kiosk/family', $this->family())->assertRedirect('/kiosk')->assertSessionHasNoErrors();
        $household = Household::where('source', 'kiosk')->latest('id')->firstOrFail();
        $this->assertSame('kiosk', $household->source);
        $this->assertTrue((bool) $household->parent_accompanies);
        // The parent is the emergency contact unless they named someone else.
        $this->assertSame('Amina Example', $household->emergency_name);
        $this->assertSame($household->parent_phone, $household->emergency_phone);
        $this->assertSame(now('Africa/Nairobi')->toDateString(), $household->signed_on->toDateString());
        $children = $household->children()->orderBy('age')->get();
        $this->assertSame(['5-8', '13-17'], $children->pluck('age_track')->all());
        $this->assertSame(['confirmed', 'confirmed'], $children->pluck('status')->all());
        $this->assertSame(2, Kiosk::firstOrFail()->people);
        $done = session('kiosk_done');
        $this->assertSame('family', $done['kind']);
        $this->assertCount(2, $done['codes']);
        $this->assertStringNotContainsString('Zawadi', json_encode($done));
    }

    public function test_a_parent_can_name_another_emergency_contact_and_ages_are_checked(): void
    {
        $key = $this->started();
        $this->withCookie(Kiosk::COOKIE, $key)->post('/kiosk/family', $this->family(['children' => [['name' => 'Too Old', 'age' => 19]]]))
            ->assertSessionHasErrors(['children.0.age']);
        $this->withCookie(Kiosk::COOKIE, $key)->post('/kiosk/family', $this->family(['emergency_name' => 'Juma Example', 'emergency_phone' => '0712 000 666']))
            ->assertSessionHasNoErrors();
        $household = Household::where('source', 'kiosk')->latest('id')->firstOrFail();
        $this->assertSame('Juma Example', $household->emergency_name);
    }

    public function test_stopping_a_kiosk_locks_the_tablet_out(): void
    {
        $key = $this->started();
        $kiosk = Kiosk::firstOrFail();
        $this->actingAs($this->organiser())->post("/admin/kiosks/{$kiosk->id}/stop")->assertRedirect('/admin/kiosks');
        $this->assertSame('stopped', $kiosk->fresh()->status());
        auth()->logout();
        $this->withCookie(Kiosk::COOKIE, $key)->get('/kiosk')->assertInertia(fn ($p) => $p->where('kiosk', null));
        $this->withCookie(Kiosk::COOKIE, $key)->post('/kiosk/self', $this->adult())->assertForbidden();
    }

    public function test_moving_a_kiosk_to_another_tablet_retires_the_first(): void
    {
        $old = $this->started();
        $kiosk = Kiosk::firstOrFail();
        $this->actingAs($this->organiser())->post("/admin/kiosks/{$kiosk->id}/link")->assertRedirect('/admin/kiosks');
        $token = basename(session('kiosk_start.url'));
        // Until the new tablet starts, the old one keeps working.
        auth()->logout();
        $this->withCookie(Kiosk::COOKIE, $old)->get('/kiosk')->assertInertia(fn ($p) => $p->where('kiosk.name', 'Door 1'));
        $this->post("/kiosk/start/{$token}")->assertRedirect('/kiosk');
        $this->withCookie(Kiosk::COOKIE, $old)->get('/kiosk')->assertInertia(fn ($p) => $p->where('kiosk', null));
    }

    public function test_a_kiosk_key_ends_with_the_day(): void
    {
        $key = $this->started();
        $this->travel(Kiosk::KEY_HOURS + 1)->hours();
        $this->withCookie(Kiosk::COOKIE, $key)->get('/kiosk')->assertInertia(fn ($p) => $p->where('kiosk', null));
        $this->assertSame('expired', Kiosk::firstOrFail()->status());
    }

    public function test_kiosk_names_are_unique_and_the_page_lists_them(): void
    {
        $this->startToken('Door 1');
        $this->actingAs($this->organiser())->post('/admin/kiosks', ['name' => 'Door 1'])->assertSessionHasErrors('name');
        $this->actingAs($this->organiser())->get('/admin/kiosks')->assertInertia(fn ($p) => $p->component('Admin/Kiosks')
            ->has('kiosks', 1)->where('kiosks.0.status', 'waiting')->where('kiosks.0.people', 0));
    }
}
