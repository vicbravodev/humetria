import type { FormEvent } from 'react';
import InputError from '@/components/humetria/input-error';
import Notice from '@/components/humetria/notice';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useCandidateLinkRequest } from '@/hooks/use-candidate-link-request';

const PROBLEMS = {
    busy: 'Se pidieron muchos enlaces desde su conexión o para ese correo. Inténtelo de nuevo en una hora.',
    offline:
        'No pudimos pedir el enlace. Revise su conexión e inténtelo de nuevo.',
};

/** «Pedir un enlace nuevo»: the email the person applied with; the answer never says whether it is anyone's. */
export default function CandidateLinkRequest({ url }: { url: string }) {
    const request = useCandidateLinkRequest(url);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        request.send();
    };

    if (request.outcome === 'sent') {
        return (
            <p role="status" className="text-base text-muted-foreground">
                Si ese correo está en un proceso de esta empresa, en unos
                minutos le llega un enlace nuevo.
            </p>
        );
    }

    return (
        <form
            onSubmit={submit}
            className="flex w-full flex-col gap-3 text-left"
        >
            <div className="flex flex-col gap-2">
                <Label htmlFor="email">Su correo</Label>
                <Input
                    id="email"
                    type="email"
                    autoComplete="email"
                    required
                    value={request.email}
                    onChange={(event) => request.setEmail(event.target.value)}
                    aria-invalid={request.error !== undefined}
                    className="h-12 text-base"
                />
                <InputError message={request.error} />
            </div>
            {request.outcome !== undefined && (
                <Notice>{PROBLEMS[request.outcome]}</Notice>
            )}
            <Button
                type="submit"
                disabled={request.processing}
                className="h-12 text-base font-semibold"
            >
                {request.processing && <Spinner />}
                Pedir un enlace nuevo
            </Button>
        </form>
    );
}
