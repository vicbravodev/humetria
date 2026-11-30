import { CompanyMark } from 'humetria';

// What the app shares through Inertia (usePage()); outside the app the bundle reads it from here.
const allowed = Object.fromEntries(
    [
        'manage_organization', 'manage_members', 'manage_campaigns', 'view_trauma_screenings', 'manage_telework',
        'review_workplaces', 'view_seating', 'view_attendance', 'manage_attendance', 'view_org_chart', 'manage_org_chart',
        'view_vacations', 'manage_vacations', 'view_climate', 'manage_climate', 'view_pulse', 'manage_pulse',
        'manage_seating', 'assess_seating', 'view_compensation', 'manage_compensation', 'view_interventions',
        'manage_interventions', 'view_disclosure', 'manage_disclosure', 'use_assistant', 'manage_complaint_channel',
        'handle_complaints', 'view_worker_access', 'manage_worker_access', 'view_dashboard', 'view_work_centers',
        'view_nom035_route', 'view_telework',
    ].map((key) => [key, true]),
);

Object.assign(globalThis, {
    HumetriaPage: {
        url: '/admin',
        props: {
            name: 'Humetría',
            support: { email: 'soporte@humetria.mx' },
            social: [],
            auth: {
                user: {
                    id: 7,
                    name: 'Laura Garza Treviño',
                    email: 'laura.garza@empresa.mx',
                    email_verified_at: '2026-10-02T15:00:00Z',
                    created_at: '2026-10-02T15:00:00Z',
                    updated_at: '2026-11-20T15:00:00Z',
                },
                isSuperadmin: false,
                isStaff: false,
            },
            impersonator: null,
            tenant: {
                slug: 'aceros-del-norte',
                trade_name: 'Aceros del Norte',
                status: 'active',
                blocked: false,
                read_only: false,
                restriction_reason: null,
                type: 'company',
                modules: ['nom035', 'nom037', 'seating', 'attendance', 'complaints', 'engagement', 'leave', 'organization', 'compensation'],
                trial_days_left: null,
                role: 'owner',
                role_label: 'Dueña',
                can: allowed,
                permissions: allowed,
            },
            tenants: { data: [{ slug: 'aceros-del-norte', trade_name: 'Aceros del Norte' }], total: 1 },
            inCourse: { count: 1, daysLeft: 9, elapsed: 64 },
            firstSteps: null,
            demoGuide: null,
            pending: null,
            demo: false,
            brand: null,
            sidebarOpen: true,
        },
    },
});

// A company's logo (white label), drawn here as an inline SVG: in the app it is the file the owner uploaded in «Marca».
const acerosLogo = {
    url:
        'data:image/svg+xml;utf8,' +
        encodeURIComponent(
            '<svg xmlns="http://www.w3.org/2000/svg" width="320" height="80" viewBox="0 0 320 80">' +
                '<path d="M8 66 L36 14 L64 66 Z" fill="#1f3a5f"/><path d="M30 66 L48 34 L66 66 Z" fill="#c2410c"/>' +
                '<text x="80" y="40" font-family="Arial, sans-serif" font-size="26" font-weight="700" fill="#1f3a5f">ACEROS</text>' +
                '<text x="80" y="66" font-family="Arial, sans-serif" font-size="18" font-weight="400" fill="#1f3a5f">DEL NORTE</text></svg>',
        ),
    width: 160,
    height: 40,
};

type Brand = {
    name: string;
    initials: string;
    logo: typeof acerosLogo | null;
    darkLogo: typeof acerosLogo | null;
    css: string | null;
};

// Each cell sets the brand it shows before CompanyMark reads it (usePage falls back to globalThis.HumetriaPage).
declare const HumetriaPage: { props: { brand: Brand | null } };
const page = HumetriaPage;
const withLogo: Brand = { name: 'Aceros del Norte', initials: 'AN', logo: acerosLogo, darkLogo: null, css: null };
const withoutLogo: Brand = { ...withLogo, logo: null };

// Outside a company (brand null) the mark is Humetría's; with a name it speaks for the company.
export const HumetriaLogo = () => {
    page.props.brand = null;
    return <CompanyMark className="h-16" humetriaClassName="h-7" />;
};

export const HumetriaSymbol = () => {
    page.props.brand = null;
    return <CompanyMark kind="symbol" className="size-7" />;
};

export const CompanyInitialsAndName = () => {
    page.props.brand = null;
    return (
        <p className="text-base font-semibold">
            <CompanyMark name="Aceros del Norte" badge />
        </p>
    );
};

export const CompanyNameOnly = () => {
    page.props.brand = null;
    return (
        <p className="text-base font-semibold">
            <CompanyMark name="Aceros del Norte" className="h-10" />
        </p>
    );
};

// Inside a company with its own logo: Humetría's mark gives way to it.
export const BrandLogo = () => {
    page.props.brand = withLogo;
    return <CompanyMark className="h-10" />;
};

// The same logo on a dark page, with no dark version: it sits on a white plate so it does not vanish.
export const BrandLogoOnDark = () => {
    page.props.brand = withLogo;
    return (
        <div className="dark rounded-xl bg-background p-4 text-foreground">
            <CompanyMark className="h-10" />
        </div>
    );
};

// A company with no logo yet: its initials and its name.
export const BrandWithoutLogo = () => {
    page.props.brand = withoutLogo;
    return <CompanyMark className="h-10" />;
};
