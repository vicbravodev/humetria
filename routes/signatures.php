<?php

declare(strict_types=1);

use App\Modules\Signatures\Http\Controllers\PanelSignController;
use Illuminate\Support\Facades\Route;

// Required from routes/company.php, inside the company group: signing in the panel with the account's key, and its actas.
// No permission of its own (RoutePermissions::EXEMPT): the module of each document says who signs it, and who prints an acta
// of someone else (SignableSource::ability). Whoever works as the owner never signs (ForbidWhileImpersonating).
/** @var string $notReserved */
Route::get('admin/{tenant:slug}/actas/{acta}/print', [PanelSignController::class, 'print'])->where('tenant', $notReserved)->whereUuid('acta')->name('tenant.signatures.print');
