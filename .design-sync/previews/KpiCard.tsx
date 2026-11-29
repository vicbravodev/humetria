import { KpiCard, ProgressBar } from 'humetria';

export const Participation = () => (
    <KpiCard label="Participación" value="82 %" note="148 de 180 personas contestaron la Guía III." />
);

export const WithMeter = () => (
    <KpiCard
        label="Avance del programa"
        value="6 de 9"
        meter={<ProgressBar value={6} max={9} label="Avance del programa" />}
        note="Acciones terminadas con su evidencia."
    />
);

export const Row = () => (
    <div className="grid gap-4 sm:grid-cols-3">
        <KpiCard label="Nuevas" value="12" note="Ninguna con más de 48 h" />
        <KpiCard label="Tiempo de primera respuesta" value="3 h" note="Mediana, últimos 90 días" />
        <KpiCard label="Conversión a empresa" value="18 %" note="Últimos 90 días" />
    </div>
);
