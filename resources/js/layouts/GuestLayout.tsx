import type { ReactNode } from 'react';
import { LaiaLogo } from '@/components/brand/LaiaLogo';

/**
 * Pantallas sin sesión: fondo marino con un destello sutil, el logo y una tarjeta con el formulario. Nada más.
 * `bare`: sin título visible (el login: el logo y los campos hablan solos); el h1 queda para lectores de pantalla.
 */
export default function GuestLayout({ title, subtitle, bare = false, children }: { title: string; subtitle?: string; bare?: boolean; children: ReactNode }) {
    return (
        <div className="brand-gradient relative flex min-h-dvh flex-col items-center justify-center overflow-hidden px-5 py-[max(2rem,env(safe-area-inset-top))] pb-[max(2rem,env(safe-area-inset-bottom))]">
            <title>{title}</title>

            <div className="anim-fade pointer-events-none absolute left-1/2 top-[-18rem] size-[36rem] -translate-x-1/2 rounded-full bg-white/[0.04] blur-3xl" aria-hidden="true" />

            <div className="relative z-10 flex w-full max-w-[26rem] flex-col items-center">
                <LaiaLogo tone="light" className="anim-fade mb-9 h-20 self-center sm:h-24" />

                <main className="anim-rise w-full rounded-3xl bg-card p-7 shadow-[0_30px_80px_-20px_rgb(0_0_0/0.55)] ring-1 ring-white/10 sm:p-9">
                    {bare ? (
                        <h1 className="sr-only">{title}</h1>
                    ) : (
                        <>
                            <h1 className="font-display text-2xl font-extrabold tracking-tight">{title}</h1>
                            {subtitle && <p className="mt-1.5 text-sm text-muted-foreground">{subtitle}</p>}
                            <div className="mb-6" />
                        </>
                    )}
                    {children}
                </main>
            </div>
        </div>
    );
}
