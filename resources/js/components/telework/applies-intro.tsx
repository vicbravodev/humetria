import { Button } from '@/components/ui/button';
import Notice from '@/components/humetria/notice';

/** The start of «¿Te aplica la NOM-037?» (board V2-Aplica): what it asks, how long it takes and what the 40 % means. */
export default function AppliesIntro({
    center,
    onStart,
}: {
    center: string;
    onStart: () => void;
}) {
    return (
        <div className="flex flex-col gap-5">
            <h1 className="text-h1 text-balance">
                Primero, veamos si la NOM-037 te aplica en {center}
            </h1>
            <p className="text-lead text-muted-foreground">
                Son 2 preguntas y tarda un minuto. Con tus respuestas armamos tu
                ruta, o te dejamos constancia de que no te aplica.
            </p>
            <Notice tone="info">
                <p>
                    La NOM-037 no es para el home office de vez en cuando.
                    Aplica a quien trabaja fuera del centro{' '}
                    <strong className="font-semibold">
                        más del 40 % de su tiempo
                    </strong>
                    .
                </p>
            </Notice>
            <div>
                <Button size="lg" onClick={onStart}>
                    Empezar
                </Button>
            </div>
        </div>
    );
}
