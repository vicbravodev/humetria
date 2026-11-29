import type { SurveyMode } from '@/lib/survey-definition';

/** Why a survey takes no answers by this link now, as App\Modules\Surveys\Enums\UnavailableReason. */
export type UnavailableReason =
    | 'not_open'
    | 'closed'
    | 'answered'
    | 'cancelled'
    | 'invalid'
    | 'suspended';

/** What the page shows: the survey to answer, the thanks once it is in, or why it takes no answers. */
export type RespondState = 'answering' | 'thanks' | UnavailableReason;

/** The props of `surveys/respond` (OpenLinkController). */
export type RespondProps = {
    state: RespondState;
    mode: SurveyMode;
    companyName: string;
    title: string;
    /** The version answered, only while it takes answers; read with parseDefinition. */
    definition: unknown;
    /** The application's fields with their values, only while answering or thanking. */
    fields: { label: string; value: string }[] | null;
    askName: boolean;
    /** The personal link of one invitation: its closed answers wait on the phone and a send without network goes again by itself. */
    personal: boolean;
    notice: string;
    minGroupWarning: boolean;
    submitUrl: string;
    /** «jueves 3 de diciembre». */
    opensOn: string;
    closesOn: string;
};

/** The props of `surveys/kiosk` (KioskController): the same page on a tablet, which clears its thanks after `resetSeconds`. */
export type KioskProps = RespondProps & { resetSeconds: number };
