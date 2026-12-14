<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\Plans;
use App\Support\Audit;
use App\Support\Brand;
use App\Support\OrgProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Branding (ROADMAP-V5 B2, DECISIONS 121): the organisation's name, two colours, two logos and a favicon, used on
 * every event it runs. Colours people could not read are refused, with the reason.
 */
class BrandingController extends Controller
{
    private const HEX = 'regex:/^#[0-9A-Fa-f]{6}$/';

    public function edit(): Response
    {
        $org = Event::current()->organisation;

        return Inertia::render('Admin/Branding', [
            'organisation' => ['name' => $org->name, 'slug' => $org->slug],
            'current' => Brand::of($org),
            'set' => collect($org->brand ?? [])->map(fn () => true),
            'defaults' => Brand::defaults(),
            'files' => Brand::FILES,
            'profile' => [
                'email_name' => OrgProfile::get('email_name', '', $org),
                'reply_to' => OrgProfile::get('reply_to', '', $org),
                'privacy_email' => OrgProfile::get('privacy_email', '', $org),
                'footer_about' => OrgProfile::get('footer_about', '', $org),
                'footer_place' => OrgProfile::get('footer_place', '', $org),
                'partners_custom' => isset($org->profile['partners']),
                'partners' => array_map(fn ($p) => ['name' => $p['name'], 'src' => $p['src'], 'header' => $p['header']], OrgProfile::partners($org)),
            ],
            // What each falls back to when left empty.
            'fallbacks' => [
                'email_name' => (string) config('mail.from.name'),
                'contact_email' => (string) Event::current()->setting('contact_email'),
            ],
            'maxPartners' => OrgProfile::MAX_PARTNERS,
            'addresses' => DomainController::props($org),
        ]);
    }

    /**
     * The organisation's emails, footer, partners and privacy contact (DECISIONS 122). Emails still come from the
     * install's address, so they keep passing its domain's checks; only the name shown and the reply-to change.
     */
    public function profile(Request $request): RedirectResponse
    {
        $org = Event::current()->organisation;
        if ($no = Plans::refusal($org, 'branding')) {
            return back()->with('error', $no); // DECISIONS 131
        }
        $data = $request->validate([
            'email_name' => ['nullable', 'string', 'max:80', 'not_regex:/[\r\n<>"]/'],
            'reply_to' => ['nullable', 'email', 'max:150'],
            'privacy_email' => ['nullable', 'email', 'max:150'],
            'footer_about' => ['nullable', 'string', 'max:400'],
            'footer_place' => ['nullable', 'string', 'max:120'],
            'partners_custom' => ['boolean'],
            'partners' => ['array', 'max:'.OrgProfile::MAX_PARTNERS],
            'partners.*.name' => ['required', 'string', 'max:120'],
            'partners.*.logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:min_height=24,max_width=3000,max_height=3000'],
            'partners.*.src' => ['nullable', 'string', 'max:200'],
            'partners.*.header' => ['boolean'],
        ], [
            'email_name.not_regex' => 'Use letters, numbers and spaces only.',
            'partners.max' => 'Add at most '.OrgProfile::MAX_PARTNERS.' partners.',
            'partners.*.name.required' => 'Give each partner its name: it is read out to people who cannot see the logo.',
        ]);

        $profile = $org->profile ?? [];
        foreach (['email_name', 'reply_to', 'privacy_email', 'footer_about', 'footer_place'] as $key) {
            $value = trim((string) ($data[$key] ?? ''));
            if ($value === '') {
                unset($profile[$key]);
            } else {
                $profile[$key] = $key === 'reply_to' || $key === 'privacy_email' ? strtolower($value) : $value;
            }
        }

