import { FilmView, prepare } from '../../kit/film';
import type { Presentation } from '../../kit/schema';
import type { ThemeName } from '../../kit/themes';
import { FORMAT_16x9, FPS } from '../../kit/tokens';
import manifest from '../../../voice/manifest.expenses.angie.json';
import script from './script.json';
import { ApproveScene, PayScene, ReceiptScene, RequestScene } from './scenes';

export const expenses: Presentation = {
    id: 'Expenses',
    title: 'Gastos y viáticos en cuatro pasos',
    goal: 'La persona pide un anticipo o un reembolso desde su celular; su jefe aprueba según el organigrama; contabilidad revisa cada comprobante y la factura se lee al subirla; y queda registrado lo entregado, lo aceptado y lo que sobró o faltó, sin que la plataforma mueva dinero.',
    ...FORMAT_16x9,
    fps: FPS,
    outro: script.outro,
    frame: script.frame,
    lines: script.lines,
    manifest: manifest.lines,
    scenes: [
        { id: 'request', lineId: 'request', evidence: ['public/images/tools/expenses-10-portal-request-mobile («Nueva solicitud»: Anticipo / Reembolso, ¿Para qué es?, Cuánto estima, «Enviar solicitud»)', 'app/Modules/Expenses/README.md (Flujo)'], component: RequestScene },
        { id: 'approve', lineId: 'approve', evidence: ['app/Modules/Expenses/README.md («Quién decide»: línea de mando de Organization\\Contracts\\ReportingLines; contabilidad en anticipos)', 'public/images/tools/expenses-11-portal-approve-mobile («Gastos de su equipo», Rechazar / Aprobar, «Nivel 1 de 1»)'], component: ApproveScene },
        { id: 'receipt', lineId: 'receipt', evidence: ['app/Modules/Expenses/README.md («Comprobantes y CFDI»: el XML se lee al subirlo; el SAT informa y nunca bloquea, C-10)', 'public/images/tools/expenses-02-review (comprobante por comprobante; montos de la demo)'], component: ReceiptScene },
        { id: 'pay', lineId: 'pay', evidence: ['public/images/tools/expenses-02-review (Entregado $4,950.00, Aceptado, Sobraría $794.00)', 'resources/js/components/expenses/request-confirm-return.tsx («Confirmar devolución»; «La plataforma no mueve dinero»)'], component: PayScene },
    ],
};

export const expensesTimeline = prepare(expenses);

export const ExpensesFilm = ({ theme, probe }: { theme: ThemeName; probe?: boolean | undefined }) => <FilmView p={expenses} timeline={expensesTimeline} theme={theme} probe={probe} />;
