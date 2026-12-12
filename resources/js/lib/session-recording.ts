import type { CaptureResult, PostHogConfig } from 'posthog-js';
import { field, readBlock, type ConfigSource } from '@/lib/analytics';
import type { ErrorTrackingConfig } from '@/lib/error-tracking';
import {
    isObject,
    maskAttribute,
    maskText,
    prop,
    rememberData,
} from '@/lib/recording-mask';

/** What records: PostHog's build with its recorder inside, so no script is ever loaded from outside. */
export type RecordingEngine = {
    init: (token: string, options: Partial<PostHogConfig>) => unknown;
    startSessionRecording: () => void;
    stopSessionRecording: () => void;
};

type Start = { load: () => Promise<RecordingEngine>; origin: string };

/**
 * The pages never recorded, by their component: the complaints and their cases, the Guía I (by event and the list to
 * refer), Humi, the personal account, a survey someone answers, the tablet of a center and the view by person of an identified one, Gastos
 * (receipts and personal amounts) and Pendientes, which lists all of those. Humi's dock, present on every page, is blocked with `ph-no-capture`.
 */
const UNRECORDED = [
    'complaints/',
    // The signup form of a work center: a person's name, contact and gender (nobody is signed in there; listed so it stays so).
    'organization-signup/',
    // The inbox of those requests: the same names, contacts and genders, before anyone approves them.
    'organization/signup-requests',
    'campaigns/trauma',
    'results/screenings',
    'assistant/',
    'settings/',
    'surveys/respond',
    'surveys/respondents',
    'surveys/kiosk',
    // The QR screen of a center, where a person without a phone marks with their badge and PIN and sees their week. Nobody
    // is signed in there, so it never records; listed so an RH session left open in the tablet's browser cannot change that.
    'attendance/kiosk',
    // Marcar, where the person signs the agreement before marking: its text, their stroke and their name.
    'attendance/punch',
    'expenses/',
    // The process of a vacancy names its candidates (the editor of a vacancy shares the prefix and names none).
    'recruitment/vacancy',
    // Everything about a candidate or a new hire: their page, their offer, their ARCO requests, the public pages and the
    // portal they see (those have nobody signed in, so they never record; listed so a later session cannot change that).
    'recruitment/candidate',
    'recruitment/offers',
    'recruitment/privacy',
    'recruitment/public/',
    'recruitment/portal/',
    'onboarding/',
    // Pendientes lists the complaints to acknowledge, the Guía I to channel and the expenses to approve.
    'tenancy/pending',
    // The WhatsApp chats of the staff with whoever asked for a demo: what they write, their phone and their files.
    'conversations/',
    // Signing a document and checking an acta: the text a person signs, their stroke and their name (panel, portal, tablet).
    'signatures/',
];

/** What the recording carries to PostHog: the frames and their session, nothing about the page or the person. */
const KEPT_PROPERTIES = new Set([
    'token',
    'distinct_id',
    '$session_id',
    '$window_id',
    '$snapshot_data',
    '$snapshot_bytes',
    '$snapshot_source',
    '$lib',
    '$lib_version',
]);

let start: Start | null = null;
let config: ErrorTrackingConfig | null = null;
let engine: RecordingEngine | null = null;
let current: string | null = null;

/** The token and host of the error block, only when the server switched recording on (App\Http\Analytics). */
export function readRecordingConfig(
    source: ConfigSource,
): ErrorTrackingConfig | null {
    const value = readBlock(source, 'error-tracking-config');

    if (value === null || Reflect.get(value, 'recording') !== true) {
        return null;
    }

    const token = field(value, 'token');
    const host = field(value, 'host');

    return token === undefined || host === undefined ? null : { token, host };
}

/** A page of a company's panel, with somebody signed in as themself, that is not one of the never recorded. */
export function recordable(page: unknown): boolean {
    const component = prop(page, 'component');
    const props = prop(page, 'props');

    return (
        typeof component === 'string' &&
        isObject(prop(props, 'tenant')) &&
        isObject(prop(prop(props, 'auth'), 'user')) &&
        prop(props, 'impersonator') == null &&
        !UNRECORDED.some((prefix) => component.startsWith(prefix))
    );
}

/** The address the player shows: the page's component, never the path with the company and the ids. */
export function replayUrl(origin: string, page: () => string | null) {
    return <Request extends { name?: string }>(request: Request): Request => ({
        ...request,
        name: `${origin}/${page() ?? ''}`,
    });
}

/** Only the recording leaves this instance, with only what PostHog needs to play it. */
export function snapshotOnly(
    event: CaptureResult | null,
): CaptureResult | null {
    if (event === null || event.event !== '$snapshot') {
        return null;
    }

    return {
        ...event,
        properties: Object.fromEntries(
            Object.entries(event.properties).filter(([name]) =>
                KEPT_PROPERTIES.has(name),
            ),
        ),
    };
}

/** Anonymous and masked: a random id per load kept in memory, no profile, no IP, nothing captured but the replay. */
export function recordingOptions(
    recording: ErrorTrackingConfig,
    origin: string,
    page: () => string | null,
): Partial<PostHogConfig> {
    return {
        api_host: recording.host,
        person_profiles: 'never',
        persistence: 'memory',
        ip: false,
        autocapture: false,
        capture_pageview: false,
        capture_pageleave: false,
        capture_exceptions: false,
        capture_performance: false,
        capture_heatmaps: false,
        capture_dead_clicks: false,
        rageclick: false,
        disable_surveys: true,
        save_referrer: false,
        save_campaign_params: false,
        mask_personal_data_properties: true,
        enable_recording_console_log: false,
        disable_external_dependency_loading: true,
        disable_session_recording: false,
        session_recording: {
            maskAllInputs: true,
            maskTextSelector: '*',
            blockClass: 'ph-no-capture',
            recordHeaders: false,
            recordBody: false,
            recordCrossOriginIframes: false,
            maskAttributeFn: maskAttribute,
            maskTextFn: maskText,
            maskCapturedNetworkRequestFn: replayUrl(origin, page),
        },
        before_send: snapshotOnly,
    };
}

/** On each page: records it if it may, stops on one it must not; the recorder downloads on the first that may. */
export async function followPage(page: unknown): Promise<void> {
    const component = prop(page, 'component');

    current = typeof component === 'string' ? component : null;
    rememberData(page);

    if (!recordable(page)) {
        engine?.stopSessionRecording();

        return;
    }

    if (engine !== null) {
        engine.startSessionRecording();

        return;
    }

    if (start === null || config === null) {
        return;
    }

    const loaded = await start.load();

    loaded.init(
        config.token,
        recordingOptions(config, start.origin, () => current),
    );
    engine = loaded;
}

/** Starts following the pages when the server switched recording on; without it nothing is downloaded. */
export async function startSessionRecording(
    source: ConfigSource,
    page: unknown,
    how: Start,
): Promise<boolean> {
    start = null;
    engine = null;
    config = readRecordingConfig(source);

    if (config === null) {
        return false;
    }

    start = how;
    await followPage(page);

    return true;
}
