import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import type { CandidateStatusProps } from '@/types';

/**
 * «Bolsa de talento»: until when the company keeps their data for other vacancies, and the renewal that the email 30 days
 * before asks for. That the data is erased when it ends is said only when the pool is what keeps it.
 */
export default function CandidateTalentPool({
    talentPool,
}: {
    talentPool: NonNullable<CandidateStatusProps['talentPool']>;
}) {
    const [sending, setSending] = useState(false);

    return (
        <section aria-labelledby="pool" className="flex flex-col gap-3">
            <h2 id="pool" className="text-card-title text-[1.375rem]">
                Bolsa de talento
            </h2>
            <p>
                Nos permitió conservar sus datos para tomarle en cuenta en otras
                vacantes hasta el {talentPool.until}.
                {talentPool.erasesAtEnd &&
                    ' Si no lo renueva, los borraremos al vencer.'}
            </p>
            <Button
                variant="outline"
                className="h-12 w-full text-base"
                disabled={sending}
                onClick={() =>
                    router.post(
                        talentPool.renewUrl,
                        {},
                        {
                            onStart: () => setSending(true),
                            onFinish: () => setSending(false),
                        },
                    )
                }
            >
                Renovar mi permiso
            </Button>
        </section>
    );
}
