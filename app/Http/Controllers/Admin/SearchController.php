<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The staff header's search (DECISIONS 135): registrations and teams of the event that is open, its staff, and the
 * organisation's events. It shows only what the lists it opens show every organiser: a child is a code here, for the
 * Safeguarding Lead too, whose own page has the names.
 */
class SearchController extends Controller
{
    private const EACH = 8;

    public function __invoke(Request $request): JsonResponse
    {
        $q = trim(mb_substr((string) $request->string('q'), 0, 60));

        return response()->json(['items' => mb_strlen($q) < 2 && ! ctype_digit($q) ? [] : [
            ...$this->registrations($q), ...$this->teams($q), ...$this->staff($q), ...$this->events($q),
        ]])->header('Cache-Control', 'no-store');
    }

    private function registrations(string $q): array
    {
        return Event::current()->registrations()->with('team:id,number')
            ->where(fn ($w) => $w->whereLike('code', $this->like($q))
                ->orWhere(fn ($a) => $a->whereIn('role', Registration::ADULT_ROLES)
                    ->where(fn ($n) => $n->whereLike('full_name', $this->like($q))->orWhereLike('organisation', $this->like($q)))))
            ->orderBy('code')->limit(self::EACH)->get()
            ->map(fn (Registration $r) => [
                'to' => '/admin/registrations?'.http_build_query(['role' => $r->isTeen() ? 'teen' : 'adults', 'find' => $r->code]),
                'title' => $r->isTeen() ? $r->code : trim("{$r->code} {$r->full_name}"),
                'text' => implode(' · ', array_filter([$r->roleLabel(), ucfirst(str_replace('_', ' ', $r->status)), $r->team ? "Team {$r->team->number}" : null])),
                'group' => 'Registrations', 'icon' => 'registration',
            ])->all();
    }

    private function teams(string $q): array
    {
        if (! preg_match('/^(?:team\s*)?(\d{1,4})$/i', $q, $m)) {
            return [];
        }

        return Event::current()->teams()->where('number', (int) $m[1])->get()
            ->map(fn ($t) => ['to' => "/admin/teams/{$t->id}/workspace", 'title' => "Team {$t->number}", 'text' => 'Workspace', 'group' => 'Teams', 'icon' => 'team'])->all();
    }

    private function staff(string $q): array
    {
        return User::query()->staffHere()
            ->where(fn ($w) => $w->whereLike('name', $this->like($q))->orWhereLike('email', $this->like($q)))
            ->orderBy('name')->limit(self::EACH)->get()
            ->map(fn (User $u) => ['to' => '/admin/staff?'.http_build_query(['find' => $u->email]), 'title' => $u->name,
                'text' => implode(' · ', array_filter([User::ROLES[$u->role] ?? null, $u->email])), 'group' => 'Staff', 'icon' => 'staff'])->all();
    }

    private function events(string $q): array
    {
        return Event::current()->organisation->events()
            ->where(fn ($w) => $w->whereLike('name', $this->like($q))->orWhereLike('slug', $this->like($q)))
            ->orderByDesc('id')->limit(self::EACH)->get()
            // A whole address: the event's link opens it in this browser, so it is a full visit.
            ->map(fn (Event $e) => ['to' => url("/e/{$e->slug}/admin"), 'title' => $e->name,
                'text' => implode(' · ', array_filter([$e->isDraft() ? 'Draft' : 'Published', $e->setting('date_label')])), 'group' => 'Events', 'icon' => 'event'])->all();
    }

    /** What was typed, found anywhere and taken literally. */
    private function like(string $q): string
    {
        return '%'.addcslashes($q, '%_\\').'%';
    }
}
