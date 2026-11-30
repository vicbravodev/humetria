import type { CompanyRoleKey, TenantRole } from '@/types/tenancy';

const SUMMARIES: Record<TenantRole, string> = {
    owner: 'administra la cuenta, sus usuarios y evaluaciones',
    hr: 'opera evaluaciones, centros y empleados',
    viewer: 've resultados e informes',
    committee: 'revisa y valida los lugares de teletrabajo',
    complaints: 'atiende, de forma confidencial, las quejas que se le asignan',
    accounting: 've los gastos y los aprueba como contabilidad',
    recruiter: 'publica vacantes, revisa candidatos y aprueba ofertas',
};

// A union has no evaluations or work centers: only its padrón and compensation.
const UNION_SUMMARIES: Partial<Record<TenantRole, string>> = {
    owner: 'administra la cuenta, sus usuarios y su padrón',
    hr: 'administra el padrón y la compensación',
};

// A role of the company's own allows whatever its owner switched on.
const OWN_ROLE_SUMMARY = 'entra con los permisos que se le asignaron';

function isTemplate(role: CompanyRoleKey): role is TenantRole {
    return Object.hasOwn(SUMMARIES, role);
}

/** What a role in a company does, to follow its name: "RH · opera evaluaciones, centros y empleados". */
export function roleSummary(role: CompanyRoleKey, union = false): string {
    if (!isTemplate(role)) {
        return OWN_ROLE_SUMMARY;
    }

    return (union ? UNION_SUMMARIES[role] : undefined) ?? SUMMARIES[role];
}

/**
 * Which tab of «Roles y permisos» is open: the one the address names (`?tab=`), else the company's roles once it has one (or
 * is searching them), and the templates of Humetría before that, to start from one.
 */
export function rolesTab(url: string, own: number): 'propios' | 'plantillas' {
    const query = new URLSearchParams(url.split('?')[1] ?? '');
    const named = query.get('tab');

    if (named === 'propios' || named === 'plantillas') {
        return named;
    }

    return own > 0 || query.has('q') ? 'propios' : 'plantillas';
}

// What each template lets the invited person do, for the cards of the invitation (board V3-Roles).
const INVITE_HINTS: Partial<Record<string, string>> = {
    hr: 'Avanza tareas y documentos. También ve canalización y compensación.',
    viewer: 'Ve rutas, resultados agregados y el expediente de NOM-037, sin cambiar nada. Para dirección.',
    committee:
        'Valida lugares de teletrabajo y firma evaluaciones de Ley Silla de los centros donde participa.',
    complaints:
        'Solo el canal de quejas: atiende los casos que le designen. Para un asesor externo de confianza.',
    recruiter:
        'Solo Reclutamiento: vacantes, candidatos, requisiciones y ofertas. Sin ajustes ni privacidad de candidatos.',
};

/** What the invited person will do with a role: a template says it, a role of the company's own allows what the owner gave. */
export function inviteHint(role: string): string {
    return (
        INVITE_HINTS[role] ??
        'Rol propio de tu empresa: entra con los permisos que le diste.'
    );
}
