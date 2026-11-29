import OptionCardGroup from '@/components/humetria/option-card-group';
import type { RoleOption } from '@/types';

const HINTS: Record<string, string> = {
    hr: 'Avanza tareas y documentos. También ve canalización y compensación.',
    viewer: 'Ve rutas, resultados agregados y el expediente de NOM-037, sin cambiar nada. Para dirección.',
    committee:
        'Valida lugares de teletrabajo y firma evaluaciones de Ley Silla de los centros donde participa.',
    complaints:
        'Solo el canal de quejas: atiende los casos que le designen. Para un asesor externo de confianza.',
};

/** What the invited person will do, as option cards (board V3-Roles); the form keeps which one is chosen. */
export default function MemberRoleChoice({
    roles,
    choice,
    error,
}: {
    roles: RoleOption[];
    choice: { value: string; onChange: (value: string) => void };
    error: string | undefined;
}) {
    return (
        <OptionCardGroup
            name="role"
            legend="Qué hará en Humetría"
            options={roles.map((role) => ({
                value: role.value,
                label: role.label,
                hint:
                    HINTS[role.value] ??
                    'Rol propio de tu empresa: entra con los permisos que le diste.',
            }))}
            value={choice.value}
            onChange={choice.onChange}
            error={error}
        />
    );
}
