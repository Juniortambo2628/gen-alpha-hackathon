<?php

use Illuminate\Database\Schema\Blueprint;
use Laragear\WebAuthn\Models\WebAuthnCredential;

// Passkeys (ROADMAP-V3 J4). The package's table already has an "alias" column,
// which holds the name the person gives the passkey.
return WebAuthnCredential::migration()->with(function (Blueprint $table) {
    //
});
