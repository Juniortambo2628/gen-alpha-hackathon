<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Organisation;
use App\Services\Plans;
use App\Support\Audit;
use App\Support\DomainCheck;
use App\Support\Hosts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * An organisation's own web address (ROADMAP-V5 B2 stage 4, DECISIONS 124). The organiser names a domain, points it
 * at the Hatua site and adds a TXT record with a code only this organisation has; the domain is used once that record
 * is found, so nobody can take a domain that is not theirs.
 */
class DomainController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $org = Event::current()->organisation;
        if ($no = Plans::refusal($org, 'domain')) {
            return back()->with('error', $no); // DECISIONS 131
        }
        $request->merge(['domain' => Hosts::normalise(preg_replace('#^https?://|/.*$#i', '', (string) $request->input('domain')))]);
        $data = $request->validate([
            'domain' => ['required', 'string', 'max:190', 'regex:/^(?=.{4,190}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/',
                Rule::unique('organisations', 'domain')->ignore($org->id)],
        ], [
            'domain.regex' => 'Give the address only, like hackathon.school.ac.ke.',
            'domain.unique' => 'Another organisation already uses this address.',
        ]);
        $domain = $data['domain'];
        $base = config('hatua.base_domain');
        if (Hosts::isInstall($domain) || ($base && str_ends_with($domain, '.'.$base))) {
            throw ValidationException::withMessages(['domain' => 'This is the Hatua site\'s own address. Give your organisation\'s domain.']);
        }
        if ($domain !== $org->domain) {
            $org->forceFill(['domain' => $domain, 'domain_token' => 'hatua-'.Str::lower(Str::random(32)), 'domain_verified_at' => null])->save();
            Audit::record('domain.set', null, ['domain' => $domain]);
        }

        return back()->with('success', 'Saved. Add the two DNS records below, then check.');
    }

    public function verify(DomainCheck $dns): RedirectResponse
    {
        $org = Event::current()->organisation;
        if ($no = Plans::refusal($org, 'domain')) {
            return back()->with('error', $no); // DECISIONS 131
        }
        abort_unless($org->domain && $org->domain_token, 404);
        if (! $dns->proves($org->domain, $org->domain_token)) {
            throw ValidationException::withMessages(['verify' => 'The TXT record was not found yet. DNS changes can take up to an hour; check again later.']);
        }
        $org->forceFill(['domain_verified_at' => now()])->save();
        Audit::record('domain.verified', null, ['domain' => $org->domain]);

        return back()->with('success', "Checked: {$org->domain} is yours. It opens your events once its certificate is set up.");
    }

    public function destroy(): RedirectResponse
    {
        $org = Event::current()->organisation;
        if ($org->domain) {
            Audit::record('domain.removed', null, ['domain' => $org->domain]);
        }
        $org->forceFill(['domain' => null, 'domain_token' => null, 'domain_verified_at' => null])->save();

        return back()->with('success', 'Removed. Your events open on the Hatua site\'s address.');
    }

    /** What the Branding page shows about the organisation's addresses. */
    public static function props(Organisation $org): array
    {
        $base = config('hatua.base_domain');

        return [
            'subdomain' => $base ? "{$org->slug}.{$base}" : null,
            'domain' => $org->domain,
            'verified' => (bool) $org->domain_verified_at,
            'txtName' => $org->domain ? Hosts::TXT_PREFIX.$org->domain : null,
            'txtValue' => $org->domain_token,
            // Where the domain's CNAME points: the Hatua site itself.
            'target' => $base ?: (string) parse_url((string) config('app.url'), PHP_URL_HOST),
        ];
    }
}
