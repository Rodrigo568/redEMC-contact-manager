<?php

declare(strict_types=1);

namespace App\Controller;

use App\Database\Connection;
use Throwable;

final class HealthController
{
    public function show(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        try {
            $pdo = Connection::fromEnvironment();
            if ((int) $pdo->query('SELECT 1')->fetchColumn() !== 1) {
                throw new \RuntimeException('Database readiness failed');
            }
            http_response_code(200);
            echo json_encode(['status' => 'healthy', 'database' => 'connected'], JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            error_log('health.database_unavailable');
            http_response_code(503);
            echo json_encode(['status' => 'unavailable', 'database' => 'unavailable'], JSON_THROW_ON_ERROR);
        }
    }
}
