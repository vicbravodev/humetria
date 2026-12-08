import { Button } from '@/components/ui/button';
import { firstName } from '@/lib/attendance/punch-view';

/** «No soy Ana» (spec 3): the browser forgets who marked in it, for the next person to mark as themselves. */
export default function NotYou({
    name,
    onForget,
}: {
    name: string;
    onForget: () => void;
}) {
    return (
        <Button
            variant="link"
            className="h-11 self-start px-0 text-base font-semibold"
            onClick={onForget}
        >
            No soy {firstName(name)}
        </Button>
    );
}
