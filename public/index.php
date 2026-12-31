<?php

declare(strict_types=1);

use Illuminate\Http\Request;

if (getenv('LEDGER_MAINTENANCE') === 'true') {
    http_response_code(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/health' ? 200 : 503);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode(['service' => 'SlotLedger', 'ready' => false, 'message' => 'Registration is currently offline.']);
    exit;
}

require __DIR__.'/../vendor/autoload.php';
(require __DIR__.'/../bootstrap/app.php')->handleRequest(Request::capture());
