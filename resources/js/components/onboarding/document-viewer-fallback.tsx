import { Button } from '@/components/ui/button';

const MESSAGES = {
    image: 'No se pudo mostrar el documento',
    'open-apart': 'Aquí el PDF se abre en otra pestaña',
    'download-only': 'Este archivo no se puede mostrar aquí',
};

/** The review window when the document is not painted in it: why, and what can be done instead. */
export default function DocumentViewerFallback({
    reason,
    url,
    onRetry,
}: {
    /** `image`: the photo failed to load. */
    reason: keyof typeof MESSAGES;
    url: string;
    onRetry: () => void;
}) {
    return (
        <>
            <p className="px-4 font-medium">{MESSAGES[reason]}</p>
            {reason === 'image' && (
                <Button variant="outline" onClick={onRetry}>
                    Reintentar
                </Button>
            )}
            {reason === 'open-apart' && (
                <Button variant="outline" asChild>
                    <a href={url} target="_blank" rel="noopener">
                        Abrir PDF
                    </a>
                </Button>
            )}
        </>
    );
}
