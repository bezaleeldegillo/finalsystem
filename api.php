<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

header('Content-Type: application/json; charset=UTF-8');

function ms_json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

$pdo = ms_db();
ms_dispatch_notifications($pdo);

$user = ms_current_user($pdo);
if ($user === null) {
    ms_json_response(['error' => 'Unauthorized'], 401);
}

$action = $_GET['action'] ?? 'summary';

if ($action === 'slots') {
    $serviceId = (int) ($_GET['service_id'] ?? 0);
    $date = trim((string) ($_GET['date'] ?? ''));
    $staffId = (int) ($_GET['staff_id'] ?? 0);

    if ($serviceId <= 0) {
        ms_json_response(['error' => 'Missing service_id'], 422);
    }

    if ($date === '') {
        $date = ms_now()->modify('+1 day')->format('Y-m-d');
    }

    $service = ms_service_by_id($pdo, $serviceId);
    if (!$service) {
        ms_json_response(['error' => 'Service not found'], 404);
    }

    $slots = ms_generate_slots($pdo, $serviceId, $date, $staffId > 0 ? $staffId : null);

    ms_json_response([
        'service' => [
            'id' => (int) $service['id'],
            'name' => $service['name'],
            'duration_minutes' => (int) $service['duration_minutes'],
            'price_cents' => (int) $service['price_cents'],
        ],
        'date' => $date,
        'staff_id' => $staffId,
        'slots' => $slots,
    ]);
}

$summary = ms_summary($pdo, $user);

ms_json_response([
    'summary' => [
        'total' => $summary['total'],
        'pending' => $summary['pending'],
        'approved' => $summary['approved'],
        'completed' => $summary['completed'],
        'today' => $summary['today'],
        'revenue_cents' => $summary['revenue_cents'],
        'queued_notifications' => $summary['queued_notifications'],
        'next_appointment' => $summary['next_appointment'],
    ],
]);
