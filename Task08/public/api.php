<?php
declare(strict_types=1);
require __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');
$pdo = get_pdo();
$action = $_GET['action'] ?? '';

try {
    if ($action === 'masters') {
        $serviceId = filter_input(INPUT_GET, 'service_id', FILTER_VALIDATE_INT);
        if (!$serviceId) {
            echo json_encode(['ok' => false, 'error' => 'Не указана услуга'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $stmt = $pdo->prepare("
            SELECT e.id,
                   e.last_name || ' ' || e.first_name || COALESCE(' ' || e.middle_name, '') AS fio
            FROM employees e
            JOIN master_services ms ON ms.master_id = e.id
            WHERE e.position = 'master'
              AND e.dismissal_date IS NULL
              AND ms.service_id = :service_id
            ORDER BY e.last_name COLLATE NOCASE, e.first_name COLLATE NOCASE, e.id
        ");
        $stmt->execute([':service_id' => $serviceId]);
        echo json_encode(['ok' => true, 'masters' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'slots') {
        $masterId = filter_input(INPUT_GET, 'master_id', FILTER_VALIDATE_INT);
        $serviceId = filter_input(INPUT_GET, 'service_id', FILTER_VALIDATE_INT);
        $date = $_GET['date'] ?? '';
        if (!$masterId || !$serviceId || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$date)) {
            echo json_encode(['ok' => false, 'error' => 'Некорректные параметры'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $svcStmt = $pdo->prepare("SELECT id, duration_min FROM services WHERE id = :id AND is_active = 1");
        $svcStmt->execute([':id' => $serviceId]);
        $service = $svcStmt->fetch();
        if (!$service) {
            echo json_encode(['ok' => false, 'error' => 'Услуга не найдена'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $duration = (int)$service['duration_min'];

        $mStmt = $pdo->prepare("
            SELECT e.id FROM employees e
            JOIN master_services ms ON ms.master_id = e.id
            WHERE e.id = :mid
              AND e.position = 'master'
              AND e.dismissal_date IS NULL
              AND ms.service_id = :sid
        ");
        $mStmt->execute([':mid' => $masterId, ':sid' => $serviceId]);
        if (!$mStmt->fetch()) {
            echo json_encode(['ok' => false, 'error' => 'Мастер не оказывает услугу или уволен'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $shStmt = $pdo->prepare("SELECT start_time, end_time FROM master_shifts WHERE master_id = :mid AND work_date = :d ORDER BY start_time");
        $shStmt->execute([':mid' => $masterId, ':d' => $date]);
        $shifts = $shStmt->fetchAll();
        if (!$shifts) {
            echo json_encode(['ok' => true, 'slots' => [], 'message' => 'У мастера нет смены на выбранную дату'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $appStmt = $pdo->prepare("
            SELECT start_datetime, end_datetime FROM appointments
            WHERE master_id = :mid
              AND status IN ('planned', 'completed')
              AND date(start_datetime) = :d
        ");
        $appStmt->execute([':mid' => $masterId, ':d' => $date]);
        $apps = $appStmt->fetchAll();

        $toMinutes = static function (string $hhmm): int {
            [$h, $m] = array_map('intval', explode(':', $hhmm));
            return $h * 60 + $m;
        };
        $fromMinutes = static function (int $mins): string {
            return sprintf('%02d:%02d', intdiv($mins, 60), $mins % 60);
        };

        $step = 30;
        $slots = [];
        foreach ($shifts as $shift) {
            $start = $toMinutes($shift['start_time']);
            $end = $toMinutes($shift['end_time']);
            for ($t = $start; $t + $duration <= $end; $t += $step) {
                $slotStartStr = $fromMinutes($t);
                $slotEndStr = $fromMinutes($t + $duration);
                $slotStartFull = $date . ' ' . $slotStartStr . ':00';
                $slotEndFull = $date . ' ' . $slotEndStr . ':00';

                $free = true;
                foreach ($apps as $app) {
                    if ($slotStartFull < $app['end_datetime'] && $slotEndFull > $app['start_datetime']) {
                        $free = false;
                        break;
                    }
                }
                if ($free) {
                    $slots[] = $slotStartStr;
                }
            }
        }
        $slots = array_values(array_unique($slots));
        sort($slots);
        echo json_encode(['ok' => true, 'slots' => $slots], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['ok' => false, 'error' => 'Неизвестное действие'], JSON_UNESCAPED_UNICODE);
} catch (Throwable $ex) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $ex->getMessage()], JSON_UNESCAPED_UNICODE);
}
