import { ChosenChip, Initials } from 'humetria';
import { Building2 } from 'lucide-react';

export const WorkCenters = () => (
    <ul className="flex flex-wrap gap-2">
        <ChosenChip label="Planta Apodaca" leading={<Building2 />} onRemove={() => {}} />
        <ChosenChip label="Oficinas Monterrey" leading={<Building2 />} onRemove={() => {}} />
    </ul>
);

export const People = () => (
    <ul className="flex flex-wrap gap-2">
        <ChosenChip
            label="Ana Pérez Garza"
            leading={<Initials name="Ana Pérez Garza" />}
            removeLabel="Quitar a Ana Pérez Garza"
            onRemove={() => {}}
        />
        <ChosenChip label="Jorge Salinas" leading={<Initials name="Jorge Salinas" />} onRemove={() => {}} />
    </ul>
);

export const ReadOnly = () => (
    <ul className="flex flex-wrap gap-2">
        <ChosenChip label="Operativo" />
        <ChosenChip label="Supervisión" />
        <ChosenChip label="Gerencia" />
    </ul>
);
