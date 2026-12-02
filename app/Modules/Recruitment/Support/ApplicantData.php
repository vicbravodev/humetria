<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use Illuminate\Http\UploadedFile;

/**
 * What a person sends from the public form, and nothing else: never their age, sex, marital status, photo or health.
 * Answers come by question id: 'yes' or 'no', one of the options, or a text; the CV and a file a question asks come apart.
 */
final readonly class ApplicantData
{
    /**
     * @param  array<string, string>  $answers
     * @param  array<string, UploadedFile>  $attachments  by question id
     */
    public function __construct(
        public string $name,
        public string $email,
        public ?string $mobile,
        public ?string $sourceId,
        public array $answers,
        public array $attachments,
        public bool $talentPool,
        public bool $opposesAi,
        /** The box of WhatsApp, which counts only with a mobile. */
        public bool $whatsApp,
        public UploadedFile $cv,
    ) {}
}
