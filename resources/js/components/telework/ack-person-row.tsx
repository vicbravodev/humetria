import AckConfirmed from '@/components/telework/ack-confirmed';
import { Badge } from '@/components/ui/badge';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import type { AckPerson } from '@/types';

/** One person asked to confirm: their name and job, how they stand, and a box to tick when RH records paper for them. */
export default function AckPersonRow({
    person,
    selectable,
    checked,
    disabled,
    onCheckedChange,
}: {
    person: AckPerson;
    selectable: boolean;
    checked: boolean;
    disabled: boolean;
    onCheckedChange: (checked: boolean) => void;
}) {
    const done = person.status === 'acknowledged';
    const tickable = selectable && !done;

    return (
        <li className="flex items-center gap-3 px-4 py-3">
            {tickable && (
                <Checkbox
                    id={`ack-${person.id}`}
                    aria-label={`Elegir a ${person.name}`}
                    checked={checked}
                    disabled={disabled}
                    onCheckedChange={(state) => onCheckedChange(state === true)}
                />
            )}
            <Label
                htmlFor={tickable ? `ack-${person.id}` : undefined}
                className="flex min-w-0 flex-1 flex-col items-start gap-0.5 font-normal"
            >
                <span className="font-medium">{person.name}</span>
                <span className="text-sm text-muted-foreground">
                    {person.jobTitle}
                </span>
            </Label>
            {done ? (
                <AckConfirmed
                    label={person.channelLabel}
                    on={person.acknowledgedOn}
                    actaUrl={person.actaUrl}
                />
            ) : (
                <Badge variant="warning">Pendiente</Badge>
            )}
        </li>
    );
}
