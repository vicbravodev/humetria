<?php

declare(strict_types=1);

use Symfony\Component\Yaml\Yaml;

/*
 * promote.yml, pinned: every night it moves production to the version staging runs, without building, and puts the previous
 * one back when production does not answer. None of it runs here (no Docker, no Dokploy, no GitHub): these tests fail the day
 * someone loosens what docs/superpowers/specs/2026-12-01-staging-design.md (section 4.4) says.
 */

/** @return array<string, mixed> */
function promoteWorkflow(): array
{
    $parsed = Yaml::parseFile(dirname(__DIR__, 2).'/.github/workflows/promote.yml');

    return is_array($parsed) ? $parsed : [];
}

/** @return array<string, mixed> */
function promoteStep(string $name): array
{
    $steps = promoteWorkflow()['jobs']['production']['steps'] ?? [];
    $step = collect(is_array($steps) ? $steps : [])->firstWhere('name', $name);

    return is_array($step) ? $step : [];
}

/** The names of the steps, in order. @return list<string> */
function promoteStepNames(): array
{
    $steps = promoteWorkflow()['jobs']['production']['steps'] ?? [];

    return array_values(array_map(fn (mixed $step): string => is_array($step) ? (string) ($step['name'] ?? $step['uses'] ?? '') : '', is_array($steps) ? $steps : []));
}

it('runs every night at 22:00 in Mexico City, and on demand with an optional commit', function (): void {
    // `on` reads as true in YAML 1.1.
    $on = promoteWorkflow()[true] ?? promoteWorkflow()['on'] ?? [];

    expect($on['schedule'] ?? null)->toBe([['cron' => '0 4 * * *']])
        ->and($on['workflow_dispatch']['inputs']['sha']['required'] ?? null)->toBeFalse();
});

it('skips the nightly run while PROMOTE_PAUSED is true, but never the one asked by hand', function (): void {
    expect(promoteWorkflow()['jobs']['production']['if'] ?? null)
        ->toBe("github.event_name == 'workflow_dispatch' || vars.PROMOTE_PAUSED != 'true'");
});

// Sharing deploy.yml's group would let a queued deploy cancel the pending nightly run without any email.
it('waits for a deploy to staging to finish instead of sharing its concurrency group', function (): void {
    $wait = promoteStep('Esperar a que termine el deploy a staging');

    expect(promoteWorkflow()['concurrency'] ?? null)->toBe(['group' => 'promote', 'cancel-in-progress' => false])
        ->and($wait['run'] ?? null)->toContain('actions/workflows/deploy.yml/runs')
        ->toContain('select(.status != "completed")')
        ->toContain('exit 1')
        ->and(promoteWorkflow()['permissions']['actions'] ?? null)->toBe('read')
        ->and(array_search('Esperar a que termine el deploy a staging', promoteStepNames(), true))
        ->toBeLessThan(array_search('Qué corre en cada sitio', promoteStepNames(), true));
});

it('promotes only commits that are already on main', function (): void {
    expect((string) (promoteStep('Qué corre en cada sitio')['run'] ?? ''))
        ->toContain('compare/$target...main')
        ->toContain('[ "$status" != identical ] && [ "$status" != ahead ]');
});

it('does not try again at night a commit that was rolled back, but lets a person do it by hand', function (): void {
    $versions = promoteStep('Qué corre en cada sitio');

    expect((string) ($versions['run'] ?? ''))->toContain('digest "$IMAGE:rejected"')
        ->toContain('[ "$NIGHTLY" = true ]')
        ->toContain('changed=false')
        ->and($versions['env']['NIGHTLY'] ?? null)->toBe("\${{ github.event_name == 'schedule' }}");
});

it('reads the commit each site runs and refuses to promote without one to go back to', function (): void {
    $run = (string) (promoteStep('Qué corre en cada sitio')['run'] ?? '');

    expect($run)->toContain('meta name="app-revision"')
        ->toContain('"$STAGING_URL"')
        ->toContain('"$PRODUCTION_URL"')
        ->toContain('target=${REQUESTED:-$staging}')
        ->toContain('^[0-9a-f]{40}$')
        ->toContain('if [ -z "$production" ]')
        ->and(promoteStep('Qué corre en cada sitio')['env']['REQUESTED'] ?? null)->toBe('${{ inputs.sha }}');
});

it('does nothing when production already runs that commit', function (): void {
    foreach (['Promover', 'Revisar staging antes de promover'] as $name) {
        expect((string) (promoteStep($name)['if'] ?? ''))->toContain("steps.versions.outputs.changed == 'true'");
    }
});

it('checks staging before promoting what staging runs', function (): void {
    $check = promoteStep('Revisar staging antes de promover');

    expect($check['run'] ?? null)->toBe('node target/scripts/synthetic/check-landing.mjs --url "$STAGING_URL" --staging --expect-revision ${{ steps.versions.outputs.target }}')
        ->and($check['if'] ?? null)->toContain("steps.versions.outputs.from_staging == 'true'")
        ->and(array_search('Revisar staging antes de promover', promoteStepNames(), true))
        ->toBeLessThan(array_search('Promover', promoteStepNames(), true));
});

