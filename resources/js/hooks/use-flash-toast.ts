import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';
import { flashToastOptions } from '@/lib/flash-toast';

/** «Deshacer» sends its address; when the server refuses (another draft was started meanwhile), the notice says why. */
function undo(url: string): void {
    router.post(
        url,
        {},
        {
            preserveScroll: true,
            onError: (errors) => {
                const message = Object.values(errors)[0];

                if (message !== undefined) {
                    toast.error(message);
                }
            },
        },
    );
}

export function useFlashToast(): void {
    useEffect(() => {
        return router.on('flash', (event) => {
            const data = event.detail.flash.toast;

            if (!data) {
                return;
            }

            toast[data.type](data.message, flashToastOptions(data, undo));
        });
    }, []);
}
