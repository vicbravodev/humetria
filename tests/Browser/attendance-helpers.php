<?php

declare(strict_types=1);

use Pest\Browser\Api\AwaitableWebpage;
use Pest\Browser\Playwright\Client;

/*
 * The time clock's browser tests share these: a phone's fingerprint reader and its position. WebAuthn needs a domain, not
 * an address (the browser refuses a relying party on 127.0.0.1), so these tests open the app on localhost. Pest Browser
 * does not expose Playwright's CDP session nor the context's geolocation once the page is open, so both are reached with
 * Playwright's own protocol messages on the page Pest drives.
 */

/** A private property of Pest Browser's objects: the page it drives and the Playwright ids behind it. */
function pestInternal(object $object, string $property): mixed
{
    return (new ReflectionProperty($object, $property))->getValue($object);
}

/** The Playwright id of the browser context of `$page`. */
function contextGuid(AwaitableWebpage $page): string
{
    $guid = pestInternal(pestInternal($page, 'page')->context(), 'guid');

    return is_string($guid) ? $guid : throw new LogicException('The page has no context.');
}

/**
 * Makes the page's origin the relying party, and gives the page a platform authenticator with a resident key and
 * user verification that always succeeds (the person touches the reader). Gives a function that wipes the reader's keys,
 * as a phone handed to another person who links their own.
 *
 * @return Closure(): void
 */
function withFingerprintReader(AwaitableWebpage $page, bool $verifies = true): Closure
{
    [$send, $authenticator] = fingerprintReader($page, $verifies);

    return function () use ($send, $authenticator): void {
        $send('WebAuthn.clearCredentials', ['authenticatorId' => $authenticator]);
    };
}

/**
 * The reader of `withFingerprintReader`: a function that sends it a message of the WebAuthn domain, and its id.
 *
 * @return array{0: Closure(string, array<string, mixed>): array<mixed>, 1: string}
 */
function fingerprintReader(AwaitableWebpage $page, bool $verifies = true): array
{
    $origin = parse_url($page->url(), PHP_URL_SCHEME).'://'.parse_url($page->url(), PHP_URL_HOST).':'.parse_url($page->url(), PHP_URL_PORT);
    config(['fortify.passkeys.relying_party_id' => 'localhost', 'fortify.passkeys.allowed_origins' => [$origin]]);

    $playwrightPage = pestInternal($page, 'page');
    $session = null;

    foreach (Client::instance()->execute(contextGuid($page), 'newCDPSession', ['page' => ['guid' => pestInternal($playwrightPage, 'guid')]]) as $message) {
        $session = $message['result']['session']['guid'] ?? $session;
    }

    // Without a session the authenticator would be missing and the test would fail for the wrong reason.
    expect($session)->toBeString()->not->toBeEmpty();
    $send = fn (string $method, array $params): array => iterator_to_array(Client::instance()->execute((string) $session, 'send', ['method' => $method, 'params' => $params]));
    $send('WebAuthn.enable', ['enableUI' => false]);
    $added = $send('WebAuthn.addVirtualAuthenticator', ['options' => [
        'protocol' => 'ctap2',
        'transport' => 'internal',
        'hasResidentKey' => true,
        'hasUserVerification' => true,
        'isUserVerified' => $verifies,
        'automaticPresenceSimulation' => true,
    ]]);
    $authenticator = null;
    foreach ($added as $message) {
        $authenticator = $message['result']['result']['authenticatorId'] ?? $authenticator;
    }
    expect($authenticator)->toBeString();

    return [$send, (string) $authenticator];
}

/**
 * A new phone, one never linked (no cookie, nothing kept by its pages), that opens `$url` with the keys of the reader of
 * another: as a key synced from that phone.
 *
 * @param  array{0: Closure(string, array<string, mixed>): array<mixed>, 1: string}  $from
 */
