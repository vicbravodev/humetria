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
