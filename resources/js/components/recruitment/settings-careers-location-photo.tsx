import { ImagePlus } from 'lucide-react';
import FileDropZone from '@/components/humetria/file-drop-zone';
import InputError from '@/components/humetria/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';

/** The photo of a center: a new one replaces the one it has, or it can be removed. */
export default function SettingsCareersLocationPhoto({
    hasPhoto,
    error,
}: {
    hasPhoto: boolean;
    error: string | undefined;
}) {
    return (
        <>
            <div className="grid gap-2">
                <FileDropZone
                    id="careers-location-photo"
                    name="photo"
                    title={
                        hasPhoto
                            ? 'Cambiar la foto del centro'
                            : 'Foto del centro (opcional)'
                    }
                    hint="JPG, PNG o WebP de hasta 5 MB"
                    accept="image/jpeg,image/png,image/webp"
                    icon={ImagePlus}
                    invalid={error !== undefined}
                />
                <InputError message={error} />
            </div>
            {hasPhoto && (
                <div className="flex items-center gap-3">
                    <Checkbox
                        id="careers-remove-photo"
                        name="remove_photo"
                        value="1"
                    />
                    <Label htmlFor="careers-remove-photo">
                        Quitar la foto que tiene
                    </Label>
                </div>
            )}
        </>
    );
}
