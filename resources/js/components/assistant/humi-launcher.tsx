import { useEffect, useRef } from 'react';
import HumiAvatar from '@/components/humetria/humi-avatar';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';

/**
 * The round button at the bottom right that opens Humi (Ctrl or Cmd + J does the same). When the panel closes the button
 * comes back and takes the focus, so a keyboard does not lose its place.
 */
export default function HumiLauncher({
    onOpen,
    takeFocus,
}: {
    onOpen: () => void;
    takeFocus: boolean;
}) {
    const button = useRef<HTMLButtonElement>(null);

    useEffect(() => {
        if (takeFocus) {
            button.current?.focus();
        }
    }, [takeFocus]);

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <button
                    ref={button}
                    type="button"
                    data-tour="humi-launcher"
                    onClick={onOpen}
                    aria-label="Abrir a Humi"
                    aria-keyshortcuts="Control+J Meta+J"
                    className="humi-pop fixed right-4 bottom-(--tab-bar-clearance) z-40 flex size-12 items-center justify-center rounded-full border bg-card shadow-float transition-transform duration-fast ease-out [view-transition-name:humi] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring active:scale-[0.97] motion-reduce:transition-none motion-reduce:active:scale-100 md:bottom-4 print:hidden"
                >
                    <HumiAvatar size={40} />
                </button>
            </TooltipTrigger>
            <TooltipContent side="left">
                Pregúntale a Humi{' '}
                <span className="text-background">Ctrl J</span>
            </TooltipContent>
        </Tooltip>
    );
}
