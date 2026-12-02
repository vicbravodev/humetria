/** The point of one mark as the server gives it to whoever manages the registro, and its zone; never kept in the page. */
export type MarkPoint = {
    latitude: number;
    longitude: number;
    accuracy: number | null;
    zone: {
        name: string;
        latitude: number;
        longitude: number;
        radius: number;
    } | null;
};

type Json = Record<string, unknown>;

const isJson = (value: unknown): value is Json =>
    typeof value === 'object' && value !== null && !Array.isArray(value);

function zoneOf(value: unknown): MarkPoint['zone'] {
    return isJson(value) &&
        typeof value['name'] === 'string' &&
        typeof value['latitude'] === 'number' &&
        typeof value['longitude'] === 'number' &&
        typeof value['radius'] === 'number'
        ? {
              name: value['name'],
              latitude: value['latitude'],
              longitude: value['longitude'],
              radius: value['radius'],
          }
        : null;
}

/** The server's answer as a point, or null when it is not one. */
export function markPoint(json: unknown): MarkPoint | null {
    if (
        !isJson(json) ||
        typeof json['latitude'] !== 'number' ||
        typeof json['longitude'] !== 'number'
    ) {
        return null;
    }

    return {
        latitude: json['latitude'],
        longitude: json['longitude'],
        accuracy:
            typeof json['accuracy'] === 'number' ? json['accuracy'] : null,
        zone: zoneOf(json['zone']),
    };
}

/** What the map shows, in a sentence. */
export function pointText(point: MarkPoint): string {
    if (point.zone === null) {
        return 'El punto es donde marcó, fuera de toda zona.';
    }

    const accuracy =
        point.accuracy === null
            ? ''
            : `, con una precisión de ${point.accuracy} m`;

    return `El círculo es ${point.zone.name} (${point.zone.radius} m de radio); el punto, donde marcó${accuracy}.`;
}
