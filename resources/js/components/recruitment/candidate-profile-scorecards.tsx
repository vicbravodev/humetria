import Initials from '@/components/humetria/initials';
import CandidateProfileSection from '@/components/recruitment/candidate-profile-section';
import { Badge } from '@/components/ui/badge';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { averageText, recommendationTag } from '@/lib/recruitment/candidate';
import type { ProfileScorecard } from '@/types';

/** The scorecards the interviewers sent: who, at which stage, their call and their average. Task 17 adds «Dar mi evaluación». */
export default function CandidateProfileScorecards({
    scorecards,
}: {
    scorecards: ProfileScorecard[];
}) {
    if (scorecards.length === 0) {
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
                        {scorecards.map((card) => {
                            const tag = recommendationTag(card.recommendation);

                            return (
                                <TableRow key={`${card.who}-${card.stage}`}>
                                    <TableCell>
                                        <span className="flex items-center gap-2.5">
                                            <Initials name={card.who} />
                                            <span className="font-medium">
                                                {card.who}
                                            </span>
                                        </span>
                                    </TableCell>
                                    <TableCell className="text-muted-foreground">
                                        {card.stage}
                                    </TableCell>
                                    <TableCell>
                                        <Badge variant={tag.variant}>
                                            {tag.label}
                                        </Badge>
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {averageText(card.average)}
                                    </TableCell>
                                </TableRow>
                            );
                        })}
                    </TableBody>
                </Table>
            </div>
        </CandidateProfileSection>
    );
}
