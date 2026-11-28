/** The outcome of something that can fail without throwing: its value, or why not. */
export type Result<T, E> = { ok: true; value: T } | { ok: false; error: E };
