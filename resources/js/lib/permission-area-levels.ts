/** The pieces the areas of «Roles y permisos» are made of: their types and the usual levels. */

/** One step of an area's ladder: what it is called, what it lets do, the permissions it gives (each includes the one before). */
export type AreaLevel = {
    key: string;
    label: string;
    phrase: string;
    permissions: string[];
    /** How the summary says it when it is not plain «ve» or «administra»: «atiende quejas asignadas». */
    summary: string | null;
};

/** A sensitive or special permission of an area, ticked apart under its row. */
export type AreaExtra = { permission: string; label: string; summary: string };

/** One area of the roles screen: a tool or part of the panel, with one access level and maybe some extras. */
export type PermissionArea = {
    key: string;
    section: string;
    label: string;
    /** How the summary names it: «Vacaciones», «NOM-037». */
    short: string;
    levels: AreaLevel[];
    extras: AreaExtra[];
};

export const none: AreaLevel = {
    key: 'none',
    label: 'Sin acceso',
    phrase: 'Sin acceso.',
    permissions: [],
    summary: null,
};

export const view = (permissions: string[], phrase: string): AreaLevel => ({
    key: 'view',
    label: 'Ver',
    phrase,
    permissions,
    summary: null,
});

export const manage = (permissions: string[], phrase: string): AreaLevel => ({
    key: 'manage',
    label: 'Administrar',
    phrase,
    permissions,
    summary: null,
});

/** The usual ladder: «Sin acceso», «Ver» (view-x), «Administrar» (view-x and manage-x). */
export const ladder = (
    tool: string,
    phrases: { view: string; manage: string },
): AreaLevel[] => [
    none,
    view([`view-${tool}`], phrases.view),
    manage([`view-${tool}`, `manage-${tool}`], phrases.manage),
];
