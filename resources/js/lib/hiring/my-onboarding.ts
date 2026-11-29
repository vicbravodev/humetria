import type { MyOnboardingDocument } from '@/types';

/** The gender a whole CURP says (its 11th character), as «Mi ingreso» shows it; null until it is whole. */
export function curpGender(curp: string): string | null {
    if (curp.trim().length !== 18) {
        return null;
    }

    const genders: Record<string, string> = {
        H: 'hombre',
        M: 'mujer',
        X: 'no binario',
    };

    return genders[curp.trim().charAt(10).toUpperCase()] ?? null;
}

/** The shares of the beneficiaries as typed, added: what is not a number counts as nothing. */
export function beneficiariesTotal(percents: string[]): number {
    return percents.reduce((sum, percent) => {
        const value = Number.parseInt(percent, 10);

        return sum + (Number.isNaN(value) ? 0 : value);
    }, 0);
}

/** What the person still owes besides documents: their data, their beneficiaries, the acknowledgement of their contract. */
export type Owed = {
    data: boolean;
    beneficiaries: boolean;
    acknowledgement: boolean;
};

/**
 * What the person still owes, in one line: «Le faltan 2 documentos, sus beneficiarios y el acuse de su contrato.» The verb
 * agrees with the first thing owed when it is one alone (1 documento, el acuse).
 */
export function owedText(documents: number, owed: Owed): string {
    const parts = owedParts(documents, owed);

    if (parts.length === 0) {
        return 'Ya entregó todo. Recursos Humanos lo está revisando.';
    }

    const singular =
        documents === 1 ||
        (parts.length === 1 && parts[0] === 'el acuse de su contrato');
    const list =
        parts.length === 1
            ? parts.join('')
            : `${parts.slice(0, -1).join(', ')} y ${parts.at(-1) ?? ''}`;

    return `Le ${singular ? 'falta' : 'faltan'} ${list}.`;
}

/** Each thing owed, as the line names it, in its order. */
function owedParts(documents: number, owed: Owed): string[] {
    return [
        ...(documents > 0
            ? [`${documents} ${documents === 1 ? 'documento' : 'documentos'}`]
            : []),
        ...(owed.data ? ['sus datos'] : []),
        ...(owed.beneficiaries ? ['sus beneficiarios'] : []),
        ...(owed.acknowledgement ? ['el acuse de su contrato'] : []),
    ];
}

/** A step of «Mi ingreso», with how it stands in a word or two («2 por subir», «Falta», «Listo»). */
export type MyOnboardingStep = {
    key: 'documents' | 'data' | 'beneficiaries' | 'contract';
    title: string;
    status: string;
    done: boolean;
    /** `todo` waits on the person, `waiting` on RH (the contract they still complete), `done` is done. */
    tone: 'todo' | 'waiting' | 'done';
};

/** The four steps of «Mi ingreso», which the person completes one at a time: documents, data, beneficiaries, contract. */
export function myOnboardingSteps(state: {
    /** Documents still to hand in, or sent back. */
    owed: number;
    data: boolean;
    beneficiaries: boolean;
    contract: { printable: boolean; acknowledged: boolean };
}): MyOnboardingStep[] {
    const { contract } = state;
    const contractStatus = contract.acknowledged
        ? 'Listo'
        : contract.printable
          ? 'Falta su acuse'
          : 'Aún no está listo';

    const steps: Omit<MyOnboardingStep, 'tone'>[] = [
        {
            key: 'documents',
            title: '1. Sus documentos',
            status: state.owed === 0 ? 'Listo' : `${state.owed} por subir`,
            done: state.owed === 0,
        },
        {
            key: 'data',
            title: '2. Sus datos para el contrato',
            status: state.data ? 'Listo' : 'Falta',
            done: state.data,
        },
        {
            key: 'beneficiaries',
            title: '3. Sus beneficiarios',
            status: state.beneficiaries ? 'Listo' : 'Falta',
            done: state.beneficiaries,
        },
        {
            key: 'contract',
            title: '4. Su contrato',
            status: contractStatus,
            done: contract.acknowledged,
        },
    ];

    return steps.map((step) => ({
        ...step,
        tone: step.done
            ? 'done'
            : step.key === 'contract' && !contract.printable
              ? 'waiting'
              : 'todo',
    }));
}

/** The step «Mi ingreso» opens on: the first one still pending; the contract, the last, once everything is done. */
export function firstOpenStep(steps: MyOnboardingStep[]): number {
    const open = steps.findIndex((step) => !step.done);

    return open === -1 ? steps.length - 1 : open;
}

/** The required documents the person still owes (to hand in, or sent back): an optional one never holds «Mi ingreso» back. */
export function owedDocuments(documents: MyOnboardingDocument[]): number {
    return documents.filter(
        (document) =>
            document.required &&
            (document.status === 'pending' || document.status === 'rejected'),
    ).length;
}
