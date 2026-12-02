import { Fragment } from 'react';

/**
 * An address to read and type by hand, without its scheme: it breaks only after a slash, never in the middle of a part
 * (not even at the hyphens of a token), so it reads as it must be typed. The poster's QR and the tablet's code use it.
 */
export default function SlashAddress({
    url,
    slot,
    className,
}: {
    url: string;
    /** The `data-slot` its page and its tests know it by. */
    slot: string;
    className?: string;
}) {
    const parts = url.replace(/^https?:\/\//u, '').split('/');

    return (
        <p data-slot={slot} className={className}>
            {parts.map((part, index) => (
                <Fragment key={index}>
                    {index > 0 && <wbr />}
                    <span className="whitespace-nowrap">
                        {index < parts.length - 1 ? `${part}/` : part}
                    </span>
                </Fragment>
            ))}
        </p>
    );
}
