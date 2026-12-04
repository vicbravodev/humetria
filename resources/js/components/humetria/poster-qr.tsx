import SlashAddress from '@/components/humetria/slash-address';

/**
 * The QR of a poster with the address to type if it fails (SlashAddress: it breaks only after a slash, so it can be read
 * and typed as it is printed); the QR carries the whole link.
 */
export default function PosterQr({
    qr,
    alt,
    url,
}: {
    qr: string;
    alt: string;
    url: string;
}) {
    return (
        <div className="flex flex-wrap items-center gap-6">
            <img
                src={qr}
                alt={alt}
                className="size-[200px] rounded-xl border-2 border-foreground p-2"
            />
            <div className="flex min-w-0 flex-1 flex-col gap-1">
                <p className="font-semibold">Escanee con su celular</p>
                <SlashAddress
                    url={url}
                    slot="poster-address"
                    className="font-mono text-sm"
                />
            </div>
        </div>
    );
}
