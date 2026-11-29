import CandidateProfileSection from '@/components/recruitment/candidate-profile-section';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { show } from '@/routes/tenant/recruitment/candidates/files';
import type { ProfileAnswer } from '@/types';

/** The answers to the questions of the vacancy in focus; a file question downloads its file. */
export default function CandidateProfileAnswers({
    candidateId,
    answers,
}: {
    candidateId: string;
    answers: ProfileAnswer[];
}) {
    const tenantSlug = useTenantSlug();

    if (answers.length === 0) {
        return null;
    }

    return (
        <CandidateProfileSection id="answers" title="Respuestas">
            <dl className="flex flex-col">
                {answers.map((answer) => (
                    <div key={answer.question} className="border-t py-2.5">
                        <dt className="text-sm text-muted-foreground">
                            {answer.question}
                        </dt>
                        <dd className="mt-0.5 font-medium [overflow-wrap:anywhere]">
                            {answer.fileId === null ? (
                                answer.answer
                            ) : (
                                <a
                                    href={show.url({
                                        tenant: tenantSlug,
                                        candidate: candidateId,
                                        file: answer.fileId,
                                    })}
                                    download
                                    className="relative underline-offset-4 after:absolute after:inset-x-0 after:-inset-y-3.5 after:content-[''] hover:underline"
                                >
                                    {answer.answer}
                                </a>
                            )}
                        </dd>
                    </div>
                ))}
            </dl>
        </CandidateProfileSection>
    );
}
