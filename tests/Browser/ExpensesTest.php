<?php

declare(strict_types=1);

it('opens the Gastos panel on its empty state', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();

    visitPage('expenses/index', "{$url}/expenses", $dark, $mobile)
        ->assertSee('Gastos')
        ->assertSee('Aún no hay solicitudes')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with([
    'light' => [false, false],
    'dark' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
]);
