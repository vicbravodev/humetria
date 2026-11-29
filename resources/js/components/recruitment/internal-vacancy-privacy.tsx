import { ChevronDown } from 'lucide-react';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';

/** The company's privacy notice, which the person accepts by applying: closed until they open it. */
export default function InternalVacancyPrivacy({
    notice,
}: {
    notice: string | null;
}) {
    if (notice === null) {
        return null;
    }

    return (
        <Collapsible className="flex flex-col gap-2">
            <CollapsibleTrigger className="group touch-hit flex w-fit items-center gap-1.5 font-medium text-primary">
                Al postularse acepta el aviso de privacidad
                <ChevronDown
                    aria-hidden
                    className="size-4 transition-transform group-data-[state=open]:rotate-180"
                />
            </CollapsibleTrigger>
            <CollapsibleContent>
                <p className="whitespace-pre-line text-muted-foreground">
                    {notice}
                </p>
            </CollapsibleContent>
        </Collapsible>
    );
}
