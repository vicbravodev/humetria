import { Link } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import DesignateFields from '@/components/complaints/designate-fields';
import FormSheet from '@/components/humetria/form-sheet';
import OptionCardGroup from '@/components/humetria/option-card-group';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { designateWords, eligibleFor } from '@/lib/complaints/channel';
import { store } from '@/routes/tenant/complaints/handlers';
import { index as members } from '@/routes/tenant/members';
import type { CoverageByKind, HandlerCandidate } from '@/types';
import Notice from '@/components/humetria/notice';

/**
 * «¿Quién atiende las quejas contra…?» (board V4-Quejas-Designar): someone of the team or of the committee whom the conflict
 * leaves, for the whole company or one center. Only people with an account (decisión A8): someone from outside is invited
 * first as a user with the role «Atención de quejas».
 */
export default function DesignateDialog({
    open,
    onOpenChange,
    row,
    candidates,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** The kind of complaint it is for; none for any. */
    row: CoverageByKind | null;
    candidates: HandlerCandidate[];
}) {
    const tenantSlug = useTenantSlug();
    const people = eligibleFor(candidates, row?.kind ?? null);
    const words = designateWords(row, people);
    const [from, setFrom] = useState(
        people.team.length === 0 ? 'committee' : 'team',
    );

    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            title={words.title}
            description={words.lead}
            form={store.form(tenantSlug)}
            submit="Designar"
        >
            {(errors) => (
                <>
                    <OptionCardGroup
                        name="designate-from"
                        legend="De dónde viene"
                        legendHidden
                        options={[
                            {
                                value: 'team',
                                label: 'Alguien de tu equipo',
                                hint: words.teamHint,
                                disabled: people.team.length === 0,
                            },
                            {
                                value: 'committee',
                                label: 'La Comisión de seguridad e higiene',
                                hint: words.committeeHint,
                                disabled: people.committee.length === 0,
                            },
                        ]}
                        value={from}
                        onChange={setFrom}
                    />
                    <DesignateFields
                        people={
                            from === 'team' ? people.team : people.committee
                        }
                        errors={errors}
                    />
                    <Notice tone="info" icon={ShieldCheck}>
                        <span>
                            Le avisamos por correo, sin nada de ningún caso.
                            Puedes quitarle el acceso cuando quieras; lo que
                            hizo queda en la bitácora. ¿Alguien de fuera, como
                            un abogado? Primero invítalo en{' '}
                            <Link
                                href={members(tenantSlug)}
                                className="font-medium text-primary underline underline-offset-4"
                            >
                                Usuarios
                            </Link>{' '}
                            con el rol «Atención de quejas».
                        </span>
                    </Notice>
                </>
            )}
        </FormSheet>
    );
}
