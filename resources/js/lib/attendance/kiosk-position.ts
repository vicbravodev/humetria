import { currentPosition } from '@/lib/attendance/geolocation';

/** The fields of a mark at the tablet that say where it is; none when it could not tell, which the server refuses. */
export type TabletWhere =
    | { lat: number; lng: number; accuracy: number }
    | Record<string, never>;

/**
 * Where the center's tablet is at a mark (criterio 3.4, Victor, 2026-12-10): read at the moment, never kept in the browser. The
 * server takes no mark without it and says why, so a refusal here sends nothing to invent.
 */
export async function tabletWhere(
    geolocation: Geolocation | undefined,
): Promise<TabletWhere> {
    const located = await currentPosition(geolocation, 10_000);

    return located.ok
        ? {
              lat: located.position.lat,
              lng: located.position.lng,
              accuracy: located.position.accuracy,
          }
        : {};
}
