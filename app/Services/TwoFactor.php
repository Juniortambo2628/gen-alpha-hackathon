<?php

namespace App\Services;

use App\Models\User;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/** TOTP codes from an authenticator app, plus one-use recovery codes (roadmap v3, J3). */
class TwoFactor
{
    public function __construct(private Google2FA $totp = new Google2FA) {}

    /** Starts setup: a new secret, not yet in force until a code from the app confirms it. */
    public function begin(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => $this->totp->generateSecretKey(32),
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
    }

    /** @return list<string>|null the recovery codes, shown once, if the code was right */
    public function confirm(User $user, string $code): ?array
    {
        if (! $user->two_factor_secret || ! $this->checkCode($user, $code)) {
            return null;
        }
        $codes = self::newRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $codes, 'two_factor_confirmed_at' => now()])->save();

        return $codes;
    }

    public function disable(User $user): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
    }

    /** A 6-digit code from the app, or one of the recovery codes (used up when it works). */
    public function verify(User $user, string $input): bool
    {
        $input = trim($input);
        if (preg_match('/^\d{3}\s?\d{3}$/', $input)) {
            return $this->checkCode($user, $input);
        }
        $codes = $user->two_factor_recovery_codes ?? [];
        $normal = strtoupper(str_replace(' ', '', $input));
        foreach ($codes as $i => $code) {
            if (hash_equals($code, $normal)) {
                unset($codes[$i]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

                return true;
            }
        }

        return false;
    }

    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = self::newRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $codes])->save();

        return $codes;
    }

    public function qrSvg(User $user): string
    {
        $uri = $this->totp->getQRCodeUrl('Toto Tech Fest toolkit', $user->email, $user->two_factor_secret);
        $svg = (new Builder(writer: new SvgWriter, data: $uri, size: 220, margin: 8))->build()->getString();

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /** Each code works once: a code seen at this time step or earlier is refused. */
    private function checkCode(User $user, string $code): bool
    {
        $key = 'totp-used:'.$user->id;
        $step = $this->totp->verifyKeyNewer($user->two_factor_secret, str_replace(' ', '', $code), (int) Cache::get($key, 0), 1);
        if ($step === false) {
            return false;
        }
        Cache::put($key, (int) $step, now()->addMinutes(5));

        return true;
    }

    private static function newRecoveryCodes(): array
    {
        return collect(range(1, 8))->map(fn () => strtoupper(Str::random(5).'-'.Str::random(5)))->all();
    }
}
