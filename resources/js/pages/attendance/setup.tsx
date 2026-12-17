import { Head, setLayoutProps } from '@inertiajs/react';
import { CalendarClock } from 'lucide-react';
import SetupSteps from '@/components/attendance/setup-steps';
import Notice from '@/components/humetria/notice';
import PageHeader from '@/components/humetria/page-header';
import ProgressBar from '@/components/humetria/progress-bar';
import { Badge } from '@/components/ui/badge';
import { attendanceTrail } from '@/lib/attendance/trail';
import {
    curpNotice,
    deadlineText,
    setupProgress,
} from '@/lib/attendance/setup';
import type { AttendanceSetupProps } from '@/types';

/**
 * The road to the first mark and to a complete registro: the warning while people lack the CURP the authority asks for
 * (Disposición Cuarta, fr. III), how many of the five steps are ready and the days left to the date the registro is
 * mandatory (1 January 2027, LFT art. 132-XXXIV), then the steps one under another, with a single filled button: the next
 * one to do.
 */
export default function AttendanceSetup({ setup }: AttendanceSetupProps) {
    setLayoutProps({
        breadcrumbs: attendanceTrail('Puesta en marcha'),
    });
    const { done, total } = setupProgress(setup);
    const ready = done === total;
    const curp = curpNotice(setup);

    return (
        <>
            <Head title="Puesta en marcha · Asistencia" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    caption="Asistencia"
                    title="Puesta en marcha"
                    status={
                        ready ? (
                            <Badge variant="success">Todo listo</Badge>
                        ) : (
                            <Badge variant="warning">
                                Obligatorio desde el 1 de enero de 2027
                            </Badge>
                        )
                    }
                    description={
                        ready
                            ? 'Tus centros, horarios, teléfonos, política y CURP están listos: tus personas ya pueden marcar y el registro lleva lo que pide la autoridad.'
                            : 'Lo que falta para que la primera marca valga y para que el registro que entregas a la autoridad lleve los datos que piden las Disposiciones de la STPS.'
                    }
                />
                {curp !== null && (
                    <Notice data-test="curp-notice">
                        <span>
                            Desde el <strong>{curp.date}</strong> {curp.text}
                        </span>
                    </Notice>
                )}
                <section
                    data-tour="attendance-setup"
                    aria-labelledby="avance"
                    className="flex flex-col gap-3 card p-6"
                >
                    <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                        <h2 id="avance" className="text-card-title">
                            {`${done} de ${total} pasos listos`}
                        </h2>
                        <p className="flex items-center gap-1.5 text-sm text-muted-foreground">
                            <CalendarClock aria-hidden className="size-4" />
                            {deadlineText(setup.daysLeft)}
                        </p>
                    </div>
                    <ProgressBar
                        value={done}
                        max={total}
                        label="Pasos de la puesta en marcha"
                    />
                    <p className="text-sm text-pretty text-muted-foreground">
                        {ready
                            ? 'Todo listo para que marquen. Los pasos siguen abiertos por si quieres revisarlos.'
                            : 'Un paso cuenta como listo cuando ya no impide que una marca valga o que el registro esté completo. Los pasos a medias dicen cuánto les falta.'}
                    </p>
                </section>
                <SetupSteps setup={setup} />
            </div>
        </>
    );
}
