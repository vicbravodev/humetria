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
