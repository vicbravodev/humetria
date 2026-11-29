import { OptionCard } from 'humetria';

export const Radios = () => (
    <div className="grid gap-2">
        <OptionCard name="channel" value="email" defaultChecked>
            Por correo
        </OptionCard>
        <OptionCard name="channel" value="whatsapp">
            Por WhatsApp
        </OptionCard>
    </div>
);

export const WithHint = () => (
    <div className="grid gap-2">
        <OptionCard name="guide" value="2" hint="Para centros de 16 a 50 personas." defaultChecked>
            Guía II
        </OptionCard>
        <OptionCard name="guide" value="3" hint="Para centros de más de 50 personas.">
            Guía III
        </OptionCard>
    </div>
);

export const Checkboxes = () => (
    <div className="grid gap-2 sm:grid-cols-3">
        <OptionCard type="checkbox" name="days" value="mon" defaultChecked compact>
            Lunes
        </OptionCard>
        <OptionCard type="checkbox" name="days" value="tue" defaultChecked compact>
            Martes
        </OptionCard>
        <OptionCard type="checkbox" name="days" value="wed" compact>
            Miércoles
        </OptionCard>
    </div>
);

export const Disabled = () => (
    <OptionCard name="plan" value="enterprise" hint="Disponible en el plan Enterprise." disabled>
        Inicio de sesión único
    </OptionCard>
);
