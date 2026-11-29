import AudiencePicker from '@/components/surveys/applications/audience-picker';
import OptionCard from '@/components/surveys/applications/option-card';
import type { NewApplicationForm } from '@/hooks/use-new-application';

/** «Cómo llega»: an open link and its QR, or a personal link to each person of the roster. It does not change after launch. */
export default function EntryCard({ form }: { form: NewApplicationForm }) {
    const { state, change } = form;

    return (
        <section
            className="flex flex-col gap-4 card p-5 sm:p-6"
            aria-labelledby="entrada"
        >
            <fieldset className="grid gap-3">
                <legend className="mb-1 flex flex-col gap-1">
                    <h2 id="entrada" className="text-lg font-semibold">
                        Cómo llega
                    </h2>
                    <span className="text-sm text-muted-foreground">
                        No se cambia después de lanzar.
                    </span>
                </legend>
                <OptionCard
                    name="entry"
                    value="open_link"
                    checked={state.entry === 'open_link'}
                    hint="Un enlace y su QR para quien sea, también gente de fuera de la empresa: para proyectarlo en el salón o abrir el modo tableta. No impide que alguien conteste dos veces; la aplicación cierra en su fecha."
                    onSelect={() => change({ entry: 'open_link' })}
                >
                    Enlace abierto
                </OptionCard>
                <OptionCard
                    name="entry"
                    value="roster"
                    checked={state.entry === 'roster'}
                    hint="Un enlace personal de un solo uso para cada persona de Organización, por correo, WhatsApp y su portal."
                    onSelect={() => change({ entry: 'roster' })}
                >
                    Por plantilla
                </OptionCard>
            </fieldset>
            {state.entry === 'roster' && <AudiencePicker form={form} />}
        </section>
    );
}
