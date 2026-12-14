<?php

namespace App\Http\Controllers;

use App\Models\ConsentGrant;
use App\Models\Household;
use App\Services\ConsentPaths;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public consent paths added after the event (DECISIONS 109): a school representative consents for a list of
 * students (/school), and an adult participant registers and consents for themselves (/participant). Both confirm
 * straight away, so the door is a scan. /participant also works as a kiosk at the door: after saving it shows the code and
 * a Next Person button that clears the form.
 */
class ConsentPathsController extends Controller
{
    public function school(): Response
    {
        abort_unless(ConsentPaths::schoolOn(), 404);

        return Inertia::render('Public/School', [
            'options' => self::schoolOptions(),
            'done' => session('school_done'),
            'ownWords' => ConsentPaths::wording('school'),
        ]);
    }

    public function schoolStore(Request $request, ConsentPaths $paths): RedirectResponse
    {
        abort_unless(ConsentPaths::schoolOn(), 404);
        if (filled($request->input('website'))) {
            return redirect('/school'); // a field people never see: a bot filled it in
        }
        [$rules, $messages] = ConsentPaths::schoolRules(false);
        $rules['students'] = ['required', 'string', 'max:12000'];
        $messages['students.required'] = 'Add your students: name and age, one per line.';
        $data = $request->validate($rules, $messages);
        $grant = $paths->registerSchool($data, ConsentPaths::parseStudents($data['students']), null, 'online');

        return redirect('/school')->with('school_done', [
            'code' => $grant->code,
            // The representative just typed these names, on this browser: shown once, with the codes.
            'students' => $grant->students->map(fn ($r) => ['code' => $r->code, 'name' => $r->child_name, 'age' => $r->age])->all(),
            'emailed' => (bool) $grant->rep_email,
            'noPhoto' => $grant->media_consent === 'opt_out',
        ]);
    }

    public function join(Request $request): Response
    {
        abort_unless(ConsentPaths::selfOn(), 404);

        return Inertia::render('Public/Join', [
            'ageOfMajority' => ConsentPaths::ageOfMajority(),
            'kiosk' => $request->boolean('kiosk'),
            'done' => session('join_done'),
            'ownWords' => ConsentPaths::wording('self'),
        ]);
    }

    public function joinStore(Request $request, ConsentPaths $paths): RedirectResponse
    {
        abort_unless(ConsentPaths::selfOn(), 404);
        $back = $request->boolean('kiosk') ? '/participant?kiosk=1' : '/participant';
        if (filled($request->input('website'))) {
            return redirect($back);
        }
        [$rules, $messages] = ConsentPaths::selfRules();
        $registration = $paths->registerSelf($request->validate($rules, $messages), $request->boolean('kiosk') ? 'kiosk' : 'online');

        return redirect($back)->with('join_done', [
            'code' => $registration->code,
            'passUrl' => route('pass.show', $registration->qr_token),
        ]);
    }

    public static function schoolOptions(): array
    {
        return [
            'roles' => collect(ConsentGrant::ROLES)->map(fn ($l, $v) => ['value' => $v, 'label' => $l])->values(),
            'media' => collect(Household::MEDIA)->map(fn ($l, $v) => ['value' => $v, 'label' => $l])->values(),
            'ageOfMajority' => ConsentPaths::ageOfMajority(),
            'maxStudents' => ConsentPaths::MAX_STUDENTS,
            'today' => now('Africa/Nairobi')->toDateString(),
        ];
    }
}
