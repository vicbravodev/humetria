import { BottomSheet, Button, Label, Textarea } from 'humetria';

export const FixAMark = () => (
    <BottomSheet
        open
        onOpenChange={() => {}}
        title="Corregir mi salida"
        description="Dile a Recursos Humanos a qué hora saliste y por qué no quedó."
    >
        <div className="grid gap-2">
            <Label htmlFor="reason">Qué pasó</Label>
            <Textarea id="reason" defaultValue="El checador no tenía señal." />
        </div>
        <Button className="w-full">Enviar corrección</Button>
    </BottomSheet>
);
