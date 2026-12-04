import { PosterCompany } from 'humetria';

type Logo = { url: string; width: number; height: number };

// A made-up wordmark for a made-up company, as an inline SVG.
const logo: Logo = {
    url: `data:image/svg+xml;utf8,${encodeURIComponent(
        '<svg xmlns="http://www.w3.org/2000/svg" width="240" height="52" viewBox="0 0 240 52"><rect width="52" height="52" rx="10" fill="#1f3a5f"/><text x="26" y="34" font-family="Arial" font-size="22" font-weight="700" fill="#fff" text-anchor="middle">AN</text><text x="64" y="34" font-family="Arial" font-size="22" font-weight="700" fill="#1f3a5f">Aceros del Norte</text></svg>',
    )}`,
    width: 240,
    height: 52,
};

// What the app shares through Inertia (usePage().props); each cell sets the brand it shows before PosterCompany reads it.
Object.assign(globalThis, { HumetriaPage: { url: '/admin', props: { brand: null } } });
declare const HumetriaPage: { props: { brand: { logo: Logo | null } | null } };
const page = HumetriaPage;

// A company with no logo yet: its initials and its name, at the head of the sheet.
export const WithoutLogo = () => {
    page.props.brand = null;
    return (
        <div className="max-w-md rounded-lg border bg-card p-6">
            <PosterCompany company="Aceros del Norte" />
        </div>
    );
};

// With its logo for light pages: the logo alone (paper is light, so it is that one even in the dark theme).
export const WithLogo = () => {
    page.props.brand = { logo };
    return (
        <div className="max-w-md rounded-lg border bg-card p-6">
            <PosterCompany company="Aceros del Norte" />
        </div>
    );
};
