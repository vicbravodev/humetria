import DatePicker from '@/components/humetria/date-picker';
import TimePicker from '@/components/humetria/time-picker';
import VacancyField from '@/components/recruitment/vacancy-field';
import { Input } from '@/components/ui/input';
import { interviewFieldValues } from '@/lib/recruitment/interviews';
import type { ProfileInterview } from '@/types';

/** When the interview is, in the company's clock, and where: a place, a link to enter, or both. */
export default function CandidateInterviewFields({
    interview,
    errors,
}: {
    interview: ProfileInterview | null;
    errors: Partial<Record<string, string>>;
}) {
    const values = interviewFieldValues(interview);

    return (
        <>
            <VacancyField
                id="interview-date"
                label="Día"
                error={errors['date']}
            >
                <DatePicker
                    id="interview-date"
                    name="date"
                    defaultValue={values.date}
                    invalid={errors['date'] !== undefined}
                />
            </VacancyField>
            <div className="grid grid-cols-2 gap-4">
                <VacancyField
                    id="interview-starts"
                    label="Empieza"
                    error={errors['starts']}
                >
                    <TimePicker
                        id="interview-starts"
                        prompt="Empieza"
                        name="starts"
                        defaultValue={values.starts}
                        invalid={errors['starts'] !== undefined}
                    />
                </VacancyField>
                <VacancyField
                    id="interview-ends"
                    label="Termina"
                    error={errors['ends']}
                >
                    <TimePicker
                        id="interview-ends"
                        prompt="Termina"
                        name="ends"
                        defaultValue={values.ends}
                        invalid={errors['ends'] !== undefined}
                    />
                </VacancyField>
            </div>
            <p className="-mt-3 text-sm text-muted-foreground">
                Hora de la Ciudad de México.
            </p>
            <VacancyField
                id="interview-location"
                label="Lugar"
                hint="La dirección o la sala. Déjalo vacío si es en línea."
                error={errors['location']}
            >
                <Input
                    id="interview-location"
                    name="location"
                    defaultValue={values.location}
                />
            </VacancyField>
            <VacancyField
                id="interview-url"
                label="Enlace de la videollamada"
                error={errors['meeting_url']}
            >
                <Input
                    id="interview-url"
                    name="meeting_url"
                    type="url"
                    inputMode="url"
                    placeholder="https://"
                    defaultValue={values.meetingUrl}
                />
            </VacancyField>
        </>
    );
}
