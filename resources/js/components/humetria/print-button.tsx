import { Printer } from 'lucide-react';
import { Button } from '@/components/ui/button';

/**
 * Prints the report, or saves it as a PDF from the browser's print dialog. With `href` it opens the printed document of the
 * page, which carries everything, in a tab of its own.
 */
export default function PrintButton({
    variant,
    label = 'Imprimir o guardar PDF',
    href,
}: {
    variant?: 'outline';
    label?: string;
    href?: string;
}) {
    if (href !== undefined) {
        return (
            <Button asChild variant={variant} className="print:hidden">
                <a href={href} target="_blank" rel="noopener">
                    <Printer aria-hidden="true" />
                    {label}
                </a>
            </Button>
        );
    }

    return (
        <Button
            type="button"
            variant={variant}
            onClick={() => window.print()}
            className="print:hidden"
        >
            <Printer aria-hidden="true" />
            {label}
        </Button>
    );
}
