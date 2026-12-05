<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Registration;
use App\Services\Feedback;
use App\Services\RoomVote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Anonymous feedback from a teen's own pass. Only checked-in teens; one response per pass. */
class FeedbackController extends Controller
{
    public function show(string $token): Response
    {
        $r = $this->teen($token);
        $event = Event::current();

        return Inertia::render('Public/Feedback', [
            'token' => $token,
            'open' => Feedback::isOpen($event),
            'sent' => Feedback::sent($event, Feedback::key($r)),
            'form' => Feedback::form(),
        ]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $r = $this->teen($token);
        Feedback::submit(Event::current(), Feedback::key($r), $request->only(['answers', 'comment']));

        return back()->with('success', 'Thank you! Your feedback is in. It does not carry your name or code.');
    }

    private function teen(string $token): Registration
    {
        $r = Registration::query()->where('qr_token', $token)->first();
        abort_unless($r && RoomVote::canVote($r), 404);

        return $r;
    }
}
