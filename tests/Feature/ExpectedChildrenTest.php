<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ExpectedChild;
use App\Models\Household;
use App\Models\OutboundMessage;
use App\Models\Registration;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** DECISIONS 105: children pre-registered from school lists, completed at the desk. Made-up people only. */
class ExpectedChildrenTest extends TestCase
{
    use RefreshDatabase;

    private const PASTE = " \tParent/guardian\tSource\n"
        ."Zawadi Example\tJuma Example (teacher)\tSample School list\n"
        ."Baraka Sample\tJuma Example (teacher)\tSample School list; check spelling\n"
        ."\tAmina Example\tParent form; no child named\n"
        ."Neema Testchild\tHalima Example\tParent form\n";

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

    private function family(array $children, array $overrides = []): array
    {
        return array_merge([
            'parent_first_name' => 'Amina', 'parent_last_name' => 'Testparent',
            'parent_phone' => '0712 000 111', 'parent_email' => '',
            'relationship' => 'mother', 'relationship_other' => '',
            'residence' => 'Nairobi', 'mobilising_partner' => 'Sample School',
            'emergency_name' => 'Juma Sample', 'emergency_phone' => '+254 711 000 222',
            'children' => $children,
            'parent_accompanies' => 'yes', 'media_consent' => 'opt_in',
            'participation_ack' => true, 'safeguarding_ack' => true, 'privacy_ack' => true,
            'signed_name' => 'Amina Testparent', 'signed_on' => now('Africa/Nairobi')->toDateString(),
        ], $overrides);
    }

    public function test_pasted_rows_become_waiting_children_without_a_pass_or_consent(): void
    {
        $registrations = Registration::count();
        $this->as('organiser')->post('/admin/families/expected', ['rows' => self::PASTE])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Added 3 children') && str_contains($m, '1 row has no child’s name and was left out'));

        $this->assertSame(['E-0001', 'E-0002', 'E-0003'], ExpectedChild::orderBy('id')->pluck('code')->all());
        $first = ExpectedChild::orderBy('id')->first();
        $this->assertSame(['Zawadi Example', 'Juma Example (teacher)', 'Sample School list', 'Sample School'], [$first->child_name, $first->contact_name, $first->note, $first->partner()]);
        $this->assertNull($first->registration_id);
        // Only expected: nobody gets a code to check in with, and nobody is messaged.
        $this->assertSame($registrations, Registration::count());
        $this->assertSame(0, OutboundMessage::count());
        $this->assertTrue(AuditLog::where('action', 'expected.imported')->exists());

        // Pasting the same sheet again adds nothing.
        $this->as('organiser')->post('/admin/families/expected', ['rows' => self::PASTE])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Added 0 children') && str_contains($m, '3 already on it'));
        $this->assertSame(3, ExpectedChild::count());
    }

    public function test_names_are_encrypted_at_rest(): void
    {
        $this->as('organiser')->post('/admin/families/expected', ['rows' => self::PASTE]);
        $raw = DB::table('expected_children')->get()->map(fn ($r) => json_encode($r))->implode(' ');
        foreach (['Zawadi', 'Juma Example', 'Sample School'] as $plain) {
            $this->assertStringNotContainsString($plain, $raw);
        }
    }

    public function test_organisers_see_initials_and_a_full_name_only_for_what_they_search(): void
    {
        $this->as('organiser')->post('/admin/families/expected', ['rows' => self::PASTE]);

        $list = $this->as('organiser')->get('/admin/families/expected')->assertOk();
        $list->assertInertia(fn ($p) => $p->component('Admin/Expected')->where('canSeeNames', false)
            ->where('rows.0.child', 'Z. E.')->where('rows.0.contact', 'J. E. (teacher)')->where('rows.0.prefill', null)
            ->where('summary.waiting', 3)->where('summary.lists', 1));
        $this->assertStringNotContainsString('Zawadi', $list->getContent());

        // Two letters are not a search; three are, and match the start of a word.
        $this->as('organiser')->get('/admin/families/expected?q=za')->assertInertia(fn ($p) => $p->where('searching', false)->has('rows', 3));
        $found = $this->as('organiser')->get('/admin/families/expected?q=zaw')->assertOk();
        $found->assertInertia(fn ($p) => $p->where('searching', true)->has('rows', 1)->where('rows.0.child', 'Zawadi Example')
            ->where('rows.0.prefill.name', 'Zawadi Example')->where('rows.0.prefill.partner', 'Sample School')->where('rows.0.prefill.code', 'E-0001'));
        $this->assertStringNotContainsString('Baraka', $found->getContent());
        $this->as('organiser')->get('/admin/families/expected?q=EXAMPLE')->assertInertia(fn ($p) => $p->has('rows', 1));
        $this->as('organiser')->get('/admin/families/expected?q=xample')->assertInertia(fn ($p) => $p->has('rows', 0));
    }

