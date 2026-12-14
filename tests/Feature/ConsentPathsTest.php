<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ConsentGrant;
use App\Models\Event;
use App\Models\ExpectedChild;
use App\Models\OutboundMessage;
use App\Models\Registration;
use App\Models\User;
use App\Services\TeamDraw;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** DECISIONS 109: school representative consent, adult self-consent and the paper-form fast path. Made-up people only. */
class ConsentPathsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function as(string $role)
    {
        $user = User::where('role', $role)->firstOrFail();
        $user->forceFill(['email_verified_at' => now()])->save();

        return $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    }

    private function school(array $overrides = []): array
    {
        return array_merge([
            'school' => 'Sample High School', 'rep_name' => 'Juma Example', 'rep_role' => 'teacher',
            'rep_phone' => '0712 000 333', 'rep_email' => 'juma.example@example.org', 'media_consent' => 'opt_out',
            'students' => "Name, Age\nZawadi Example, 14\nBaraka Sample\t15\nNeema Testchild 13\n",
            'authorised_ack' => true, 'parents_ack' => true, 'safeguarding_ack' => true, 'privacy_ack' => true,
            'signed_name' => 'Juma Example', 'signed_on' => now('Africa/Nairobi')->toDateString(),
        ], $overrides);
    }

    private function adult(array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'Wanjiru Example', 'age' => 19, 'email' => 'wanjiru.example@example.org', 'phone' => '0712 000 444',
            'organisation' => 'Sample University', 'media_consent' => 'opt_in',
            'participation_ack' => true, 'conduct_ack' => true, 'privacy_ack' => true,
        ], $overrides);
    }

    private function setting(string $key, mixed $value): void
    {
        $event = Event::current();
        $overrides = $event->overrides ?? [];
        data_set($overrides, $key, $value);
        $event->applyOverrides($overrides);
        Event::forgetCurrent();
    }

    // ---------------------------------------------------------------- school

    public function test_a_school_representative_confirms_their_students_in_one_form(): void
    {
        $before = Registration::where('role', 'teen')->count();
        $this->post('/school', $this->school())->assertRedirect('/school')
            ->assertSessionHas('school_done', fn ($d) => $d['code'] === 'S-0001' && count($d['students']) === 3 && $d['emailed'] && $d['noPhoto']);

        $grant = ConsentGrant::firstOrFail();
        $this->assertSame('online', $grant->source);
        $students = $grant->students;
        $this->assertCount(3, $students);
        $this->assertSame($before + 3, Registration::where('role', 'teen')->count());
        foreach ($students as $s) {
            $this->assertSame(['confirmed', 'school'], [$s->status, $s->consent_basis]);
            $this->assertNotNull($s->qr_token);
            $this->assertTrue($s->no_photos && $s->noPhotos());
            $this->assertSame('school', $s->consentStatus());
            $this->assertNull($s->guardian);
        }
        $this->assertSame([14, 15, 13], $students->pluck('age')->all());
        $this->assertSame('13-17', $students->first()->age_track);

        // The representative's email has the codes and initials, never full names.
        $mail = OutboundMessage::where('purpose', 'school_consent')->firstOrFail();
        $this->assertStringContainsString($students->first()->code.': Z. E., 14', $mail->body);
        $this->assertStringNotContainsString('Zawadi', $mail->body);
        $this->assertTrue(AuditLog::where('action', 'consent.school')->exists());
    }

    public function test_school_details_are_encrypted_and_only_the_lead_sees_the_representative(): void
    {
        $this->post('/school', $this->school());
        $raw = json_encode(DB::table('consent_grants')->first());
        foreach (['Sample High School', 'Juma Example', '254712000333', 'juma.example'] as $plain) {
            $this->assertStringNotContainsString($plain, $raw);
        }

        $this->as('organiser')->get('/admin/families/expected')->assertOk()
            ->assertInertia(fn ($p) => $p->where('school.grants.0.code', 'S-0001')->where('school.grants.0.students', 3)->where('school.grants.0.rep', null));
        $this->as('safeguarding_lead')->get('/admin/families/expected')->assertOk()
            ->assertInertia(fn ($p) => $p->where('school.grants.0.rep', fn ($rep) => str_contains($rep, 'Juma Example')));
    }

    public function test_the_school_form_checks_each_line_and_the_declaration(): void
    {
        $this->post('/school', $this->school(['students' => "Zawadi Example, 14\nAdult Example, 19\nNo Age Example"]))
            ->assertSessionHasErrors(['students' => 'Check line 2, 3: each line needs the student’s name and age, and ages are 5 to 17. Adults register for themselves.']);
        $this->post('/school', $this->school(['parents_ack' => false, 'rep_email' => '']))
            ->assertSessionHasErrors(['parents_ack', 'rep_email']);
        $this->assertSame(0, ConsentGrant::count());
    }

    public function test_bots_and_a_switched_off_path_are_turned_away(): void
    {
        $this->post('/school', $this->school(['website' => 'spam']))->assertRedirect('/school');
        $this->assertSame(0, ConsentGrant::count());

        $this->setting('consent.school', false);
        $this->get('/school')->assertNotFound();
        $this->post('/school', $this->school())->assertNotFound();
    }

    public function test_an_organiser_confirms_a_pre_registered_school_list(): void
    {
        $this->as('organiser')->post('/admin/families/expected', ['rows' => "Zawadi Example\tJuma Example (teacher)\tSample School list\n"
            ."Baraka Sample\tJuma Example (teacher)\tSample School list\nNeema Testchild\tHalima Example\tParent form\n"]);

        $data = $this->school(['students' => '', 'list' => 'Sample School list', 'track' => '13-17', 'rep_email' => '', 'form_ref' => 'SF-12']);
        $this->as('organiser')->post('/admin/families/school-consent', $data)
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'S-0001: 2 students confirmed'));

        $grant = ConsentGrant::firstOrFail();
        $this->assertSame(['desk', 'SF-12'], [$grant->source, $grant->form_ref]);
        $this->assertSame(2, ExpectedChild::whereNotNull('registration_id')->count());
        $this->assertSame('Neema Testchild', ExpectedChild::whereNull('registration_id')->firstOrFail()->child_name);
        $this->assertSame(['13-17', '13-17'], $grant->students->pluck('age_track')->all());
        $this->assertSame(0, OutboundMessage::where('purpose', 'school_consent')->count()); // no email given

        // The same list again: nobody is left waiting on it.
        $this->as('organiser')->post('/admin/families/school-consent', $data)->assertSessionHasErrors('list');
        // Judges and mentors cannot record consent.
        $this->as('judge')->post('/admin/families/school-consent', $data)->assertForbidden();
    }

    // ---------------------------------------------------------------- self

    public function test_an_adult_registers_and_consents_for_themselves(): void
    {
        $this->post('/participant', $this->adult())->assertRedirect('/participant')
            ->assertSessionHas('join_done', fn ($d) => str_starts_with($d['code'], 'T-') && str_contains($d['passUrl'], '/pass/'));

        $r = Registration::where('consent_basis', 'self')->firstOrFail();
        $this->assertSame(['teen', 'confirmed', Registration::ADULT_TRACK, 19], [$r->role, $r->status, $r->age_track, $r->age]);
        $this->assertSame('self', $r->consentStatus());
        $this->assertSame('Participant (18 or over)', $r->roleLabel());
        $this->assertFalse($r->noPhotos());
        $this->assertStringNotContainsString('Wanjiru', json_encode(DB::table('registrations')->where('id', $r->id)->first()));
        $this->assertTrue(OutboundMessage::where('purpose', 'self_registration')->exists());
    }

    public function test_under_the_age_of_majority_is_sent_to_a_parent_or_school(): void
    {
        $this->post('/participant', $this->adult(['age' => 17]))->assertSessionHasErrors(['age']);
        $this->setting('consent.age_of_majority', 21);
        $this->post('/participant', $this->adult(['age' => 19]))->assertSessionHasErrors(['age']);
        $this->assertSame(0, Registration::where('consent_basis', 'self')->count());

        $this->setting('consent.self', false);
        $this->get('/participant')->assertNotFound();
    }

    public function test_kiosk_mode_returns_to_a_blank_kiosk(): void
    {
        $this->get('/participant?kiosk=1')->assertOk()->assertInertia(fn ($p) => $p->component('Public/Join')->where('kiosk', true));
        $this->post('/participant', $this->adult(['kiosk' => 1]))->assertRedirect('/participant?kiosk=1');
    }

    public function test_adults_who_consented_for_themselves_are_in_the_team_draw(): void
    {
        $event = Event::current();
        $this->post('/participant', $this->adult());
        Registration::where('consent_basis', 'self')->update(['status' => 'checked_in', 'checked_in_at' => now()]);
        app(TeamDraw::class)->run($event);
        $this->assertNotNull(Registration::where('consent_basis', 'self')->firstOrFail()->team_id);
    }

    // ---------------------------------------------------------------- paper and reports

    public function test_the_paper_form_fast_path_records_the_form_number(): void
    {
        $this->as('organiser')->post('/admin/check-in/students', ['count' => 4, 'form_ref' => 'P-77', 'consent' => true])->assertSessionHas('added');
        $this->assertSame(4, Registration::where('consent_basis', 'paper')->where('consent_ref', 'P-77')->count());
        $this->assertTrue(AuditLog::where('action', 'consent.paper')->exists());

        $this->as('organiser')->post('/admin/check-in/students', ['count' => 1, 'consent' => true]);
        $this->assertSame(1, Registration::where('consent_basis', 'partner')->whereNull('consent_ref')->where('status', 'checked_in')->count());
    }

    public function test_the_registrations_csv_and_check_in_pace_include_the_new_paths(): void
    {
        $this->post('/school', $this->school());
        $csv = $this->as('organiser')->get('/admin/registrations/export')->assertOk()->getContent();
        $this->assertStringContainsString('consent_basis,consent_ref', $csv);
        $this->assertStringContainsString(',school,S-0001', $csv);

        $this->as('organiser')->get('/admin/check-in')->assertOk()->assertInertia(fn ($p) => $p->has('pace.perMinute')->has('pace.in'));
    }

    public function test_settings_switch_the_paths(): void
    {
        $this->assertTrue((bool) Event::current()->setting('consent.school'));
        $this->assertSame(18, (int) Event::current()->setting('consent.age_of_majority'));
    }

    public function test_purge_removes_school_consents(): void
    {
        $this->post('/school', $this->school());
        $this->artisan('genalpha:purge-personal-data', ['--force' => true])->assertSuccessful();
        $this->assertSame(0, ConsentGrant::count());
        $this->assertSame(3, Registration::where('consent_basis', 'school')->count()); // anonymous statistics stay
    }
}
