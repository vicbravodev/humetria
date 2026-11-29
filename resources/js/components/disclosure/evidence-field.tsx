import FileDropZone from '@/components/humetria/file-drop-zone';
import InputError from '@/components/humetria/input-error';
import { OptionalMark } from '@/components/ui/label';

/** The photo or PDF of a means of the disclosure (C4: a drop zone, never the native field), with what was wrong with it. */
export default function EvidenceField({
    id,
    label,
    title,
    hint,
    error,
    optional = false,
}: {
    id: string;
    label: string;
    title: string;
    hint: string;
    error: string | undefined;
    /** Marks it «opcional», as a Label does. */
    optional?: boolean;
}) {
    return (
        <div className="grid gap-2">
            <p className="text-sm font-medium">
                {label}
                {optional && <OptionalMark />}
            </p>
            <FileDropZone
                id={id}
                name="evidence"
                accept="application/pdf,image/jpeg,image/png"
                title={title}
                hint={hint}
                invalid={error !== undefined}
                describedBy={`${id}-error`}
            />
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}
