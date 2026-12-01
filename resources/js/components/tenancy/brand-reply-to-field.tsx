import { router } from '@inertiajs/react';
import InputError from '@/components/humetria/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label, OptionalMark } from '@/components/ui/label';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { resend } from '@/routes/tenant/brand/reply-to';

/**
 * The address the people's replies should reach. While nobody opened the link sent to it, it says so (the replies keep
 * reaching Humetría) and offers the link again.
 */
export default function BrandReplyToField({
    current,
    confirmed,
    error,
}: {
    current: string | null;
    confirmed: boolean;
    error: string | undefined;
}) {
    const slug = useTenantSlug();

    return (
        <div className="flex flex-col gap-3">
            <div className="grid gap-2">
                <Label htmlFor="reply-to">
                    Correo de respuesta
                    <OptionalMark />
                </Label>
                <Input
                    id="reply-to"
                    name="reply_to"
                    type="email"
                    defaultValue={current ?? ''}
                    aria-invalid={error !== undefined}
                    aria-describedby="reply-to-error"
                />
                <InputError id="reply-to-error" message={error} />
            </div>
            {current !== null && !confirmed && (
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-muted p-4">
                    <p className="ph-mask flex-[1_1_220px] text-sm text-muted-foreground">
                        Te mandamos un enlace a{' '}
                        <strong className="text-foreground">{current}</strong>.
                        Mientras nadie lo abra, las respuestas siguen llegando a
                        Humetría.
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            router.post(
                                resend.url(slug),
                                {},
                                { preserveScroll: true },
                            )
                        }
                    >
                        Reenviar enlace
                    </Button>
                </div>
            )}
        </div>
    );
}
