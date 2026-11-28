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
