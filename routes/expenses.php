<?php

declare(strict_types=1);

// Required from routes/company.php, inside the company group: these routes live under /admin/{tenant}/expenses.
// Every name starts with tenant.expenses.

use App\Modules\Expenses\Http\Controllers\ExpensesController;
use Illuminate\Support\Facades\Route;

/** @var string $notReserved */
// RH's overview of advances and reimbursements.
Route::get('admin/{tenant:slug}/expenses', [ExpensesController::class, 'index'])->where('tenant', $notReserved)->name('tenant.expenses.index');
