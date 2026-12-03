import { Download, FileText } from 'lucide-react';
import { fileSize } from '@/lib/conversations';
import type { MessageFile as File, MessageType } from '@/types';

/**
 * The file of a message, from the address that serves it to whoever attends: an image, an audio or a video shown in place,
 * anything else as a file to download. While it downloads from Meta, or if it could not, it says so.
 */
export default function MessageFile({
    type,
    file,
}: {
    type: MessageType;
    file: File;
}) {
    const name = file.name ?? 'Archivo';

    if (file.url === null) {
        return (
            <p className="text-muted-foreground">
                {file.failed
                    ? `No se pudo traer «${name}» de WhatsApp.`
                    : `Trayendo «${name}» de WhatsApp…`}
            </p>
        );
    }

    if (type === 'image') {
        return (
            <a
                href={file.url}
                target="_blank"
                rel="noopener"
                className="block min-h-11 w-fit min-w-11 rounded-lg"
            >
                <img
                    src={file.url}
                    alt={name}
                    loading="lazy"
                    className="max-h-64 rounded-lg"
                />
            </a>
        );
    }

    if (type === 'audio') {
        return (
            <audio
                controls
                preload="none"
                src={file.url}
                aria-label={name}
                className="max-w-full"
            />
        );
    }

    if (type === 'video') {
        return (
            <video
                controls
                preload="metadata"
                src={file.url}
                aria-label={name}
                className="max-h-64 rounded-lg"
            />
        );
    }

    return (
        <a
            href={file.url}
            download
            className="flex items-center gap-3 rounded-lg bg-card px-3 py-2 text-foreground hover:bg-muted"
        >
            <FileText aria-hidden className="size-5 shrink-0 text-primary" />
            <span className="flex min-w-0 flex-col">
                <span className="truncate font-medium">{name}</span>
                <span className="text-caption text-muted-foreground">
                    {file.size === null
                        ? 'Descargar'
                        : `${fileSize(file.size)} · Descargar`}
                </span>
            </span>
            <Download aria-hidden className="size-4 shrink-0" />
        </a>
    );
}
