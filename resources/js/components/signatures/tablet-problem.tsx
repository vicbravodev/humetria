import TabletFrame from '@/components/signatures/tablet-frame';
import { Button } from '@/components/ui/button';

/** A step that could not go on: what happened, never anything of the person, and the way back to the badge. */
export default function TabletProblem({
    title,
    text,
    idle,
    onRestart,
}: {
    title: string;
    text: string;
    idle: string | null;
    onRestart: () => void;
}) {
    return (
        <TabletFrame title={title} lead={text} idle={idle}>
            <Button
                size="lg"
                className="h-14 w-full text-lead"
                onClick={onRestart}
            >
                Volver a empezar
            </Button>
        </TabletFrame>
    );
}
