/** A period in months as RH reads it: «6 meses», «1 año», «2 años», «18 meses». */
export function monthsLabel(months: number): string {
    if (months % 12 === 0) {
        const years = months / 12;

        return years === 1 ? '1 año' : `${years} años`;
    }

    return months === 1 ? '1 mes' : `${months} meses`;
}

/** When the rejection email leaves: «Al momento» or «24 horas después». */
export function delayLabel(hours: number): string {
    if (hours === 0) {
        return 'Al momento';
    }

    return hours === 1 ? '1 hora después' : `${hours} horas después`;
}
