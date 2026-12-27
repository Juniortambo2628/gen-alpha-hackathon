<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Household;
use App\Services\FamilyRegistrar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Toto Tech Festival family registration for staff (DECISIONS 103): organisers type in the signed paper form.
 * Organisers see codes; only the Safeguarding Lead sees names and contacts. Families who filled in the public
 * page (DECISIONS 104) show here too, marked Online.
 */
class FamilyController extends Controller
{
    public function index(): Response
    {
        $event = Event::current();
        $canSee = Gate::allows('see-names');
        $households = Household::query()->where('event_id', $event->id)->with('children')->latest('id')->get();

        return Inertia::render('Admin/Families', [
            'canSeeNames' => $canSee,
            'added' => session('family'),
            'summary' => [
                'families' => $households->count(),
                'online' => $households->where('source', 'online')->count(),
                'children' => $households->sum(fn ($h) => $h->children->count()),
                'noPhoto' => $households->where('media_consent', 'opt_out')->sum(fn ($h) => $h->children->count()),
                'tracks' => collect(array_keys(Household::TRACKS))->mapWithKeys(fn ($t) => [$t => $households->sum(fn ($h) => $h->children->where('age_track', $t)->count())]),
            ],
            'rows' => $households->map(fn (Household $h) => [
                'id' => $h->id,
                'code' => $h->code,
                'source' => $h->source === 'online' ? 'Online' : 'Desk',
                'children' => $h->children->map(fn ($c) => $c->code.' ('.$c->age.')')->implode(', '),
                'tracks' => $h->children->pluck('age_track')->countBy()->map(fn ($n, $t) => "{$n} × {$t}")->values()->implode(', '),
                'media' => $h->media_consent,
                'accompanied' => $h->parent_accompanies ? 'Parent' : 'Other adult',
                'partner' => $h->mobilising_partner ?: '—',
                'residence' => $h->residence,
                'entered' => $h->created_at->timezone('Africa/Nairobi')->format('j M, H:i'),
                // Names and contacts only for the Safeguarding Lead.
                'parent' => $canSee ? $h->parentName().' · '.$h->parent_phone : null,
                'names' => $canSee ? $h->children->map(fn ($c) => $c->code.': '.$c->child_name.($c->access_needs ? ' ('.$c->access_needs.')' : ''))->implode('; ') : null,
                'contacts' => $canSee ? collect([
                    'Emergency: '.$h->emergency_name.' · '.$h->emergency_phone,
                    $h->parent_accompanies ? null : 'Comes with: '.$h->companion_name.' ('.$h->companion_relationship.') · '.$h->companion_phone.($h->companion_id_number ? ' · ID '.$h->companion_id_number : ''),
                ])->filter()->implode('; ') : null,
            ]),
            'options' => self::options(),
        ]);
    }

    public function store(Request $request, FamilyRegistrar $registrar): RedirectResponse
    {
        [$rules, $messages] = FamilyRegistrar::rules($request, true);
        $household = $registrar->register($request->validate($rules, $messages), $request->user()->id, 'desk');
        $codes = $household->children->pluck('code')->all();

        return redirect('/admin/families')
            ->with('family', ['code' => $household->code, 'codes' => $codes, 'noPhoto' => $household->media_consent === 'opt_out'])
            ->with('success', "Registered {$household->code}: ".implode(', ', $codes).'. Write these codes on the paper form.');
    }

    public static function options(): array
    {
        return [
            'relationships' => collect(Household::RELATIONSHIPS)->map(fn ($l, $v) => ['value' => $v, 'label' => $l])->values(),
            'tracks' => collect(Household::tracksFor(Event::current()))->map(fn ($l, $v) => ['value' => $v, 'label' => $l])->values(),
            'maxChildren' => FamilyRegistrar::MAX_CHILDREN,
            'today' => now('Africa/Nairobi')->toDateString(),
        ];
    }
}
