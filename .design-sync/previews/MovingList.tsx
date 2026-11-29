import { Button, Card, CardContent, MovingList } from 'humetria';

const waiting = [
    { id: 'a', title: 'Corregir la salida de Ana Pérez', meta: 'Lunes 24 nov · Planta Apodaca' },
    { id: 'b', title: 'Aprobar vacaciones de Luis Garza', meta: '3 días · del 8 al 10 dic' },
    { id: 'c', title: 'Revisar la marca sin conexión de Sofía Ruiz', meta: 'Martes 25 nov · en campo' },
];

export const WhatWaitsForYou = () => (
    <MovingList items={waiting} keyOf={(item) => item.id} className="grid max-w-md gap-3">
        {(item) => (
            <Card>
                <CardContent className="flex items-center justify-between gap-4">
                    <div className="grid gap-0.5">
                        <p className="text-sm font-medium">{item.title}</p>
                        <p className="text-meta text-muted-foreground">{item.meta}</p>
                    </div>
                    <Button size="sm" variant="outline">
                        Revisar
                    </Button>
                </CardContent>
            </Card>
        )}
    </MovingList>
);
