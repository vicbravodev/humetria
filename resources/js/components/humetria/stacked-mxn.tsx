/**
 * «MXN» after an amount in a `StackedTable` cell, seen only on a phone: there the table turns into cards and hides the header
 * that says «(MXN)», so the amount says it itself. On paper and from `md` up the header says it.
 */
export default function StackedMxn() {
    return <span className="hidden not-print:max-md:inline">{' '}MXN</span>;
}
