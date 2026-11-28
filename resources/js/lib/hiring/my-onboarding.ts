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

/** What the person still owes, in one line: «Le faltan 2 documentos, sus datos y sus beneficiarios.» */
export function owedText(
    documents: number,
    data: boolean,
    beneficiaries: boolean,
): string {
    const parts = [
        ...(documents > 0
            ? [`${documents} ${documents === 1 ? 'documento' : 'documentos'}`]
            : []),
        ...(data ? ['sus datos'] : []),
        ...(beneficiaries ? ['sus beneficiarios'] : []),
    ];

    if (parts.length === 0) {
        return 'Ya entregó todo. Recursos Humanos lo está revisando.';
    }

    const verb = documents === 1 ? 'falta' : 'faltan';
    const list =
        parts.length === 1
            ? parts.join('')
            : `${parts.slice(0, -1).join(', ')} y ${parts.at(-1) ?? ''}`;

    return `Le ${verb} ${list}.`;
}
