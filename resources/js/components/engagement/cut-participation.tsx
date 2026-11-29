import { Lock } from 'lucide-react';
import { useState } from 'react';
import BarMeter from '@/components/humetria/bar-meter';
import CountTabs from '@/components/humetria/count-tabs';
import { pointsText } from '@/lib/engagement/format';
import { percent } from '@/lib/evaluation';
import { hidesSmallGroups, NO_GROUP_MINIMUM } from '@/lib/group-minimum';
import type { ClimateCut } from '@/types';

/**
 * Participation by group (pantalla Clima · Avance): one cut at a time in tabs, each group with its share against the
 * whole survey (the vertical mark) and how many answered of how many. The groups under the minimum are not here, so
 * nobody can be picked out.
 */
export default function CutParticipation({
    cuts,
    minGroup,
    overall,
}: {
    cuts: ClimateCut[];
    minGroup: number;
    /** The share of the whole survey: the reference of every bar. */
    overall: number | null;
}) {
    const [key, setKey] = useState(cuts[0]?.key);
    const cut = cuts.find((candidate) => candidate.key === key) ?? cuts[0];
    const empty = (
        <p className="text-sm text-muted-foreground">
            {hidesSmallGroups(minGroup)
                ? `Ningún grupo de este tipo llega a ${minGroup} personas.`
                : 'Ningún grupo de este tipo tiene personas invitadas.'}
        </p>
    );

    return (
        <section
            aria-labelledby="cuts-title"
            className="flex min-w-0 flex-col gap-5 card p-6"
        >
            <h2 id="cuts-title" className="text-card-title">
                Participación por grupo
            </h2>
            {cut === undefined ? (
                empty
            ) : (
                <CountTabs
                    label="Ver por"
                    id="cuts"
                    views={cuts.map((candidate) => ({
                        key: candidate.key,
                        label: candidate.title,
                    }))}
                    selected={cut.key}
                    onSelect={setKey}
                >
                    {cut.groups.length === 0 ? (
                        empty
                    ) : (
                        <ul className="flex flex-col gap-4">
                            {cut.groups.map((group, index) => {
                                const share = percent(
                                    group.answered,
                                    group.invited,
                                );

                                return (
                                    <li
                                        key={group.label}
                                        className="flex flex-col gap-1.5"
                                    >
                                        <div className="flex flex-wrap justify-between gap-x-3 text-sm">
                                            <span className="font-medium">
                                                {group.label}
                                            </span>
                                            <span className="tabular-nums">
                                                <strong className="font-semibold">
                                                    {share} %
                                                </strong>{' '}
                                                <span className="text-muted-foreground">
                                                    {group.answered} de{' '}
                                                    {group.invited}
                                                    {overall !== null &&
                                                        ` · ${pointsText(share - overall)}`}
                                                </span>
                                            </span>
                                        </div>
                                        <BarMeter
                                            percent={share}
                                            tooltip={`Contestaron en ${group.label}: ${share} %`}
                                            index={index}
                                            {...(overall === null
                                                ? {}
                                                : { reference: overall })}
                                        />
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </CountTabs>
            )}
            <div className="flex flex-col gap-1 text-sm text-muted-foreground">
                {overall !== null && (
                    <p>La marca vertical es el total: {overall} %.</p>
                )}
                <p className="flex items-center gap-1.5">
                    <Lock aria-hidden className="size-4" />
                    {hidesSmallGroups(minGroup)
                        ? `Los grupos de menos de ${minGroup} personas no se muestran.`
                        : NO_GROUP_MINIMUM}
                </p>
            </div>
        </section>
    );
}
