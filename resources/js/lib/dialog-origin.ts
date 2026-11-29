/** How far a dialog starts from its center, toward what opened it: enough to say where it came from, never a trip. */
const SHIFT = 10;

type Box = Pick<DOMRect, 'left' | 'top' | 'width' | 'height'>;
type Opener = Pick<Element, 'closest'>;

/**
 * What opened a dialog or a sheet: the focused element, or, for an item of a menu (it goes away with the menu), the button
 * that opened the menu. Nobody when the focus rests on the page (a dialog the page opens by itself).
 */
export function openerOf<T extends Opener>(
    active: T | null,
    doc: { body: unknown; querySelector: (selector: string) => T | null },
): T | null {
    if (active === null || active === doc.body) {
        return null;
    }

    const menu = active.closest('[role="menu"]');

    return menu === null
        ? active
        : doc.querySelector(`[aria-controls="${menu.id}"]`);
}

/** The few pixels a dialog starts from, on the line from the viewport's center toward its opener; none without one. */
export function originShift(
    opener: Box | null,
    viewport: { width: number; height: number },
): { x: number; y: number } {
    if (opener === null) {
        return { x: 0, y: 0 };
    }

    const dx = opener.left + opener.width / 2 - viewport.width / 2;
    const dy = opener.top + opener.height / 2 - viewport.height / 2;
    const distance = Math.hypot(dx, dy);

    return distance < 1
        ? { x: 0, y: 0 }
        : { x: (dx / distance) * SHIFT, y: (dy / distance) * SHIFT };
}

/**
 * The shift as tw-animate-css reads it: the dialog enters from there and leaves back toward it. With reduced motion the CSS
 * zeroes these (app.css), so the dialog only fades.
 */
export function shiftFromOpener(
    node: { style: Pick<CSSStyleDeclaration, 'setProperty'> } | null,
    shift: { x: number; y: number },
): void {
    if (node === null || (shift.x === 0 && shift.y === 0)) {
        return;
    }

    for (const phase of ['enter', 'exit']) {
        node.style.setProperty(`--tw-${phase}-translate-x`, `${shift.x}px`);
        node.style.setProperty(`--tw-${phase}-translate-y`, `${shift.y}px`);
    }
}

/** The ref of a dialog's content: as it mounts, before the first frame, it takes the shift toward its opener. */
export function startFromOpener(node: HTMLElement | null): void {
    if (node === null) {
        return;
    }

    const opener = openerOf(document.activeElement, document);

    shiftFromOpener(
        node,
        originShift(opener?.getBoundingClientRect() ?? null, {
            width: window.innerWidth,
            height: window.innerHeight,
        }),
    );
}
