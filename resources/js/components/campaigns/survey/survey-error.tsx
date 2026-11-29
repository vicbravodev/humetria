import { Alert, AlertDescription } from '@/components/ui/alert';

/** Why the guide was not received, as the server said it; nothing while there is no error. */
export default function SurveyError({ error }: { error: string | undefined }) {
    return error === undefined ? null : (
        <Alert variant="destructive">
            <AlertDescription>{error}</AlertDescription>
        </Alert>
    );
}
