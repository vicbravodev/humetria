import { Fragment, useState } from 'react';
import Initials from '@/components/humetria/initials';
import CandidateProfileSection from '@/components/recruitment/candidate-profile-section';
import CandidateScorecardSheet from '@/components/recruitment/candidate-scorecard-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { scorecardRows } from '@/lib/recruitment/scorecard';
import type {
    ProfileEvaluation,
    ProfileInterview,
    ProfileScorecard,
} from '@/types';

/**
 * The scorecards of the interviews: who, at which stage, their call and their average; those still to send, and those
 * sent that stay hidden until the viewer sends theirs. «Dar mi evaluación» when the viewer has one to give.
 */
export default function CandidateProfileScorecards({
    scorecards,
    interviews,
    evaluation,
}: {
    scorecards: ProfileScorecard[];
    interviews: ProfileInterview[];
    evaluation: ProfileEvaluation | null;
}) {
    const [giving, setGiving] = useState(false);
    const rows = scorecardRows(scorecards, interviews);

    if (rows.length === 0) {
        return null;
    }

    return (
        <CandidateProfileSection
            id="scorecards"
            title="Evaluaciones de quienes entrevistan"
            description="Cada quien manda la suya sin ver las demás. Calificación de 1 a 4 por criterio, sin punto medio."
        >
            <div className="overflow-x-auto rounded-lg border">
                <Table>
                    <TableHeader className="bg-muted">
                        <TableRow>
                            <TableHead>Quién</TableHead>
                            <TableHead>Etapa</TableHead>
                            <TableHead>Recomendación</TableHead>
                            <TableHead className="text-right">
                                Promedio
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.map((row) => (
                            <Fragment key={row.key}>
                                <TableRow
                                    className={
                                        row.notes === null
                                            ? undefined
                                            : 'border-b-0'
                                    }
                                >
                                    <TableCell>
                                        <span className="flex items-center gap-2.5">
                                            <Initials name={row.who} />
                                            <span className="font-medium">
                                                {row.who}
                                            </span>
                                        </span>
                                    </TableCell>
                                    <TableCell className="text-muted-foreground">
                                        {row.stage}
                                    </TableCell>
                                    <TableCell>
                                        <Badge variant={row.tag.variant}>
                                            {row.tag.label}
                                        </Badge>
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {row.score}
                                    </TableCell>
                                </TableRow>
                                {row.notes !== null && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={4}
                                            className="pt-0 text-sm whitespace-normal text-muted-foreground"
                                        >
                                            Notas para Recursos Humanos:{' '}
                                            {row.notes}
                                        </TableCell>
                                    </TableRow>
                                )}
                            </Fragment>
                        ))}
                    </TableBody>
                </Table>
            </div>
            {evaluation !== null && (
                <>
                    <Button
                        variant="outline"
                        className="self-start"
                        onClick={() => setGiving(true)}
                    >
                        Dar mi evaluación
                    </Button>
                    <CandidateScorecardSheet
                        evaluation={evaluation}
                        open={giving}
                        onOpenChange={setGiving}
                    />
                </>
            )}
        </CandidateProfileSection>
    );
}
