import { Plus } from 'lucide-react';
import { useState } from 'react';
import PolicySheet from '@/components/expenses/policy-sheet';
import { Button } from '@/components/ui/button';
import type { ExpensePolicyCategory } from '@/types';

/** The way to add a policy, beside the title of the page: a button that opens the sheet of a new policy. */
export default function PolicyAdd({
    categories,
}: {
    categories: ExpensePolicyCategory[];
}) {
    const [adding, setAdding] = useState(false);

    return (
        <>
            <Button
                onClick={() => setAdding(true)}
                className="max-sm:h-11 max-sm:w-full"
            >
                <Plus />
                Nueva política
            </Button>
            <PolicySheet
                open={adding}
                onOpenChange={setAdding}
                policy={null}
                categories={categories}
            />
        </>
    );
}
