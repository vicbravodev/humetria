import ChosenChip from '@/components/humetria/chosen-chip';
import Initials from '@/components/humetria/initials';

/** One chosen person in the people field (pantalla Guia-I-Acontecimiento): initials, name and the way to take them out. */
export default function ChosenPersonChip({
    name,
    onRemove,
}: {
    name: string;
    onRemove: () => void;
}) {
    return (
        <ChosenChip
            label={name}
            leading={<Initials name={name} className="size-6 bg-card" />}
            removeLabel={`Quitar a ${name}`}
            onRemove={onRemove}
        />
    );
}
