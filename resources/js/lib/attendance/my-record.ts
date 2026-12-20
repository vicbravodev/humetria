/** A period «Mi registro» offers, as the server says it: «Esta semana», with what it covers. */
export type RecordPeriod = { value: string; label: string; hint: string };

/** Where «Mi registro» lives and the periods it offers. */
export type RecordOffer = { url: string; periods: RecordPeriod[] };

/** The address of the record of `period`. */
export function recordAddress(url: string, period: string): string {
    const address = new URL(url);
    address.searchParams.set('period', period);

    return address.toString();
}

/** The name the server gave the PDF in its Content-Disposition, or «mi-registro.pdf». */
export function recordFilename(disposition: string | null): string {
    const name = /filename="?([^";]+)"?/.exec(disposition ?? '')?.[1];

    return name ?? 'mi-registro.pdf';
}

/**
 * Downloads the record at `address` as a file: true once the phone has it, false when the server or the connection
 * failed (a session that ended, no signal).
 */
export async function downloadRecord(address: string): Promise<boolean> {
    try {
        const response = await fetch(address, {
            credentials: 'same-origin',
            headers: { Accept: 'application/pdf' },
        });

        if (!response.ok) {
            return false;
        }

        const link = document.createElement('a');
        link.href = URL.createObjectURL(await response.blob());
        link.download = recordFilename(
            response.headers.get('Content-Disposition'),
        );
        link.click();
        // Let go of the file once the download has it.
        setTimeout(() => URL.revokeObjectURL(link.href), 0);

        return true;
    } catch {
        return false;
    }
}
