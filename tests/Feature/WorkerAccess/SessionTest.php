<?php

declare(strict_types=1);

use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Contracts\WorkerSession;
use App\Modules\WorkerAccess\Contracts\WorkerSignIn;
use App\Modules\WorkerAccess\Data\SignedBy;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use App\Modules\WorkerAccess\Enums\EntryVia;
use App\Modules\WorkerAccess\Events\WorkerAccessRevoked;
use App\Modules\WorkerAccess\Models\WorkerAccessState;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Models\WorkerDeviceKey;
use App\Modules\WorkerAccess\Support\KeySignIn;
use App\Modules\WorkerAccess\Support\KnownPerson;
use App\Modules\WorkerAccess\Support\RequestWorkerSession;
use App\Modules\WorkerAccess\Support\WorkerSessionStore;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;

mutates(WorkerSessionStore::class, RequestWorkerSession::class, KeySignIn::class, KnownPerson::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-16 15:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Autopartes Demo']);
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana López']);
    $this->store = resolve(WorkerSessionStore::class);
});

it('opens a session for a person of the company, which the contract and the guard name', function (): void {
    $this->store->start($this->ana->id, EntryVia::IssuedLink);

    expect(resolve(WorkerSession::class)->current())->toEqual(new WorkerIdentity($this->tenant->id, $this->ana->id, 'Autopartes Demo', 'Ana López'))
        ->and(Auth::guard('worker')->id())->toBe($this->ana->id)
        ->and($this->store->open()?->via)->toBe(EntryVia::IssuedLink);
});

it('has no session for a visitor', function (): void {
    expect(resolve(WorkerSession::class)->current())->toBeNull()
        ->and(Auth::guard('worker')->check())->toBeFalse();
});

it('keeps the key it entered with and counts the signature as a recent proof', function (): void {
    $this->store->start($this->ana->id, EntryVia::Key, 'key-1');

    $session = $this->store->open();

    expect($session?->credentialId)->toBe('key-1')
        ->and($session?->proofAt?->toIso8601String())->toBe('2026-11-16T15:00:00+00:00');
});

it('gives no proof to a session opened with a link', function (): void {
    $this->store->start($this->ana->id, EntryVia::RequestedLink);

    expect($this->store->open()?->proofAt)->toBeNull()->and($this->store->open()?->credentialId)->toBeNull();
});

it('keeps a session used exactly 30 minutes ago, and every request moves that on', function (): void {
    $this->store->start($this->ana->id, EntryVia::Key, 'key-1');

    $this->travel(30)->minutes();
    expect($this->store->current())->not->toBeNull();

    $this->travel(30)->minutes();
    expect($this->store->current())->not->toBeNull();
});

it('ends a session a second past 30 minutes without use, and forgets it', function (): void {
    $this->store->start($this->ana->id, EntryVia::Key, 'key-1');

    $this->travel(30 * 60 + 1)->seconds();

    expect($this->store->current())->toBeNull()
        ->and(session()->has('worker'))->toBeFalse();
});

it('ends a session 8 hours after it opened, however much it is used', function (): void {
    $this->store->start($this->ana->id, EntryVia::Key, 'key-1');

    foreach (range(1, 16) as $ignored) {
        $this->travel(30)->minutes();
        expect($this->store->current())->not->toBeNull();
    }

    $this->travel(1)->seconds();
    expect($this->store->current())->toBeNull();
});

it('does not take a session of company A in company B', function (): void {
    $this->store->start($this->ana->id, EntryVia::Key, 'key-1');

    workIn(Tenant::factory()->create());

    expect($this->store->current())->toBeNull()->and(session()->has('worker'))->toBeFalse();
});

it('ends every session opened before the person\'s valid_after', function (): void {
    $this->store->start($this->ana->id, EntryVia::Key, 'key-1');
    $this->travel(1)->minutes();

    WorkerAccessState::moveValidAfter($this->tenant->id, $this->ana->id);

    expect($this->store->current())->toBeNull();
});

it('keeps a session opened after valid_after moved', function (): void {
    WorkerAccessState::moveValidAfter($this->tenant->id, $this->ana->id);
    $this->travel(1)->seconds();

    $this->store->start($this->ana->id, EntryVia::IssuedLink);

    expect($this->store->current())->not->toBeNull();
});

it('ends a session by key once that key is revoked, as the name it leaves does, even when the person has another', function (): void {
    $key = WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $this->store->start($this->ana->id, EntryVia::Key, $key->id);
    expect($this->store->current())->not->toBeNull();

    $key->update(['revoked_at' => now(), 'revoked_reason' => 'revoked_by_hr']);

    expect($this->store->current())->toBeNull();
});

