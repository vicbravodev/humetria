import { useState } from 'react';
import CandidateInterviewSheet from '@/components/recruitment/candidate-interview-sheet';
import { Button } from '@/components/ui/button';
import type { ProfileFocus, ProfileScheduling } from '@/types';

/** «Agendar entrevista» of the application in focus, while it is in the process and its vacancy has an interview stage. */
export default function CandidateProfileSchedule({
    focus,
    scheduling,
}: {
    focus: ProfileFocus | null;
    scheduling: ProfileScheduling | null;
}) {
    const [open, setOpen] = useState(false);

    if (
        focus === null ||
        scheduling === null ||
        scheduling.stages.length === 0
    ) {
        return null;
    }

    return (
        <>
            <Button
                variant="outline"
                className="max-sm:h-11 max-sm:flex-1"
                onClick={() => setOpen(true)}
            >
                Agendar entrevista
            </Button>
            <CandidateInterviewSheet
                applicationId={focus.id}
                scheduling={scheduling}
                interview={null}
                open={open}
                onOpenChange={setOpen}
            />
        </>
    );
}
