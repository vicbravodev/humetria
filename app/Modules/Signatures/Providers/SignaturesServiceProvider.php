<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Providers;

use App\Modules\Attendance\Contracts\PairedScreens;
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

        // «Documentos por firmar» on the center's tablet: a person takes three or four requests (the badge and PIN, a document,
        // the signature). Per screen 240 a minute and per address 600, as the kiosk's badge steps; per badge typed 10 a minute,
        // read crudely (letters and numbers, upper case) and kept by its hash, on top of the lock of five wrong PINs.
        RateLimiter::for('signatures-tablet', function (Request $request): array {
            $screen = $request->cookie(PairedScreens::COOKIE);
            $badge = $request->input('badge');

            return [
                Limit::perMinute(240)->by('signatures-tablet-screen:'.hash('sha256', is_string($screen) ? $screen : '')),
                Limit::perMinute(600)->by('signatures-tablet-ip:'.$request->ip()),
                ...(is_string($badge) ? [Limit::perMinute(10)->by('signatures-tablet-badge:'.hash('sha256', strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', $badge))))] : []),
            ];
        });
    }
}
