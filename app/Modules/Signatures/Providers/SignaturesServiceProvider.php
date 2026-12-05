<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Providers;

use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Contracts\SignatureRecords;
use App\Modules\Signatures\Support\EloquentSignatureRecords;
use App\Modules\Signatures\Support\Signing;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** Firmas: the insert-only acta of each signed document and its canonical manifest (README.md). */
final class SignaturesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(DocumentSignatures::class, Signing::class);
        $this->app->bind(SignatureRecords::class, EloquentSignatureRecords::class);
    }

    public function boot(): void
    {
        // The public page of an acta: 30 a minute per address, so its codes cannot be tried in bulk.
        RateLimiter::for('signatures-verify', fn (Request $request): Limit => Limit::perMinute(30)->by('signatures-verify:'.$request->ip()));
    }
}
