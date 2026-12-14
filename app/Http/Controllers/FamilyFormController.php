<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\FamilyController;
use App\Models\Household;
use App\Services\FamilyRegistrar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public Toto Tech Festival family form (DECISIONS 104): a parent, or a volunteer helping them, fills it in
 * without signing in. The typed name and the three ticks stand for the signature. The page then shows the codes
 * once; the parent also gets them by email when they gave an address.
 */
class FamilyFormController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('Public/Family', ['options' => FamilyController::options(), 'done' => session('family_done')]);
    }

    public function store(Request $request, FamilyRegistrar $registrar): RedirectResponse
    {
        // A field people never see: anything typed in it is a bot.
        if (filled($request->input('website'))) {
            return redirect('/family');
        }
        [$rules, $messages] = FamilyRegistrar::rules($request, false);
        $household = $registrar->register($request->validate($rules, $messages), null, 'online');

        return redirect('/family')->with('family_done', [
            'code' => $household->code,
            'codes' => $household->children->map(fn ($c) => ['code' => $c->code, 'track' => Household::TRACKS[$c->age_track]])->all(),
            'noPhoto' => $household->media_consent === 'opt_out',
            'emailed' => (bool) $household->parent_email,
        ]);
    }
}