it('keeps a session by key while its key is in use, though another of the person\'s keys was revoked', function (): void {
    $key = WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'revoked_at' => now(), 'revoked_reason' => 'revoked_by_hr']);
    $this->store->start($this->ana->id, EntryVia::Key, $key->id);

    expect($this->store->current())->not->toBeNull();
});

it('keeps a session opened with a link, whatever happens to the person\'s keys', function (EntryVia $via): void {
    $revoked = WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'revoked_at' => now(), 'revoked_reason' => 'revoked_by_hr']);
    $this->store->start($this->ana->id, $via, $revoked->id);

    expect($this->store->current())->not->toBeNull();
})->with([EntryVia::IssuedLink, EntryVia::RequestedLink]);

it('ends the session of a person who left the company', function (): void {
    $this->store->start($this->ana->id, EntryVia::Key, 'key-1');

    Employee::query()->whereKey($this->ana->id)->update(['deactivated_at' => now()]);

    expect($this->store->current())->toBeNull();
});

it('ends the session of a person of a company that was blocked', function (): void {
    $this->store->start($this->ana->id, EntryVia::Key, 'key-1');

    $this->tenant->update(suspension());
    workIn($this->tenant->refresh());

    expect($this->store->current())->toBeNull();
});

it('changes the session id when a person enters and when they leave', function (): void {
    $before = session()->getId();

    $this->store->start($this->ana->id, EntryVia::Key, 'key-1');
    $entered = session()->getId();
    $this->store->end();

    expect($entered)->not->toBe($before)->and(session()->getId())->not->toBe($entered);
});

it('leaves only the person\'s entry: the rest of the session stays', function (): void {
    session()->put('login_web_x', 7);
    $this->store->start($this->ana->id, EntryVia::Key, 'key-1');

    $this->store->end();

    expect(session()->get('login_web_x'))->toBe(7)->and($this->store->current())->toBeNull();
});

it('does not revoke the device key when the person leaves: «Salir» only forgets the session', function (): void {
    $phoneKey = WorkerDeviceKey::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $this->store->start($this->ana->id, EntryVia::Key, 'key-1');

    $this->post(route('worker.leave', $this->tenant->slug))->assertRedirect();

    expect($phoneKey->refresh()->revoked_at)->toBeNull()->and($this->store->current())->toBeNull();
});

it('dispatches no event of WorkerAccess when the person leaves', function (): void {
    Event::fake([WorkerAccessRevoked::class]);
    $this->store->start($this->ana->id, EntryVia::Key, 'key-1');

    $this->post(route('worker.leave', $this->tenant->slug))->assertRedirect();

    Event::assertNotDispatched(WorkerAccessRevoked::class);
});

it('keeps nothing of the person under the old session id once they leave', function (): void {
    $this->store->start($this->ana->id, EntryVia::Key, 'key-1');
    session()->save();
    $old = session()->getId();

    $this->store->end();
    session()->save();

    expect(session()->getHandler()->read($old))->toBe('');
});

