import { CalendarDays } from 'lucide-react';
import ToneTile from '@/components/humetria/tone-tile';

/**
 * Before anything of the person shows (board «Asistencia: Mi semana, centrado»): a state screen, its group in the middle of
 * the free space, the 80 px icon coming in; their week opens only once their device verifies them (the button is at the foot).
 */
export default function WeekGate() {
    return (
        <section className="flex max-w-xs flex-col items-center gap-4 text-center">
            <ToneTile icon={CalendarDays} size="portal" appear />
            <h1 className="text-title-portal">Vea su semana</h1>
            <p className="text-lead text-muted-foreground">
                Verifique una vez con su huella, su rostro o su PIN. Después
                puede cambiar de semana sin repetirlo.
            </p>
        </section>
    );
}
