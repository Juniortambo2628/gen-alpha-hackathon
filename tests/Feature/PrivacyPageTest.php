<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** The public privacy policy: reachable from every page, and it states the safeguarding rules the platform keeps. */
class PrivacyPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_privacy_policy_is_public_and_complete(): void
    {
        $this->get('/privacy')->assertOk()->assertInertia(fn ($p) => $p
            ->component('Public/Privacy')
            ->where('content.eyebrow', 'Privacy policy')
            ->where('content.sections', fn ($s) => collect($s)->pluck('id')->values()->all() === [
                'who-we-are', 'what-we-collect', 'what-we-never-collect', 'why-we-use-it', 'who-can-see-it',
                'sharing', 'how-long', 'security', 'cookies', 'your-rights',
            ])
            ->where('event.contact_email', config('event.contact_email')));
    }

    public function test_it_states_the_deletion_date_from_the_event_and_the_no_photo_rule(): void
    {
        $page = $this->get('/privacy')->viewData('page')['props']['content'];
        $text = json_encode($page);
        $date = Carbon::parse(config('event.data_deletion_date'))->format('j F Y');
        $this->assertStringContainsString($date, $text, 'the policy must give the real deletion date');
        $this->assertStringContainsString('No photos of teens', $text);
        $this->assertStringContainsString('only the Safeguarding Lead', $text);
    }

    public function test_the_footer_links_to_it(): void
    {
        $this->get('/')->assertInertia(fn ($p) => $p->where('common.footer_links', fn ($l) => collect($l)->contains('href', '/privacy')));
    }
}
