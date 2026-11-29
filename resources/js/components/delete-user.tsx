import { useRef, useState } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import PasswordInput from '@/components/humetria/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';

export default function DeleteUser() {
    const passwordInput = useRef<HTMLInputElement>(null);
    const [open, setOpen] = useState(false);

    return (
        <section
            data-slot="danger-zone"
            aria-labelledby="delete-account"
            className="flex flex-wrap items-center gap-4 rounded-xl border border-risk-alto-bg bg-card p-6"
        >
            <div className="flex flex-[1_1_260px] flex-col">
                <h2 id="delete-account" className="font-medium">
                    Eliminar cuenta
                </h2>
                <p className="text-sm text-muted-foreground">
                    Pierdes el acceso a tus empresas y no se puede deshacer. Las
                    evaluaciones se conservan.
                </p>
            </div>
            <FormDialog
                open={open}
                onOpenChange={setOpen}
                trigger={
                    <Button variant="outline" data-test="delete-user-button">
                        Eliminar cuenta
                    </Button>
                }
                title="¿Eliminar tu cuenta?"
                description="Tu cuenta y todos sus datos se eliminarán de forma permanente. Escribe tu contraseña para confirmar."
                form={ProfileController.destroy.form()}
                submit="Eliminar cuenta"
                tone="destructive"
                onError={() => passwordInput.current?.focus()}
            >
                {(errors) => (
                    <div className="grid gap-2">
                        <Label htmlFor="password">Contraseña</Label>
                        <PasswordInput
                            id="password"
                            name="password"
                            ref={passwordInput}
                            autoComplete="current-password"
                        />
                        <InputError message={errors['password']} />
                    </div>
                )}
            </FormDialog>
        </section>
    );
}