describe('a signature opens the session (WorkerSignIn)', function (): void {
    beforeEach(function (): void {
        $this->tenant->update(['slug' => 'autopartes']);
        workIn($this->tenant->refresh());
        $this->key = WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
        $this->signIn = resolve(WorkerSignIn::class);
    });

    it('opens a session by key for whoever signed, with a new id and a recent proof, and logs it', function (): void {
        Log::spy();
        $before = session()->getId();

        $this->signIn->open(new SignedBy($this->key->id, $this->ana->id));

        $session = $this->store->open();
        expect($session?->identity->employeeId)->toBe($this->ana->id)
            ->and($session?->via)->toBe(EntryVia::Key)
            ->and($session?->credentialId)->toBe($this->key->id)
            ->and($session?->provedRecently())->toBeTrue()
            ->and(session()->getId())->not->toBe($before)
            ->and($this->signIn->withKey()?->employeeId)->toBe($this->ana->id);
        Log::shouldHaveReceived('info')->with('worker_access.entered', ['employee_id' => $this->ana->id, 'via' => 'key', 'key_id' => $this->key->id]);
    });

    it('turns a session opened with a link into one by key', function (string $via): void {
        $this->store->start($this->ana->id, EntryVia::from($via));
        expect($this->signIn->withKey())->toBeNull();
        $before = session()->getId();

        $this->signIn->open(new SignedBy($this->key->id, $this->ana->id));

        expect($this->signIn->withKey()?->employeeId)->toBe($this->ana->id)
            ->and($this->store->open()?->credentialId)->toBe($this->key->id)
            ->and(session()->getId())->not->toBe($before);
    })->with(['issued_link', 'requested_link']);

    it('only renews the proof of the same person\'s session by key, without a new id', function (): void {
        $this->store->start($this->ana->id, EntryVia::Key, $this->key->id);
        $before = session()->getId();
        $this->travel(10)->minutes();
        Log::spy();

        $this->signIn->open(new SignedBy($this->key->id, $this->ana->id));

        expect(session()->getId())->toBe($before)
            ->and($this->store->open()?->proofAt?->toIso8601String())->toBe('2026-11-16T15:10:00+00:00');
        Log::shouldNotHaveReceived('info');
    });

    it('replaces the session of another person in the same browser', function (): void {
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Bob Ruiz']);
        $this->store->start($bob->id, EntryVia::Key, 'bob-key');
        session()->save();
        $old = session()->getId();

        $this->signIn->open(new SignedBy($this->key->id, $this->ana->id));
        session()->save();

        expect($this->signIn->withKey()?->employeeId)->toBe($this->ana->id)
            ->and(session()->getHandler()->read($old))->toBe('');
    });

    it('starts again a session by key that no longer holds', function (): void {
        $this->store->start($this->ana->id, EntryVia::Key, $this->key->id);
        $this->travel(31)->minutes();

        $this->signIn->open(new SignedBy($this->key->id, $this->ana->id));

        expect($this->signIn->withKey()?->employeeId)->toBe($this->ana->id);
    });

    it('names nobody by key without a session', function (): void {
        expect($this->signIn->withKey())->toBeNull();
    });

    it('closes the session and forgets the name, logging who left', function (): void {
        $this->signIn->open(new SignedBy($this->key->id, $this->ana->id));
        Log::spy();

        $this->signIn->close();

        expect($this->store->open())->toBeNull()
            ->and(Cookie::queued(KnownPerson::COOKIE, null, '/me/autopartes')?->getExpiresTime())->toBeLessThan(now()->getTimestamp());
        Log::shouldHaveReceived('info')->with('worker_access.left', ['employee_id' => $this->ana->id]);
    });

    it('logs nobody leaving when nobody was in', function (): void {
        Log::spy();

        $this->signIn->close();

        Log::shouldNotHaveReceived('info');
    });
});

/** The cookie a session by key left, as the browser sends it back (already decrypted by the middleware). */
function sendBackKnown(): void
{
    $cookie = Cookie::queued(KnownPerson::COOKIE, null, '/me/autopartes') ?? throw new LogicException('No cookie queued.');
    request()->cookies->set(KnownPerson::COOKIE, $cookie->getValue());
}

