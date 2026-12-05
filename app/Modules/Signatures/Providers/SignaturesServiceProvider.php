<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Providers;

use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Contracts\SignatureRecords;
use App\Modules\Signatures\Support\EloquentSignatureRecords;
use App\Modules\Signatures\Support\Signing;
use Illuminate\Support\ServiceProvider;

/** Firmas: the insert-only acta of each signed document and its canonical manifest (README.md). */
final class SignaturesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(DocumentSignatures::class, Signing::class);
        $this->app->bind(SignatureRecords::class, EloquentSignatureRecords::class);
    }
}
