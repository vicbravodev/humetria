import { Form, Link } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import InputError from '@/components/humetria/input-error';
import PasswordInput from '@/components/humetria/password-input';
import PasskeyVerify from '@/components/passkeys/passkey-verify';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

/**
 * Fortify's sign-in form, the same on the general sign-in and on a company's own: email and password, then the other ways
 * in (a passkey, and `more`, given the email typed so far).
 */
export default function LoginForm({
    canResetPassword,
    more,
}: {
    canResetPassword: boolean;
    more?: ((email: string) => ReactNode) | undefined;
}) {
    const [email, setEmail] = useState('');

    return (
        <>
            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="flex flex-col gap-4"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-1.5">
                            <Label htmlFor="email">Correo electrónico</Label>
                            <Input
                                id="email"
                                type="email"
                                name="email"
                                required
                                autoFocus
                                autoComplete="email"
                                value={email}
                                onChange={(event) =>
                                    setEmail(event.target.value)
                                }
                                placeholder="nombre@empresa.mx"
                            />
                            <InputError message={errors['email']} />
                        </div>

                        <div className="grid gap-1.5">
                            <div className="flex items-center justify-between">
                                <Label htmlFor="password">Contraseña</Label>
                                {canResetPassword && (
                                    <Link
                                        href={request()}
                                        className="touch-hit text-sm font-medium text-primary underline-offset-4 hover:underline"
                                    >
                                        ¿La olvidaste?
                                    </Link>
                                )}
                            </div>
                            <PasswordInput
                                id="password"
                                name="password"
                                required
                                autoComplete="current-password"
                            />
                            <InputError message={errors['password']} />
                        </div>

                        <Label className="flex min-h-11 cursor-pointer items-center gap-2.5 font-normal">
                            <Checkbox id="remember" name="remember" />
                            Mantener la sesión en este equipo
                        </Label>

                        <Button
                            loading={processing}
                            type="submit"
                            className="w-full"
                            data-test="login-button"
                        >
                            Iniciar sesión
                        </Button>
                    </>
                )}
            </Form>

            <div className="flex items-center gap-3 text-caption text-muted-foreground">
                <span aria-hidden className="h-px flex-1 bg-border" />
                o entra con
                <span aria-hidden className="h-px flex-1 bg-border" />
            </div>

            <div className="grid gap-2">
                <PasskeyVerify
                    copy={{
                        label: 'Entrar con llave de acceso',
                        loading: 'Verificando…',
                        separator: '',
                    }}
                />
                {more?.(email)}
            </div>
        </>
    );
}
