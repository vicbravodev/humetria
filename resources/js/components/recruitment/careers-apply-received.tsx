import { CircleCheck } from 'lucide-react';
import { useEffect, useRef } from 'react';

/** What the form becomes once the application arrived: that it did, and what comes next. Focused, so it is read. */
export default function CareersApplyReceived({ title }: { title: string }) {
    const heading = useRef<HTMLHeadingElement>(null);

    useEffect(() => heading.current?.focus(), []);

    return (
        <section
            aria-labelledby="apply"
            className="flex scroll-mt-[84px] flex-col items-start gap-3 rounded-[14px] border bg-card p-6"
        >
            <CircleCheck aria-hidden className="size-8 text-primary" />
            <h2
                id="apply"
                ref={heading}
                tabIndex={-1}
                className="text-2xl font-semibold outline-none"
            >
                Recibimos su postulación
            </h2>
            <p className="text-base">
                Gracias por postularse a {title}. Le enviamos un correo con la
                confirmación.
            </p>
            <p className="text-base text-muted-foreground">
                Una persona de RH lee cada postulación y le responde, sea sí o
                no.
            </p>
        </section>
    );
}
