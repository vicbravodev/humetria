/** How fast a flick down closes a sheet by itself, in px/s: a deliberate throw, not a slow slip of the thumb. */
const FLICK = 500;

/** How far down a sheet closes when let go: a quarter of its height, or 120 px if that comes first (a tall form). */
const DISTANCE = 120;

/**
 * Whether a bottom sheet let go after a drag closes (or goes back up): pulled far enough, or flicked down. Never upward.
 */
export function dismissesSheet(
    drag: { offset: number; velocity: number },
    height: number,
): boolean {
    if (drag.offset <= 0) {
        return false;
    }

    return (
        drag.offset >= Math.min(DISTANCE, height / 4) || drag.velocity >= FLICK
    );
}