describe('the phone remembers the name for 30 days (KnownPerson)', function (): void {
    beforeEach(function (): void {
        $this->tenant->update(['slug' => 'autopartes']);
        workIn($this->tenant->refresh());
        $this->key = WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
        $this->signIn = resolve(WorkerSignIn::class);
    });

    it('leaves an encrypted cookie of 30 days on the company\'s path when a session opens by key', function (): void {
        $this->store->start($this->ana->id, EntryVia::Key, $this->key->id);

        $cookie = Cookie::queued(KnownPerson::COOKIE, null, '/me/autopartes');
        expect($cookie)->not->toBeNull()
            ->and($cookie?->getPath())->toBe('/me/autopartes')
            ->and($cookie?->isHttpOnly())->toBeTrue()
            ->and($cookie?->getExpiresTime())->toBe(CarbonImmutable::now()->addDays(30)->getTimestamp())
            ->and((new EncryptCookies(app('encrypter')))->isDisabled(KnownPerson::COOKIE))->toBeFalse();
    });

    it('leaves no cookie when a session opens with a link', function (string $via): void {
        $this->store->start($this->ana->id, EntryVia::from($via));

        expect(Cookie::queued(KnownPerson::COOKIE, null, '/me/autopartes'))->toBeNull();
    })->with(['issued_link', 'requested_link']);

    it('remembers the person with only the cookie, after the session is gone', function (): void {
        $this->store->start($this->ana->id, EntryVia::Key, $this->key->id);
        sendBackKnown();
        $this->store->end();
        $this->travel(29)->days();

        expect($this->signIn->remembered())->toBe($this->ana->id);
    });

    it('stops remembering after 30 days, whatever the browser keeps', function (): void {
        $this->store->start($this->ana->id, EntryVia::Key, $this->key->id);
        sendBackKnown();
        $this->travel(30)->days();

        expect($this->signIn->remembered())->toBeNull();
    });

    it('remembers nobody without a cookie or with one that is not ours', function (?string $value): void {
        if ($value !== null) {
            request()->cookies->set(KnownPerson::COOKIE, $value);
        }

        expect($this->signIn->remembered())->toBeNull();
    })->with([null, 'garbage', '{"employeeId":1}', '[]']);

    it('does not greet with the cookie of another company', function (): void {
        $this->store->start($this->ana->id, EntryVia::Key, $this->key->id);
        sendBackKnown();

        workIn(Tenant::factory()->create());

        expect($this->signIn->remembered())->toBeNull();
    });

    it('does not greet in a company that was blocked', function (): void {
        $this->store->start($this->ana->id, EntryVia::Key, $this->key->id);
        sendBackKnown();

        $this->tenant->update(suspension());
        workIn($this->tenant->refresh());

        expect($this->signIn->remembered())->toBeNull();
    });

    it('does not greet a person who left', function (): void {
        $this->store->start($this->ana->id, EntryVia::Key, $this->key->id);
        sendBackKnown();

        Employee::query()->whereKey($this->ana->id)->update(['deactivated_at' => now()]);

        expect($this->signIn->remembered())->toBeNull();
    });

    it('does not greet with a revoked key, even when the person has another', function (): void {
        WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
        $this->store->start($this->ana->id, EntryVia::Key, $this->key->id);
        sendBackKnown();

        $this->key->update(['revoked_at' => now(), 'revoked_reason' => 'revoked_by_hr']);

        expect($this->signIn->remembered())->toBeNull();
    });

    it('does not greet with a key of somebody else', function (): void {
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
        $bobKey = WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $bob->id]);
        $this->store->start($this->ana->id, EntryVia::Key, $bobKey->id);
        sendBackKnown();

        expect($this->signIn->remembered())->toBeNull();
    });

    it('does not greet with a cookie issued before valid_after, and does with one issued after', function (): void {
        $this->store->start($this->ana->id, EntryVia::Key, $this->key->id);
        sendBackKnown();
        $this->travel(1)->minutes();

        WorkerAccessState::moveValidAfter($this->tenant->id, $this->ana->id);
        expect($this->signIn->remembered())->toBeNull();

        $this->travel(1)->seconds();
        $this->store->start($this->ana->id, EntryVia::Key, $this->key->id);
        sendBackKnown();
        expect($this->signIn->remembered())->toBe($this->ana->id);
    });

    it('forgets the name when the person leaves («Salir»), on the company\'s path', function (): void {
        $this->store->start($this->ana->id, EntryVia::Key, $this->key->id);

        $response = $this->post(route('worker.leave', 'autopartes'))->assertRedirect()->assertCookieExpired(KnownPerson::COOKIE);

        expect($response->getCookie(KnownPerson::COOKIE, false)?->getPath())->toBe('/me/autopartes');
    });
});

describe('the key of the browser history (Inertia)', function (): void {
    it('is forgotten when a person enters, whoever was in before, and when they leave', function (): void {
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);

        $this->store->start($this->ana->id, EntryVia::Key, 'key-1');
        expect(session()->pull(Inertia\Support\SessionKey::CLEAR_HISTORY))->toBeTrue();
        $this->store->start($bob->id, EntryVia::RequestedLink);
        expect(session()->pull(Inertia\Support\SessionKey::CLEAR_HISTORY))->toBeTrue();
        $this->store->end();
        expect(session()->pull(Inertia\Support\SessionKey::CLEAR_HISTORY))->toBeTrue();
    });

    it('is forgotten when the session ends by itself after 30 minutes without use', function (): void {
        $this->store->start($this->ana->id, EntryVia::Key, 'key-1');
        session()->forget(Inertia\Support\SessionKey::CLEAR_HISTORY);

        $this->travel(31)->minutes();

        expect($this->store->open())->toBeNull()
            ->and(session()->pull(Inertia\Support\SessionKey::CLEAR_HISTORY))->toBeTrue();
    });

    it('is forgotten when the session ends by itself after its 8 hours, however much it is used', function (): void {
        $this->store->start($this->ana->id, EntryVia::Key, 'key-1');
        session()->forget(Inertia\Support\SessionKey::CLEAR_HISTORY);

        foreach (range(1, 19) as $use) {
            $this->travel(25)->minutes();
            expect($this->store->open())->not->toBeNull();
        }
        $this->travel(25)->minutes();

        expect($this->store->open())->toBeNull()
            ->and(session()->pull(Inertia\Support\SessionKey::CLEAR_HISTORY))->toBeTrue();
    });

    it('reaches the next page after «Salir» and after «No soy»', function (string $route): void {
        enteredAs($this->ana->id);
        session()->forget(Inertia\Support\SessionKey::CLEAR_HISTORY);

        $this->from(route('attendance.device.punch.show', $this->tenant->slug))->post(route($route, $this->tenant->slug))->assertRedirect();

        $page = $this->get(route('attendance.device.punch.show', $this->tenant->slug))->viewData('page');
        expect(is_array($page) ? $page['clearHistory'] ?? false : false)->toBeTrue();
    })->with(['worker.leave', 'attendance.device.punch.forget']);
});
