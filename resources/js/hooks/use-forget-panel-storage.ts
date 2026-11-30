import { useEffect } from 'react';
import { forgetPanelStorage } from '@/lib/kiosk-storage';

/** On a tablet in modo tableta, what the panel left in the browser goes as the page opens. */
export function useForgetPanelStorage(): void {
    useEffect(() => {
        try {
            forgetPanelStorage(window.localStorage, window.sessionStorage);
        } catch {
            // A browser that blocks its storage keeps nothing to forget.
        }
    }, []);
}
