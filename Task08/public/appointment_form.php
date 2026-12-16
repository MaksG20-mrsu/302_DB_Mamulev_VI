<?php
declare(strict_types=1);
require __DIR__ . '/db.php';
$pdo = get_pdo();

$errors = [];
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!check_csrf()) {
        $errors[] = 'Неверный CSRF-токен.';
    }

    $clientId = filter_var($_POST['client_id'] ?? null, FILTER_VALIDATE_INT);
    $serviceId = filter_var($_POST['service_id'] ?? null, FILTER_VALIDATE_INT);
    $masterId = filter_var($_POST['master_id'] ?? null, FILTER_VALIDATE_INT);
    $date = trim((string)($_POST['date'] ?? ''));
    $startTime = trim((string)($_POST['start_time'] ?? ''));
    $notes = trim((string)($_POST['notes'] ?? ''));

    if (!$clientId) {
        $errors[] = 'Выберите клиента.';
    }
    if (!$serviceId) {
        $errors[] = 'Выберите услугу.';
    }
    if (!$masterId) {
        $errors[] = 'Выберите мастера.';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $errors[] = 'Некорректная дата записи.';
    }
    if (!preg_match('/^\d{2}:\d{2}$/', $startTime)) {
        $errors[] = 'Некорректное время записи.';
    }

    $service = null;
    if (!$errors) {
        $cStmt = $pdo->prepare("SELECT id FROM clients WHERE id = :id");
        $cStmt->execute([':id' => $clientId]);
        if (!$cStmt->fetch()) {
            $errors[] = 'Клиент не найден.';
        }

        $sStmt = $pdo->prepare("SELECT id, duration_min, price FROM services WHERE id = :id AND is_active = 1");
        $sStmt->execute([':id' => $serviceId]);
        $service = $sStmt->fetch();
        if (!$service) {
            $errors[] = 'Услуга не найдена или неактивна.';
        }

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
            $errors[] = 'Выбранный мастер не оказывает эту услугу или уволен.';
        }
    }

    if (!$errors && $service) {
        $duration = (int)$service['duration_min'];
        $startDateTime = $date . ' ' . $startTime . ':00';
        $startTs = strtotime($startDateTime);
        if ($startTs === false) {
            $errors[] = 'Некорректные дата/время.';
        } else {
            $endDateTime = date('Y-m-d H:i:s', $startTs + $duration * 60);

            // Проверка смены мастера на дату
            $shStmt = $pdo->prepare("SELECT start_time, end_time FROM master_shifts WHERE master_id = :mid AND work_date = :d");
            $shStmt->execute([':mid' => $masterId, ':d' => $date]);
            $shifts = $shStmt->fetchAll();
            $slotStartHm = substr($startDateTime, 11, 5);
            $slotEndHm = substr($endDateTime, 11, 5);
            $inShift = false;
            foreach ($shifts as $sh) {
                if ($slotStartHm >= $sh['start_time'] && $slotEndHm <= $sh['end_time']) {
                    $inShift = true;
                    break;
                }
            }
            if (!$inShift) {
                $errors[] = 'Выбранное время не попадает в смену мастера на эту дату.';
            }

            // Проверка пересечения с существующими записями
            if (!$errors) {
                $ovStmt = $pdo->prepare("
                    SELECT 1 FROM appointments
                    WHERE master_id = :mid
                      AND status IN ('planned', 'completed')
                      AND :start_dt < end_datetime
                      AND :end_dt > start_datetime
                ");
                $ovStmt->execute([
                    ':mid' => $masterId,
                    ':start_dt' => $startDateTime,
                    ':end_dt' => $endDateTime,
                ]);
                if ($ovStmt->fetch()) {
                    $errors[] = 'Выбранное время уже занято мастером.';
                }
            }

            if (!$errors) {
                try {
                    $pdo->beginTransaction();
                    $stmt = $pdo->prepare("
                        INSERT INTO appointments (client_id, master_id, start_datetime, end_datetime, status, notes)
                        VALUES (:cid, :mid, :start_dt, :end_dt, 'planned', :notes)
                    ");
                    $stmt->execute([
                        ':cid' => $clientId,
                        ':mid' => $masterId,
                        ':start_dt' => $startDateTime,
                        ':end_dt' => $endDateTime,
                        ':notes' => $notes !== '' ? $notes : null,
                    ]);
                    $appointmentId = (int)$pdo->lastInsertId();

                    $asStmt = $pdo->prepare("
                        INSERT INTO appointment_services (appointment_id, service_id, price_at_booking, duration_at_booking)
                        VALUES (:aid, :sid, :price, :dur)
                    ");
                    $asStmt->execute([
                        ':aid' => $appointmentId,
                        ':sid' => $serviceId,
                        ':price' => (float)$service['price'],
                        ':dur' => $duration,
                    ]);

                    $pdo->commit();
                    $success = "Запись создана (ID {$appointmentId}): {$date} {$startTime}–" . substr($endDateTime, 11, 5) . ".";
                } catch (Throwable $ex) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $errors[] = 'Ошибка сохранения: ' . $ex->getMessage();
                }
            }
        }
    }
}

$clients = $pdo->query("SELECT id, last_name || ' ' || first_name AS fio FROM clients ORDER BY last_name COLLATE NOCASE")->fetchAll();
$services = $pdo->query("SELECT id, name, duration_min, price FROM services WHERE is_active = 1 ORDER BY name COLLATE NOCASE")->fetchAll();

$appointments = $pdo->query("
    SELECT a.id,
           a.start_datetime,
           a.end_datetime,
           a.status,
           a.notes,
           c.last_name || ' ' || c.first_name AS client_fio,
           e.last_name || ' ' || e.first_name || COALESCE(' ' || e.middle_name, '') AS master_fio,
           COALESCE(GROUP_CONCAT(s.name, ', '), '—') AS services
    FROM appointments a
    JOIN clients c ON c.id = a.client_id
    JOIN employees e ON e.id = a.master_id
    LEFT JOIN appointment_services aps ON aps.appointment_id = a.id
    LEFT JOIN services s ON s.id = aps.service_id
    GROUP BY a.id
    ORDER BY a.start_datetime DESC
    LIMIT 20
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Предварительная запись</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 24px; max-width: 1000px; }
        table { border-collapse: collapse; width: 100%; margin-top: 16px; }
        th, td { border: 1px solid #999; padding: 6px 8px; text-align: left; font-size: 14px; }
        th { background: #eee; }
        .error { color: #b00020; }
        .success { color: #0a6b2b; font-weight: bold; }
        form { margin: 16px 0; padding: 12px; border: 1px solid #ddd; }
        label { display: block; margin-top: 8px; }
        select, input, textarea { padding: 4px; }
    </style>
</head>
<body>
<p><a href="index.php">← На главную</a></p>
<h1>Предварительная запись к мастеру</h1>

<?php if ($success !== null): ?>
    <p class="success"><?= e($success) ?></p>
<?php endif; ?>
<?php foreach ($errors as $err): ?>
    <p class="error"><?= e($err) ?></p>
<?php endforeach; ?>

<form method="post" action="appointment_form.php" id="appointmentForm">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

    <label>Клиент *<br>
        <select name="client_id" required>
            <option value="">— выберите клиента —</option>
            <?php foreach ($clients as $c): ?>
                <option value="<?= (int)$c['id'] ?>"><?= e($c['fio']) ?> (ID <?= (int)$c['id'] ?>)</option>
            <?php endforeach; ?>
        </select>
    </label>

    <label>Услуга *<br>
        <select name="service_id" id="serviceSelect" required>
            <option value="">— выберите услугу —</option>
            <?php foreach ($services as $s): ?>
                <option value="<?= (int)$s['id'] ?>">
                    <?= e($s['name']) ?> (<?= (int)$s['duration_min'] ?> мин, <?= number_format((float)$s['price'], 2, '.', ' ') ?> ₽)
                </option>
            <?php endforeach; ?>
        </select>
    </label>

    <label>Мастер *<br>
        <select name="master_id" id="masterSelect" required>
            <option value="">— сначала выберите услугу —</option>
        </select>
    </label>

    <label>Дата *<br>
        <input type="date" name="date" id="dateInput" value="<?= e(date('Y-m-d')) ?>" required>
    </label>

    <label>Доступное время *<br>
        <select name="start_time" id="timeSelect" required>
            <option value="">— выберите дату и мастера —</option>
        </select>
    </label>

    <label>Примечание<br>
        <textarea name="notes" rows="2" cols="50"></textarea>
    </label>

    <button type="submit">Записать</button>
</form>

<h2>Последние записи</h2>
<table>
    <thead>
    <tr>
        <th>ID</th>
        <th>Клиент</th>
        <th>Мастер</th>
        <th>Начало</th>
        <th>Окончание</th>
        <th>Услуги</th>
        <th>Статус</th>
        <th>Примечание</th>
    </tr>
    </thead>
    <tbody>
    <?php foreach ($appointments as $a): ?>
        <tr>
            <td><?= (int)$a['id'] ?></td>
            <td><?= e($a['client_fio']) ?></td>
            <td><?= e($a['master_fio']) ?></td>
            <td><?= e($a['start_datetime']) ?></td>
            <td><?= e($a['end_datetime']) ?></td>
            <td><?= e($a['services']) ?></td>
            <td><?= e($a['status']) ?></td>
            <td><?= e($a['notes'] ?? '') ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<script>
(function () {
    const serviceSelect = document.getElementById('serviceSelect');
    const masterSelect = document.getElementById('masterSelect');
    const dateInput = document.getElementById('dateInput');
    const timeSelect = document.getElementById('timeSelect');

    function resetMasters(text) {
        masterSelect.innerHTML = '';
        const opt = document.createElement('option');
        opt.value = '';
        opt.textContent = text;
        masterSelect.appendChild(opt);
        resetTimes('— выберите мастера —');
    }

    function resetTimes(text) {
        timeSelect.innerHTML = '';
        const opt = document.createElement('option');
        opt.value = '';
        opt.textContent = text;
        timeSelect.appendChild(opt);
    }

    async function loadMasters() {
        const serviceId = serviceSelect.value;
        if (!serviceId) {
            resetMasters('— сначала выберите услугу —');
            return;
        }
        resetMasters('Загрузка мастеров...');
        try {
            const resp = await fetch('api.php?action=masters&service_id=' + encodeURIComponent(serviceId));
            const data = await resp.json();
            if (!data.ok) {
                resetMasters('Ошибка: ' + data.error);
                return;
            }
            masterSelect.innerHTML = '';
            const first = document.createElement('option');
            first.value = '';
            first.textContent = data.masters.length ? '— выберите мастера —' : 'Нет мастеров для этой услуги';
            masterSelect.appendChild(first);
            data.masters.forEach(function (m) {
                const opt = document.createElement('option');
                opt.value = m.id;
                opt.textContent = m.fio + ' (ID ' + m.id + ')';
                masterSelect.appendChild(opt);
            });
            resetTimes('— выберите мастера и дату —');
        } catch (e) {
            resetMasters('Ошибка загрузки мастеров');
        }
    }

    async function loadSlots() {
        const serviceId = serviceSelect.value;
        const masterId = masterSelect.value;
        const date = dateInput.value;
        if (!serviceId || !masterId || !date) {
            resetTimes('— выберите мастера и дату —');
            return;
        }
        resetTimes('Загрузка времени...');
        try {
            const url = 'api.php?action=slots&master_id=' + encodeURIComponent(masterId)
                + '&service_id=' + encodeURIComponent(serviceId)
                + '&date=' + encodeURIComponent(date);
            const resp = await fetch(url);
            const data = await resp.json();
            if (!data.ok) {
                resetTimes('Ошибка: ' + data.error);
                return;
            }
            timeSelect.innerHTML = '';
            if (!data.slots || data.slots.length === 0) {
                const opt = document.createElement('option');
                opt.value = '';
                opt.textContent = data.message || 'Нет свободного времени';
                timeSelect.appendChild(opt);
                return;
            }
            const first = document.createElement('option');
            first.value = '';
            first.textContent = '— выберите время —';
            timeSelect.appendChild(first);
            data.slots.forEach(function (t) {
                const opt = document.createElement('option');
                opt.value = t;
                opt.textContent = t;
                timeSelect.appendChild(opt);
            });
        } catch (e) {
            resetTimes('Ошибка загрузки времени');
        }
    }

    serviceSelect.addEventListener('change', loadMasters);
    masterSelect.addEventListener('change', loadSlots);
    dateInput.addEventListener('change', loadSlots);

    // Если форма перезагружена с уже выбранной услугой/мастером (например, после ошибки),
    // можно не восстанавливать, но при желании можно вызвать:
    if (serviceSelect.value) {
        loadMasters();
    }
})();
</script>
</body>
</html>
