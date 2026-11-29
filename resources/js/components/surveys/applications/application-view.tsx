import ChannelReachCard from '@/components/humetria/channel-reach-card';
import ApplicationActions from '@/components/surveys/applications/application-actions';
import AnswersCard from '@/components/surveys/applications/answers-card';
import ApplicationHeader from '@/components/surveys/applications/application-header';
import OpenLinkNotices from '@/components/surveys/applications/open-link-notices';
import PrivacyCard from '@/components/surveys/applications/privacy-card';
import QrCard from '@/components/surveys/applications/qr-card';
import ResultsCard from '@/components/surveys/applications/results-card';
import RosterParticipation from '@/components/surveys/applications/roster-participation';
import TabletCard from '@/components/surveys/applications/tablet-card';
import TimeCard from '@/components/surveys/applications/time-card';
import { Badge } from '@/components/ui/badge';
import type { ApplicationPageProps } from '@/types';

/** The page of an application: how it goes (counts only), its link and QR when open, and its results when they can be read. */
export default function ApplicationView(props: ApplicationPageProps) {
    const { survey, application, participation, time } = props;
    const openLink = application.entry === 'open_link';

    return (
        <>
            <ApplicationHeader
                survey={survey}
                application={application}
                participation={participation}
            >
                <ApplicationActions
                    surveyId={survey.id}
                    application={application}
                    can={props.can}
                />
            </ApplicationHeader>
            {application.fields.length > 0 && (
                <div className="flex flex-wrap items-center gap-2">
                    <span className="text-sm text-muted-foreground">
                        Campos:
                    </span>
                    {application.fields.map((field) => (
                        <Badge key={field.label} variant="secondary">
                            {field.label}: {field.value}
                        </Badge>
                    ))}
                </div>
            )}
            <OpenLinkNotices entry={application.entry} mode={survey.mode} />
            <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_380px] xl:items-start">
                <div className="flex min-w-0 flex-col gap-6">
                    {openLink && application.status !== 'draft' && (
                        <section
                            className="grid gap-4 sm:grid-cols-2"
                            aria-label="Participación"
                        >
                            <AnswersCard
                                answered={participation.answered}
                                expected={application.expected}
                                mode={survey.mode}
                            />
                            {time !== null && (
                                <TimeCard
                                    time={time}
                                    closesText={application.closesText}
                                />
                            )}
                        </section>
                    )}
                    {participation.invited !== null &&
                        participation.invited > 0 && (
                            <RosterParticipation
                                answered={participation.answered}
                                invited={participation.invited}
                                mode={survey.mode}
                            />
                        )}
                    <ChannelReachCard reach={participation.reach} />
                    <ResultsCard
                        mode={survey.mode}
                        status={application.status}
                        closesText={application.closesText}
                        minGroup={application.minGroup}
                        surveyId={survey.id}
                        applicationId={application.id}
                        readable={props.resultsReadable}
                    />
                </div>
                <aside className="flex flex-col gap-4">
                    {props.qrUrl !== null && props.openUrl !== null && (
                        <>
                            <QrCard
                                name={application.name}
                                qrUrl={props.qrUrl}
                                openUrl={props.openUrl}
                            />
                            {props.kioskUrl !== null && (
                                <TabletCard
                                    kioskUrl={props.kioskUrl}
                                    applicationName={application.name}
                                />
                            )}
                        </>
                    )}
                    <PrivacyCard
                        mode={survey.mode}
                        entry={application.entry}
                        minGroup={application.minGroup}
                    />
                </aside>
            </div>
        </>
    );
}
