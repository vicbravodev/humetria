import { cn } from '@/lib/utils';

export type StepTone =
    | 'accent'
    | 'current'
    | 'pending'
    | 'done'
    | 'risk'
    | 'ok';
export type StepSize = 'sm' | 'md' | 'lg';

const TONES: Record<StepTone, string> = {
    accent: 'bg-accent text-primary',
    current: 'bg-primary text-primary-foreground',
    pending: 'bg-muted text-muted-foreground',
    // A step already taken: the solid accent, with a check in place of its number.
    done: 'bg-primary text-primary-foreground',
    // Urgency, not a risk level (design-system.md, «Los tonos risk-* fuera de la escala»): a finding that asks for care.
    risk: 'bg-risk-muy-alto-bg text-risk-muy-alto-fg',
    ok: 'bg-risk-bajo-bg text-risk-bajo-fg',
};

const SIZES: Record<StepSize, string> = {
    sm: 'size-6 text-caption',
    md: 'size-8 text-sm font-semibold',
    lg: 'size-10 text-lg font-semibold',
};

/**
 * The look of StepNumber, shared with the steps of EmptyState (a piece of the design system does not import another).
 * Only they use it: anywhere else the number is drawn with StepNumber (DesignSystemReuseTest).
 */
export function stepNumberClass(tone: StepTone, size: StepSize): string {
    return cn(
        'flex shrink-0 items-center justify-center rounded-full tabular-nums',
        SIZES[size],
        TONES[tone],
    );
}
