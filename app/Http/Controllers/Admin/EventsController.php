<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Organisation;
use App\Services\EventBuilder;
use App\Services\EventChecklist;
use App\Services\Plans;
use App\Services\EventTemplates;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The organisation's events, and the event builder (ROADMAP-V5 B3, DECISIONS 125). A new event starts from a template
 * or from one of the organisation's own events, as a draft that only its staff can open, and is published when ready.
 */
class EventsController extends Controller
{
    public function index(): Response
    {
        $current = Event::current();
        $org = $current->organisation;

        return Inertia::render('Admin/Events', [
            'organisation' => $org->name,
            'events' => $org->events()->withCount('registrations')->orderByDesc('id')->get()->map(fn (Event $e) => [
                'id' => $e->id,
                'name' => $e->name,
                'slug' => $e->slug,
                'date' => $e->setting('date_label'),
                'venue' => $e->setting('venue'),
                'draft' => $e->isDraft(),
                'registrations' => $e->registrations_count,
                'current' => $e->id === $current->id,
            ]),
        ]);
    }

    public function create(): Response
    {
        $org = Event::current()->organisation;

        return Inertia::render('Admin/EventBasics', [
            'mode' => 'create',
            'templates' => EventTemplates::all(),
            'copyable' => EventTemplates::copyable($org),
            'audiences' => EventBuilder::AUDIENCES,
            'basics' => [
                'name' => '', 'slug' => '', 'date' => now()->addMonths(2)->toDateString(), 'start_time' => '09:30', 'end_time' => '12:30',
                'online' => false, 'venue' => '', 'part_of' => '', 'audience' => 'school', 'age_min' => 13, 'age_max' => 17, 'participants' => 60, 'teams' => 8,
                'contact_email' => (string) Event::current()->setting('contact_email'), 'contact_phone' => '',
            ],
            'linkBase' => url('/e').'/',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $org = Event::current()->organisation;
        $data = $request->validate($this->rules() + [
            'from' => ['required', 'string', function ($attr, $value, $fail) use ($org) {
                $ok = str_starts_with($value, 'template:') ? array_key_exists(substr($value, 9), EventTemplates::all())
                    : (str_starts_with($value, 'event:') && $org->events()->whereKey((int) substr($value, 6))->exists());
                $ok || $fail('Choose a template or one of your events to start from.');
            }],
        ], $this->messages());

        $from = str_starts_with($data['from'], 'template:')
            ? EventTemplates::settings(substr($data['from'], 9))
            : $org->events()->findOrFail((int) substr($data['from'], 6))->settings;
        $event = EventBuilder::create($org, $data, $from);
        Audit::record('event.created', $event->slug, ['from' => $data['from']]);
        Event::choose($event);

        return redirect()->route('admin.events.basics')->with('success', "{$event->name} is made, as a draft: only your staff can open it. You are working on it now.");
    }

    public function edit(): Response
    {
        $event = Event::current();

        return Inertia::render('Admin/EventBasics', [
            'mode' => 'edit',
            'audiences' => EventBuilder::AUDIENCES,
            'basics' => EventBuilder::basics($event),
            'draft' => $event->isDraft(),
            'linkBase' => url('/e').'/',
            'checklist' => EventChecklist::for($event),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $event = Event::current();
        $data = $request->validate($this->rules($event), $this->messages());
        if ($data['slug'] !== $event->slug && ! $event->isDraft()) {
            // A published event's link may be on posters already.
            $data['slug'] = $event->slug;
        }
        EventBuilder::update($event, $data);
        if ($event->slug !== $data['slug']) {
            $event->forceFill(['slug' => $data['slug']])->save();
        }
        Audit::record('event.basics', $event->slug);

        return back()->with('success', 'Saved. Every page of this event uses it now.');
    }

    public function publish(Request $request): RedirectResponse
    {
        $event = Event::current();
        $publish = $request->boolean('publish');
        // What must be done first (DECISIONS 130): a draft is not published while one is open. The organisation is held
        // meanwhile, so two drafts published at the same moment cannot share the plan's last place (DECISIONS 141).
        $open = DB::transaction(function () use ($event, $publish) {
            Organisation::query()->whereKey($event->organisation_id)->lockForUpdate()->value('id');
            $open = $publish && $event->isDraft() ? EventChecklist::blocking($event) : [];
            if (! $open) {
                $event->forceFill(['status' => $publish ? Event::PUBLISHED : Event::DRAFT])->save();
            }

            return $open;
        });
        if ($open) {
            return back()->with('error', 'Not published yet. First: '.implode(' ', array_column($open, 'text')));
        }
        Audit::record($publish ? 'event.published' : 'event.unpublished', $event->slug);

        return back()->with('success', $publish
            ? "Published: anyone with the link can open {$event->name} now."
            : "{$event->name} is a draft again: only your staff can open it.");
    }

    private function rules(?Event $event = null): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'min:3', 'max:60', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('events', 'slug')->ignore($event?->id)],
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'online' => ['boolean'],
            'venue' => ['exclude_if:online,true', 'required', 'string', 'max:200'],
            'part_of' => ['nullable', 'string', 'max:120'],
            'audience' => ['required', Rule::in(array_keys(EventBuilder::AUDIENCES))],
            // The ages on teams (DECISIONS 144). Adults consent for themselves, so 20 is as old as this can ever go.
            'age_min' => ['nullable', 'required_with:age_max', 'integer', 'between:5,20'],
            'age_max' => ['nullable', 'required_with:age_min', 'integer', 'between:5,20', 'gte:age_min'],
            'participants' => ['required', 'integer', 'min:1', 'max:5000', ...self::planCap()],
            'teams' => ['required', 'integer', 'min:1', 'max:500'],
            'contact_email' => ['required', 'email', 'max:150'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
        ];
    }

    /** The organisation's plan caps an event's participants (DECISIONS 131). */
    public static function planCap(): array
    {
        $org = Event::current()->organisation;
        $cap = Plans::participants($org);

        return $cap === null ? [] : [function ($attr, $value, $fail) use ($org, $cap) {
            if ((int) $value > $cap) {
                $fail(Plans::participantsMessage($org));
            }
        }];
    }

    private function messages(): array
    {
        return [
            'slug.regex' => 'Use small letters, numbers and single dashes, like innovation-day-2027.',
            'slug.unique' => 'Another event already has this link.',
            'end_time.after' => 'The end comes after the start.',
            'venue.required' => 'Give the venue, or tick "Online".',
        ];
    }
}
