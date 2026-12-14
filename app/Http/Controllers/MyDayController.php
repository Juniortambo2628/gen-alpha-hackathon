<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Services\MyDay;
use App\Services\RunOfShow;
use App\Support\Alerts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** "My day" (roadmap v4): where every staff login lands. */
class MyDayController extends Controller
{
    public function show(Request $request): Response
    {
        $event = Event::current();
        $user = $request->user();

        if ($user->role === null) {
            // A login that works for other events but is nobody in this one (DECISIONS 120): nothing of this event shows.
            return Inertia::render('MyDay', ['nobody' => $event->setting('name', $event->name)]);
        }

        return Inertia::render('MyDay', [
            'role' => $user->role,
            'clock' => RunOfShow::state($event),
            'programme' => collect($event->phases())->map(fn ($p) => ['title' => $p['title'], 'minutes' => $p['minutes']])->values(),
            'tasks' => MyDay::tasks($user, $event),
            'notices' => MyDay::notices($user),
            'info' => MyDay::info($event, $user),
            'guide' => MyDay::guide($user),
        ]);
    }

    /** Organisers' one-way notice to staff (adults only: teens never see the bell). */
    public function notice(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'to' => ['required', Rule::in(['staff', 'judges', 'mentors', 'organisers'])],
            'title' => ['required', 'string', 'max:80'],
            'message' => ['nullable', 'string', 'max:280'],
            'urgent' => ['boolean'],
        ]);
        Alerts::raise($data['urgent'] ?? false ? 'urgent' : 'notice', 'notice:'.Str::uuid(), $data['title'], $data['message'] ?? '', '/my-day', $data['to']);

        return back()->with('success', 'Notice sent.');
    }
}
