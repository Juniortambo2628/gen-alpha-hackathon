<?php

namespace Tests\Feature;

use App\Models\OutboundMessage;
use App\Models\Registration;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class CertificateAndExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function user(string $role): User
    {
        return User::withRole($role)->first();
    }

    private function teen(): Registration
    {
        return Registration::where('role', 'teen')->where('status', 'confirmed')->orderBy('code')->first();
    }

    public function test_certificate_only_for_teens_who_were_checked_in(): void
    {
        $teen = $this->teen();
        $this->get("/pass/{$teen->qr_token}/certificate.pdf")->assertNotFound();
        $this->get("/pass/{$teen->qr_token}")->assertInertia(fn ($p) => $p->where('certificateUrl', null));

        $teen->update(['status' => 'checked_in', 'checked_in_at' => now()]);
        $res = $this->get("/pass/{$teen->qr_token}/certificate.pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $res->getContent());
        $this->get("/pass/{$teen->qr_token}")->assertInertia(fn ($p) => $p->where('certificateUrl', route('pass.certificate', $teen->qr_token)));

        $this->get('/pass/not-a-token/certificate.pdf')->assertNotFound();
    }

    public function test_certificate_links_are_sent_once_per_guardian(): void
    {
        $teen = $this->teen();
        $teen->update(['status' => 'checked_in', 'checked_in_at' => now()]);
        $checkedIn = Registration::where('role', 'teen')->where('status', 'checked_in')->count();

        $this->actingAs($this->user('judge'))->post('/admin/certificates/send')->assertForbidden();

        $this->confirmed()->actingAs($this->user('organiser'))->post('/admin/certificates/send')->assertRedirect();
        $this->assertSame($checkedIn, OutboundMessage::where('purpose', 'certificate')->count());
        $message = OutboundMessage::where('purpose', 'certificate')->where('registration_id', $teen->id)->first();
        $this->assertStringContainsString(route('pass.certificate', $teen->qr_token), $message->body);

        $this->confirmed()->actingAs($this->user('organiser'))->post('/admin/certificates/send');
        $this->assertSame($checkedIn, OutboundMessage::where('purpose', 'certificate')->count());
    }

    public function test_handover_pdf_and_export_are_for_organisers_and_carry_no_names(): void
    {
        $this->actingAs($this->user('judge'))->get('/admin/handover.pdf')->assertForbidden();
        $this->actingAs($this->user('mentor'))->get('/admin/export/lawyers-hub.zip')->assertForbidden();

        $pdf = $this->confirmed()->actingAs($this->user('organiser'))->get('/admin/handover.pdf')->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $res = $this->confirmed()->actingAs($this->user('organiser'))->get('/admin/export/lawyers-hub.zip')->assertOk();
        $path = $res->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true);
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        sort($names);
        $this->assertSame(['README.txt', 'childrens-declaration-on-ai.pdf', 'feedback.csv', 'handover-report.csv', 'handover-report.pdf', 'judging-scores.csv', 'pitch-decks.csv', 'pitch-decks.pdf', 'registrations-codes-only.csv', 'room-votes.csv'], $names);

        $registrations = $zip->getFromName('registrations-codes-only.csv');
        $this->assertStringContainsString('T-0001', $registrations);
        foreach (['registrations-codes-only.csv', 'handover-report.csv', 'judging-scores.csv', 'pitch-decks.csv', 'room-votes.csv', 'feedback.csv', 'README.txt'] as $file) {
            $text = $zip->getFromName($file);
            $this->assertStringNotContainsString('Amani', $text, $file);
            $this->assertStringNotContainsString('Sample Parent', $text, $file);
            $this->assertStringNotContainsString('@genalpha', $text, $file);
        }
        $zip->close();
    }

    public function test_checkin_sheet_is_for_organisers(): void
    {
        $this->actingAs($this->user('judge'))->get('/admin/check-in/sheet.pdf')->assertForbidden();
        $res = $this->actingAs($this->user('organiser'))->get('/admin/check-in/sheet.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $res->getContent());
    }

    public function test_purge_waits_for_the_deletion_date_when_scheduled(): void
    {
        $this->travelTo('2027-02-08 02:30');
        $this->artisan('genalpha:purge-personal-data --if-due')->assertExitCode(0);
        $this->assertNotNull(Registration::where('code', 'T-0001')->first()->first_name);
        $this->artisan('genalpha:purge-personal-data')->assertExitCode(1);
    }
}
