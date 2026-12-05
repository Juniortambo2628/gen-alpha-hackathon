<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\FeedbackResponse;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Organisers approve or hide feedback comments. Nothing goes back to the teen who wrote it. */
class FeedbackController extends Controller
{
    public function comment(Request $request, FeedbackResponse $response): RedirectResponse
    {
        abort_unless($response->event_id === Event::current()->id && $response->comment !== null, 404);
        $data = $request->validate(['status' => ['required', 'in:approved,hidden,pending']]);
        $response->update(['comment_status' => $data['status']]);
        Audit::record('moderation.feedback', 'comment '.$response->id, ['result' => $data['status']]);

        return back()->with('success', $data['status'] === 'approved' ? 'Comment approved for the hand-over.' : 'Comment updated.');
    }
}
