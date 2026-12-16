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

    $lastName = trim((string)($_POST['last_name'] ?? ''));
    $firstName = trim((string)($_POST['first_name'] ?? ''));
    $middleName = trim((string)($_POST['middle_name'] ?? ''));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $hireDate = trim((string)($_POST['hire_date'] ?? ''));
    $commission = (float)($_POST['commission_percent'] ?? 0);
    $serviceIds = array_map('intval', (array)($_POST['services'] ?? []));
    $serviceIds = array_values(array_unique(array_filter($serviceIds, static fn(int $v): bool => $v > 0)));

    if ($lastName === '') {
        $errors[] = 'Укажите фамилию.';
    }
    if ($firstName === '') {
        $errors[] = 'Укажите имя.';
    }
    if ($phone === '') {
        $errors[] = 'Укажите телефон.';
    }
    if ($commission < 0 || $commission > 100) {
        $errors[] = 'Процент комиссии должен быть от 0 до 100.';
    }
    if ($hireDate === '') {
        $hireDate = date('Y-m-d');
    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $hireDate)) {
        $errors[] = 'Некорректная дата приёма на работу.';
    }
    if (!$serviceIds) {
        $errors[] = 'Выберите хотя бы одну услугу, которую может оказывать мастер.';
    }

    if (!$errors) {
        $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM services WHERE id = :id AND is_active = 1");
        foreach ($serviceIds as $sid) {
            $stmtCheck->execute([':id' => $sid]);
            if ((int)$stmtCheck->fetchColumn() === 0) {
                $errors[] = "Услуга с ID {$sid} не найдена или неактивна.";
                break;
            }
        }
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("
                INSERT INTO employees (last_name, first_name, middle_name, phone, email, position, hire_date, commission_percent)
                VALUES (:ln, :fn, :mn, :phone, :email, 'master', :hire_date, :commission)
            ");
            $stmt->execute([
                ':ln' => $lastName,
                ':fn' => $firstName,
                ':mn' => $middleName !== '' ? $middleName : null,
                ':phone' => $phone,
                ':email' => $email !== '' ? $email : null,
                ':hire_date' => $hireDate,
                ':commission' => $commission,
            ]);
            $masterId = (int)$pdo->lastInsertId();

            $msStmt = $pdo->prepare("INSERT INTO master_services (master_id, service_id) VALUES (:mid, :sid)");
            foreach ($serviceIds as $sid) {
                $msStmt->execute([':mid' => $masterId, ':sid' => $sid]);
            }

            $pdo->commit();
            $success = "Мастер добавлен (ID {$masterId}), привязано услуг: " . count($serviceIds) . ".";
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Ошибка сохранения: ' . $ex->getMessage();
        }
    }
}

$services = $pdo->query("SELECT id, name, duration_min, price FROM services WHERE is_active = 1 ORDER BY name COLLATE NOCASE")->fetchAll();

$masters = $pdo->query("
    SELECT e.id,
           e.last_name || ' ' || e.first_name || COALESCE(' ' || e.middle_name, '') AS fio,
           e.phone,
           e.email,
           e.hire_date,
           e.dismissal_date,
           e.commission_percent,
           COALESCE(GROUP_CONCAT(s.name, ', '), '—') AS services
    FROM employees e
    LEFT JOIN master_services ms ON ms.master_id = e.id
    LEFT JOIN services s ON s.id = ms.service_id
    WHERE e.position = 'master'
    GROUP BY e.id
    ORDER BY e.last_name COLLATE NOCASE, e.first_name COLLATE NOCASE
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Добавление мастера</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 24px; max-width: 1000px; }
        table { border-collapse: collapse; width: 100%; margin-top: 16px; }
        th, td { border: 1px solid #999; padding: 6px 8px; text-align: left; font-size: 14px; }
        th { background: #eee; }
        .error { color: #b00020; }
        .success { color: #0a6b2b; font-weight: bold; }
        form { margin: 16px 0; padding: 12px; border: 1px solid #ddd; }
        label { display: block; margin-top: 8px; }
        input[type="text"], input[type="email"], input[type="date"], input[type="number"] { width: 300px; padding: 4px; }
        .services label { display: inline-block; margin-right: 16px; }
    </style>
</head>
<body>
<p><a href="index.php">← На главную</a></p>
<h1>Добавить мастера</h1>

<?php if ($success !== null): ?>
    <p class="success"><?= e($success) ?></p>
<?php endif; ?>
<?php foreach ($errors as $err): ?>
    <p class="error"><?= e($err) ?></p>
<?php endforeach; ?>

<form method="post" action="master_form.php">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

    <label>Фамилия *<br><input type="text" name="last_name" required></label>
    <label>Имя *<br><input type="text" name="first_name" required></label>
    <label>Отчество<br><input type="text" name="middle_name"></label>
    <label>Телефон *<br><input type="text" name="phone" required></label>
    <label>Email<br><input type="email" name="email"></label>
    <label>Дата приёма<br><input type="date" name="hire_date" value="<?= e(date('Y-m-d')) ?>"></label>
    <label>Процент от выручки, %<br><input type="number" name="commission_percent" step="0.1" min="0" max="100" value="30"></label>

    <fieldset class="services">
        <legend>Услуги, которые может выполнять мастер *</legend>
        <?php foreach ($services as $s): ?>
            <label>
                <input type="checkbox" name="services[]" value="<?= (int)$s['id'] ?>">
                <?= e($s['name']) ?> (<?= (int)$s['duration_min'] ?> мин, <?= number_format((float)$s['price'], 2, '.', ' ') ?> ₽)
            </label>
        <?php endforeach; ?>
    </fieldset>

    <button type="submit">Сохранить мастера</button>
</form>

<h2>Существующие мастера</h2>
<table>
    <thead>
    <tr>
        <th>ID</th>
        <th>ФИО</th>
        <th>Телефон</th>
        <th>Email</th>
        <th>Дата приёма</th>
        <th>Уволен</th>
        <th>%</th>
        <th>Услуги</th>
    </tr>
    </thead>
    <tbody>
    <?php foreach ($masters as $m): ?>
        <tr>
            <td><?= (int)$m['id'] ?></td>
            <td><?= e($m['fio']) ?></td>
            <td><?= e($m['phone']) ?></td>
            <td><?= e($m['email'] ?? '') ?></td>
            <td><?= e($m['hire_date']) ?></td>
            <td><?= $m['dismissal_date'] ? e($m['dismissal_date']) : '—' ?></td>
            <td><?= e((string)$m['commission_percent']) ?></td>
            <td><?= e($m['services']) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</body>
</html>
