import CsvImportDialog from '@/components/compensation/csv-import-dialog';
import CsvImportCard from '@/components/compensation/csv-import-card';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { importMethod, template } from '@/routes/tenant/compensation/tabulator';

/** «Importar el tabulador»: the salary of many categories and levels at once. */
export default function TabulatorImport({ maxRows }: { maxRows: number }) {
    const tenantSlug = useTenantSlug();

    return (
        <CsvImportDialog
            title="Importar el tabulador"
            description="El salario de muchas categorías y niveles a la vez, desde un CSV."
        >
            {(close) => (
                <CsvImportCard
                    onImported={close}
                    form={importMethod.form(tenantSlug)}
                    templateUrl={template.url(tenantSlug)}
                    columns="categoria, nivel, salario_diario, vigencia"
                >
                    {`Hasta ${maxRows.toLocaleString('es-MX')} filas. La categoría y el nivel que no existan se crean, y un salario con la misma vigencia se reemplaza. Se importa completo o nada.`}
                </CsvImportCard>
            )}
        </CsvImportDialog>
    );
}
