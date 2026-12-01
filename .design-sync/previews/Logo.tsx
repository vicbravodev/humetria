import { Logo } from 'humetria';

export const Horizontal = () => <Logo className="h-[26px]" />;

export const Symbol = () => <Logo kind="symbol" className="h-10" />;

export const Seal = () => <Logo kind="seal" className="h-4" />;

// `tone` fixes the file to one mode: the dark-mode seal inside a dark miniature drawn on a light page.
export const FixedTone = () => (
    <div className="flex items-center gap-4">
        <div className="rounded-lg border bg-card p-3">
            <Logo kind="seal" tone="light" className="h-4" />
        </div>
        <div className="dark rounded-lg bg-background p-3">
            <Logo kind="seal" tone="dark" className="h-4" />
        </div>
    </div>
);
