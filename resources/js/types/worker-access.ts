/** A tool in the person's start, as its module offers it: an address with no credential in it. */
export type WorkerSection = {
    key: string;
    label: string;
    description: string;
    href: string;
    /** How many things wait for the person in it, when the tool counts them. */
    pending: number | null;
};

/** Where each tab of the portal's bar goes; `weekUrl` is null where the company has no registro de jornada. */
export type PortalLinks = {
    homeUrl: string;
    weekUrl: string | null;
    pendingUrl: string;
    accountUrl: string;
};

/** The bar of the person's portal pages: its addresses, the person's tools and how many things wait in them. */
export type PortalFrame = {
    links: PortalLinks;
    sections: WorkerSection[];
    pending: number;
};

/**
 * How the person proves it is them before something delicate: their key (`key`, never the code then), a code by email
 * (`code`) when they have no key, or neither (`none`: they ask RH for their access). The addresses the step calls, and the
 * minutes a code lasts.
 */
export type ProofStep = {
    mode: 'key' | 'code' | 'none';
    optionsUrl: string;
    proveUrl: string;
    sendCodeUrl: string;
    checkCodeUrl: string;
    minutes: number;
};

/** The person's day in their start: where they work, the marks they made (the time of where it was taken and the instant) and what may come next. */
export type WorkerDay = {
    center: string;
    marks: { type: string; time: string; at: number }[];
    next: string[];
};
