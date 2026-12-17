/**
 * An employer registration with the IMSS as its card prints it (Y54-12345-10-1); the server keeps it as a letter and ten
 * digits. Without one, what the report says in its place.
 */
export const formatEmployerRegistration = (
    registration: string | null,
): string =>
    registration === null
        ? 'Sin registro patronal'
        : `${registration.slice(0, 3)}-${registration.slice(3, 8)}-${registration.slice(8, 10)}-${registration.slice(10)}`;
