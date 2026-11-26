<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Controllers;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/** RH's overview of Gastos. */
final class ExpensesController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('expenses/index');
    }
}
