import { createInertiaApp, resetLayoutProps, router } from '@inertiajs/react';
import AppErrorBoundary from '@/components/app-error-boundary';
import MotionProvider from '@/components/humetria/motion-provider';
import { pageTitle } from '@/lib/document-title';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import RecentProofDialog from '@/components/worker-access/recent-proof-dialog';
import { initializeTheme } from '@/hooks/use-appearance';
import {
    afterPageLoad,
    startAnalytics,
    type AnalyticsEngine,
} from '@/lib/analytics';
import { applyBrandAccent, brandCssOf } from '@/lib/brand-accent';
import { applyIconLinks, iconLinksOf } from '@/lib/brand-icons';
import { cspNonce } from '@/lib/csp-nonce';
import { deferResizeObserver } from '@/lib/defer-resize-observer';
import {
    reportError,
    setErrorContext,
    startErrorTracking,
    watchErrors,
} from '@/lib/error-tracking';
import { layoutResetter } from '@/lib/layout-reset';
import { initialPageName } from '@/lib/page-frame';
import { rememberData } from '@/lib/recording-mask';
import { killedIn, registerWorkerApp, revisionOf } from '@/lib/pwa/register';
import {
    followPage,
    startSessionRecording,
    type RecordingEngine,
} from '@/lib/session-recording';
import { pageTransition } from '@/lib/page-transition';
import { frameFor, preloadFrame } from '@/layouts/frames';

// Radix dialogs inject their scroll-lock <style> with the nonce they find here (get-nonce).
globalThis.__webpack_nonce__ = cspNonce;

const appName = import.meta.env['VITE_APP_NAME'] || 'Humetría';

/** The page the server rendered first (its Inertia object): where the recording decides whether to start. */
let firstPage: unknown = null;

// Node renders this file too (SSR) and has no document: the frame is only preloaded in the browser.
if (typeof document !== 'undefined') {
    // Before anything creates an observer: a callback that resizes what it observes is not a crash.
    deferResizeObserver(window);

    // The installed app of a company's people: any page under /me/{slug} puts its service worker in charge (idempotent), the
    // first load and every visit, so the start_url is covered without each page asking.
    const watchWorker = () =>
        void registerWorkerApp({
            pathname: location.pathname,
            revision: revisionOf(document),
            killed: killedIn(document),
            container:
                'serviceWorker' in navigator
                    ? navigator.serviceWorker
                    : undefined,
            dev: import.meta.env.DEV,
            caches: 'caches' in window ? window.caches : undefined,
        });
    watchWorker();

    const initialPage = document.querySelector(
        'script[data-page="app"]',
    )?.textContent;

    // What an error report says about where it happened: the page and its request id, kept up to date on every visit.
    firstPage = initialPage ? JSON.parse(initialPage) : null;
    setErrorContext(firstPage);
    const arrives = layoutResetter(
        initialPageName(initialPage),
        resetLayoutProps,
    );
    router.on('navigate', (event) => {
        arrives(event.detail.page.component);
        // The server paints the accent of the first load only: every visit puts the one of its page, or none.
        applyBrandAccent<HTMLStyleElement>(
            document,
            brandCssOf(event.detail.page.props),
            cspNonce,
        );
        // The tab's icon too: the company's app icon inside it, Humetría's outside.
        applyIconLinks<HTMLLinkElement>(
            document,
            iconLinksOf(event.detail.page.props),
        );
        setErrorContext(event.detail.page);
        void followPage(event.detail.page);
        watchWorker();
    });
    // A partial reload brings more data without a new page: the recording hides it too.
    router.on('success', (event) => rememberData(event.detail.page));

    await preloadFrame(initialPageName(initialPage));
}

void createInertiaApp({
    title: (title, page) => pageTitle(title, page.props, appName),
    layout: frameFor,
    strictMode: true,
    defaults: {
        // A form that stays on screen says «saved» with a check in its button for a second (Button `done`).
        form: { recentlySuccessfulDuration: 1000 },
        visitOptions: (href, options) =>
            pageTransition(href, options, window.location.href),
    },
    ...(cspNonce === undefined ? {} : { nonce: cspNonce }),
    withApp(app) {
        return (
            <MotionProvider>
                <TooltipProvider>
                    <AppErrorBoundary>{app}</AppErrorBoundary>
                    <Toaster />
                    <RecentProofDialog />
                </TooltipProvider>
            </MotionProvider>
        );
    },
    progress: {
        color: 'var(--primary)',
    },
});

// Applies the saved theme before the first paint.
initializeTheme();

// The recording instance: PostHog's build with its recorder inside (never a script from outside), only in a company's panel.
async function loadRecorder(): Promise<RecordingEngine> {
    const { default: posthog } = await import('posthog-js/full/no-external');

    return posthog;
}

async function loadPostHog(): Promise<AnalyticsEngine> {
    const { default: posthog } = await import('posthog-js/no-external');

    return posthog;
}

// The landing's engine: with the replay switched on, the full build (the recorder and the speed are inside, never a script
// from outside), downloaded after the page loaded so it never delays what the visitor came to see; without it, the light one.
async function loadLandingPostHog(replay: boolean): Promise<AnalyticsEngine> {
    if (!replay) {
        return loadPostHog();
    }

    await afterPageLoad(window);
    const { default: posthog } = await import('posthog-js/full/no-external');

    return posthog;
}

// PostHog only where the document asks for it (App\Http\Analytics): the landing's measurement, or the error reports of
// any other page. A page without either block never downloads it. The build without external scripts keeps the policy
// of the page to its own origin plus the one that receives the events.
if (typeof document !== 'undefined') {
    void startAnalytics(document, loadLandingPostHog);
    void startErrorTracking(document, loadPostHog, window.location.origin).then(
        (started) => started && watchErrors(window, reportError),
    );
    void startSessionRecording(document, firstPage, {
        load: loadRecorder,
        origin: window.location.origin,
    });
}
