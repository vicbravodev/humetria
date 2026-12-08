import ReportEvidence from '@/components/attendance/report-evidence';
import type { AttendanceReportProps } from '@/types';

const EVIDENCE = [
    {
        level: 'Fuerte',
        text: 'Completa para su modo: marcó con el QR dentro de una zona o, en un centro en campo, con su ubicación dentro de la precisión de la política.',
    },
    {
        level: 'Media',
        text: 'Solo cumplió una de las dos pruebas, o marcó en campo sin una ubicación precisa.',
    },
    {
        level: 'Básica',
        text: 'Marcó en remoto o desde un navegador de confianza.',
    },
    {
        level: 'Corregida',
        text: 'RH o la persona la corrigió; la original se conserva.',
    },
];

const OFFLINE_NOTE =
    'Una marca sin conexión se hizo sin conexión y llegó después. Cuenta a la hora que declaró la persona, acotada por lo que el servidor comprueba (su boleto, sus otras marcas y la hora en que llegó); si pasaron más de 4 h entre su boleto y su llegada queda señalada para que RH la revise primero. Con el QR del centro, reciente, se sabe además que no fue antes de ese código (evidencia media); sin QR, la evidencia es básica. RH la verifica.';

const VISIT_NOTE =
    '«De visita en …» es una marca hecha en otro centro habilitado para la persona. Informa; no es un aviso. De quien marca en varios centros, su semana completa va en el reporte de su centro base, a la hora de ese centro, y no aparece en el del centro que visitó.';

/** A start after a day closed with its end (criterio 5.2): the report tells it, never why. */
const RETURNED_NOTE =
    '«Regresó a trabajar» es un día con otra entrada después de una jornada cerrada con su salida: informa, no es un aviso, y el reporte nunca dice el motivo.';

/** How to read the report: what it holds, how its hours are split and what is left out. */
export default function ReportLegend({
    generatedAt,
    timezone,
    onlyDownload,
}: Pick<AttendanceReportProps, 'generatedAt' | 'timezone'> & {
    onlyDownload: boolean;
}) {
    return (
        <section
            aria-labelledby="como-leer"
            className="flex flex-col gap-3 card p-6 text-sm text-muted-foreground"
        >
            <h2 id="como-leer" className="text-card-title text-foreground">
                Cómo leer este reporte
            </h2>
            <p className="text-foreground">
                La evidencia de un día es la de su marca más débil:
            </p>
            <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                {EVIDENCE.map(({ level, text }) => (
                    <div key={level} className="flex flex-col gap-1.5">
                        <dt className="font-semibold text-foreground">
                            <ReportEvidence level={level} />
                        </dt>
                        <dd>{text}</dd>
                    </div>
                ))}
            </dl>
            <ul className="flex list-disc flex-col gap-2 border-t pt-4 pl-5 text-pretty">
                <li>
                    Las horas son de la Ciudad de México (America/Mexico_City).
                    Un día es de la fecha de su inicio y del centro donde
                    empezó: un turno de noche de domingo a lunes es del domingo.
                </li>
                <li>
                    Aparecen los días con marcas y, sin horas ni evidencia, cada
                    día de vacaciones o permiso aprobado es una fila que dice
                    «Vacaciones» o «Permiso» (nunca el tipo de permiso): no
                    cuenta entre los días con marcas ni espera conformidad. Un
                    día sin marcas ni ausencia no aparece, aunque su horario lo
                    programe.
                </li>
                <li>
                    El tiempo extra de un día es lo trabajado sobre lo
                    programado ese día; lo ordinario que pasa del máximo semanal
                    del año también es extra, y lo trabajado en día de descanso
                    va aparte (criterio 2.9). El tope semanal de extra se paga
                    doble y lo que lo rebasa, triple: el tope se llena con el
                    extra más temprano de la semana, día por día, desde el
                    lunes, aunque el periodo empiece después.
                </li>
                <li>
                    Las marcas no se editan ni se borran: este reporte es una
                    vista de ese registro. Cada corrección dice qué cambió
                    («hora corregida de 08:12 a 08:00», «marca agregada» o
                    «marca anulada», con la hora en que estaba), su motivo y si
                    la pidió la persona o la hizo RH; la marca original queda
                    guardada.
                </li>
                <li>
                    «Marcó en campo» es un día de un centro que marca en campo:
                    ahí no se pide zona ni QR y se guarda la ubicación de cada
                    marca. Informa; no es un aviso.
                </li>
                <li>{VISIT_NOTE}</li>
                <li>{RETURNED_NOTE}</li>
                <li>{OFFLINE_NOTE}</li>
                <li>
                    Las horas se reparten con el horario vigente de cada persona
                    al generar el reporte.
                </li>
                <li>
                    «Sin confirmar» es una semana que la persona no respondió:
                    el silencio no es conformidad.
                </li>
                {onlyDownload ? (
                    <li>Ofrecer solo el CSV no se anota; cada descarga sí.</li>
                ) : (
                    <li>
                        Abrir el reporte de un centro queda en la bitácora con
                        cualquier página, búsqueda o filtro, una vez cada 30
                        minutos por persona, centro y periodo; cada descarga e
                        impresión también, con el centro, el periodo y el número
                        de renglones.
                    </li>
                )}
            </ul>
            {generatedAt !== null && (
                <p className="text-caption">
                    Generado el {generatedAt.local} ({timezone.label}),{' '}
                    {generatedAt.utc} UTC. Cada hora va en la zona del lugar
                    donde se marcó; la de una visita, en la de su centro base.
                </p>
            )}
        </section>
    );
}
