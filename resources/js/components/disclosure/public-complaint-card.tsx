import { Button } from '@/components/ui/button';
import type { PublicBlockText, PublicChannel } from '@/types';

/**
 * «¿Algo no está bien en su trabajo?» (board V4-Pagina-Personas): the complaint first, with the button to the company's channel
 * as the channel says it (a full visit: that page keeps no session nor cookies), and what the company wrote of how to complain.
 */
export default function PublicComplaintCard({
    channel,
    block,
}: {
    channel: PublicChannel;
    block: PublicBlockText | null;
}) {
    return (
        <section
            aria-labelledby="complaint"
            className="flex flex-col gap-3 rounded-xl bg-accent p-5"
        >
            <h2 id="complaint" className="text-card-title">
                ¿Algo no está bien en su trabajo?
            </h2>
            <p className="text-sm">
                {channel.anonymousAllowed
                    ? 'Puede avisar sin dar su nombre.'
                    : 'El canal le pide que se identifique, y su aviso se atiende con confidencialidad.'}
            </p>
            {block !== null &&
                block.sections.map((section) => (
                    <p
                        key={section.text}
                        className="text-sm whitespace-pre-line"
                    >
                        {section.text}
                    </p>
                ))}
            <Button asChild className="h-12 px-5 text-base">
                <a href={channel.url}>Presentar una queja o denuncia</a>
            </Button>
        </section>
    );
}
