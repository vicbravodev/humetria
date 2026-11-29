import { useState } from 'react';
import type { ChangeEvent, DragEvent } from 'react';

/**
 * What a FileDropZone keeps: the names of what was chosen and whether a file is held over it. With `onFiles` it hands the
 * files over and forgets them, so the same one can be chosen again; without it, a dropped file is put in the input.
 */
export function useFileDrop(onFiles: ((files: File[]) => void) | undefined) {
    const [chosen, setChosen] = useState<string[]>([]);
    const [over, setOver] = useState(false);

    const take = (files: FileList | null, input: HTMLInputElement | null) => {
        const list = Array.from(files ?? []);

        if (onFiles === undefined) {
            setChosen(list.map((file) => file.name));
        } else {
            onFiles(list);

            if (input !== null) {
                input.value = '';
            }
        }
    };

    return {
        chosen,
        over,
        zone: {
            onDragOver: (event: DragEvent<HTMLLabelElement>) => {
                event.preventDefault();
                setOver(true);
            },
            onDragLeave: () => setOver(false),
            onDrop: (event: DragEvent<HTMLLabelElement>) => {
                event.preventDefault();
                setOver(false);
                const input = event.currentTarget.querySelector('input');

                if (input !== null && onFiles === undefined) {
                    input.files = event.dataTransfer.files;
                }

                take(event.dataTransfer.files, input);
            },
        },
        onChange: (event: ChangeEvent<HTMLInputElement>) =>
            take(event.currentTarget.files, event.currentTarget),
    };
}