function newPhoneWithKeysOf(array $from, string $url): AwaitableWebpage
{
    [$send, $authenticator] = $from;
    $keys = [];
    foreach ($send('WebAuthn.getCredentials', ['authenticatorId' => $authenticator]) as $message) {
        $keys = $message['result']['result']['credentials'] ?? $keys;
    }
    expect($keys)->not->toBeEmpty();
    // The app answers the browser in this process with one session store (the array driver), which keeps what the other
    // phone's requests put in it: a new phone starts with none.
    app('session.store')->flush();

    return visitPage('attendance/punch', $url, mobile: true, reach: function (AwaitableWebpage $page) use ($keys): void {
        [$send, $authenticator] = fingerprintReader($page);
        foreach ($keys as $key) {
            $send('WebAuthn.addCredential', ['authenticatorId' => $authenticator, 'credential' => $key]);
        }
    });
}

/** The phone is at `$latitude`, `$longitude` (with `$accuracy` meters), and the person lets the page read it. */
function standingAt(AwaitableWebpage $page, float $latitude, float $longitude, float $accuracy = 10.0): void
{
    iterator_to_array(Client::instance()->execute(contextGuid($page), 'grantPermissions', ['permissions' => ['geolocation']]));
    iterator_to_array(Client::instance()->execute(contextGuid($page), 'setGeolocation', ['geolocation' => ['latitude' => $latitude, 'longitude' => $longitude, 'accuracy' => $accuracy]]));
}

/*
 * Pest Browser reads a text with a comma as a CSS selector: «Sí, soy yo» is pressed with an explicit one.
 *
 * The first press after opening a page goes by an explicit selector too: with a plain text, Pest first counts the
 * elements with that id or name, a lookup that does not wait nor retry, so a document still being replaced makes it
 * throw «Execution context was destroyed» (seen on the slower CI runners). An explicit selector goes straight to
 * Playwright's click, which waits for the button and retries across the navigation.
 */

/**
 * The person's way from RH's link to a key on this phone, until their start greets them. The agreement of the registro is
 * then accepted for them with that key, as Marcar asks before the first mark.
 */
function linkThePhone(AwaitableWebpage $page, string $employeeId): AwaitableWebpage
{
    $page->press('button:has-text("Continuar")')
        ->waitForText('cree su llave de acceso')
        ->press('button:has-text("Crear llave")')
        ->waitForText('Pendientes');
    $key = App\Modules\WorkerAccess\Models\WorkerCredential::query()->withoutGlobalScopes()->where('employee_id', $employeeId)->latest('registered_at')->firstOrFail();
    agreementAccepted($employeeId, $key->id);

    return $page;
}

/**
 * A script that names the runs of text matching `$pattern` (a JavaScript regular expression, no flags) inside the elements
 * of `$within` that the page broke across lines: «5 h 51 min extra» split after «min», «h.» alone on its line. Empty when
 * each run sits on one line. The text is read across the element's nodes, so a run cut by a tag still counts as one.
 */
function brokenRuns(string $within, string $pattern): string
{
    return str_replace(
        ['__WITHIN__', '__PATTERN__'],
        [json_encode($within, JSON_THROW_ON_ERROR), json_encode($pattern, JSON_THROW_ON_ERROR)],
        <<<'JS'
            () => [...document.querySelectorAll(__WITHIN__)].flatMap((element) => {
                const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);
                const nodes = [];
                let text = '';
                while (walker.nextNode()) {
                    nodes.push({ node: walker.currentNode, from: text.length });
                    text += walker.currentNode.textContent;
                }
                const at = (index) => {
                    const found = nodes.findLast(({ node, from }) => from <= index && index <= from + node.textContent.length);
                    return [found.node, index - found.from];
                };

                return [...text.matchAll(new RegExp(__PATTERN__, 'g'))].filter((match) => {
                    const range = document.createRange();
                    range.setStart(...at(match.index));
                    range.setEnd(...at(match.index + match[0].length));
                    const lines = new Set([...range.getClientRects()].filter((rect) => rect.width > 0).map((rect) => Math.round(rect.bottom)));
                    return lines.size > 1;
                }).map((match) => match[0]);
            }).join(' | ')
            JS,
    );
}
