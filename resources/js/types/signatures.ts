/** The document a page asks to sign, in full: its text (or, for a PDF, its hash) and whether it is drawn. */
export type SignableDocument = {
    title: string;
    text: string;
    fileSha256: string | null;
    withStroke: boolean;
};

/** An acta as the page shows it once signed: when (Mexico's time), how, its folio, where to see it and where to go back. */
export type SignedActa = {
    signedAt: string;
    method: string;
    folio: string;
    actaUrl: string;
    returnUrl: string;
};

/** What every signing page carries: the document while it is asked, or the acta once signed, and where to go back. */
export type SignPageProps = {
    document: SignableDocument | null;
    signed: SignedActa | null;
    returnUrl: string;
    urls: { options: string; store: string };
};

/** «Firmar» in the panel, with the account's passkey: without one, where to create it. */
export type PanelSignProps = SignPageProps & {
    hasKey: boolean;
    securityUrl: string;
};

/**
 * «Firmar» in the person's pages, with their key: without one in use, where to create it and, when the module allows it,
 * the confirmation without a signature.
 */
export type PortalSignProps = SignPageProps & {
    company: string;
    hasKey: boolean;
    unsignedUrl: string | null;
    keyUrl: string;
};

/** The public page of an acta (/v/{code}): what it says of it, never its text, stroke, title nor the full name. */
export type VerifyProps = {
    acta: {
        company: string;
        kind: string;
        /** In Mexico's time, already saying so. */
        signedAt: string;
        method: string;
        /** The initials of the signer («J. P. R.»). */
        signer: string;
        hash: string;
    };
    /** Whether the acta still proves itself, in the words the page shows. */
    verdict: { verifies: boolean; title: string; detail: string };
};

/** «Documentos por firmar» on the center's tablet: nothing of anyone, only the screen and where its steps go. */
export type TabletProps = {
    company: string;
    center: string;
    /** Seconds without a touch after which the tablet forgets the person. */
    idleSeconds: number;
    /** The center's code, where «Terminar» goes back to. */
    kioskUrl: string;
    urls: { identify: string; open: string; sign: string };
    timezone: string;
    timezoneLabel: string;
    /** The server's time when the page was made, in milliseconds. */
    now: number;
};
