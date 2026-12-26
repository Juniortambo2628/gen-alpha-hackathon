import { browserSupportsWebAuthn, startAuthentication, startRegistration } from '@simplewebauthn/browser';
import { api } from './api';

/** Passkeys (roadmap v3, J4). The server keeps the challenge in the session. */
export const passkeysSupported = () => typeof window !== 'undefined' && browserSupportsWebAuthn();

/** Words for a browser error. Closing the prompt is not an error worth shouting about. */
export function passkeyError(e) {
    // Browsers give NotAllowedError for a closed prompt, a time-out, a device with no fingerprint, face or PIN,
    // or a password-manager extension that took the request over; they do not say which.
    if (e?.name === 'NotAllowedError' || e?.name === 'AbortError') {
        return 'The passkey was not saved. The prompt was closed or timed out, this device has no fingerprint, face or PIN set up '
            + '(on Windows: Settings, Accounts, Sign-in options, Windows Hello), or a password-manager extension took over. '
            + 'Try again, choose "Use a phone or tablet" in the prompt, or use an authenticator app under Two-step sign-in.';
    }
    if (e?.name === 'InvalidStateError') return 'This device already has a passkey for your account.';
    return e?.message || 'The passkey did not work. Try again.';
}

export async function signInWithPasskey() {
    const optionsJSON = await api('POST', '/passkeys/login/options', {}, { noQueue: true });
    const answer = await startAuthentication({ optionsJSON });
    const { redirect } = await api('POST', '/passkeys/login', { credential: answer }, { noQueue: true });
    return redirect;
}

export async function addPasskey(alias) {
    const optionsJSON = await api('POST', '/account/passkeys/options', {}, { noQueue: true });
    const answer = await startRegistration({ optionsJSON });
    await api('POST', '/account/passkeys', { name: alias || 'Passkey', credential: answer }, { noQueue: true });
}
