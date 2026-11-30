import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const POINTS = ['1', '2', '3', '4', '5'];

/** The two ends of a scale of 1 to 5, with the five points the person will choose from. */
export default function ScaleLabels({
    id,
    labels,
    readOnly,
    onChange,
}: {
    id: string;
    labels: [string, string];
    readOnly: boolean;
    onChange: (labels: [string, string]) => void;
}) {
    const [low, high] = labels;

    return (
        <div className="flex flex-col gap-3">
            <div className="grid gap-3 sm:grid-cols-2">
                <div className="flex flex-col gap-2">
                    <Label htmlFor={`${id}-low`}>Etiqueta del 1</Label>
                    <Input
                        id={`${id}-low`}
                        value={low}
                        disabled={readOnly}
                        maxLength={300}
                        onChange={(event) =>
                            onChange([event.target.value, high])
                        }
                    />
                </div>
                <div className="flex flex-col gap-2">
                    <Label htmlFor={`${id}-high`}>Etiqueta del 5</Label>
                    <Input
                        id={`${id}-high`}
                        value={high}
                        disabled={readOnly}
                        maxLength={300}
                        onChange={(event) =>
                            onChange([low, event.target.value])
                        }
                    />
                </div>
            </div>
            <div aria-hidden className="grid grid-cols-5 gap-2">
                {POINTS.map((point) => (
                    <span
                        key={point}
                        className="flex h-10 items-center justify-center rounded-lg border text-muted-foreground tabular-nums"
                    >
                        {point}
                    </span>
                ))}
            </div>
        </div>
    );
}
