/** The parts of the browser's navigator that sharing a vacancy uses: both may be missing (an old browser, plain http). */
export type ShareHost = {
    share?:
        | ((data: { title: string; url: string }) => Promise<void>)
        | undefined;
    clipboard?: { writeText: (text: string) => Promise<void> } | undefined;
};

export type ShareResult = 'shared' | 'copied' | 'failed';

/** «Copiar enlace»: the address of the vacancy on the clipboard. */
export async function copyLink(
    host: ShareHost,
    url: string,
): Promise<ShareResult> {
    if (host.clipboard === undefined) {
        return 'failed';
    }

    try {
        await host.clipboard.writeText(url);

        return 'copied';
    } catch {
        return 'failed';
    }
}

/**
 * «Compartir»: the phone's own share sheet where there is one; otherwise the link is copied. Closing the sheet without
 * choosing is no failure, and copies nothing.
 */
export async function shareVacancy(
    host: ShareHost,
    data: { title: string; url: string },
): Promise<ShareResult> {
    if (host.share === undefined) {
        return copyLink(host, data.url);
    }

    try {
        await host.share(data);

        return 'shared';
    } catch {
        return 'failed';
    }
}
