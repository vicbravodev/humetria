import { circle, circleMarker, latLngBounds } from 'leaflet';
import { useEffect, useRef } from 'react';
import { openMap } from '@/hooks/use-zone-picker-map';
import type { MarkPoint } from '@/lib/attendance/mark-location';

/**
 * A Leaflet map of OpenStreetMap streets with where one mark was taken: its zone's circle, the point and, around it, the
 * reading's accuracy; fitted to all of them. Drawn again only when `point` changes.
 */
export function useMarkMap(point: MarkPoint) {
    const container = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const element = container.current;

        if (element === null) {
            return;
        }

        const at = { lat: point.latitude, lng: point.longitude };
        const map = openMap(element, at);
        const bounds = latLngBounds([at, at]);

        if (point.zone !== null) {
            const zone = circle(
                { lat: point.zone.latitude, lng: point.zone.longitude },
                {
                    radius: point.zone.radius,
                    weight: 2,
                    fillOpacity: 1,
                    className: 'fill-primary/15 stroke-primary',
                },
            ).addTo(map);
            bounds.extend(zone.getBounds());
        }

        if (point.accuracy !== null) {
            const reading = circle(at, {
                radius: point.accuracy,
                weight: 1,
                fillOpacity: 1,
                className: 'fill-none stroke-muted-foreground',
            }).addTo(map);
            bounds.extend(reading.getBounds());
        }

        circleMarker(at, {
            radius: 7,
            weight: 3,
            fillOpacity: 1,
            className: 'fill-foreground stroke-card',
        }).addTo(map);
        map.fitBounds(bounds, { padding: [32, 32], maxZoom: 18 });
        const observer = new ResizeObserver(() => map.invalidateSize());
        observer.observe(element);

        return () => {
            observer.disconnect();
            map.remove();
        };
    }, [point]);

    return container;
}
