import { ImagePlus } from 'lucide-react';
import FileDropZone from '@/components/humetria/file-drop-zone';
import FormSheet from '@/components/humetria/form-sheet';
import InputError from '@/components/humetria/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/** Uploads the cover or a team photo; a team photo asks for its caption, which is also what a screen reader says. */
export default function SettingsCareersImageSheet({
    open,
    onOpenChange,
    title,
    form,
    field,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    form: { action: string; method: 'post' };
    field: 'cover' | 'photo';
}) {
    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            title={title}
            description="JPG, PNG o WebP de hasta 5 MB. Le quitamos los datos de la cámara, como la ubicación."
            form={form}
            submit="Subir"
        >
            {(errors) => (
                <div className="grid gap-5">
                    <div className="grid gap-2">
                        <FileDropZone
                            id={`careers-${field}`}
                            name={field}
                            title="Arrastra la foto o haz clic para elegirla"
                            hint="Horizontal se ve mejor"
                            accept="image/jpeg,image/png,image/webp"
                            icon={ImagePlus}
                            invalid={errors[field] !== undefined}
                        />
                        <InputError message={errors[field]} />
                    </div>
                    {field === 'photo' && (
                        <div className="grid gap-2">
                            <Label htmlFor="careers-caption">Pie de foto</Label>
                            <Input
                                id="careers-caption"
                                name="caption"
                                maxLength={120}
                                placeholder="El equipo del turno matutino en planta"
                                aria-invalid={
                                    errors['caption'] !== undefined || undefined
                                }
                            />
                            <InputError message={errors['caption']} />
                        </div>
                    )}
                </div>
            )}
        </FormSheet>
    );
}
