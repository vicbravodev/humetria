import { Input, InputError, Label, FormSheet } from 'humetria';

export const AddEmployee = () => (
    <FormSheet
        open
        onOpenChange={() => {}}
        title="Agregar empleado"
        description="Le llega la evaluación por correo o WhatsApp. Puedes completar sus datos después."
        form={{ action: '/admin/demo/employees', method: 'post' }}
        submit="Agregar empleado"
    >
        {() => (
            <>
                <div className="grid gap-2">
                    <Label htmlFor="employee-name">Nombre completo</Label>
                    <Input id="employee-name" name="name" defaultValue="Ana Pérez Garza" />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="employee-email">Correo</Label>
                    <Input id="employee-email" name="email" type="email" defaultValue="ana.perez@empresa.mx" />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="employee-number">Número de empleado</Label>
                    <Input id="employee-number" name="number" defaultValue="A-1042" />
                </div>
            </>
        )}
    </FormSheet>
);

export const EditWithError = () => (
    <FormSheet
        open
        onOpenChange={() => {}}
        title="Editar empleado"
        description="Corrige los datos de Ana Pérez Garza."
        form={{ action: '/admin/demo/employees/42', method: 'put' }}
        submit="Guardar cambios"
    >
        {() => (
            <>
                <div className="grid gap-2">
                    <Label htmlFor="edit-name">Nombre completo</Label>
                    <Input id="edit-name" name="name" defaultValue="Ana Pérez Garza" />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="edit-email">Correo</Label>
                    <Input id="edit-email" name="email" defaultValue="ana.perez@" aria-invalid />
                    <InputError message="Escribe un correo válido." />
                </div>
            </>
        )}
    </FormSheet>
);

export const WideWithPreview = () => (
    <FormSheet
        wide
        open
        onOpenChange={() => {}}
        title="Cambiar plan"
        description="Aceros del Norte pasa al plan nuevo desde el siguiente corte."
        form={{ action: '/admin/accounts/12/subscription', method: 'put' }}
        submit="Cambiar plan"
    >
        {() => (
            <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_300px]">
                <div className="grid content-start gap-6">
                    <div className="grid gap-2">
                        <Label htmlFor="plan-seats">Personas</Label>
                        <Input id="plan-seats" name="seats" defaultValue="180" />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="plan-centers">Centros de trabajo</Label>
                        <Input id="plan-centers" name="centers" defaultValue="3" />
                    </div>
                </div>
                <aside className="grid content-start gap-2 rounded-lg border bg-muted p-4">
                    <p className="text-card-title">Así queda</p>
                    <p className="text-sm text-muted-foreground">180 personas en 3 centros, cobro mensual.</p>
                    <p className="text-kpi tabular-nums">$7,200</p>
                </aside>
            </div>
        )}
    </FormSheet>
);
