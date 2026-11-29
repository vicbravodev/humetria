type Page = {
    documentElement: { dataset: Record<string, string | undefined> };
    startViewTransition?: (update: () => void) => { finished: Promise<void> };
};

/**
 * A button that becomes what it opens (container transform, View Transitions): the browser photographs the button, `update`
 * opens the dialog, and the one shared name (app.css, `data-morph`) carries the button's box into the dialog's. While it runs
 * the page is marked, so only that pair moves: every other layer of a page change stands still. Without the API, or with
 * reduced motion, `update` just runs (the dialog then enters from its button, as every dialog does).
 */
export function morphInto(
    update: () => void,
    { doc, still }: { doc: Page; still: boolean },
): void {
    if (still || doc.startViewTransition === undefined) {
        update();

        return;
    }

    doc.documentElement.dataset['morph'] = '';
    void doc.startViewTransition(update).finished.finally(() => {
        delete doc.documentElement.dataset['morph'];
    });
}