it('moves the production tag of both images to the tested commit, without building, then redeploys', function (): void {
    $promote = promoteStep('Promover');

    expect(file_get_contents(dirname(__DIR__, 2).'/.github/workflows/promote.yml'))->not->toContain('build-push-action')
        ->and($promote['run'] ?? null)->toContain('docker buildx imagetools create -t "$IMAGE:production" "$IMAGE:sha-$TARGET"')
        ->toContain('docker buildx imagetools create -t "$IMAGE-ssr:production" "$IMAGE-ssr:sha-$TARGET"')
        ->toContain('scripts/deploy/redeploy.sh "$DOKPLOY_WEBHOOK_URL" "$TARGET" production')
        ->and($promote['env']['DOKPLOY_WEBHOOK_URL'] ?? null)->toBe('${{ secrets.DOKPLOY_WEBHOOK_URL }}')
        // A failed promotion (a migration that keeps web down, half a retag) must still reach the rollback.
        ->and($promote['id'] ?? null)->toBe('promote')
        ->and($promote['continue-on-error'] ?? null)->toBeTrue();
});

it('checks production from outside against the promoted commit, without stopping the job when it fails', function (): void {
    $check = promoteStep('Comprobar producción');

    expect($check['run'] ?? null)->toBe('node target/scripts/synthetic/check-landing.mjs --url "$PRODUCTION_URL" --expect-revision ${{ steps.versions.outputs.target }} --wait 600')
        ->and($check['continue-on-error'] ?? null)->toBeTrue()
        ->and($check['if'] ?? null)->toBe("steps.promote.outcome == 'success'")
        ->and($check['id'] ?? null)->toBe('check');
});

it('puts the previous commit back when the promotion or production fails, marks the rejected one, checks and ends red', function (): void {
    $rollback = promoteStep('Regresar a la versión anterior');

    expect($rollback['if'] ?? null)->toBe("always() && steps.versions.outputs.changed == 'true' && steps.versions.outputs.previous != '' && (steps.promote.outcome == 'failure' || steps.check.outcome == 'failure')")
        ->and($rollback['run'] ?? null)->toContain('docker buildx imagetools create -t "$IMAGE:rejected" "$IMAGE:sha-$TARGET"')
        ->toContain('HUMETRIA_TAG')
        ->and($rollback['env']['PREVIOUS'] ?? null)->toBe('${{ steps.versions.outputs.previous }}')
        ->and($rollback['run'] ?? null)->toContain('docker buildx imagetools create -t "$IMAGE:production" "$IMAGE:sha-$PREVIOUS"')
        ->toContain('docker buildx imagetools create -t "$IMAGE-ssr:production" "$IMAGE-ssr:sha-$PREVIOUS"')
        ->toContain('scripts/deploy/redeploy.sh "$DOKPLOY_WEBHOOK_URL" "$PREVIOUS" production')
        ->toContain('node previous/scripts/synthetic/check-landing.mjs --url "$PRODUCTION_URL" --expect-revision "$PREVIOUS" --wait 600')
        ->toEndWith("exit 1\n");
});

// Break glass: production is down (or stopped for a restore) and someone sets a known good commit by hand.
it('promotes a commit given by hand even when production does not answer, and still ends red if it fails', function (): void {
    $run = (string) (promoteStep('Qué corre en cada sitio')['run'] ?? '');
    $fail = promoteStep('Fallar sin versión anterior');

    expect($run)->toContain('if [ -z "$production" ] && [ -z "$REQUESTED" ]')
        ->and(promoteStep('Regresar a la versión anterior')['if'] ?? null)->toContain("steps.versions.outputs.previous != ''")
        ->and($fail['if'] ?? null)->toBe("always() && steps.versions.outputs.changed == 'true' && steps.versions.outputs.previous == '' && (steps.promote.outcome == 'failure' || steps.check.outcome == 'failure')")
        ->and($fail['run'] ?? null)->toEndWith("exit 1\n");
});

// Each version is judged by its own expected list: a rollback checked with the new list could never pass.
it('checks each version with its own files', function (string $name, string $output, string $path, string $if): void {
    $checkout = promoteStep($name);

    expect($checkout['uses'] ?? null)->toStartWith('actions/checkout@')
        ->and($checkout['if'] ?? null)->toBe($if)
        ->and($checkout['with']['ref'] ?? null)->toBe("\${{ steps.versions.outputs.{$output} }}")
        ->and($checkout['with']['path'] ?? null)->toBe($path)
        ->and($checkout['with']['persist-credentials'] ?? null)->toBeFalse()
        ->and((string) ($checkout['with']['sparse-checkout'] ?? ''))->toContain('scripts/ssr')
        ->toContain('scripts/synthetic')
        ->toContain('tests/Ssr/fixtures')
        // Both before anything moves: a checkout that fails leaves production untouched.
        ->and(array_search($name, promoteStepNames(), true))->toBeGreaterThan(array_search('Qué corre en cada sitio', promoteStepNames(), true))
        ->toBeLessThan(array_search('Revisar staging antes de promover', promoteStepNames(), true))
        ->toBeLessThan(array_search('Promover', promoteStepNames(), true));
})->with([
    'the one to promote' => ['Archivos de la versión a promover', 'target', 'target', "steps.versions.outputs.changed == 'true'"],
    'the one to go back to' => ['Archivos de la versión anterior', 'previous', 'previous', "steps.versions.outputs.changed == 'true' && steps.versions.outputs.previous != ''"],
]);
