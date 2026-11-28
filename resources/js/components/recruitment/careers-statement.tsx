import { Scale } from 'lucide-react';

/** The fixed non-discrimination statement (R6) on every careers page and vacancy: it is the company's, not optional. */
export default function CareersStatement({ statement }: { statement: string }) {
    return (
        <div className="flex items-start gap-4 rounded-2xl bg-muted px-6 py-5">
            <Scale aria-hidden className="mt-0.5 size-6 shrink-0" />
            <div className="flex flex-col gap-1.5">
                <p className="font-semibold">Igualdad de oportunidades</p>
                <p className="text-base">{statement}</p>
            </div>
        </div>
    );
}
