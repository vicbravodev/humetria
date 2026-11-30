import Logo from '@/components/humetria/logo';
import { sealUrl } from '@/lib/seal';
import type { SealSurface } from '@/lib/seal';

/**
 * The seal «hecho con humetría» at the foot of a page: with `link`, a way to the landing that opens apart and sends no
 * referrer (the address of a survey or a report must not travel); without it, the image alone (a screen on a wall, no
 * network, a survey in the middle). It cannot be taken away: every frame draws it.
 */
export default function Seal({
    link,
    className,
}: {
    link?: SealSurface | undefined;
    className?: string | undefined;
}) {
    if (link === undefined) {
        return <Logo kind="seal" className={className} />;
    }

    return (
        <a
            href={sealUrl(link)}
            target="_blank"
            rel="noopener noreferrer"
            aria-label="Hecho con Humetría (se abre en otra pestaña)"
            className="touch-hit inline-flex rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
        >
            <Logo kind="seal" className={className} />
        </a>
    );
}
