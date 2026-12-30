<?php

namespace App\Support;

use App\Models\Event;
use App\Models\SiteContent;
use App\Services\IdeasPage;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * What a shared link shows in WhatsApp, Facebook or X (DECISIONS 154): the title, words and picture in the page's
 * <head>. Those apps read the server's HTML, run no JavaScript and keep no cookies. So `forPage` writes them into
 * every page, and `forLink` answers an app that reads an event's link (/e/{slug}/…), which would otherwise lose the
 * event on the way to the page's short address.
 *
 * Only the event's public pages speak for themselves. Everything else (a pass, a parent's consent link, a team or
 * staff screen) gets the event's name and day, and never its own address: that address can carry a secret.
 */
final class LinkPreview
{
    /** The apps that read a link to draw its preview. Not the browsers inside those apps: a person uses those. */
    private const READERS = '~facebookexternalhit|facebookcatalog|^WhatsApp/|Twitterbot|LinkedInBot|Slackbot|Slack-ImgProxy|TelegramBot|Discordbot|SkypeUriPreview|Pinterestbot~i';

    /** The event's public pages: address => [component, copy, title]. Titles as in resources/js/Pages/Public. */
    private const PAGES = [
        '' => ['Public/Home', 'home', null],
        'how-it-works' => ['Public/HowItWorks', 'how', 'How it works'],
        'parents' => ['Public/Parents', 'parents', 'For parents'],
        'privacy' => ['Public/Privacy', 'privacy', 'Privacy policy'],
        'register' => ['Public/Register', 'register', 'Register'],
        'ideas' => ['Public/Ideas', null, 'What happened to our ideas'],
    ];

    /** Hatua's own page: the same words as resources/js/Hatua/site.jsx (a test holds them together). */
    public const HATUA = [
        'title' => 'Hatua · every step of your hackathon',
        'description' => 'Run a hackathon for schools from sign-up to stage: registration and consent, teams, the challenge, judging, pitches and certificates. Plans from free.',
    ];

    public static function reader(Request $request): bool
    {
        return preg_match(self::READERS, (string) $request->userAgent()) === 1;
    }

    /**
     * The preview of the page being sent, from what is on it already.
     *
     * @param  array{component: string, props: array<string, mixed>}  $page  the Inertia page
     * @return array{title: string, description: string, site: string, image: string, large: bool, url: ?string}
     */
    public static function forPage(array $page): array
    {
        $component = $page['component'];
        $props = $page['props'] ?? [];
        if ($component === 'Hatua/Home') {
            return self::HATUA + ['site' => 'Hatua', 'image' => url('/share/hatua.jpg'), 'large' => true, 'url' => url('/')];
        }
        // Signing in or up is to the site or the organisation, not to an event (as the browser's tab says).
        if (str_starts_with($component, 'Auth/')) {
            $name = (string) data_get($props, 'brand.logoAlt');

            return self::finish($name, '', $name, null);
        }
        foreach (self::PAGES as $path => [$name]) {
            if ($name === $component) {
                return self::event($path, (array) data_get($props, 'content', []), (array) data_get($props, 'event', []), data_get($props, 'eventSlug'));
            }
        }

        return self::event(null, [], (array) data_get($props, 'event', []), null);
    }

    /** The preview of an event's link, for the event now in use. */
    public static function forLink(Event $event, string $path): array
    {
        $path = trim($path, '/');
        $page = self::PAGES[$path] ?? null;
        if ($path === 'register' && $event->registrationClosed()) {
            $page = null;
        }

        return self::event($page ? $path : null, $page && $page[1] ? SiteContent::get($page[1]) : [], $event->publicFacts(), $event->slug);
    }

    /** @param  ?string  $path  one of PAGES, or null for any other page */
    private static function event(?string $path, array $content, array $facts, ?string $slug): array
    {
        $name = (string) ($facts['name'] ?? '');
        $day = implode(' · ', array_filter([$facts['date_label'] ?? null, $facts['venue'] ?? null]));
        $title = $path === null ? null : self::PAGES[$path][2];
        $words = $content['intro'] ?? '';
        if ($path === 'register' && ! config('genalpha.public_signup')) {
            [$title, $words] = ['How to take part', $content['closed_intro'] ?? ''];
        }
        if ($path === 'ideas') {
            // Nothing is said about the teams' ideas until an organiser publishes them.
            $words = IdeasPage::published(Event::current()) ? "The teams' ideas from {$name} and the response." : '';
        }

        return self::finish(
            implode(' · ', array_filter([$title, $name, $title ? null : ($facts['date_label'] ?? null)])),
            $words ?: $day,
            $name,
            // The short address shows whichever event a browser chose last, so the event's own link is the one to give.
            $path === null || ! $slug ? null : url(rtrim("/e/{$slug}/{$path}", '/')),
        );
    }

    private static function finish(string $title, string $words, string $site, ?string $url): array
    {
        $brand = Brand::current();
        // An organisation's own logo, else the site's picture (1200 x 630).
        $own = ! in_array($brand['logo'], array_column(config('hatua.brands'), 'logo'), true);

        return [
            'title' => $title,
            'description' => Str::limit(Str::squish(strip_tags($words)), 200, '…'),
            'site' => $site,
            'image' => url($own ? $brand['logo'] : (config('hatua.install') === 'genalpha' ? '/share/toto-tech-fest.jpg' : '/share/hatua.jpg')),
            'large' => ! $own,
            'url' => $url,
        ];
    }
}
