import { OptionCardGroup } from 'humetria';

export const OneChoice = () => (
    <OptionCardGroup
        name="size"
        legend="¿Cuántas personas trabajan en este centro?"
        defaultValue="16-50"
        options={[
            { value: '1-15', label: 'Hasta 15', hint: 'Solo Guía I.' },
            { value: '16-50', label: 'De 16 a 50', hint: 'Guías I y II.' },
            { value: '51+', label: 'Más de 50', hint: 'Guías I y III.' },
        ]}
    />
);

export const SeveralInColumns = () => (
    <OptionCardGroup
        name="modules"
        type="checkbox"
        legend="Módulos"
        columns={3}
        defaultValue={['nom035', 'attendance']}
        options={[
            { value: 'nom035', label: 'NOM-035' },
            { value: 'attendance', label: 'Asistencia' },
            { value: 'leave', label: 'Vacaciones' },
        ]}
    />
);

export const WithError = () => (
    <OptionCardGroup
        name="reason"
        legend="Motivo"
        error="Elige un motivo."
        options={[
            { value: 'duplicate', label: 'Está duplicada' },
            { value: 'spam', label: 'No es una empresa' },
        ]}
    />
);
