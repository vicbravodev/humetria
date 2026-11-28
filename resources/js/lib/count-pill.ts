/**
 * The shape of a 20 px count, in a tab or the sidebar (DESIGN.md, «Badges»). One digit is a circle, as wide as it is
 * tall; two or more are a pill whose text adds the strip its round ends hide, so 12 or 128 do not crowd. CSS cannot
 * count the digits, so the count decides.
 */
export function countPill(count: number): string {
    return String(count).length > 1
        ? 'pill-5 shrink-0 pill-pad-1.75'
        : 'size-5 shrink-0 rounded-full text-center';
}
