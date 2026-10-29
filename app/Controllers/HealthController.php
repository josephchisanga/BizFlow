<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Database;

final class HealthController
{
    /** GET /api/health, reports app + database status as JSON. */
    public function index(): void
    {
        $db = Database::healthy();
        $status = $db['ok'] ? 200 : 503;

        json([
            'status'    => $db['ok'] ? 'ok' : 'degraded',
            'timestamp' => date('c'),
            'php'       => PHP_VERSION,
            'database'  => $db,
        ], $status);
    }
}
