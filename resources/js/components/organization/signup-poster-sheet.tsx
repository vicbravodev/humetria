import { CircleCheck } from 'lucide-react';
import PosterCompany from '@/components/humetria/poster-company';
import PosterQr from '@/components/humetria/poster-qr';

const STEPS = [
    'Escanee el código con la cámara de su celular.',
    'Escriba su nombre, su celular y su sexo.',
    'Cuando Recursos Humanos apruebe su alta, le llegará la invitación por WhatsApp o por correo.',
];

/**
 * The letter sheet of a signup link that is printed and hung (pantalla Cartel): whose it is, which center it is for, the QR
 * with the address to type, and the three steps. For the people of the company: it names no platform. Always light on paper.
 */
export default function SignupPosterSheet({
    company,
    center,
    qr,
    shortUrl,
}: {
    company: string;
    center: string;
    qr: string;
    shortUrl: string;
}) {
    return (
        <>
            <header className="flex min-w-0 items-center justify-between gap-4">
                <PosterCompany company={company} />
                <span className="text-right text-muted-foreground">
                    {center}
                </span>
            </header>
            <div className="flex flex-col gap-4">
                <p className="text-caption caps text-primary">
                    Alta de personal
                </p>
                <h1 className="text-report-title text-balance">
                    ¿Trabaja en {center}?
                </h1>
                <p className="text-lg text-muted-foreground">
                    Regístrese desde su celular.
                </p>
            </div>
            <PosterQr
                qr={qr}
                alt={`Código QR para registrarse en ${center}`}
                url={shortUrl}
            />
            <ul className="flex flex-col gap-3">
                {STEPS.map((step) => (
                    <li key={step} className="flex items-center gap-3 text-lg">
                        <CircleCheck
                            aria-hidden
                            className="size-6 shrink-0 text-primary"
                        />
                        {step}
                    </li>
                ))}
            </ul>
        </>
    );
}
