<?php

declare(strict_types=1);

use App\Modules\Signatures\Http\Controllers\PanelSignController;
use App\Modules\Signatures\Support\SignPages;
use Illuminate\Support\Facades\Route;

// Required from routes/company.php, inside the company group: signing in the panel with the account's key, and its actas.
// No permission of its own (RoutePermissions::EXEMPT): the module of each document says who signs it, and who prints an acta
// of someone else (SignableSource::ability). Whoever works as the owner never signs (ForbidWhileImpersonating).
/** @var string $notReserved */
$document = ['kind' => SignPages::KIND, 'reference' => SignPages::REFERENCE];
Route::get('admin/{tenant:slug}/actas/{acta}/print', [PanelSignController::class, 'print'])->where('tenant', $notReserved)->whereUuid('acta')->name('tenant.signatures.print');
Route::get('admin/{tenant:slug}/sign/{kind}/{reference}', [PanelSignController::class, 'show'])->where('tenant', $notReserved)->where($document)->name('tenant.signatures.show');
Route::post('admin/{tenant:slug}/sign/{kind}/{reference}/options', [PanelSignController::class, 'options'])->where('tenant', $notReserved)->where($document)->name('tenant.signatures.options');
Route::post('admin/{tenant:slug}/sign/{kind}/{reference}', [PanelSignController::class, 'store'])->where('tenant', $notReserved)->where($document)->name('tenant.signatures.store');
