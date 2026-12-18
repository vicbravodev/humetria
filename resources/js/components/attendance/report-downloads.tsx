import { router } from '@inertiajs/react';
import { ChevronDown, FileDown, Printer } from 'lucide-react';
import { useRef } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

type Format = { name: string; hint: string; href: string | null };

/**
 * The report's own actions (Asistencia — 2026-12-16, «Reporte · descargar PDF, CSV o JSON»): «Imprimir» opens the sheet,
 * and one «Descargar» holds the three files the Disposiciones ask for (Séptima V). The PDF is asked for here and prepared
 * in the background; the CSV and the JSON download at once. The PDF is sent once the menu has closed: a request that
 * redraws the page mid-animation leaves the menu unable to open again.
 */
export default function ReportDownloads({
    printUrl,
    exportUrl,
    jsonUrl,
    pdfUrl,
}: {
    printUrl: string | null;
    exportUrl: string;
    jsonUrl: string | null;
    pdfUrl: string | null;
}) {
    const askPdf = useRef(false);
    const files: Format[] = [
        {
            name: 'CSV',
            hint: 'Para abrirlo en una hoja de cálculo.',
            href: exportUrl,
        },
        { name: 'JSON', hint: 'Para cargarlo en otro sistema.', href: jsonUrl },
    ];

    return (
        <>
            {printUrl !== null && (
                <Button asChild variant="outline">
                    <a href={printUrl} target="_blank" rel="noreferrer">
                        <Printer aria-hidden />
                        Imprimir
                    </a>
                </Button>
            )}
            <DropdownMenu modal={false}>
                <DropdownMenuTrigger asChild>
                    <Button data-test="report-downloads">
                        <FileDown aria-hidden />
                        Descargar
                        <ChevronDown aria-hidden />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    align="end"
                    aria-label="Descargar el reporte"
                    className="w-[min(340px,calc(100vw-2rem))]"
                    onCloseAutoFocus={() => {
                        if (askPdf.current && pdfUrl !== null) {
                            askPdf.current = false;
                            router.post(pdfUrl, {}, { preserveScroll: true });
                        }
                    }}
                >
                    {pdfUrl !== null && (
                        <DropdownMenuItem
                            className="touch-hit flex-col items-start gap-0.5"
                            onSelect={() => {
                                askPdf.current = true;
                            }}
                        >
                            <span className="font-semibold">PDF</span>
                            <span className="text-muted-foreground">
                                Para entregar a la autoridad o imprimir. Con
                                folio.
                            </span>
                        </DropdownMenuItem>
                    )}
                    {files.map(
                        (file) =>
                            file.href !== null && (
                                <DropdownMenuItem
                                    key={file.name}
                                    asChild
                                    className="touch-hit flex-col items-start gap-0.5"
                                >
                                    <a href={file.href} download>
                                        <span className="font-semibold">
                                            {file.name}
                                        </span>
                                        <span className="text-muted-foreground">
                                            {file.hint}
                                        </span>
                                    </a>
                                </DropdownMenuItem>
                            ),
                    )}
                </DropdownMenuContent>
            </DropdownMenu>
        </>
    );
}
