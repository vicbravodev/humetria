import { cn } from '@/lib/utils';

const SCALE = Array.from({ length: 11 }, (_, number) => number);

/**
 * How likely they would recommend it, 0 to 10 (board ContestarIndice): two rows on a phone and one on a computer, cells of
 * 52 px, both ends named, and a line that echoes the number chosen. Native radios: the arrows move between them. `phone`
 * keeps the two rows whatever the window.
 */
export default function RecommendAnswer({
    name,
    title,
    value,
    onChange,
    describedBy,
    phone = false,
}: {
    name: string;
    title: string;
    describedBy: string | undefined;
    value: number | undefined;
    onChange: (value: number) => void;
    phone?: boolean;
}) {
    return (
        <div className="flex flex-col gap-3">
            <fieldset
                aria-describedby={describedBy}
                className="flex flex-col gap-3 text-meta text-muted-foreground"
            >
                <legend className="sr-only">
                    {title} Elija un número del 0 al 10.
                </legend>
                <p>
                    <strong className="font-semibold text-foreground">0</strong>{' '}
                    Nada probable
                </p>
                <div
                    className={cn(
                        'grid grid-cols-6 gap-2',
                        !phone && 'md:grid-cols-11',
                    )}
                >
                    {SCALE.map((number) => (
                        <label
                            key={number}
                            className={cn(
                                'flex min-h-[52px] cursor-pointer items-center justify-center rounded-lg border border-input bg-card text-lg font-medium text-foreground tabular-nums transition-[color,background-color,border-color,scale] duration-fast ease-out hover:bg-muted active:scale-[0.97] motion-reduce:active:scale-100',
                                'has-checked:border-2 has-checked:border-primary has-checked:bg-primary has-checked:font-semibold has-checked:text-primary-foreground',
                                'has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ring',
                            )}
                        >
                            <input
                                type="radio"
                                name={name}
                                value={number}
                                checked={value === number}
                                onChange={() => onChange(number)}
                                className="sr-only"
                            />
                            {number}
                        </label>
                    ))}
                </div>
                <p className="text-right">
                    <strong className="font-semibold text-foreground">
                        10
                    </strong>{' '}
                    Muy probable
                </p>
            </fieldset>
            <p aria-live="polite" className="min-h-7 text-muted-foreground">
                {value !== undefined && (
                    <>
                        Su respuesta:{' '}
                        <strong className="font-semibold text-foreground">
                            {value}
                        </strong>{' '}
                        de 10
                    </>
                )}
            </p>
        </div>
    );
}
