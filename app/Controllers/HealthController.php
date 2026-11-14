<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Database;

final class HealthController
{
    /**
     * GET /api/health, says whether BizFlow and its database are working.
     * It is public (for uptime checks), so it gives no software versions or
     * error details: a database error is written to the server's error log.
     */
    public function index(): void
    {
        $db = Database::healthy();
        if (!$db['ok'] && isset($db['error'])) {
            error_log('BizFlow health check: database unavailable: ' . $db['error']);
        }

        json([
            'status'   => $db['ok'] ? 'ok' : 'degraded',
            'database' => $db['ok'] ? 'ok' : 'unavailable',
        ], $db['ok'] ? 200 : 503);
    }
}
