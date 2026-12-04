/** A count in letters, feminine like «herramientas», from one to twenty. */
const WORDS: readonly string[] = [
    'una',
    'dos',
    'tres',
    'cuatro',
    'cinco',
    'seis',
    'siete',
    'ocho',
    'nueve',
    'diez',
    'once',
    'doce',
    'trece',
    'catorce',
    'quince',
    'dieciséis',
    'diecisiete',
    'dieciocho',
    'diecinueve',
    'veinte',
];

/** The count in letters («trece»); past the words it knows, its digits. */
export function countWord(count: number): string {
    return WORDS[count - 1] ?? String(count);
}

/** The count in letters to start a title («Trece»). */
export function capitalizedCountWord(count: number): string {
    const word = countWord(count);

    return word.charAt(0).toUpperCase() + word.slice(1);
}
