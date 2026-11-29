import { KeyRound } from 'lucide-react';
import { destroy } from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyRegistrationController';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import { Button } from '@/components/ui/button';
import type { Passkey } from '@/types/auth';

/** A passkey of the account, with «Quitar» after asking. */
export default function PasskeyItem({ passkey }: { passkey: Passkey }) {
    return (
        <div className="flex items-center gap-3 border-b px-4 py-3.5 last:border-b-0">
            <KeyRound
                aria-hidden
                className="size-[18px] shrink-0 text-muted-foreground"
            />
            <div className="flex min-w-0 grow flex-col">
                <p className="text-sm font-medium">
                    {passkey.name}
                    {passkey.authenticator && (
                        <span className="font-normal text-muted-foreground">
                            {' '}
                            · {passkey.authenticator}
                        </span>
                    )}
                </p>
                <p className="text-caption text-muted-foreground">
                    Agregada {passkey.created_at_diff}
                    {passkey.last_used_at_diff &&
                        ` · usada ${passkey.last_used_at_diff}`}
                </p>
            </div>

            <ConfirmDialog
                trigger={
                    <Button
                        variant="ghost"
                        size="sm"
                        aria-label={`Quitar la llave ${passkey.name}`}
                    >
                        Quitar
                    </Button>
                }
                title="¿Eliminar la llave de acceso?"
                description={`Ya no podrás usar la llave de acceso «${passkey.name}» para iniciar sesión.`}
                confirmLabel="Eliminar llave de acceso"
                form={destroy.form(passkey.id)}
                preserveScroll
            />
        </div>
    );
}
