import 'leaflet/dist/leaflet.css';
import { useMarkMap } from '@/hooks/use-mark-map';
import { pointText, type MarkPoint } from '@/lib/attendance/mark-location';

/** Where one mark was taken, on OpenStreetMap streets, with its zone and the reading's accuracy; the sentence says it too. */
export default function MarkMap({ point }: { point: MarkPoint }) {
    const container = useMarkMap(point);

    return (
        <div className="ph-no-capture flex flex-col gap-3">
            <div
                ref={container}
                role="img"
                aria-label={pointText(point)}
                className="zone-picker-map isolate h-72 w-full overflow-hidden rounded-xl border"
            />
            <p className="text-sm text-muted-foreground">{pointText(point)}</p>
        </div>
    );
}
