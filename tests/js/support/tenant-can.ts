/** The pages every template opens (dashboard, work centers, NOM-035's route, NOM-037), which a role of a company's own may not. */
export const coverage = {
    view_dashboard: true,
    view_work_centers: true,
    view_nom035_route: true,
    view_telework: true,
};

/** The tools beyond compliance, all off: for tests that look only at the compliance pages. */
export const noTools = {
    view_attendance: false,
    manage_attendance: false,
    view_org_chart: false,
    manage_org_chart: false,
    view_vacations: false,
    manage_vacations: false,
    view_expenses: false,
    manage_expenses: false,
    approve_expenses: false,
    view_climate: false,
    manage_climate: false,
    view_pulse: false,
    manage_pulse: false,
    view_surveys: false,
    manage_surveys: false,
    view_all_surveys: false,
    view_recruitment: false,
    manage_candidate_privacy: false,
    view_onboarding: false,
};

/** What a role may do in a company, as the server shares it with every page (`tenant.can`). */
export const can = (manage_organization: boolean, manage_members: boolean) => ({
    manage_organization,
    manage_members,
    manage_campaigns: manage_organization,
    view_trauma_screenings: manage_organization,
    manage_telework: manage_organization,
    review_workplaces: manage_organization,
    view_seating: true,
    manage_seating: manage_organization,
    assess_seating: manage_organization,
    view_compensation: manage_organization,
    manage_compensation: manage_organization,
    view_interventions: true,
    manage_interventions: manage_organization,
    view_disclosure: true,
    manage_disclosure: manage_organization,
    use_assistant: true,
    manage_complaint_channel: manage_organization,
    handle_complaints: manage_organization,
    view_attendance: manage_organization,
    manage_attendance: manage_organization,
    view_org_chart: manage_organization,
    manage_org_chart: manage_organization,
    view_vacations: manage_organization,
    manage_vacations: manage_organization,
    view_expenses: manage_organization,
    manage_expenses: manage_organization,
    approve_expenses: manage_organization,
    view_climate: manage_organization,
    manage_climate: manage_organization,
    view_pulse: manage_organization,
    manage_pulse: manage_organization,
    view_surveys: manage_organization,
    manage_surveys: manage_organization,
    view_all_surveys: manage_members,
    view_worker_access: true,
    manage_worker_access: manage_organization,
    view_recruitment: manage_organization,
    manage_candidate_privacy: manage_organization,
    view_onboarding: manage_organization,
    ...coverage,
});

/** What each template allows, as the server seeds it (RoleStorageTest): the real `tenant.can` of a person with that role. */
const TEMPLATES: Record<string, string[]> = {
    owner: Object.keys(can(true, true)),
    hr: Object.keys(can(true, false)).filter(
        (key) =>
            key !== 'manage_members' &&
            key !== 'view_all_surveys' &&
            key !== 'approve_expenses',
    ),
    viewer: [
        'use_assistant',
        'view_attendance',
        'view_climate',
        'view_dashboard',
        'view_disclosure',
        'view_expenses',
        'view_interventions',
        'view_nom035_route',
        'view_org_chart',
        'view_pulse',
        'view_recruitment',
        'view_onboarding',
        'view_seating',
        'view_surveys',
        'view_telework',
        'view_vacations',
        'view_work_centers',
        'view_worker_access',
    ],
    committee: [
        'assess_seating',
        'handle_complaints',
        'review_workplaces',
        'view_dashboard',
        'view_seating',
        'view_telework',
    ],
    complaints: ['handle_complaints', 'view_dashboard'],
    accounting: ['approve_expenses', 'view_expenses'],
    recruiter: ['view_recruitment', 'view_onboarding'],
};

type Can = ReturnType<typeof can>;

/** The `tenant.can` of a template, plus `extra` permissions given to the person. */
export const templateCan = (template: string, extra: string[] = []): Can => {
    const all = can(true, true);
    const allowed = new Set([...(TEMPLATES[template] ?? []), ...extra]);
    const result: Can = { ...all };

    for (const key of Object.keys(all).filter(
        (name): name is keyof Can => name in all,
    )) {
        result[key] = allowed.has(key);
    }

    return result;
};
