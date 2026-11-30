/** What makes the pages of the company its own (white label); null outside a company. */
export type Brand = {
    name: string;
    initials: string;
    /** Shown at this size in px (the image is twice that); null while it has none. */
    logo: { url: string; width: number; height: number } | null;
    /** The version for dark mode, shown instead of `logo` on a dark page; null while it has none. */
    darkLogo: { url: string; width: number; height: number } | null;
    /** The css of its accent, already applied to the page; null while it keeps Humetría's. */
    css: string | null;
};

/** How an accent reads on one mode's page: the color shown and the contrast of the picked one and of the shown one. */
export type AccentReading = { shown: string; picked: number; reached: number };

/** «Configuración › Marca» (the owner's): what the company's pages wear. */
export type BrandPage = {
    logo: string | null;
    darkLogo: string | null;
    /** The accent it picked, as #rrggbb; null while it keeps Humetría's. */
    color: string | null;
    /** What the palette did to it in each mode (BrandPalette::readings); null without an accent. */
    accent: { light: AccentReading; dark: AccentReading } | null;
};
