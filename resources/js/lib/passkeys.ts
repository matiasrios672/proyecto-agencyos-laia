import axios from 'axios';

const toBytes = (b64u: string): Uint8Array<ArrayBuffer> => {
    const padded = (b64u + '='.repeat((4 - (b64u.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
    const raw = atob(padded);
    const bytes = new Uint8Array(new ArrayBuffer(raw.length));
    for (let i = 0; i < raw.length; i++) bytes[i] = raw.charCodeAt(i);
    return bytes;
};

const toB64u = (buf: ArrayBuffer | null): string => {
    if (!buf) return '';
    let s = '';
    for (const b of new Uint8Array(buf)) s += String.fromCharCode(b);
    return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
};

export const passkeysSupported = () => typeof window !== 'undefined' && !!window.PublicKeyCredential && !!navigator.credentials;

/** True si el dispositivo tiene huella, rostro o PIN para verificar (no solo llaves USB). */
export async function hasPlatformAuthenticator(): Promise<boolean> {
    if (!passkeysSupported()) return false;
    try {
        return await PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable();
    } catch {
        return false;
    }
}

/** El usuario cerró o canceló el cuadro del sistema: no es un error que mostrar. */
export const isCancel = (e: unknown) => e instanceof DOMException && (e.name === 'NotAllowedError' || e.name === 'AbortError');

export function errorMessage(e: unknown): string {
    if (axios.isAxiosError(e)) return e.response?.data?.message ?? 'No se pudo completar. Probá de nuevo.';
    if (e instanceof DOMException && e.name === 'InvalidStateError') return 'Este dispositivo ya está registrado.';
    return 'No se pudo completar. Probá de nuevo.';
}

/** Ingreso con passkey: devuelve la URL a la que ir. */
export async function loginWithPasskey(): Promise<string> {
    const { data: o } = await axios.post('/passkeys/ingreso/opciones');
    const cred = (await navigator.credentials.get({
        publicKey: { challenge: toBytes(o.challenge), rpId: o.rpId, allowCredentials: [], userVerification: 'required', timeout: o.timeout },
    })) as PublicKeyCredential | null;
    if (!cred) throw new DOMException('cancelado', 'AbortError');
    const r = cred.response as AuthenticatorAssertionResponse;
    const { data } = await axios.post('/passkeys/ingreso', {
        id: cred.id,
        clientDataJSON: toB64u(r.clientDataJSON),
        authenticatorData: toB64u(r.authenticatorData),
        signature: toB64u(r.signature),
    });
    return data.redirect as string;
}

/** Registra este dispositivo para la persona con sesión. */
export async function registerPasskey(name: string): Promise<void> {
    const { data: o } = await axios.post('/passkeys/registro/opciones');
    const cred = (await navigator.credentials.create({
        publicKey: {
            challenge: toBytes(o.challenge),
            rp: o.rp,
            user: { id: toBytes(o.user.id), name: o.user.name, displayName: o.user.displayName },
            pubKeyCredParams: o.pubKeyCredParams,
            authenticatorSelection: o.authenticatorSelection,
            excludeCredentials: o.excludeCredentials.map((c: { id: string }) => ({ type: 'public-key', id: toBytes(c.id) })),
            attestation: 'none',
            timeout: o.timeout,
        },
    })) as PublicKeyCredential | null;
    if (!cred) throw new DOMException('cancelado', 'AbortError');
    const r = cred.response as AuthenticatorAttestationResponse;
    const key = r.getPublicKey?.();
    const alg = r.getPublicKeyAlgorithm?.();
    const authData = r.getAuthenticatorData?.();
    if (!key || alg === undefined || !authData) throw new Error('Este navegador no es compatible con passkeys.');
    await axios.post('/passkeys', {
        id: cred.id,
        clientDataJSON: toB64u(r.clientDataJSON),
        authenticatorData: toB64u(authData),
        publicKey: toB64u(key),
        algorithm: alg,
        name,
    });
}
