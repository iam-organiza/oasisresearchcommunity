import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { showToast } from '@/components/ui/sonner';
import type { FlashToast } from '@/types/ui';

export function useFlashToast(): void {
    useEffect(() => {
        return router.on('flash', (event) => {
            const flash = (event as CustomEvent).detail?.flash;
            const data = flash?.toast as FlashToast | undefined;

            // The answer to an Undo updates the slip that was undone (see runUndo), not a new one.
            if (!data || data.undone) {
                return;
            }

            showToast(data.type, data.message, undefined, data.undo);
        });
    }, []);
}
