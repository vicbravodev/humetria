import type { FilmTiming } from '@/lib/film-chapters';

/** The tools Humetría offers, keyed as the demo form sends them (App\Modules\Demos\Enums\Tool). */
export type ToolKey =
    | 'nom_035'
    | 'nom_037'
    | 'ley_silla'
    | 'complaints'
    | 'compensation'
    | 'attendance'
    | 'leave'
    | 'org_chart'
    | 'engagement'
    | 'recruitment'
    | 'onboarding'
    | 'expenses'
    | 'surveys';

/** A tool's narrated film under the shared `filmsUrl` (R2) (`{name}.webm`, `.mp4`, `.jpg`, and `-light` for the light theme): one chapter per label. */
export type ToolFilm = {
    name: string;
    /** When each chapter starts (the voice sets it) and how long the film runs; from video/voice/chapters.<id>.json. */
    timing: FilmTiming;
    chapters: readonly string[];
    /** What the film shows, for screen readers. */
    description: string;
};

export type LandingTool = {
    key: ToolKey;
    film: ToolFilm;
    name: string;
    /** What the tool is about, in two or three words. */
    hint: string;
    appliesTo: string;
    points: readonly string[];
    /** Recently added: its card and its place in the menu say «nueva». */
    isNew?: true;
};
