import { Check, Copy } from 'lucide-react';
import AlertError from '@/components/alert-error';
import { Button } from '@/components/ui/button';
import { InputGroup, InputGroupInput } from '@/components/ui/input-group';
import { Spinner } from '@/components/ui/spinner';
import { useAppearance } from '@/hooks/use-appearance';
import { useClipboard } from '@/hooks/use-clipboard';

type Props = {
    qrCodeSvg: string | null;
    manualSetupKey: string | null;
    buttonText: string;
    onNextStep: () => void;
    errors: string[];
};

export default function TwoFactorSetupStep({
    qrCodeSvg,
    manualSetupKey,
    buttonText,
    onNextStep,
    errors,
}: Props) {
    const { resolvedAppearance } = useAppearance();
    const [copiedText, copy] = useClipboard();
    const IconComponent = copiedText === manualSetupKey ? Check : Copy;

    return (
        <>
            {errors?.length ? (
                <AlertError
                    title="No pudimos preparar la verificación en dos pasos"
                    errors={errors}
                />
            ) : (
                <>
                    <div className="mx-auto flex max-w-md overflow-hidden">
                        <div className="mx-auto aspect-square w-64 rounded-lg border border-border">
                            <div className="z-10 flex h-full w-full items-center justify-center p-5">
                                {qrCodeSvg ? (
                                    <div
                                        className="aspect-square w-full rounded-lg bg-primary-foreground p-2 dark:bg-foreground [&_svg]:size-full"
                                        dangerouslySetInnerHTML={{
                                            __html: qrCodeSvg,
                                        }}
                                        style={{
                                            filter:
                                                resolvedAppearance === 'dark'
                                                    ? 'invert(1) brightness(1.5)'
                                                    : undefined,
                                        }}
                                    />
                                ) : (
                                    <Spinner />
                                )}
                            </div>
                        </div>
                    </div>

                    <div className="flex w-full space-x-5">
                        <Button className="w-full" onClick={onNextStep}>
                            {buttonText}
                        </Button>
                    </div>

                    <div className="relative flex w-full items-center justify-center">
                        <div className="absolute inset-0 top-1/2 h-px w-full bg-border" />
                        <span className="relative bg-card px-2 py-1">
                            o escribe la clave manualmente
                        </span>
                    </div>

                    {!manualSetupKey ? (
                        <div className="flex h-11 w-full items-center justify-center rounded-md bg-muted">
                            <Spinner />
                        </div>
                    ) : (
                        <InputGroup>
                            <InputGroupInput
                                type="text"
                                readOnly
                                aria-label="Clave para escribir a mano"
                                value={manualSetupKey}
                            />
                            <button
                                type="button"
                                aria-label="Copiar clave"
                                onClick={() => copy(manualSetupKey)}
                                className="flex size-11 shrink-0 items-center justify-center rounded-md text-muted-foreground transition-colors duration-fast ease-out hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            >
                                <IconComponent aria-hidden className="size-5" />
                            </button>
                        </InputGroup>
                    )}
                </>
            )}
        </>
    );
}
