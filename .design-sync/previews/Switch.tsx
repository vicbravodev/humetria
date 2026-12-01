import { Switch } from 'humetria';
import { useState } from 'react';

// On and off, beside what it turns on (expenses per work center).
export const OnAndOff = () => {
    const [apodaca, setApodaca] = useState(true);
    const [escobedo, setEscobedo] = useState(false);

    return (
        <div className="flex flex-col gap-3">
            <div className="flex items-center gap-3">
                <Switch checked={apodaca} onClick={() => setApodaca(!apodaca)} aria-label="Gastos en Planta Apodaca" />
                <span className="font-medium text-primary">Planta Apodaca</span>
            </div>
            <div className="flex items-center gap-3">
                <Switch checked={escobedo} onClick={() => setEscobedo(!escobedo)} aria-label="Gastos en Bodega Escobedo" />
                <span className="text-muted-foreground">Bodega Escobedo</span>
            </div>
        </div>
    );
};

export const Disabled = () => (
    <div className="flex items-center gap-3">
        <Switch checked disabled aria-label="Gastos en Oficinas Monterrey" />
        <span className="text-muted-foreground">Oficinas Monterrey · la empresa lo administra</span>
    </div>
);
