import type { WorkerSection } from '@/types';

const waits = (section: WorkerSection): boolean =>
    section.pending !== null && section.pending > 0;

/** The person's tools in two groups, each in its order: what waits for their answer, and the rest. */
export function splitSections(sections: WorkerSection[]): {
    waiting: WorkerSection[];
    tools: WorkerSection[];
} {
    return {
        waiting: sections.filter(waits),
        tools: sections.filter((section) => !waits(section)),
    };
}

/** The person's tools but those that lead to the page they are on (`here`), in their order. */
export function elsewhere(
    sections: WorkerSection[],
    here: string,
): WorkerSection[] {
    return sections.filter((section) => section.href !== here);
}
