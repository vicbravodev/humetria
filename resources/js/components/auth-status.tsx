import { CircleCheck } from 'lucide-react';
import type { ReactNode } from 'react';
import { Alert, AlertDescription } from '@/components/ui/alert';

/** What an access screen confirms (a link sent, a password reset): a message to read in line (design system: Alert). */
export default function AuthStatus({ children }: { children: ReactNode }) {
    return (
        <Alert>
            <CircleCheck aria-hidden />
            <AlertDescription>{children}</AlertDescription>
        </Alert>
    );
}
