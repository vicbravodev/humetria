import Combobox from '@/components/humetria/combobox';
import DatePicker from '@/components/humetria/date-picker';
import FileDropZone from '@/components/humetria/file-drop-zone';
import InputError from '@/components/humetria/input-error';
import TrainingAttendeesField from '@/components/telework/training-attendees-field';
import TrainingTopicsField from '@/components/telework/training-topics-field';
import { Label, OptionalMark } from '@/components/ui/label';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import type { Option } from '@/lib/option-search';
import { serverSource } from '@/lib/server-options';
import { options } from '@/routes/tenant/telework/work-centers';
import type { TrainingChoice } from '@/types';

const CARD =
    'flex cursor-pointer items-center gap-3 rounded-lg border border-input bg-card px-4 py-3 transition-colors duration-instant ease-out hover:bg-muted has-checked:border-2 has-checked:border-primary has-checked:bg-accent has-checked:px-[15px] has-checked:py-[11px] has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ring';

type Errors = Partial<Record<string, string>>;

/** The data of a training: center, day, modality, 8.1 topics, attendees and the optional signed list. */
export default function TrainingFields({
    center,
    onCenter,
    today,
    topics,
    modalities,
    errors,
}: {
    center: Option | null;
    onCenter: (center: Option) => void;
    today: string;
    topics: TrainingChoice[];
    modalities: TrainingChoice[];
    errors: Errors;
}) {
    const tenantSlug = useTenantSlug();
    return (
        <>
            <div className="grid items-start gap-4 sm:grid-cols-2">
                <div className="grid gap-2">
                    <Label htmlFor="training-center">Centro de trabajo</Label>
                    <Combobox
                        id="training-center"
                        name="work_center_id"
                        source={serverSource(options.url(tenantSlug))}
                        defaultValue={center ?? undefined}
                        placeholder="Elige un centro"
                        invalid={errors['work_center_id'] !== undefined}
                        describedBy="training-center-error"
                        onChange={onCenter}
                    />
                    <InputError
                        id="training-center-error"
                        message={errors['work_center_id']}
                    />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="training-date">Fecha</Label>
                    <DatePicker
                        id="training-date"
                        name="held_on"
                        defaultValue={today}
                        invalid={errors['held_on'] !== undefined}
                        describedBy="training-date-error"
                    />
                    <InputError
                        id="training-date-error"
                        message={errors['held_on']}
                    />
                </div>
            </div>
            <fieldset className="grid gap-2">
                <legend className="mb-1 font-medium">Modalidad</legend>
                <div className="grid gap-2 sm:grid-cols-3">
                    {modalities.map((modality) => (
                        <label key={modality.value} className={CARD}>
                            <input
                                type="radio"
                                name="modality"
                                value={modality.value}
                                className="size-5 shrink-0 accent-primary"
                            />
                            {modality.label}
                        </label>
                    ))}
                </div>
                <InputError message={errors['modality']} />
            </fieldset>
            <TrainingTopicsField topics={topics} error={errors['topics']} />
            <TrainingAttendeesField
                key={center?.value ?? ''}
                centerId={center?.value ?? ''}
                error={errors['employee_ids']}
            />
            <div className="grid gap-2">
                <p className="font-medium">
                    Lista de asistencia firmada
                    <OptionalMark />
                </p>
                <FileDropZone
                    id="training-evidence"
                    name="evidence"
                    accept="application/pdf"
                    title="Arrastra la lista aquí o elígela"
                    hint="En PDF"
                    invalid={errors['evidence'] !== undefined}
                    describedBy="training-evidence-error"
                />
                <InputError
                    id="training-evidence-error"
                    message={errors['evidence']}
                />
            </div>
        </>
    );
}
