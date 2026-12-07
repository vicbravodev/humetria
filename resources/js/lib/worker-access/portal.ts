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
