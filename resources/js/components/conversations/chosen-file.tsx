import { Paperclip, X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { fileSize } from '@/lib/conversations';

/** The file chosen to send, by its name and size (no preview: the page loads nothing it did not get from the server). */
export default function ChosenFile({
    file,
    onRemove,
}: {
    file: File;
    onRemove: () => void;
}) {
    return (
        <p className="flex items-center gap-2 text-sm">
            <Paperclip aria-hidden className="size-4 shrink-0 text-primary" />
            <span className="truncate">{file.name}</span>
            <span className="shrink-0 text-muted-foreground">
                {fileSize(file.size)}
            </span>
            <Button type="button" variant="ghost" size="sm" onClick={onRemove}>
                <X aria-hidden />
                Quitar archivo
            </Button>
        </p>
    );
}
