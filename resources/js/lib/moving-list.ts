/**
 * Where the focus goes when the item that had it leaves a MovingList: the item that takes its place (the next one still in
 * the list), else the one above it, else none (the list itself takes it). Keys as they were and as they are.
 */
export function neighborAfterLeaving(
    before: string[],
    after: string[],
    leaving: string,
): string | null {
    const at = before.indexOf(leaving);
    const stays = (key: string) => after.includes(key);

    return (
        before.slice(at + 1).find(stays) ??
        before.slice(0, at).findLast(stays) ??
        null
    );
}
