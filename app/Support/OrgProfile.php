<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Organisation;
use App\Models\SiteContent;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * What an organisation says about itself (ROADMAP-V5 B2, DECISIONS 122): the name its emails come from and where
 * replies go, its footer, its partners' logos and who to ask about personal data. Anything not set falls back to the
 * event's contact details; the install's own organisation also keeps its partners from before.
 */
final class OrgProfile
{
    /** At most this many partner logos. */
    public const MAX_PARTNERS = 8;

    /** The install's own partners (DECISIONS 100), shown until its organisation sets its own list. */
    private const OWN_PARTNERS = [
        ['name' => 'Africa Law Tech Festival 2026', 'src' => '/brand/altf-2026.png', 'header' => true],
        ['name' => 'Lawyers Hub', 'src' => '/brand/lawyershub-logo.png', 'header' => true],
        ['name' => 'Republic of Kenya, Ministry of Gender, Culture and Children Services, State Department for Children Services',
            'src' => '/brand/state-department-children-services.png', 'header' => false, 'tall' => true, 'altKey' => 'state_department_alt'],
        ['name' => 'Moringa School', 'src' => '/brand/moringa-logo.png', 'header' => false],
    ];

    public static function organisation(): ?Organisation
    {
        try {
            return Event::current()->organisation;
        } catch (Throwable) {
            return null;
        }
    }

    public static function get(string $key, mixed $default = null, ?Organisation $org = null): mixed
    {
        $org ??= self::organisation();
        $value = $org?->profile[$key] ?? null;

        return $value === null || $value === '' ? $default : $value;
    }

    /** The name emails come from: the organisation's choice, else the install's (MAIL_FROM_NAME). */
    public static function mailName(): string
    {
        return (string) self::get('email_name', config('mail.from.name'));
    }

    /** Where replies go: the organisation's choice, else the event's contact email. */
    public static function replyTo(): ?string
    {
        $event = rescue(fn () => Event::current()->setting('contact_email'), null, false);

        return filter_var(self::get('reply_to', $event), FILTER_VALIDATE_EMAIL) ?: null;
    }

    /** Who to ask about personal data: the organisation's privacy email, else the event's contact email. */
    public static function privacyEmail(): ?string
    {
        $event = rescue(fn () => Event::current()->setting('contact_email'), null, false);

        return filter_var(self::get('privacy_email', $event), FILTER_VALIDATE_EMAIL) ?: null;
    }

    /**
     * The partner logos for the footer (and, those marked so, the header).
     *
     * @return list<array{name: string, src: string, header: bool, tall?: bool}>
     */
    public static function partners(?Organisation $org = null): array
    {
        $org ??= self::organisation();
        $set = $org?->profile['partners'] ?? null;
        if ($set === null) {
            if (! self::festival($org)) {
                return [];
            }
            $common = rescue(fn () => SiteContent::get('common'), [], false);

            return array_map(fn ($p) => ['name' => isset($p['altKey']) ? ($common[$p['altKey']] ?? $p['name']) : $p['name']]
                + array_diff_key($p, ['altKey' => true, 'name' => true]), self::OWN_PARTNERS);
        }

        return array_map(fn ($p) => [
            'name' => $p['name'],
            // An uploaded logo, or one of the install's own (kept from the default list).
            'src' => isset($p['file']) ? route('brand.file', ['organisation' => $org->slug, 'name' => $p['file']], false) : $p['src'],
            'header' => (bool) ($p['header'] ?? false),
        ], $set);
    }

    /** Whether this is Toto Tech Fest's own organisation on the GenAlpha site (not on the Hatua site, DECISIONS 123). */
    public static function festival(?Organisation $org): bool
    {
        return config('hatua.install') === 'genalpha' && (! $org || $org->slug === config('hatua.organisation.slug'));
    }

    /** The install's own partner logos, which its organisation may keep in a list of its own. */
    public static function ownLogos(): array
    {
        return config('hatua.install') === 'genalpha' ? array_column(self::OWN_PARTNERS, 'src') : [];
    }

    /**
     * The logos on certificates and the hand-over report: the festival's partners on its own, else the logo the
     * organisation uploaded, if any (DECISIONS 143). Images only as data URIs, as dompdf needs them.
     *
     * @return array{top: list<array{src: string, alt: string}>, side: ?array{src: string, alt: string}}
     */
    public static function pdfLogos(): array
    {
        $org = self::organisation();
        if (self::festival($org)) {
            return [
                'top' => [
                    ['src' => Pdf::image('brand/altf-2026.png'), 'alt' => 'Africa Law Tech Festival 2026'],
                    ['src' => Pdf::image('brand/lawyershub-logo.png'), 'alt' => 'Lawyers Hub'],
                ],
                'side' => ['src' => Pdf::image('brand/state-department-children-services.png'), 'alt' => 'State Department for Children Services'],
            ];
        }
        $file = $org?->brand['logo'] ?? null;
        $path = "brand/{$org?->id}/{$file}";

        return [
            'top' => $file && Storage::disk('local')->exists($path)
                ? [['src' => 'data:'.Storage::disk('local')->mimeType($path).';base64,'.base64_encode((string) Storage::disk('local')->get($path)), 'alt' => $org->name]]
                : [],
            'side' => null,
        ];
    }

    /** What every page gets (the shared Inertia prop `org`). */
    public static function shared(): array
    {
        $org = self::organisation();

        return [
            'name' => $org?->name ?? (string) config('hatua.organisation.name'),
            // The GenAlpha site's own organisation: some wording from its paper forms names its festival too.
            'own' => self::festival($org),
            'privacyEmail' => self::privacyEmail(),
            'footerAbout' => self::get('footer_about', null, $org),
            'footerPlace' => self::get('footer_place', null, $org),
            'partners' => self::partners($org),
        ];
    }
}
