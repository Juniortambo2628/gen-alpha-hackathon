<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Support\Audit;
use App\Support\Brand;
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
            'defaults' => Brand::DEFAULTS,
            'files' => Brand::FILES,
        ]);
    }

    public function update(Request $request): SymfonyResponse
    {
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
            $ink = strtoupper($data['ink'] ?? $brand['ink'] ?? Brand::DEFAULTS['ink']);
            $accent = strtoupper($data['accent'] ?? $brand['accent'] ?? Brand::DEFAULTS['accent']);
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
