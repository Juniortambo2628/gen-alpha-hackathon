<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Guardian;
use App\Models\Household;
use App\Models\OutboundMessage;
use App\Models\Registration;
use App\Models\User;
use App\Services\CertificateService;
use App\Services\TeamDraw;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** DECISIONS 103: organisers type in the Toto Tech Festival family paper form. Made-up people only. */
class FamilyRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function as(string $role)
    {
        $user = User::withRole($role)->firstOrFail();
        $user->forceFill(['email_verified_at' => now()])->save();

        return $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    }

    private function form(array $overrides = []): array
    {
        return array_merge([
            'parent_first_name' => 'Amina', 'parent_last_name' => 'Testparent',
            'parent_phone' => '0712 000 111', 'parent_email' => '',
            'relationship' => 'mother', 'relationship_other' => '',
            'residence' => 'Nairobi', 'mobilising_partner' => 'Sample Network',
            'emergency_name' => 'Juma Sample', 'emergency_phone' => '+254 711 000 222',
            'children' => [
                ['name' => 'Zawadi Sample Child', 'age' => 7, 'track' => '5-8', 'needs' => 'Peanut allergy'],
                ['name' => 'Baraka Sample', 'age' => 14, 'track' => '13-17', 'needs' => ''],
            ],
            'parent_accompanies' => 'yes',
            'media_consent' => 'opt_out',
            'participation_ack' => true, 'safeguarding_ack' => true, 'privacy_ack' => true,
            'signed_name' => 'Amina Testparent', 'signed_on' => now('Africa/Nairobi')->toDateString(),
            'teen_assent' => true, 'mobilised_by' => 'Desk 1', 'media_marker_issued' => false,
        ], $overrides);
    }

    public function test_an_organiser_registers_a_family_and_each_child_gets_a_confirmed_code(): void
    {
        Registration::query()->delete();
        $this->as('organiser')->post('/admin/families', $this->form())
            ->assertRedirect('/admin/families')->assertSessionHas('family', fn ($f) => $f['code'] === 'F-0001' && $f['codes'] === ['T-0001', 'T-0002'] && $f['noPhoto']);

        $family = Household::with('children.guardian')->sole();
        $this->assertSame('+254712000111', $family->parent_phone);
        $this->assertSame('+254711000222', $family->emergency_phone);
        [$a, $b] = $family->children;
        $this->assertSame(['confirmed', 7, '5-8', 'Zawadi Sample Child', 'Zawadi', 'Peanut allergy'], [$a->status, $a->age, $a->age_track, $a->child_name, $a->first_name, $a->access_needs]);
        $this->assertSame('13-17', $b->age_track);
        $this->assertNotNull($a->qr_token);
        // The paper form is the consent; option B means no photos.
        $this->assertSame(['given', 'no_photos', 'Amina Testparent'], [$a->guardian->consent_status, $a->guardian->photo_preference, $a->guardian->name]);
        $this->assertSame('given', $a->consentStatus());
        $this->assertTrue(AuditLog::where('action', 'family.registered')->where('subject', 'F-0001')->exists());
        // Nobody is emailed or texted.
        $this->assertSame(0, OutboundMessage::count());
    }

    public function test_names_phones_and_ids_are_encrypted_at_rest(): void
    {
        $this->as('organiser')->post('/admin/families', $this->form([
            'parent_accompanies' => 'no', 'companion_name' => 'Halima Sample', 'companion_phone' => '0722 333 444',
            'companion_relationship' => 'Aunt', 'companion_id_number' => '12345678',
        ]))->assertRedirect('/admin/families');

        $row = (array) DB::table('households')->first();
        foreach (['parent_first_name', 'parent_last_name', 'parent_phone', 'emergency_name', 'emergency_phone', 'companion_name', 'companion_phone', 'companion_id_number', 'signed_name'] as $column) {
            $this->assertStringNotContainsString('Sample', (string) $row[$column], $column);
            $this->assertStringNotContainsString('12345678', (string) $row[$column], $column);
            // Whole numbers, not '254': base64 ciphertext can contain any three digits by chance.
            foreach (['712000111', '711000222', '722333444'] as $phone) {
                $this->assertStringNotContainsString($phone, (string) $row[$column], $column);
            }
        }
        $child = (array) DB::table('registrations')->whereNotNull('household_id')->first();
        $this->assertStringNotContainsString('Zawadi', (string) $child['child_name']);
        $this->assertSame('12345678', Household::sole()->companion_id_number);
    }

    public function test_organisers_see_codes_and_only_the_safeguarding_lead_sees_names(): void
    {
        $this->as('organiser')->post('/admin/families', $this->form());

        $page = $this->as('organiser')->get('/admin/families')->assertOk();
        $html = $page->getContent();
        $this->assertStringNotContainsString('Zawadi', $html);
        $this->assertStringNotContainsString('Amina', $html);
        $this->assertStringNotContainsString('0712000111', $html);
        $page->assertInertia(fn ($p) => $p->component('Admin/Families')->where('rows.0.code', 'F-0001')->where('rows.0.names', null)->where('summary.children', 2)->where('summary.noPhoto', 2));

        $this->as('safeguarding_lead')->get('/admin/families')->assertOk()
            ->assertInertia(fn ($p) => $p->where('rows.0.names', fn ($n) => str_contains($n, 'Zawadi Sample Child'))->where('rows.0.parent', fn ($n) => str_contains($n, 'Amina Testparent')));
    }

    public function test_judges_and_mentors_cannot_open_or_post_the_form(): void
    {
        foreach (['judge', 'mentor'] as $role) {
            $this->as($role)->get('/admin/families')->assertForbidden();
            $this->as($role)->post('/admin/families', $this->form())->assertForbidden();
        }
        $this->assertSame(0, Household::count());
    }

    public function test_the_form_asks_for_what_the_paper_marks_as_needed(): void
    {
        $this->as('organiser')->from('/admin/families')->post('/admin/families', $this->form([
            'parent_first_name' => '', 'parent_phone' => '12', 'children' => [['name' => '', 'age' => 3, 'track' => '']],
            'media_consent' => '', 'privacy_ack' => false, 'relationship' => 'other', 'parent_accompanies' => 'no',
        ]))->assertSessionHasErrors([
            'parent_first_name', 'parent_phone', 'children.0.name', 'children.0.age', 'children.0.track', 'media_consent',
            'privacy_ack', 'relationship_other', 'companion_name', 'companion_phone', 'companion_relationship',
        ]);
        $this->assertSame(0, Household::count());

        $this->as('organiser')->post('/admin/families', $this->form(['children' => []]))->assertSessionHasErrors('children');
    }

    public function test_the_team_draw_takes_only_the_13_to_17_track(): void
    {
        Registration::query()->where('role', 'teen')->delete();
        $children = [];
        foreach ([6, 10, 13, 14, 15, 16, 17, 13] as $i => $age) {
            $children[] = ['name' => "Sample Child {$i}", 'age' => $age, 'track' => Household::trackFor($age), 'needs' => ''];
        }
        $this->as('organiser')->post('/admin/families', $this->form(['children' => $children]));
        Registration::query()->where('role', 'teen')->update(['status' => 'checked_in']);

        $result = app(TeamDraw::class)->run(Event::current());
        $this->assertSame(6, $result['teens']);
        $this->assertSame(0, Registration::query()->whereIn('age_track', ['5-8', '9-12'])->whereNotNull('team_id')->count());
    }

    public function test_certificates_and_briefing_reminders_never_reach_family_parents_and_check_in_flags_no_photo(): void
    {
        Registration::query()->where('role', 'teen')->delete();
        $this->as('organiser')->post('/admin/families', $this->form());
        $this->as('organiser')->postJson('/admin/check-in', ['value' => 'T-0001'])
            ->assertJson(['ok' => true, 'message' => 'T-0001 (Child, ages 5 to 8) checked in. No-Photo wristband.']);
        $this->as('organiser')->postJson('/admin/check-in', ['value' => 'T-0002'])
            ->assertJson(['ok' => true, 'message' => 'T-0002 (Teen) checked in. No-Photo wristband.']);

        $this->assertCount(0, app(CertificateService::class)->pending());
        $this->as('organiser')->post('/admin/certificates/send');
        Registration::query()->update(['status' => 'confirmed']);
        Guardian::query()->update(['day0_booked' => true]);
        $this->as('organiser')->post('/admin/briefing/remind', ['guardians' => true, 'details' => 'Sample details']);
        $this->assertSame(0, OutboundMessage::count());
    }

    public function test_the_track_must_match_the_age(): void
    {
        $this->as('organiser')->post('/admin/families', $this->form([
            'children' => [['name' => 'Sample Young', 'age' => 6, 'track' => '13-17', 'needs' => '']],
        ]))->assertSessionHasErrors('children.0.track');
        $this->assertSame(0, Household::count());
    }

    public function test_the_safeguarding_lead_sees_emergency_and_companion_contacts(): void
    {
        $this->as('organiser')->post('/admin/families', $this->form([
            'parent_accompanies' => 'no', 'companion_name' => 'Halima Sample', 'companion_phone' => '0722 333 444',
            'companion_relationship' => 'Aunt', 'companion_id_number' => '12345678', 'checkin_initials' => 'AB',
        ]));
        $this->assertSame('AB', Household::sole()->checkin_initials);
        $this->as('organiser')->get('/admin/families')->assertInertia(fn ($p) => $p->where('rows.0.contacts', null));
        $this->as('safeguarding_lead')->get('/admin/families')->assertInertia(fn ($p) => $p->where('rows.0.contacts',
            'Emergency: Juma Sample · +254711000222; Comes with: Halima Sample (Aunt) · +254722333444 · ID 12345678'));
    }

    public function test_a_parent_or_volunteer_registers_on_the_public_page_and_the_parent_is_emailed_the_codes(): void
    {
        Registration::query()->where('role', 'teen')->delete();
        $this->get('/family')->assertOk()->assertInertia(fn ($p) => $p->component('Public/Family')->where('done', null));

        $form = $this->form(['parent_email' => 'parent.sample@example.org', 'mobilised_by' => 'Should be ignored', 'checkin_initials' => 'ZZ']);
        $this->post('/family', $form)->assertRedirect('/family')
            ->assertSessionHas('family_done', fn ($d) => $d['code'] === 'F-0001' && $d['codes'][0]['code'] === 'T-0001' && $d['emailed'] && $d['noPhoto']);

        $family = Household::sole();
        $this->assertSame(['online', null, null, null], [$family->source, $family->entered_by, $family->mobilised_by, $family->checkin_initials]);
        $this->assertSame('confirmed', $family->children->first()->status);

        $mail = OutboundMessage::sole();
        $this->assertSame(['family_confirmation', 'email'], [$mail->purpose, $mail->driver]);
        $this->assertStringContainsString('F-0001', $mail->body);
        $this->assertStringContainsString('T-0001', $mail->body);
        $this->assertStringContainsString('No-Photo wristband', $mail->body);
        // Codes only: no child or parent names in the email.
        foreach (['Zawadi', 'Baraka', 'Amina', 'Testparent'] as $name) {
            $this->assertStringNotContainsString($name, $mail->body);
        }
        // The organisers' list marks it Online.
        $this->as('organiser')->get('/admin/families')->assertInertia(fn ($p) => $p->where('rows.0.source', 'Online')->where('summary.online', 1));
    }

    public function test_no_email_without_an_address_and_bots_are_turned_away(): void
    {
        $this->post('/family', $this->form())->assertSessionHas('family_done', fn ($d) => ! $d['emailed']);
        $this->assertSame(0, OutboundMessage::count());

        $this->post('/family', $this->form(['website' => 'http://spam.example']))->assertRedirect('/family');
        $this->assertSame(1, Household::count());

        $this->from('/family')->post('/family', $this->form(['privacy_ack' => false, 'signed_name' => '']))->assertSessionHasErrors(['privacy_ack', 'signed_name']);
        $this->assertSame(1, Household::count());
    }

    public function test_the_organiser_form_also_emails_the_parent_when_an_address_is_given(): void
    {
        $this->as('organiser')->post('/admin/families', $this->form(['parent_email' => 'parent.sample@example.org']));
        $this->assertSame('family_confirmation', OutboundMessage::sole()->purpose);
    }

    public function test_one_address_gets_at_most_three_confirmations_an_hour_and_never_an_sms(): void
    {
        config(['services.messages.channel' => 'sms']);
        foreach (range(1, 4) as $i) {
            $this->post('/family', $this->form(['parent_email' => 'same.sample@example.org']))->assertRedirect('/family');
        }
        $this->assertSame(4, Household::count());
        $this->assertSame(3, OutboundMessage::where('purpose', 'family_confirmation')->count());
        $this->assertSame(0, OutboundMessage::where('driver', '!=', 'email')->count());
        $this->assertStringContainsString('If you did not fill in this form', OutboundMessage::first()->body);
    }

    /** Per browser (DECISIONS 109): volunteers on the hall Wi-Fi share one IP address, so one busy tablet never blocks the rest. */
    public function test_the_public_form_is_throttled(): void
    {
        $browser = fn (string $c) => $this->withCookie(config('session.cookie'), str_repeat($c, 40));
        foreach (range(1, 10) as $i) {
            $browser('a')->post('/family', ['website' => 'bot'])->assertRedirect('/family');
        }
        $browser('a')->post('/family', ['website' => 'bot'])->assertStatus(429);
        // Another browser on the same network is not held back.
        $browser('b')->post('/family', ['website' => 'bot'])->assertRedirect('/family');
    }

    public function test_the_reset_and_the_purge_remove_family_forms(): void
    {
        $this->as('organiser')->post('/admin/families', $this->form());
        config(['genalpha.seed_demo_data' => false]);
        $this->artisan('genalpha:purge-personal-data', ['--force' => true])->assertSuccessful();
        $this->assertSame(0, Household::count());
        $this->assertNull(DB::table('registrations')->whereNotNull('child_name')->value('id'));

        $this->as('organiser')->post('/admin/families', $this->form());
        $this->artisan('genalpha:reset-registrations', ['--force' => true])->assertSuccessful();
        $this->assertSame(0, Household::count());
    }
}
