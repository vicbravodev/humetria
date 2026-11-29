import Notice from '@/components/humetria/notice';

/** Above the names of who needs care (board V4-N035-Canalizacion): who may see them, and that looking leaves a record. */
export default function ConfidentialBanner() {
    return (
        <Notice
            tone="confidential"
            action={
                <p className="text-caption text-muted-foreground">
                    Tu consulta quedó registrada
                </p>
            }
        >
            <p>
                <strong>Información confidencial.</strong> Solo la ven quienes
                administran la empresa y Recursos Humanos. No guardamos
                respuestas ni diagnósticos, solo a dónde se canalizó y cuándo.
            </p>
        </Notice>
    );
}
