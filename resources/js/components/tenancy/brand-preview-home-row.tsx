const OTHERS = ['Fotos', 'Mapas', 'Notas'];

/** One row of the home screen of «Marca»'s preview: three other apps and the company's, with its name under it, in the phone's own shape. */
export default function BrandPreviewHomeRow({
    src,
    name,
    round,
}: {
    src: string;
    name: string;
    round: boolean;
}) {
    const shape = round ? 'rounded-full' : 'rounded-xl';

    return (
        <div className="grid grid-cols-4 gap-2">
            {[OTHERS[0], name, OTHERS[1], OTHERS[2]].map((label, index) => (
                <span
                    key={`${label}-${index}`}
                    className="flex min-w-0 flex-col items-center gap-1 text-caption text-background"
                >
                    {index === 1 ? (
                        <img src={src} alt="" className={`size-10 ${shape}`} />
                    ) : (
                        <span
                            className={`size-10 bg-muted-foreground ${shape}`}
                        />
                    )}
                    <span className="w-full truncate text-center">{label}</span>
                </span>
            ))}
        </div>
    );
}
