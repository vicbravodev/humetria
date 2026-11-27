import { formatPesos } from '@/lib/pesos-input';

/** An amount the server sends as the form shows it («1500.50»), as it is read: «$1,500.50». */
export function pesosText(raw: string): string {
    return `$${formatPesos(raw) ?? raw}`;
}
