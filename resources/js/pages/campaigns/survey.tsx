import { Head } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import SurveyDone from '@/components/campaigns/survey/survey-done';
import SurveyFlow from '@/components/campaigns/survey/survey-flow';
import PublicFrame from '@/components/public-frame';
import SurveyUnavailableNotice from '@/components/campaigns/survey/survey-unavailable';
import { forgetLink, introCopy, tokenFromPath } from '@/lib/survey';
import type {
    CampaignKind,
    SurveyInstrument,
    SurveyUnavailable,
} from '@/types';

export default function Survey({
    token,
    unavailable,
    company,
    kind,
    closesOn,
    instruments,
    minGroup,
}: {
    token: string | null;
    unavailable: SurveyUnavailable | null;
    company: string | null;
    /** Which campaign the link belongs to; none when it opens nothing. */
    kind: CampaignKind | null;
    closesOn: string | null;
    instruments: SurveyInstrument[];
    /** The minimum of people per group the evaluation froze at launch; none when the link opens nothing. */
    minGroup: number | null;
}) {
    const next = instruments.find(
        (instrument) => instrument.status === 'pending',
    );
    const campaignKind = kind ?? 'nom035_evaluation';
    const copy = introCopy(campaignKind);
    const frameName = company ?? 'Evaluación';
    const [justSent, setJustSent] = useState<string | null>(null);
    const usable = unavailable === null && next !== undefined;

    // A link that no longer works leaves nothing of it behind on the device.
    useEffect(() => {
        const link = tokenFromPath(window.location.pathname);

        if (!usable && link !== null) {
            forgetLink(window.localStorage, link);
        }
    }, [usable]);

    if (unavailable === 'done') {
        return (
            <PublicFrame company={frameName} seal="encuesta-fin">
                <Head title={copy.headTitle} />
                <SurveyDone kind={kind} />
            </PublicFrame>
        );
    }

    return (
        <PublicFrame company={frameName}>
            <Head title={copy.headTitle} />
            {unavailable !== null ||
            company === null ||
            token === null ||
            next === undefined ? (
                <div className="w-full max-w-2xl">
                    <SurveyUnavailableNotice
                        reason={unavailable ?? 'invalid'}
                    />
                </div>
            ) : (
                <SurveyFlow
                    // A new key once a guide is sent: the person is back at the list, the sent one marked.
                    key={next.key}
                    token={token}
                    company={company}
                    kind={campaignKind}
                    closesOn={closesOn}
                    copy={copy}
                    instruments={instruments}
                    minGroup={minGroup}
                    next={next}
                    justSent={justSent}
                    onSent={setJustSent}
                />
            )}
        </PublicFrame>
    );
}
