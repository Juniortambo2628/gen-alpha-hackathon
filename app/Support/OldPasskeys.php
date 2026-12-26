<?php

namespace App\Support;

use CBOR\ByteStringObject;
use CBOR\MapItem;
use CBOR\MapObject;
use CBOR\NegativeIntegerObject;
use CBOR\UnsignedIntegerObject;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Passkeys made before DECISIONS 138, for the package used since: the same keys, written another way. The old table
 * holds the public key as encrypted PEM; the new one wants it the way the device sent it (COSE).
 */
class OldPasskeys
{
    /** @return array{copied: int, skipped: int} */
    public static function copy(): array
    {
        $count = ['copied' => 0, 'skipped' => 0];
        $users = DB::table('users')->pluck('id')->flip();

        foreach (DB::table('webauthn_credentials')->whereNull('disabled_at')->orderBy('created_at')->get() as $old) {
            if (! $users->has($old->authenticatable_id) || DB::table('passkeys')->where('credential_id', $old->id)->exists()) {
                continue;
            }
            try {
                DB::table('passkeys')->insert([
                    'user_id' => $old->authenticatable_id,
                    'name' => $old->alias ?: 'Passkey',
                    'credential_id' => $old->id,
                    'credential' => json_encode(self::record($old), JSON_THROW_ON_ERROR),
                    'created_at' => $old->created_at,
                    'updated_at' => $old->updated_at,
                ]);
                $count['copied']++;
            } catch (Throwable $e) {
                // That person signs in with their password and a code by email, and adds the passkey again.
                $count['skipped']++;
                Log::warning('A passkey could not be carried over', ['user' => $old->authenticatable_id, 'why' => $e->getMessage()]);
            }
        }

        return $count;
    }

    /** @return array<string, mixed> */
    private static function record(object $old): array
    {
        return [
            'publicKeyCredentialId' => $old->id,
            'type' => 'public-key',
            'transports' => json_decode((string) $old->transports, true) ?: [],
            'attestationType' => 'none',
            'trustPath' => [],
            'aaguid' => $old->aaguid ?: '00000000-0000-0000-0000-000000000000',
            'credentialPublicKey' => self::base64Url(self::cose(Crypt::decryptString($old->public_key))),
            // The browser was given the id's 32 hex digits as if they were base64, and hands the same back.
            'userHandle' => str_replace('-', '', $old->user_id),
            'counter' => (int) $old->counter,
        ];
    }

    private static function cose(string $pem): string
    {
        $key = openssl_pkey_get_public($pem);
        $details = $key ? openssl_pkey_get_details($key) : false;

        return match (true) {
            isset($details['ec']) && $details['ec']['curve_name'] === 'prime256v1' => (string) MapObject::create([
                self::item(1, UnsignedIntegerObject::create(2)), // elliptic curve
                self::item(3, NegativeIntegerObject::create(-7)), // ES256
                self::item(-1, UnsignedIntegerObject::create(1)), // P-256
                self::item(-2, ByteStringObject::create(str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT))),
                self::item(-3, ByteStringObject::create(str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT))),
            ]),
            isset($details['rsa']) => (string) MapObject::create([
                self::item(1, UnsignedIntegerObject::create(3)), // RSA
                self::item(3, NegativeIntegerObject::create(-257)), // RS256
                self::item(-1, ByteStringObject::create($details['rsa']['n'])),
                self::item(-2, ByteStringObject::create($details['rsa']['e'])),
            ]),
            default => throw new RuntimeException('its kind of key is not supported'),
        };
    }

    private static function item(int $key, UnsignedIntegerObject|NegativeIntegerObject|ByteStringObject $value): MapItem
    {
        return MapItem::create($key < 0 ? NegativeIntegerObject::create($key) : UnsignedIntegerObject::create($key), $value);
    }

    private static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
