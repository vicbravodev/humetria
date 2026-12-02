<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Models\AiAssessment;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateConsent;
use App\Modules\Recruitment\Models\CandidateFile;
use App\Modules\Recruitment\Models\DataRequest;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\KitQuestion;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\Scorecard;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Tenancy\Contracts\Companies;
use Carbon\CarbonImmutable;
use RuntimeException;
use ZipArchive;

/**
 * Everything the company keeps of a candidate, for them (LFPDPPP, right of access; design §6.9): a ZIP with `datos.json`
 * (contact, applications with their answers, interviews with their scorecards and notes, the AI's readings, offers,
 * consents and requests) and every file they gave (each CV version, attachments, the signed offer letter). Who else took
 * part is not theirs: no interviewer, approver nor user of the company is named. In Spanish, for the person who reads it.
 */
final readonly class CandidateArchive
{
    public const array REQUEST_TYPES = [
        'access' => 'Acceso a sus datos', // @pest-mutate-ignore: RemoveArrayItem
        'rectification' => 'Rectificación de sus datos', // @pest-mutate-ignore: RemoveArrayItem
        'cancellation' => 'Cancelación de sus datos', // @pest-mutate-ignore: RemoveArrayItem
        'opposition' => 'Oposición al uso de sus datos', // @pest-mutate-ignore: RemoveArrayItem
    ];

    private const array DISPOSITIONS = ['active' => 'En proceso', 'rejected' => 'Terminó sin contratación', 'withdrawn' => 'Retirada', 'hired' => 'Contratada', 'closed' => 'Terminó al cerrarse la vacante']; // @pest-mutate-ignore: RemoveArrayItem

    private const array RECOMMENDATIONS = ['strong_no' => 'Definitivamente no', 'no' => 'No', 'yes' => 'Sí', 'strong_yes' => 'Definitivamente sí']; // @pest-mutate-ignore: RemoveArrayItem

    private const array KINDS = ['cv' => 'CV', 'attachment' => 'Adjunto', 'offer_letter' => 'Carta de oferta firmada']; // @pest-mutate-ignore: RemoveArrayItem

    private const array OFFER_STATES = [
        'draft' => 'Borrador', 'pending_approval' => 'Por aprobar', 'approved' => 'Aprobada', 'sent' => 'Enviada', 'accepted' => 'Aceptada', // @pest-mutate-ignore: RemoveArrayItem
        'declined' => 'Declinada', 'withdrawn' => 'Retirada', 'superseded' => 'Reemplazada', // @pest-mutate-ignore: RemoveArrayItem
    ];

    private const array PURPOSES = ['process' => 'Proceso de selección', 'talent_pool' => 'Bolsa de talento', 'ai_assessment_notice' => 'Aviso de revisión con IA', 'whatsapp' => 'Avisos por WhatsApp']; // @pest-mutate-ignore: RemoveArrayItem

    public function __construct(private Companies $companies, private RecruitmentFiles $files, private CandidateProfile $profile) {}

    /**
     * The ZIP's bytes and how many files it carries. It is built in a temporary file the system removes when it is closed
     * (ZipArchive only writes paths). ponytail: the whole copy in memory, a few CVs of 10 MB at most; stream it if one grows.
     *
     * @return array{bytes: string, files: int}
     */
    public function build(Candidate $candidate): array
    {
        $handle = tmpfile() ?: throw new RuntimeException('No temporary file for the archive.');

        try {
            $path = stream_get_meta_data($handle)['uri'] ?? throw new RuntimeException('The temporary file has no path.');
            $zip = new ZipArchive;

            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('The archive could not be opened.');
            }

            $files = array_values(CandidateFile::query()->where('candidate_id', $candidate->id)->orderBy('created_at')->orderBy('id')->get()->all());
            $names = $this->names($files);

            foreach ($files as $file) {
                $zip->addFromString($names[$file->id], $this->files->read($file->path));
            }

            $zip->addFromString('datos.json', json_encode($this->data($candidate, $files, $names), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            $zip->close();

            return ['bytes' => file_get_contents($path) ?: throw new RuntimeException('The archive could not be read.'), 'files' => count($files)];
        } finally {
            fclose($handle);
        }
    }

    /**
     * Each file under `archivos/` by the name it came with; a repeated name (every CV is usually cv.pdf) gets its number.
     *
     * @param  list<CandidateFile>  $files
     * @return array<string, string>
     */
    private function names(array $files): array
    {
        $names = [];
        $taken = [];

        foreach ($files as $file) {
            $base = basename(str_replace('\\', '/', $file->original_name));
            $extension = pathinfo($base, PATHINFO_EXTENSION);
            $stem = $extension === '' ? $base : substr($base, 0, -strlen($extension) - 1);
            $name = "archivos/{$base}";

            for ($n = 2; isset($taken[$name]); $n++) {
                $name = "archivos/{$stem} ({$n})".($extension === '' ? '' : ".{$extension}");
            }

            $taken[$name] = true;
            $names[$file->id] = $name;
        }

        return $names;
    }

    /**
     * @param  list<CandidateFile>  $files
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    private function data(Candidate $candidate, array $files, array $names): array
    {
        $applications = Application::query()->where('candidate_id', $candidate->id)->orderBy('applied_at')->orderBy('id')->get();

        return [
            'empresa' => $this->companies->current()->tradeName,
            'generado' => CarbonImmutable::now()->toIso8601String(),
            'contacto' => ['nombre' => $candidate->name, 'correo' => $candidate->email, 'celular' => $candidate->mobile, 'linkedin' => $candidate->linkedin_url],
            'postulaciones' => $this->applications(array_values($applications->all()), $names),
            'consentimientos' => CandidateConsent::query()->where('candidate_id', $candidate->id)->orderBy('given_at')->get()->map(fn (CandidateConsent $consent): array => [
                'finalidad' => self::PURPOSES[$consent->purpose->value], 'version_del_aviso' => $consent->notice_version,
                'otorgado' => $consent->given_at->toIso8601String(), 'revocado' => $consent->revoked_at?->toIso8601String(),
            ])->values()->all(),
            'solicitudes' => DataRequest::query()->where('candidate_id', $candidate->id)->orderBy('received_at')->get()->map(fn (DataRequest $request): array => [
                'tipo' => self::REQUEST_TYPES[$request->type->value], 'recibida' => $request->received_at->toIso8601String(),
                'vence' => $request->due_on->toDateString(), 'respondida' => $request->answered_at?->toIso8601String(), 'detalle' => $request->details,
            ])->values()->all(),
            'archivos' => array_map(fn (CandidateFile $file): array => [
                'archivo' => $names[$file->id], 'tipo' => self::KINDS[$file->kind] ?? $file->kind, 'nombre_original' => $file->original_name, 'recibido' => $file->created_at->toIso8601String(),
            ], $files),
        ];
    }

    /**
     * ponytail: a few queries per application (a person has a handful); batch them by application if one ever has dozens.
     *
     * @param  list<Application>  $applications
     * @param  array<string, string>  $names
     * @return list<array<string, mixed>>
     */
    private function applications(array $applications, array $names): array
    {
        return array_map(function (Application $application) use ($names): array {
            $vacancy = Vacancy::query()->find($application->vacancy_id, ['id', 'title', 'schedule']);

            return [
                'vacante' => $vacancy->title ?? '',
                'postulada' => $application->applied_at->toIso8601String(),
                'estado' => self::DISPOSITIONS[$application->disposition->value],
                'terminada' => $application->disposition === Disposition::Active ? null : $application->disposed_at?->toIso8601String(),
                'respuestas' => array_map(fn (array $answer): array => [
                    'pregunta' => $answer['question'], 'respuesta' => $answer['fileId'] === null ? $answer['answer'] : ($names[$answer['fileId']] ?? $answer['answer']),
                ], $this->profile->answers($application)),
                'entrevistas' => array_map($this->interview(...), array_values(Interview::query()->where('application_id', $application->id)->orderBy('starts_at')->get()->all())),
                'evaluaciones_ia' => array_map(fn (AiAssessment $assessment): array => $this->assessment($assessment, $application->vacancy_id),
                    array_values(AiAssessment::query()->where('application_id', $application->id)->orderBy('created_at')->get()->all())),
                'ofertas' => array_map(fn (Offer $offer): array => [
                    'version' => $offer->version, 'estado' => self::OFFER_STATES[$offer->status->value], 'enviada' => $offer->sent_at?->toIso8601String(), 'respondida' => $offer->answered_at?->toIso8601String(),
                    'condiciones' => OfferWording::terms($offer, $vacancy?->schedule),
                ], array_values(Offer::query()->where('application_id', $application->id)->orderBy('version')->get()->all())),
            ];
        }, $applications);
    }

    /**
     * An interview with the scorecards sent: each score by the question of the kit, the recommendation and the notes (the
     * person has a right to them); never who wrote them.
     *
     * @return array<string, mixed>
     */
    private function interview(Interview $interview): array
    {
        $cards = array_values(Scorecard::query()->where('interview_id', $interview->id)->whereNotNull('submitted_at')->orderBy('submitted_at')->get()->all());
        $questions = KitQuestion::query()->whereIn('id', array_merge([], ...array_map(fn (Scorecard $card): array => array_keys($card->scores), $cards)))->pluck('text', 'id');

        return [
            'inicio' => $interview->starts_at->toIso8601String(), 'fin' => $interview->ends_at->toIso8601String(),
            'lugar' => $interview->location, 'enlace' => $interview->meeting_url,
            'evaluaciones' => array_map(fn (Scorecard $card): array => [
                'calificaciones' => array_map(fn (string $question, int $score): array => ['pregunta' => self::text($questions->get($question)), 'calificacion' => $score], array_keys($card->scores), array_values($card->scores)),
                'recomendacion' => self::RECOMMENDATIONS[$card->recommendation->value],
                'notas' => $card->notes,
                'enviada' => $card->submitted_at?->toIso8601String(),
            ], $cards),
        ];
    }

    /**
     * A reading of the AI, criterion by criterion by its text, with the quote it found.
     *
     * @return array<string, mixed>
     */
    private function assessment(AiAssessment $assessment, string $vacancyId): array
    {
        $criteria = JobCriterion::query()->where('vacancy_id', $vacancyId)->pluck('text', 'id');

        return [
            'modelo' => $assessment->model, 'fecha' => $assessment->created_at->toIso8601String(),
            'criterios_cumplidos' => $assessment->met_count, 'criterios' => $assessment->criteria_count,
            'veredictos' => array_map(fn (array $verdict): array => [
                'criterio' => self::text($criteria->get(self::text($verdict['criterion_id'] ?? null))), 'veredicto' => $verdict['verdict'] ?? null, 'cita' => $verdict['quote'] ?? null,
            ], $assessment->verdicts),
        ];
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