    public function test_the_lead_sees_every_name_and_judges_and_mentors_are_kept_out(): void
    {
        $this->as('organiser')->post('/admin/families/expected', ['rows' => self::PASTE]);
        $this->as('safeguarding_lead')->get('/admin/families/expected')
            ->assertInertia(fn ($p) => $p->where('canSeeNames', true)->where('rows.1.child', 'Baraka Sample')->where('rows.1.prefill.name', 'Baraka Sample'));
        foreach (['judge', 'mentor'] as $role) {
            $this->as($role)->get('/admin/families/expected')->assertForbidden();
            $this->as($role)->post('/admin/families/expected', ['rows' => self::PASTE])->assertForbidden();
        }
    }

    public function test_registering_from_the_list_links_the_child_and_closes_the_entry(): void
    {
        $this->as('organiser')->post('/admin/families/expected', ['rows' => self::PASTE]);
        [$a, $b] = ExpectedChild::orderBy('id')->take(2)->get();

        $this->as('organiser')->post('/admin/families', $this->family([
            ['name' => 'Zawadi Example', 'age' => 7, 'track' => '5-8', 'expected_id' => $a->id],
            ['name' => 'Baraka Sample', 'age' => 14, 'track' => '13-17', 'expected_id' => $b->id],
        ]))->assertRedirect('/admin/families')->assertSessionHasNoErrors();

        $family = Household::with('children')->sole();
        $this->assertSame($family->children[0]->id, $a->fresh()->registration_id);
        $this->assertSame($family->children[1]->id, $b->fresh()->registration_id);
        $this->as('organiser')->get('/admin/families/expected')->assertInertia(fn ($p) => $p->where('summary.registered', 2)->where('summary.waiting', 1)
            ->where('rows.0.status', 'Registered '.$family->children[0]->code)->where('rows.0.waiting', false));

        // The same entry cannot be registered twice, and a registered child cannot be taken off.
        $this->as('organiser')->post('/admin/families', $this->family([['name' => 'Zawadi Example', 'age' => 7, 'track' => '5-8', 'expected_id' => $a->id]]))
            ->assertSessionHasErrors('children.0.expected_id');
        $this->assertSame(1, Household::count());
        $this->as('organiser')->delete("/admin/families/expected/{$a->id}")->assertStatus(422);
    }

    public function test_one_entry_twice_on_a_form_is_refused_and_the_public_form_cannot_close_entries(): void
    {
        $this->as('organiser')->post('/admin/families/expected', ['rows' => self::PASTE]);
        $a = ExpectedChild::orderBy('id')->first();
        $this->as('organiser')->post('/admin/families', $this->family([
            ['name' => 'Zawadi Example', 'age' => 7, 'track' => '5-8', 'expected_id' => $a->id],
            ['name' => 'Zawadi Example', 'age' => 7, 'track' => '5-8', 'expected_id' => $a->id],
        ]))->assertSessionHasErrors('children.1.expected_id');

        auth()->logout();
        $this->post('/family', $this->family([['name' => 'Zawadi Example', 'age' => 7, 'track' => '5-8', 'expected_id' => $a->id]], ['website' => '']))
            ->assertRedirect('/family');
        $this->assertSame(1, Household::count());
        $this->assertNull($a->fresh()->registration_id);
    }

    public function test_a_waiting_child_can_be_taken_off(): void
    {
        $this->as('organiser')->post('/admin/families/expected', ['rows' => self::PASTE]);
        $a = ExpectedChild::orderBy('id')->first();
        $this->as('organiser')->delete("/admin/families/expected/{$a->id}")->assertRedirect();
        $this->assertSame(2, ExpectedChild::count());
        $this->assertTrue(AuditLog::where('action', 'expected.removed')->where('subject', 'E-0001')->exists());
    }

    public function test_too_many_rows_or_too_long_a_name_are_refused(): void
    {
        $this->as('organiser')->post('/admin/families/expected', ['rows' => str_repeat("Child Example\tParent Example\tList\n", 501)])
            ->assertSessionHasErrors('rows');
        $this->assertSame(0, ExpectedChild::count());
        $this->as('organiser')->post('/admin/families/expected', ['rows' => str_repeat('x', 101)."\tParent Example\n"])->assertSessionHasErrors('rows');
        $this->assertSame(0, ExpectedChild::count());
    }

    public function test_reset_and_purge_remove_the_list(): void
    {
        $this->as('organiser')->post('/admin/families/expected', ['rows' => self::PASTE]);
        config(['genalpha.seed_demo_data' => false]);
        $this->artisan('genalpha:reset-registrations', ['--force' => true])->assertSuccessful();
        $this->assertSame(0, ExpectedChild::count());

        $this->as('organiser')->post('/admin/families/expected', ['rows' => self::PASTE]);
        $this->artisan('genalpha:purge-personal-data', ['--force' => true])->assertSuccessful();
        $this->assertSame(0, ExpectedChild::count());
    }
}
