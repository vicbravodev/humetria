import { Seal } from 'humetria';

// At the foot of a portal page: a link to the landing that opens apart (utm_content=portal), never removable.
export const Linked = () => (
    <footer className="flex justify-center border-t pt-4">
        <Seal link="portal" className="h-4" />
    </footer>
);

// Without `link`: the image alone (a screen on a wall, the middle of a survey).
export const ImageOnly = () => <Seal className="h-4" />;

// `tone` fixes its mode inside a miniature drawn in the other one (the light mail on a dark page, and the reverse).
export const FixedTone = () => (
    <div className="flex items-center gap-4">
        <div className="rounded-lg border bg-card p-3">
            <Seal tone="light" className="h-2.5" />
        </div>
        <div className="dark rounded-lg bg-background p-3">
            <Seal tone="dark" className="h-2.5" />
        </div>
    </div>
);
