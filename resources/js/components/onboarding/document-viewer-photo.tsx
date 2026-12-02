import { useState } from 'react';

/** The photo in the review window: whole at first; a click enlarges it to read the small print, another fits it again. */
export default function DocumentViewerPhoto({
    name,
    url,
    onError,
}: {
    name: string;
    url: string;
    onError: () => void;
}) {
    const [zoomed, setZoomed] = useState(false);

    return (
        <div className="relative size-full">
            <div data-photo className="size-full overflow-auto">
                <button
                    type="button"
                    aria-label={zoomed ? 'Ajustar la foto' : 'Ampliar la foto'}
                    onClick={() => setZoomed(!zoomed)}
                    className={`block focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring ${zoomed ? 'w-[250%] cursor-zoom-out' : 'size-full cursor-zoom-in'}`}
                >
                    <img
                        src={url}
                        alt={name}
                        className={
                            zoomed ? 'w-full' : 'size-full object-contain'
                        }
                        onError={onError}
                    />
                </button>
            </div>
            <span
                aria-hidden
                className="pointer-events-none absolute right-2 bottom-2 rounded-md border bg-card px-3 py-1 text-sm font-medium"
            >
                {zoomed ? 'Ajustar' : 'Ampliar'}
            </span>
        </div>
    );
}
