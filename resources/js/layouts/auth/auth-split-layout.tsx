import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import CompanyMark from '@/components/company-mark';
import Logo from '@/components/humetria/logo';
import Seal from '@/components/humetria/seal';
import AuthCompanyAside from '@/layouts/auth/auth-company-aside';
import AuthPromises from '@/layouts/auth/auth-promises';
import { home } from '@/routes';

/**
 * The frame of every access screen (pantallas: Login, Olvide, Restablecer, Confirmar, Invitacion): the form on the
 * left in a 400 px column, and on wide screens the jade panel with what Humetría promises. A company's own sign-in (the
 * only one with a `brand`) wears its logo and its side instead, with Humetría as the seal at the foot.
 */
export default function AuthSplitLayout({ children }: { children: ReactNode }) {
    const { brand } = usePage().props;
    const branded = brand !== null && brand !== undefined;

    return (
        <div className="flex min-h-dvh bg-background">
            <main className="flex min-w-0 flex-1 flex-col px-4 py-8 [view-transition-name:page] sm:px-10">
                {branded ? (
                    <span className="self-start">
                        <CompanyMark className="h-9" />
                    </span>
                ) : (
                    <a
                        href={home().url}
                        className="touch-hit self-start rounded-md"
                    >
                        <Logo className="h-[26px]" />
                    </a>
                )}
                <div className="flex flex-1 items-center justify-center py-10">
                    <div className="flex w-full max-w-[400px] flex-col gap-8">
                        {children}
                    </div>
                </div>
                {branded && (
                    <div className="flex justify-center pt-2">
                        <Seal link="login" className="h-4" />
                    </div>
                )}
            </main>
            {branded ? <AuthCompanyAside brand={brand} /> : <AuthPromises />}
        </div>
    );
}
