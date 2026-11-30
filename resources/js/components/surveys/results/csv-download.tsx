import { FileDown } from 'lucide-react';
import { Button } from '@/components/ui/button';

/** «Descargar CSV»: what the results show, under the same minimums; a plain link, so the browser downloads it. Nothing without an address. */
export default function CsvDownload({ url }: { url: string | null }) {
    if (url === null) {
        return null;
    }

    return (
        <Button variant="outline" asChild>
            <a href={url} download>
                <FileDown aria-hidden />
                Descargar CSV
            </a>
        </Button>
    );
}