        $old = array_column($profile['partners'] ?? [], 'file');
        if ($request->boolean('partners_custom')) {
            $mine = collect(OrgProfile::partners($org))->pluck('src')->all();
            $list = [];
            foreach ($data['partners'] ?? [] as $i => $row) {
                $entry = ['name' => trim($row['name']), 'header' => (bool) ($row['header'] ?? false)];
                if ($file = $request->file("partners.$i.logo")) {
                    $entry['file'] = $this->store($file, 'partner', $org->id);
                } elseif (($src = $row['src'] ?? null) && in_array($src, $mine, true)) {
                    // A logo already in the list: an uploaded one keeps its file, one of ours keeps its path.
                    $file = collect($profile['partners'] ?? [])->first(fn ($p) => isset($p['file']) && route('brand.file', ['organisation' => $org->slug, 'name' => $p['file']], false) === $src);
                    $file ? $entry['file'] = $file['file'] : $entry['src'] = $src;
                } else {
                    throw ValidationException::withMessages(["partners.$i.logo" => 'Add a logo for '.($entry['name'] ?: 'this partner').'.']);
                }
                if (isset($entry['src']) && ! in_array($entry['src'], OrgProfile::ownLogos(), true)) {
                    throw ValidationException::withMessages(["partners.$i.logo" => 'Add a logo for '.$entry['name'].'.']);
                }
                $list[] = $entry;
            }
            $profile['partners'] = $list;
        } else {
            unset($profile['partners']);
        }
        foreach (array_diff($old, array_column($profile['partners'] ?? [], 'file')) as $gone) {
            Storage::disk('local')->delete("brand/{$org->id}/{$gone}");
        }

        $org->forceFill(['profile' => $profile ?: null])->save();
        Audit::record('brand.profile', null, ['partners' => count($profile['partners'] ?? []), 'custom_partners' => isset($profile['partners'])]);

        return back()->with('success', 'Saved. New emails, the footer and the privacy details use it now.');
    }

    public function update(Request $request): SymfonyResponse
    {
        if ($no = Plans::refusal(Event::current()->organisation, 'branding')) {
            return back()->with('error', $no); // DECISIONS 131
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'ink' => ['nullable', self::HEX],
            'accent' => ['nullable', self::HEX],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:min_height=32,max_width=3000,max_height=3000'],
            'logo_dark' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:min_height=32,max_width=3000,max_height=3000'],
            'favicon' => ['nullable', 'file', 'mimes:png', 'max:512', 'dimensions:ratio=1,min_width=32,max_width=1024'],
            'clear' => ['array'],
            'clear.*' => [Rule::in(array_merge(array_keys(Brand::FILES), ['colours']))],
        ], [
            'ink.regex' => 'Give the colour as # and six hex digits, like #0A2B5C.',
            'accent.regex' => 'Give the colour as # and six hex digits, like #0563C0.',
            'favicon.dimensions' => 'The tab icon must be a square PNG, 32 to 1024 pixels wide.',
            '*.dimensions' => 'Logos are 32 pixels high or more, and 3000 pixels or less each way.',
        ]);

        $org = Event::current()->organisation;
        $brand = $org->brand ?? [];
        $clear = $data['clear'] ?? [];

        if (in_array('colours', $clear, true)) {
            unset($brand['ink'], $brand['accent']);
        } elseif (($data['ink'] ?? null) || ($data['accent'] ?? null)) {
            $ink = strtoupper($data['ink'] ?? $brand['ink'] ?? Brand::defaults()['ink']);
            $accent = strtoupper($data['accent'] ?? $brand['accent'] ?? Brand::defaults()['accent']);
            if ($problems = Brand::problems($ink, $accent)) {
                throw ValidationException::withMessages(['colours' => 'Some text would be hard to read. '.implode('. ', $problems).'. Pick a darker colour.']);
            }
            $brand['ink'] = $ink;
            $brand['accent'] = $accent;
        }

        $changed = [];
        foreach (array_keys(Brand::FILES) as $key) {
            if (in_array($key, $clear, true) || $request->file($key)) {
                if (isset($brand[$key])) {
                    Storage::disk('local')->delete("brand/{$org->id}/{$brand[$key]}");
                    unset($brand[$key]);
                }
                $changed[] = $key;
            }
            if ($file = $request->file($key)) {
                $brand[$key] = $this->store($file, $key, $org->id);
            }
        }

        $org->forceFill(['name' => trim($data['name']), 'brand' => $brand ?: null])->save();
        Brand::forget();
        Audit::record('brand.saved', null, ['files' => $changed, 'colours' => isset($brand['ink'])]);

        session()->flash('success', 'Branding saved. Every page of your events uses it now.');

        // A full page load: the colours are written into the page head, which an Inertia visit keeps.
        return Inertia::location(route('admin.branding'));
    }

    private function store(UploadedFile $file, string $key, int $org): string
    {
        $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$file->getMimeType()] ?? abort(422, 'PNG, JPEG or WebP only.');
        $name = $key.'-'.substr(hash_file('sha256', $file->getRealPath()), 0, 16).'.'.$ext;
        $file->storeAs("brand/{$org}", $name, 'local');

        return $name;
    }
}
