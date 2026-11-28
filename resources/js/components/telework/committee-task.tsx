import { Link } from '@inertiajs/react';
import StepNumber from '@/components/humetria/step-number';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { taskNorm, taskText } from '@/lib/telework/queue';
import type { CommitteeTask as Task } from '@/types';

/** One thing that waits for the Comisión (board V2-Comision): its number, the standard, what it asks and its button. */
export default function CommitteeTask({
    task,
    number,
}: {
    task: Task;
    number: number;
}) {
    const { title, text, estimate, action } = taskText(task);

    return (
        <li className="grid grid-cols-[32px_minmax(0,1fr)] items-center gap-x-4 gap-y-3 border-t px-5 py-5 first:border-t-0 @[600px]:grid-cols-[32px_minmax(0,1fr)_auto]">
            <StepNumber number={number} />
            <div className="min-w-0">
                <p className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                    <Badge variant="outline">{taskNorm(task)}</Badge>
                    {estimate}
                </p>
                <h2 className="mt-1 text-card-title">{title}</h2>
                <p className="text-sm text-muted-foreground">{text}</p>
            </div>
            <Button
                asChild
                variant={number === 1 ? 'default' : 'outline'}
                className="col-start-2 justify-self-start @[600px]:col-start-auto"
            >
                <Link href={task.href}>{action}</Link>
            </Button>
        </li>
    );
}
