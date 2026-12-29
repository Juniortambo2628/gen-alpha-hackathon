<?php

namespace App\Services;

use App\Messaging\Messenger;
use App\Models\User;
use App\Support\Brand;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/** TOTP codes from an authenticator app, one-use recovery codes (roadmap v3, J3), and codes by email (DECISIONS 110). */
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

    /** How long an emailed code works (DECISIONS 110). */
    public const EMAIL_CODE_MINUTES = 10;

    /**
     * Emails a fresh 6-digit code (DECISIONS 110). Only its hash is kept, in the cache, for 10 minutes; a new code
     * replaces the old one. The outbound log keeps the message without the code.
     */
    public function sendEmailCode(User $user): void
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put(self::emailKey($user), hash('sha256', $user->id.'|'.$code), now()->addMinutes(self::EMAIL_CODE_MINUTES));
        $body = "Your sign-in code is {$code}.\n\nIt works once, for ".self::EMAIL_CODE_MINUTES.' minutes. If you did not just sign in, change your password: someone else has it.';
        app(Messenger::class)->send($user->email, null, "Your sign-in code: {$code}", $body, 'two_factor_code', null,
            'Your sign-in code is [hidden]. It works once, for '.self::EMAIL_CODE_MINUTES.' minutes.');
    }

    /** The emailed code, once. */
    public function verifyEmailCode(User $user, string $input): bool
    {
        $code = preg_replace('/\s+/', '', $input);
        $hash = Cache::get(self::emailKey($user));
        if (! $hash || ! preg_match('/^\d{6}$/', $code) || ! hash_equals($hash, hash('sha256', $user->id.'|'.$code))) {
            return false;
        }
        Cache::forget(self::emailKey($user));

        return true;
    }

    private static function emailKey(User $user): string
    {
        return 'two-factor-email:'.$user->id;
    }

    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = self::newRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $codes])->save();

        return $codes;
    }

    public function qrSvg(User $user): string
    {
        $uri = $this->totp->getQRCodeUrl(Brand::defaults()['alt'].' toolkit', $user->email, $user->two_factor_secret);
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
