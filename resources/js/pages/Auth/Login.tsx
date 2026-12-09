import { Link, useForm } from '@inertiajs/react';
import { Eye, EyeOff, Fingerprint, Loader2 } from 'lucide-react';
import { useEffect, useState, type CSSProperties, type FormEvent } from 'react';
import { toast } from 'sonner';
import { FlashNotice } from '@/components/auth/Notice';
import { Button } from '@/components/ui/button';
import { FieldError, Input, Label } from '@/components/ui/input';
import GuestLayout from '@/layouts/GuestLayout';
import { errorMessage, hasPlatformAuthenticator, isCancel, loginWithPasskey } from '@/lib/passkeys';

export default function Login() {
    const { data, setData, post, processing, errors } = useForm({ email: '', password: '', remember: false });

    const [show, setShow] = useState(false);
    const [canBio, setCanBio] = useState(false);
    const [bioBusy, setBioBusy] = useState(false);
    const [bioError, setBioError] = useState<string | null>(null);
    const [shake, setShake] = useState(0);

    useEffect(() => {
        void hasPlatformAuthenticator().then(setCanBio);
    }, []);

    // Si el correo o la contraseña fallan, el formulario "niega con la cabeza".
    useEffect(() => {
        if (errors.email || errors.password) setShake((n) => n + 1);
    }, [errors.email, errors.password]);

    const bio = async () => {
        setBioBusy(true);
        setBioError(null);
        try {
            window.location.href = await loginWithPasskey();
        } catch (e) {
            setBioBusy(false);
            if (isCancel(e)) return;
            const msg = errorMessage(e);
            setBioError(msg);
            toast.error(msg);
        }
    };

    const submit =(e: FormEvent) => {
        e.preventDefault();
        post('/login', { onFinish: () => setData('password', '') });
    };

    return (
        <GuestLayout title="Iniciar sesión" bare>
            <FlashNotice />
            <form key={shake} onSubmit={submit} className={'flex flex-col gap-4 ' + (shake > 0 ? 'anim-shake' : '')}>
                <div className="anim-rise flex flex-col gap-1.5" style={{ '--i': 0 } as CSSProperties}>
                    <Label htmlFor="email">Email</Label>
                    <div className="relative">
                        <Input
                            id="email"
                            type="email"
                            autoComplete="username"
                            inputMode="email"
                            autoCapitalize="none"
                            spellCheck={false}
                            className="h-12"
                            required
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            aria-invalid={!!errors.email}
                        />
                    </div>
                    <FieldError message={errors.email} />
                </div>
                <div className="anim-rise flex flex-col gap-1.5" style={{ '--i': 1 } as CSSProperties}>
                    <div className="flex items-center justify-between">
                        <Label htmlFor="password">Contraseña</Label>
                        <Link href="/olvide-mi-contrasena" className="text-xs font-medium text-primary hover:underline">
                            ¿Olvidaste tu contraseña?
                        </Link>
                    </div>
                    <div className="relative">
                        <Input
                            id="password"
                            type={show ? 'text' : 'password'}
                            autoComplete="current-password"
                            required
                            className="h-12 pr-12"
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                        />
                        <button
                            type="button"
                            onClick={() => setShow((s) => !s)}
                            aria-label={show ? 'Ocultar contraseña' : 'Mostrar contraseña'}
                            className="absolute inset-y-0 right-0 flex w-12 items-center justify-center text-muted-foreground active:text-foreground"
                        >
                            {show ? <EyeOff className="size-5" /> : <Eye className="size-5" />}
                        </button>
                    </div>
                    <FieldError message={errors.password} />
                </div>
                <label className="anim-rise flex items-center gap-3 text-sm text-muted-foreground" style={{ '--i': 2 } as CSSProperties}>
                    <input
                        type="checkbox"
                        className="size-5 accent-[var(--primary)] lg:size-4"
                        checked={data.remember}
                        onChange={(e) => setData('remember', e.target.checked)}
                    />
                    Mantener la sesión iniciada
                </label>
                <Button type="submit" disabled={processing} className="anim-rise h-12 text-base font-semibold shadow-pop active:scale-[0.98]" style={{ '--i': 3 } as CSSProperties}>
                    {processing && <Loader2 className="animate-spin" />}
                    {processing ? 'Ingresando…' : 'Ingresar'}
                </Button>
            </form>

            {canBio && (
                <div className="anim-rise mt-5 flex flex-col gap-3" style={{ '--i': 4 } as CSSProperties}>
                    <div className="flex items-center gap-3 text-xs uppercase tracking-wider text-muted-foreground">
                        <span className="h-px flex-1 bg-border" />
                        o
                        <span className="h-px flex-1 bg-border" />
                    </div>
                    <button
                        type="button"
                        onClick={bio}
                        disabled={bioBusy}
                        className="relative flex h-12 w-full items-center justify-center gap-2.5 overflow-hidden rounded-lg border border-input bg-card text-sm font-semibold text-foreground transition hover:bg-muted active:scale-[0.98] disabled:opacity-70 "
                    >
                        {bioBusy ? <Loader2 className="size-5 animate-spin text-primary" /> : <Fingerprint className="size-5 text-primary" />}
                        {bioBusy ? 'Verificando…' : 'Continuar con huella o rostro'}
                        {bioBusy && <span className="anim-scan absolute inset-x-0 top-1/2 h-0.5 bg-peach/70" aria-hidden="true" />}
                    </button>
                    {bioError && (
                        <p role="alert" className="text-sm text-danger">
                            {bioError}
                        </p>
                    )}
                </div>
            )}
        </GuestLayout>
    );
}
