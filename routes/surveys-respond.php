<?php

declare(strict_types=1);

// Required from routes/web.php, outside the company group: what the person answers of a survey (personal link, open link
// and tablet).

use Illuminate\Support\Facades\Route;

// Task 10 replaces this with the page that answers: until then the link of an invitation email has a name to be built from.
Route::get('s/r/{token}', fn () => abort(404))->name('surveys.respond.show');
