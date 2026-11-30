import Seal from '@/components/humetria/seal';
import BrandPreviewLogo from '@/components/tenancy/brand-preview-logo';
import type { BrandPage } from '@/types';

/** A miniature of an email to the company's people: who it comes from, its logo and its accent, and the seal at its foot. */
export default function BrandPreviewMail({
    name,
    page,
}: {
    name: string;
    page: BrandPage;
}) {
    const accent = page.accent?.light.shown;

    return (
        <div className="light flex flex-col overflow-hidden rounded-lg border bg-card text-foreground">
            <div className="flex flex-col gap-0.5 border-b bg-muted px-3 py-2 text-caption text-muted-foreground">
                <span>
                    <strong className="text-foreground">
                        {page.senderName ?? name}
                    </strong>{' '}
                    · dirección de Humetría
                </span>
                <span className="ph-mask">
                    Responder a:{' '}
                    {page.replyTo === null
                        ? 'Humetría'
                        : page.replyToConfirmed
                          ? page.replyTo
                          : `Humetría, hasta que confirmes ${page.replyTo}`}
                </span>
            </div>
            <div className="flex flex-col gap-2 p-3">
                <BrandPreviewLogo
                    name={name}
                    logo={page.logo}
                    darkLogo={page.darkLogo}
                    className="h-5"
                />
                <span className="text-sm font-semibold">
                    Lo invitamos a la evaluación NOM-035
                </span>
                <span className="h-1.5 w-[92%] rounded-full bg-border" />
                <span className="h-1.5 w-[76%] rounded-full bg-border" />
                <span
                    className="self-start rounded-sm bg-primary px-3 py-1.5 text-caption text-primary-foreground"
                    style={
                        accent === undefined
                            ? undefined
                            : { backgroundColor: accent }
                    }
                >
                    Contestar la encuesta
                </span>
                <div className="flex justify-center border-t pt-1.5">
                    <Seal className="h-2.5" tone="light" />
                </div>
            </div>
        </div>
    );
}
