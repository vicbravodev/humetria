import { useState } from 'react';
import { useOfflineQueue } from '@/hooks/use-offline-queue';
import { keepAnswer } from '@/hooks/use-offline-store';
import { getKey } from '@/hooks/use-punch';
import { xsrfToken } from '@/lib/assistant/xsrf';
import { correctionBody, correctionReason } from '@/lib/attendance/correction';
import type { DayDraft } from '@/lib/attendance/correction';
import { sendWeek } from '@/lib/attendance/week';
import { answerWeek } from '@/lib/attendance/week-answer';
import { weekMessage } from '@/lib/attendance/week-messages';
import type { WeekView } from '@/lib/attendance/week';

export type WeekAction = 'read' | 'confirm' | 'dispute' | 'correct';

/**
 * «Mi semana»: every read and every answer asks the device for a signature of its own, and every answer leaves its acta;
 * nothing of the person is kept in the browser, only on screen until the page closes.
 */
export function useWeek({
    slug,
    deliverUrl,
    optionsUrl,
    weekUrl,
    start,
    correctionOptionsUrl,
    correctionUrl,
}: {
    slug: string;
    deliverUrl: string;
    optionsUrl: string;
    weekUrl: string;
    start: string | null;
    correctionOptionsUrl: string;
    correctionUrl: string;
}) {
    // The person's marks made without a connection: counted here, and delivered as the week opens.
    const queue = useOfflineQueue({ slug, deliverUrl });
    const [week, setWeek] = useState<WeekView | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [working, setWorking] = useState<WeekAction | null>(null);
    const [notice, setNotice] = useState<string | null>(null);

    const send = async (
        action: WeekAction,
        url: string,
        body: Record<string, unknown>,
    ): Promise<boolean> => {
        if (!('PublicKeyCredential' in window)) {
            setError(weekMessage('unsupported'));

            return false;
        }

        setWorking(action);
        setError(null);
        setNotice(null);
        const deps = {
            fetcher: fetch.bind(window),
            getKey,
            xsrf: xsrfToken(document.cookie),
            onAnswer: keepAnswer,
        };
        // An answer is signed on its acta's own challenge; a read and a correction, on one of the week's or the correction's.
        const outcome =
            action === 'confirm' || action === 'dispute'
                ? await answerWeek(url, body, deps)
                : await sendWeek(
                      {
                          optionsUrl:
                              action === 'correct'
                                  ? correctionOptionsUrl
                                  : optionsUrl,
                          url,
                          body,
                      },
                      deps,
                  );
        setWorking(null);

        if (outcome.kind === 'failed') {
            // A week that changed since it was read comes back as it is now: shown, to be read again before answering.
            if (outcome.week !== undefined) {
                setWeek(outcome.week);
            }

            setError(
                weekMessage(
                    action === 'correct'
                        ? correctionReason(outcome.reason)
                        : outcome.reason,
                ),
            );

            return false;
        }

        setWeek(outcome.week);
        setNotice(
            action === 'correct'
                ? 'Su solicitud llegó a Recursos Humanos. Aquí verá su respuesta.'
                : null,
        );

        return true;
    };

    return {
        week,
        queue,
        error,
        notice,
        working,
        read: () => send('read', weekUrl, start === null ? {} : { start }),
        confirm: (url: string) =>
            send('confirm', url, { digest: week?.digest }),
        dispute: (url: string, reason: string) =>
            send('dispute', url, { reason, digest: week?.digest }),
        // The answer is the week with the request in it.
        correct: (draft: DayDraft) =>
            send(
                'correct',
                correctionUrl,
                correctionBody(draft, week?.week.start ?? null),
            ),
    };
}
