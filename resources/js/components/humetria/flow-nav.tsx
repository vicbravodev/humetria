import { Button } from '@/components/ui/button';

/**
 * «Anterior» and «Siguiente» of a question flow (board V2-Politica), with «Puedes cambiarlo después» (`note` says it in
 * usted in the person's portal). It never moves on by itself: an answer only marks the option. On the `last` step there is
 * no «Siguiente».
 */
export default function FlowNav({
    first,
    last = false,
    note = 'Puedes cambiarlo después',
    onBack,
    onNext,
}: {
    first: boolean;
    last?: boolean;
    note?: string;
    onBack: () => void;
    onNext: () => void;
}) {
    return (
        <div className="flex flex-wrap items-center gap-3 pt-2">
            <Button
                size="lg"
                variant="outline"
                onClick={onBack}
                disabled={first}
            >
                Anterior
            </Button>
            {!last && (
                <Button size="lg" onClick={onNext}>
                    Siguiente
                </Button>
            )}
            <span className="ml-2 text-sm whitespace-nowrap text-muted-foreground">
                {note}
            </span>
        </div>
    );
}
