/** One part of a bar cut in parts, with what its legend reads. */
export type BarPart = {
    /** The share it counts. */
    value: number;
    /** A token class for its fill (`bg-primary`). */
    tone: string;
    name: string;
    /** What the legend reads at its right: «4», «23 h». */
    shown: string;
};
