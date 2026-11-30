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
    /** The icon of its app (and its favicon), each file by its address; null while it keeps Humetría's; absent on the public channel and the workers' page. */
    appIcon?: AppIcon | null;
    /** The name under its app's icon: the one it gave or its trade name cut to 12; absent where `appIcon` is. */
    shortName?: string;
};

/** The files of a company's app icon (CompanyAppIcon). */
export type AppIcon = {
    any192: string;
    any512: string;
    maskable512: string;
    apple180: string;
    favicon32: string;
    favicon48: string;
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
    /** The icon of its app; null while it keeps Humetría's. */
    appIcon: AppIcon | null;
    /** The background behind the icon's mark, as #rrggbb (white while none was picked). */
    iconBackground: string;
    /** The name it gave the icon; null while it keeps its trade name cut to 12 (`shortNameDefault`). */
    shortName: string | null;
    shortNameDefault: string;
    /** The name its emails go out in; null while it is its trade name. */
    senderName: string | null;
    /** The address its people's replies should reach; used only once `replyToConfirmed`. */
    replyTo: string | null;
    replyToConfirmed: boolean;
};
