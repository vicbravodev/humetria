<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;

/**
 * The files by which iOS (universal links) and Android (App Links) let the installed app open the invitation's links
 * (`access/{token}` and `me/{slug}/link/{token}`) instead of the browser. Each says nothing (404) while its app's ids are not
 * configured (config/worker_access.php, `app`): then the links open the web, as always.
 */
final readonly class AppLinksController
{
    /** The addresses the app opens: the two forms of the invitation's link, nothing else of the site. */
    private const array PATHS = ['/access/*', '/me/*/link/*'];

    public function apple(): JsonResponse
    {
        $ids = config()->array('worker_access.app.ios_app_ids');
        abort_if($ids === [], 404);

        return response()->json(['applinks' => ['details' => [[
            'appIDs' => $ids,
            'components' => array_map(fn (string $path): array => ['/' => $path], self::PATHS),
        ]]]]);
    }

    public function android(): JsonResponse
    {
        $fingerprints = config()->array('worker_access.app.android_cert_sha256');
        abort_if($fingerprints === [], 404);

        return response()->json([[
            'relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => ['namespace' => 'android_app', 'package_name' => config()->string('worker_access.app.android_package'), 'sha256_cert_fingerprints' => $fingerprints],
        ]]);
    }
}
