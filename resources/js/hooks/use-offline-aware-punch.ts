import { useOfflineFlow } from '@/hooks/use-offline-flow';
import { forgetPerson } from '@/hooks/use-offline-store';
import { usePunch } from '@/hooks/use-punch';
import { useReturnReason } from '@/hooks/use-return-reason';
import type { MarkType } from '@/lib/attendance/next-step';
import { reasonFor } from '@/lib/attendance/return-reason';

/** The reason of a return a mark made without a connection carries in its note; none for another mark. */
const reasonOf = (type: MarkType, text: string) =>
    reasonFor(type, text).reason ?? null;

/**
 * Marcar online and without a connection in one: `usePunch` for the server's way, `useOfflineFlow` for the phone's queue. With
 * the company's switch on (it comes with every signed answer, `context.offline`), a mark that could not reach the server, or
 * one tapped when the phone knows it has no network, is made without a connection. With it off, Marcar is as it was: online
 * only; a return made without a connection is never refused, its reason travels in the mark's note (spec 5). «¿No es usted?» also takes what the phone kept of the person out of it (not their marks that wait). A start carries the
 * reason written in the form of «Regresé a trabajar» (`returning`), which the server keeps only when it is a return.
 */
export function useOfflineAwarePunch({
    slug,
    deliverUrl,
    ticketsUrl,
    ...options
}: {
    slug: string;
    deliverUrl: string;
    ticketsUrl: string;
} & Omit<Parameters<typeof usePunch>[0], 'onOffline'>) {
    const offline = useOfflineFlow({ slug, deliverUrl, ticketsUrl });
    const enabled = offline.tickets.context?.offline === true;
    const punch = usePunch({
        ...options,
        onOffline: enabled
            ? (type, code) =>
                  offline.start(type, code, reasonOf(type, returning.text))
            : null,
    });
    const returning = useReturnReason(punch.feedback);

    return {
        ...punch,
        /** An answer that names nobody (not confirmed, no network) leaves the screen on the page's person, as before the tap. */
        person: punch.person ?? options.initial,
        offline,
        returning: {
            ...returning,
            /** The form is done with: any answer it opened for is closed too. */
            sent: () => {
                returning.sent();
                punch.dismiss();
            },
            cancelled: () => {
                returning.cancelled();
                punch.dismiss();
            },
        },
        /** `scanned` is the code the app's camera just read for this very mark (the state has not caught up yet). */
        mark: (type: MarkType, scanned?: string) => {
            if (enabled && !navigator.onLine) {
                offline.start(
                    type,
                    scanned ?? punch.code,
                    reasonOf(type, returning.text),
                );
            } else {
                void punch.mark(type, {
                    ...(scanned === undefined ? {} : { scanned }),
                    ...reasonFor(type, returning.text),
                });
            }
        },
        /** «Intentar de nuevo» carries the reason written, as the mark tried did. */
        retry: () => punch.retry((type) => reasonFor(type, returning.text)),
        forget: () => {
            // What the person wrote is theirs: it never goes with the next person's return.
            returning.cancelled();
            void forgetPerson(slug);
            void punch.forget();
        },
    };
}
