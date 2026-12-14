import { Head } from '@inertiajs/react';
import { CircleCheck, UserPlus } from 'lucide-react';
import StatusMessage from '@/components/humetria/status-message';
import PersonFrame from '@/components/person-frame';
import { invitationLine } from '@/lib/organization/signup-form';

/** «Solicitud enviada»: what happens next and where the invitation will arrive. The same for anyone who sends. */
export default function SignupSent({
    company,
    sent,
    whatsApp,
}: {
    company: string;
    /** The fields as they were sent: the contact the invitation goes to. */
    sent: Record<string, FormDataEntryValue>;
    whatsApp: boolean;
}) {
    const mobile = sent['mobile'];
    const email = sent['email'];
    const invitation = invitationLine({
        whatsApp,
        mobile: typeof mobile === 'string' ? mobile : '',
        email: typeof email === 'string' ? email : '',
    });

    return (
        <PersonFrame
            company={company}
            area={{ icon: UserPlus, label: 'Alta de personal' }}
            centered
        >
            <Head title="Solicitud enviada" />
            <StatusMessage
                icon={CircleCheck}
                caption="Solicitud enviada"
                title="Recursos Humanos revisará sus datos"
            >
                {invitation} Puede cerrar esta pantalla. Si en unos días no le
                llega nada, pregunte a Recursos Humanos.
            </StatusMessage>
        </PersonFrame>
    );
}
