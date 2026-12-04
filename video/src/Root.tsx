import { Composition } from 'remotion';
import { AnonimatoFilm, anonimato, anonimatoTimeline } from './presentations/anonimato';
import { Nom035Film, nom035, nom035Timeline } from './presentations/nom-035';
import { Nom037Film, nom037, nom037Timeline } from './presentations/nom-037';
import { LeySillaFilm, leySilla, leySillaTimeline } from './presentations/ley-silla';
import { ComplaintsFilm, complaints, complaintsTimeline } from './presentations/complaints';
import { CompensationFilm, compensation, compensationTimeline } from './presentations/compensation';
import { AttendanceFilm, attendance, attendanceTimeline } from './presentations/attendance';
import { LeaveFilm, leave, leaveTimeline } from './presentations/leave';
import { OrgChartFilm, orgChart, orgChartTimeline } from './presentations/org-chart';
import { EngagementFilm, engagement, engagementTimeline } from './presentations/engagement';
import { HeroFilm, hero, heroTimeline } from './presentations/hero';
import { BlogCoverStills } from './presentations/blog-cover';
import { HumiFilm, humi, humiTimeline } from './presentations/humi';
import { RecruitmentFilm, recruitment, recruitmentTimeline } from './presentations/recruitment';
import { OnboardingFilm, onboarding, onboardingTimeline } from './presentations/onboarding';
import { ExpensesFilm, expenses, expensesTimeline } from './presentations/expenses';
import { SurveysFilm, surveys, surveysTimeline } from './presentations/surveys';

export const Root = () => (
    <>
        <Composition id={anonimato.id} component={AnonimatoFilm} durationInFrames={anonimatoTimeline.total} fps={anonimato.fps} width={anonimato.width} height={anonimato.height} defaultProps={{ theme: 'dark' as const }} />
        <Composition id={nom035.id} component={Nom035Film} durationInFrames={nom035Timeline.total} fps={nom035.fps} width={nom035.width} height={nom035.height} defaultProps={{ theme: 'dark' as const }} />
        <Composition id={nom037.id} component={Nom037Film} durationInFrames={nom037Timeline.total} fps={nom037.fps} width={nom037.width} height={nom037.height} defaultProps={{ theme: 'dark' as const }} />
        <Composition id={leySilla.id} component={LeySillaFilm} durationInFrames={leySillaTimeline.total} fps={leySilla.fps} width={leySilla.width} height={leySilla.height} defaultProps={{ theme: 'dark' as const }} />
        <Composition id={complaints.id} component={ComplaintsFilm} durationInFrames={complaintsTimeline.total} fps={complaints.fps} width={complaints.width} height={complaints.height} defaultProps={{ theme: 'dark' as const }} />
        <Composition id={compensation.id} component={CompensationFilm} durationInFrames={compensationTimeline.total} fps={compensation.fps} width={compensation.width} height={compensation.height} defaultProps={{ theme: 'dark' as const }} />
        <Composition id={attendance.id} component={AttendanceFilm} durationInFrames={attendanceTimeline.total} fps={attendance.fps} width={attendance.width} height={attendance.height} defaultProps={{ theme: 'dark' as const }} />
        <Composition id={leave.id} component={LeaveFilm} durationInFrames={leaveTimeline.total} fps={leave.fps} width={leave.width} height={leave.height} defaultProps={{ theme: 'dark' as const }} />
        <Composition id={orgChart.id} component={OrgChartFilm} durationInFrames={orgChartTimeline.total} fps={orgChart.fps} width={orgChart.width} height={orgChart.height} defaultProps={{ theme: 'dark' as const }} />
        <Composition id={engagement.id} component={EngagementFilm} durationInFrames={engagementTimeline.total} fps={engagement.fps} width={engagement.width} height={engagement.height} defaultProps={{ theme: 'dark' as const }} />
        <Composition id={hero.id} component={HeroFilm} durationInFrames={heroTimeline.total} fps={hero.fps} width={hero.width} height={hero.height} defaultProps={{ theme: 'dark' as const }} />
        <Composition id={humi.id} component={HumiFilm} durationInFrames={humiTimeline.total} fps={humi.fps} width={humi.width} height={humi.height} defaultProps={{ theme: 'dark' as const }} />
        <Composition id={recruitment.id} component={RecruitmentFilm} durationInFrames={recruitmentTimeline.total} fps={recruitment.fps} width={recruitment.width} height={recruitment.height} defaultProps={{ theme: 'dark' as const }} />
        <Composition id={onboarding.id} component={OnboardingFilm} durationInFrames={onboardingTimeline.total} fps={onboarding.fps} width={onboarding.width} height={onboarding.height} defaultProps={{ theme: 'dark' as const }} />
        <Composition id={expenses.id} component={ExpensesFilm} durationInFrames={expensesTimeline.total} fps={expenses.fps} width={expenses.width} height={expenses.height} defaultProps={{ theme: 'dark' as const }} />
        <Composition id={surveys.id} component={SurveysFilm} durationInFrames={surveysTimeline.total} fps={surveys.fps} width={surveys.width} height={surveys.height} defaultProps={{ theme: 'dark' as const }} />
        <BlogCoverStills />
    </>
);
