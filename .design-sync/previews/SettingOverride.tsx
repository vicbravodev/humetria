import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue, SettingOverride } from 'humetria';

const Rule = ({ value }: { value: string }) => (
    <Select defaultValue={value}>
        <SelectTrigger className="w-full" aria-label="Regla del centro">
            <SelectValue />
        </SelectTrigger>
        <SelectContent>
            <SelectItem value="company">Como la empresa (pedir el QR)</SelectItem>
            <SelectItem value="zone">Basta estar en la zona</SelectItem>
        </SelectContent>
    </Select>
);

// The center's rules over the company's policy, one under another inside the card they adjust.
export const CenterRules = () => (
    <div className="card max-w-3xl divide-y p-6">
        <SettingOverride
            id="rule-qr"
            label="Cómo se marca"
            state="inherited"
            stateLabel="De la empresa"
            value="Con el QR de la pantalla del centro"
            control={<Rule value="company" />}
        />
        <SettingOverride
            id="rule-zone"
            label="Dónde se puede marcar"
            state="own"
            stateLabel="Propia del centro"
            value="Basta estar dentro de una zona"
            note="La empresa: pedir el QR."
            control={<Rule value="zone" />}
        />
        <SettingOverride
            id="rule-locked"
            label="Marcar sin conexión"
            state="locked"
            stateLabel="Bloqueada"
            value="Se pide el QR en toda marca"
            note="Sin zonas, el QR se pide en toda marca: no hay otra forma de saber que la persona está en el centro."
        />
    </div>
);

// Whoever only reads sees the value and where it comes from, without the control.
export const ReadOnly = () => (
    <div className="card max-w-3xl p-6">
        <SettingOverride
            id="rule-read"
            label="Cómo se marca"
            state="own"
            stateLabel="Propia del centro"
            value="Basta estar dentro de una zona"
            note="La empresa: pedir el QR."
        />
    </div>
);
