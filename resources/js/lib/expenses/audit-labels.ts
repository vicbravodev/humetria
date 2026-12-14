/** The events Gastos writes to the audit trail, as the trail reads them (spread into lib/audit.ts). */
export const EXPENSES_AUDIT_LABELS: Record<string, string> = {
    'expenses.advance_released': 'Anticipo liberado por contabilidad',
    'expenses.advance_rejected': 'Anticipo rechazado por contabilidad',
    'expenses.receipt_accepted':
        'Comprobante de gasto aceptado por contabilidad',
    'expenses.receipt_rejected':
        'Comprobante de gasto rechazado por contabilidad',
    'expenses.marked_paid': 'Reembolso marcado como pagado',
    'expenses.return_confirmed': 'Devolución de anticipo confirmada',
    'expenses.overdue_resolved': 'Anticipo vencido resuelto',
    'expenses.exported': 'Gastos exportados a CSV',
    'expenses.invoices_exported':
        'Facturas de gastos exportadas para contabilidad',
    'expenses.receipt_viewed': 'Comprobante de gasto descargado',
    'expenses.decided_by_owner':
        'Gasto resuelto por el dueño en lugar de contabilidad',
    'expenses.invoice_looked_up': 'Factura de gasto buscada por su folio',
    'expenses.decision_undone': 'Decisión de contabilidad deshecha',
};
