import { browserSupportsWebAuthn, startAuthentication, startRegistration } from '@simplewebauthn/browser';
import { api } from './api';

/** Passkeys (roadmap v3, J4). The server keeps the challenge in the session. */
export const passkeysSupported = () => typeof window !== 'undefined' && browserSupportsWebAuthn();

/** Words for a browser error. Closing the prompt is not an error worth shouting about. */
export function passkeyError(e) {
    if (e?.name === 'NotAllowedError' || e?.name === 'AbortError') return 'The passkey prompt was closed. Try again when you are ready.';
    if (e?.name === 'InvalidStateError') return 'This device already has a passkey for your account.';
    return e?.message || 'The passkey did not work. Try again.';
}

export async function signInWithPasskey() {
    const optionsJSON = await api('POST', '/passkeys/login/options', {}, { noQueue: true });
    const answer = await startAuthentication({ optionsJSON });
    const { redirect } = await api('POST', '/passkeys/login', answer, { noQueue: true });
    return redirect;
}

export async function addPasskey(alias) {
    const optionsJSON = await api('POST', '/account/passkeys/options', {}, { noQueue: true });
    const answer = await startRegistration({ optionsJSON });
    await api('POST', '/account/passkeys', { ...answer, alias }, { noQueue: true });
}
