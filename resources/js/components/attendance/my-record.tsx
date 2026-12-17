import { useState } from 'react';
import MyRecordSheet from '@/components/attendance/my-record-sheet';
import { Button } from '@/components/ui/button';
import type { RecordOffer } from '@/lib/attendance/my-record';

/**
 * «Mi registro» in «Mi semana» (board «Asistencia — 2026-12-16», 5; Disposiciones de la STPS, Séptima V): the person
 * downloads their marks, hours and incidences as a PDF, as the authority reads it, for the period they pick.
 */
export default function MyRecord({ offer }: { offer: RecordOffer }) {
    const [open, setOpen] = useState(false);

    return (
        <section
            data-test="my-record"
            aria-labelledby="my-record-title"
            className="flex flex-col gap-2.5 rounded-xl border bg-card p-4 text-card-foreground"
        >
            <h2 id="my-record-title" className="text-base font-semibold">
                Mi registro
            </h2>
            <p className="text-base text-muted-foreground">
                Descargue sus marcas, horas e incidencias en PDF, como las ve la
                autoridad. Nunca lleva su ubicación.
            </p>
            <div>
                <Button variant="outline" onClick={() => setOpen(true)}>
                    Descargar mi registro
                </Button>
            </div>
            <MyRecordSheet
                offer={offer}
                open={open}
                onClose={() => setOpen(false)}
            />
        </section>
    );
}
