<?php

namespace Tests\Feature;

use App\Messaging\Messenger;
use App\Models\Event;
use App\Models\OutboundMessage;
use App\Models\User;
use App\Services\TwoFactor;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\TestCase;

/** Emails go out from the queue, not while the page waits (DECISIONS 142). */
class EmailQueueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        config(['queue.default' => 'database']);
        DB::table('jobs')->delete();
        OutboundMessage::query()->delete();
    }

    private function send(string $purpose = 'day0_reminder'): OutboundMessage
    {
        return app(Messenger::class)->send('parent@gmail.com', null, 'Hello', 'A secret link', $purpose);
    }

    private function work(): void
    {
        Artisan::call('queue:work', ['--once' => true, '--sleep' => 0]);
    }

    public function test_an_email_waits_in_the_queue_unreadable_and_then_goes(): void
    {
        $message = $this->send();
        $this->assertSame('queued', $message->status);
        $payload = DB::table('jobs')->value('payload');
        $this->assertStringNotContainsString('secret link', $payload);
        $this->assertStringNotContainsString('parent@gmail.com', $payload);

        $this->work();

        $this->assertSame('logged', $message->fresh()->status); // the tests' mailer delivers nothing
        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_it_goes_for_an_event_that_is_not_the_workers_own(): void
    {
        $message = $this->send();
        $other = Event::query()->create([...Event::current()->replicate()->getAttributes(), 'slug' => 'another-event']);
        Event::use($other);
        $this->work();

        $this->assertSame('logged', OutboundMessage::anyEvent()->find($message->id)->status);
    }

    public function test_a_failed_email_is_tried_three_times_before_it_says_so(): void
    {
        Mail::shouldReceive('raw')->times(3)->andThrow(new RuntimeException('451 try later'));
        $message = $this->send();

        $this->work();
        $this->assertSame('queued', $message->fresh()->status);
        $this->work();
        $this->travel(61)->seconds();
        $this->work();
        $this->assertSame('queued', $message->fresh()->status);
        $this->travel(301)->seconds();
        $this->work();

        $this->assertSame('failed', $message->fresh()->status);
        $this->assertSame('451 try later', $message->fresh()->provider_response);
        $this->assertSame(0, DB::table('jobs')->count() + DB::table('failed_jobs')->count());
    }

    public function test_an_email_to_someone_erased_meanwhile_is_not_sent(): void
    {
        Mail::shouldReceive('raw')->never();
        $this->send()->delete();
        $this->work();
        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_a_sign_in_code_does_not_wait(): void
    {
        $user = User::query()->withRole(['organiser'])->first();
        $user->forceFill(['email' => 'organiser@gmail.com'])->save();
        app(TwoFactor::class)->sendEmailCode($user);

        $this->assertSame('logged', OutboundMessage::query()->where('purpose', 'two_factor_code')->value('status'));
        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_the_messages_page_says_how_many_are_waiting(): void
    {
        $this->send();
        $this->send();
        $this->actingAs(User::query()->withRole(['organiser'])->first())->withSession(['auth.strong' => true])->get('/admin/messages')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('counts.queued', 2));
    }

    public function test_nothing_is_queued_when_the_records_were_not_saved(): void
    {
        try {
            DB::transaction(function () {
                $this->send();
                throw new RuntimeException('no');
            });
        } catch (RuntimeException) {
        }
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, OutboundMessage::query()->count());
    }
}
