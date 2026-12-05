<?php

declare(strict_types=1);

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests see the landing page at the root', function () {
    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('landing'));
});

test('signed-in users also see the landing page at the root', function () {
    $this->actingAs(User::factory()->create())
        ->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('landing'));
});

test('the landing page carries who operates Humetría, from the configuration', function (?string $configured, ?string $shown) {
    config(['mail.legal.name' => $configured, 'mail.legal.address' => $configured]);

    $this->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('legalName', $shown)->where('legalAddress', $shown));
})->with([
    'configured' => ['Mariana Rodriguez Hernandez', 'Mariana Rodriguez Hernandez'],
    'unset' => [null, null],
    'blank' => ['   ', null],
]);
