/** What the annual statement of a period says (LFT art. 81), in days and dates; the premium is a percent, never an amount. */
export type StatementSheetData = {
    company: string;
    name: string;
    /** "15 de marzo de 2024": since when their seniority counts. */
    startedOn: string;
    years: number;
    days: number;
    enjoyFrom: string;
    enjoyBy: string;
    premiumPercent: number;
    issuedOn: string;
    /** When they confirmed they received it; null while they have not. */
    acknowledgedOn: string | null;
};

/**
 * The acta of a signed statement (spec «Firma por documento» §7): the line the sheet says instead of the one to sign by hand
 * («Firmada por … · Acta …»), and where it prints.
 */
export type StatementActa = { line: string; url: string };

/** A statement the person has yet to confirm. */
export type PendingStatement = { id: string; year: number };

export type LeaveRecordStatement = {
    id: string;
    year: number;
    issuedOn: string;
    acknowledgedOn: string | null;
    /** How the person received it: the level and folio of its acta, or «Confirmación sin firma»; null while they have not. */
    ackLabel: string | null;
    /** Where the acta prints; null without one. */
    actaUrl: string | null;
};
