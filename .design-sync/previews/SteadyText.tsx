import { SteadyText } from 'humetria';

const options = ['Semana', 'Quincena', 'Mes'];

export const ChosenWithoutMoving = () => (
    <div className="flex gap-2">
        {options.map((option, index) => (
            <span
                key={option}
                className={
                    index === 1
                        ? 'rounded-lg border border-primary bg-accent px-3 py-1.5 text-sm text-accent-foreground'
                        : 'rounded-lg border px-3 py-1.5 text-sm'
                }
            >
                <SteadyText text={option} weight={index === 1 ? 'semibold' : 'medium'} />
            </span>
        ))}
    </div>
);
