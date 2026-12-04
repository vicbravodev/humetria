import { ChevronDown } from 'lucide-react';
import { SECTION, TITLE, WRAP } from '@/components/landing/landing-layout';
import Reveal from '@/components/landing/reveal';
import { cn } from '@/lib/utils';
import { workday2027 } from '@/routes/guides';

const FAQS = [
    {
        question: '¿Qué normas me tocan según mi tamaño?',
        answer: 'Se aplican por centro de trabajo. En la NOM-035, hasta 15 trabajadores solo la Guía I; de 16 a 50, las Guías I y II; más de 50, las Guías I y III. La NOM-037 aplica a quien teletrabaja más del 40 % de su jornada, y el registro de jornada, a todo patrón desde el 1 de enero de 2027.',
    },
    {
        question: '¿Tengo que contratar todas las herramientas?',
        answer: 'No. Eliges un plan: Jornada (asistencia, vacaciones, organigrama, reclutamiento e ingreso), Cumplimiento (normas, quejas, clima y pulso, reclutamiento e ingreso) o Integral (todo lo anterior, más Compensación, Gastos e inicio de sesión único). Compensación también se contrata sola y Encuestas se cotiza aparte. Tu plantilla se carga una vez y sirve para todo.',
    },
    {
        question: '¿Mi gente necesita instalar algo o crear una cuenta?',
        answer: 'No. Contesta o marca desde el navegador de su celular, con su enlace o con una llave de acceso que crea una sola vez.',
    },
    {
        question: '¿Humetría certifica que cumplo?',
        answer: 'No. Solo la autoridad puede hacerlo. Humetría te ayuda a aplicar lo que pide cada norma y a reunir la evidencia.',
    },
    {
        question: '¿Quién puede ver las respuestas?',
        answer: 'En una encuesta anónima, nadie ve una respuesta individual: RH ve grupos que llegan al mínimo de tu empresa, 5 por omisión. Lo que lleva nombre (la Guía I, las listas de la NOM-037 y las encuestas que creas identificadas) solo lo ven los roles autorizados.',
    },
    {
        question: '¿Funciona para un consultor con varias empresas?',
        answer: 'Sí. Cada empresa tiene sus datos aparte y tú entras a todas desde tu cuenta.',
    },
];

/** The questions asked before a demo, beside the guide to the workday of 2027. */
export default function LandingFaq() {
    return (
        <section
            id="preguntas"
            aria-labelledby="preguntas-title"
            className={cn('scroll-mt-16 border-t', SECTION)}
        >
            <div
                className={cn(
                    WRAP,
                    'grid gap-10 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] lg:gap-14',
                )}
            >
                <Reveal className="grid content-start gap-5">
                    <h2 id="preguntas-title" className={TITLE}>
                        Preguntas frecuentes
                    </h2>
                    <a
                        href={workday2027().url}
                        data-test="guide-link"
                        className="grid gap-1.5 rounded-2xl bg-band p-5 transition-colors hover:bg-accent"
                    >
                        <span className="text-meta font-semibold text-primary">
                            Guía
                        </span>
                        <b className="text-lg leading-snug">
                            Qué cambia con el registro de jornada en 2027
                        </b>
                        <span className="text-muted-foreground">
                            Artículo por artículo, con lo que conviene preparar
                            antes de enero.
                        </span>
                    </a>
                </Reveal>
                <div
                    data-reveal="idle"
                    className="border-t reveal-rise enter-delay-100"
                >
                    {FAQS.map((faq, index) => (
                        <details
                            key={faq.question}
                            open={index === 0}
                            className="group border-b"
                        >
                            <summary className="flex min-h-14 cursor-pointer list-none items-center justify-between gap-4 py-4 text-lg leading-snug font-semibold [&::-webkit-details-marker]:hidden">
                                {faq.question}
                                <ChevronDown
                                    aria-hidden
                                    className="size-5 shrink-0 text-muted-foreground transition-transform duration-base ease-out group-open:rotate-180 motion-reduce:transition-none"
                                />
                            </summary>
                            <p className="max-w-[70ch] enter-details pb-5 leading-relaxed text-pretty text-muted-foreground">
                                {faq.answer}
                            </p>
                        </details>
                    ))}
                </div>
            </div>
        </section>
    );
}
