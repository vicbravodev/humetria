/** Pages that carry their own frame, outside the panel: the exact names, then the families that share a prefix. */
const STANDALONE_NAMES = new Set([
    // The survey has its own frame (PublicFrame).
    'landing',
    // The notice of privacy is part of the public site: the landing's header and footer, not the panel.
    'privacy-notice',
    // The public roadmap: the landing's header and footer, not the panel.
    'roadmap',
    // The page of each tool and the guide to the workday of 2027: the landing's header and footer.
    'tool',
    'guide',
    // The blog: the landing's header and footer, not the panel.
    'blog/index',
    'blog/show',
    'campaigns/survey',
    // The climate and pulse survey of the person's emailed link: the same frame, no account.
    'engagement/survey',
    // A custom survey answered by its open link: its own frame, no account.
    'surveys/respond',
    // The same survey on a tablet in modo tableta: its own frame, no account.
    'surveys/kiosk',
    // The feedback a manager reads in their portal: their own link, no account.
    'engagement/portal-feedback',
    // «Nos dijeron / Haremos» in the person's portal: their own link, no account.
    'engagement/portal-climate',
    // «Mi equipo» in the person's portal: their own link, no account.
    'organization/portal-team',
    // The policy page of the person's portal: their own link, no account.
    'disclosure/portal-policy',
    // The support message of the person's portal, when RH channeled them through it: their own link, no account.
    'results/portal-support',
    // A report opened from a temporary link: nobody signed in.
    'results/shared-report',
    // The QR screen of a work center: a fixed tablet, no account, the whole screen for the code.
    'attendance/kiosk',
    // Where a tablet without a camera types the code of its new QR screen: no account, the same frame.
    'attendance/kiosk-code',
    // A person marks from their linked device: no account, their own frame.
    'attendance/punch',
    // A person sees and answers their week from their linked device: no account, the same frame.
    'attendance/week',
    // The person's own pages (enter, start, a one-time link, a key, «No fui yo»): no account, their own frame.
    'worker-access/enter',
    'worker-access/home',
    'worker-access/pending',
    'worker-access/account',
    'worker-access/link',
    'worker-access/key',
    'worker-access/not-me',
    'worker-access/proof',
    // «Mis avisos» in the person's portal: their own session, no account.
    'worker-access/notices',
    // Signing a document in the person's portal: their own session, no account.
    'signatures/portal-sign',
    // The public page of an acta, opened from its QR: no account, no session.
    'signatures/verify',
    // «Documentos por firmar» on the center's tablet: a fixed screen, no account, its own frame.
    'signatures/tablet',
    // The report of a contract scenario opened from a temporary link: nobody signed in.
    'compensation/shared-report',
    // A first-time configuration has its own frame (SetupFrame): one question at a time, nothing else around it.
    'telework/applies',
    // A document written with questions has the same frame: the questions and the text beside them, nothing else.
    'telework/write',
    'disclosure/policy-write',
    'tenancy/applies',
    'tenancy/onboarding',
    // The door of a live demo, when it lets nobody in: a QR scanned by the audience, no account.
    'demos/door',
    // An error page stands alone: the address may not even be a page of the panel.
    'error',
]);

const STANDALONE_PREFIXES = [
    // The person's portal has its own frame (WorkerFrame): no account, no panel.
    'telework/portal',
    // The vacations pages of the person's portal (theirs, their team's, a statement): their own link, no account.
    'leave/portal',
    // The expenses pages of the person's portal (theirs, one request): their own link, no account.
    'expenses/portal',
    // The person's Ley Silla pages (their tasks, the two questions, the seat report, the result): their own link, no account.
    'seating/portal',
    // The channel for complaints is public and keeps no trace of who came: no panel, no account.
    'complaints-public/',
    // The signup form of a work center is public and keeps no session: no panel, no account.
    'organization-signup/',
    // The permanent page of the workers, opened with a link: no account, no panel.
    'disclosure-public/',
    // A company's careers pages (job board, a vacancy): public, no account, their own frame (CareersShell).
    'recruitment/public/',
    // «Contratación» in the portal of a boss marked as hiring manager: their own session, no account, no panel.
    'recruitment/portal/',
    // «Mi ingreso» in the portal of someone just hired: their own session, no account, no panel.
    'onboarding/portal/',
];

/** Whether a page renders without the panel around it. */
export function isStandalone(name: string): boolean {
    return (
        STANDALONE_NAMES.has(name) ||
        STANDALONE_PREFIXES.some((prefix) => name.startsWith(prefix))
    );
}

/** The component name the server rendered the first page with, parsed from Inertia's embedded page; '' if absent. */
export function initialPageName(raw: string | null | undefined): string {
    if (!raw) {
        return '';
    }

    const page: unknown = JSON.parse(raw);

    return typeof page === 'object' &&
        page !== null &&
        'component' in page &&
        typeof page.component === 'string'
        ? page.component
        : '';
}
