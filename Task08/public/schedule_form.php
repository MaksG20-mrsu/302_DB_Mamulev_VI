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

    $masterId = filter_var($_POST['master_id'] ?? null, FILTER_VALIDATE_INT);
    $workDate = trim((string)($_POST['work_date'] ?? ''));
    $startTime = trim((string)($_POST['start_time'] ?? ''));
    $endTime = trim((string)($_POST['end_time'] ?? ''));

    if (!$masterId) {
        $errors[] = 'Выберите мастера.';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $workDate)) {
        $errors[] = 'Некорректная дата смены.';
    }
    if (!preg_match('/^\d{2}:\d{2}$/', $startTime) || !preg_match('/^\d{2}:\d{2}$/', $endTime)) {
        $errors[] = 'Время должно быть в формате ЧЧ:ММ.';
    } elseif ($endTime <= $startTime) {
        $errors[] = 'Время окончания должно быть больше времени начала.';
    }

    if (!$errors && $masterId) {
        $mStmt = $pdo->prepare("SELECT id FROM employees WHERE id = :id AND position = 'master' AND dismissal_date IS NULL");
        $mStmt->execute([':id' => $masterId]);
        if (!$mStmt->fetch()) {
            $errors[] = 'Мастер не найден или уволен.';
        }
    }

    if (!$errors) {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO master_shifts (master_id, work_date, start_time, end_time)
                VALUES (:mid, :d, :st, :et)
            ");
            $stmt->execute([
                ':mid' => $masterId,
                ':d' => $workDate,
                ':st' => $startTime,
                ':et' => $endTime,
            ]);
            $success = "Смена добавлена для мастера ID {$masterId} на {$workDate} ({$startTime}–{$endTime}).";
        } catch (Throwable $ex) {
            $errors[] = 'Ошибка сохранения: ' . $ex->getMessage();
        }
    }
}

$masters = $pdo->query("
    SELECT id, last_name || ' ' || first_name || COALESCE(' ' || middle_name, '') AS fio
    FROM employees
    WHERE position = 'master' AND dismissal_date IS NULL
    ORDER BY last_name COLLATE NOCASE, first_name COLLATE NOCASE
")->fetchAll();

$shifts = $pdo->query("
    SELECT ms.id, ms.master_id,
           e.last_name || ' ' || e.first_name || COALESCE(' ' || e.middle_name, '') AS master_fio,
           ms.work_date, ms.start_time, ms.end_time
    FROM master_shifts ms
    JOIN employees e ON e.id = ms.master_id
    ORDER BY ms.work_date DESC, ms.start_time, e.last_name COLLATE NOCASE
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>График работы мастеров</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 24px; max-width: 1000px; }
        table { border-collapse: collapse; width: 100%; margin-top: 16px; }
        th, td { border: 1px solid #999; padding: 6px 8px; text-align: left; font-size: 14px; }
        th { background: #eee; }
        .error { color: #b00020; }
        .success { color: #0a6b2b; font-weight: bold; }
        form { margin: 16px 0; padding: 12px; border: 1px solid #ddd; }
        label { display: block; margin-top: 8px; }
        select, input { padding: 4px; }
    </style>
</head>
<body>
<p><a href="index.php">← На главную</a></p>
<h1>График работы мастеров</h1>

<?php if ($success !== null): ?>
    <p class="success"><?= e($success) ?></p>
<?php endif; ?>
<?php foreach ($errors as $err): ?>
    <p class="error"><?= e($err) ?></p>
<?php endforeach; ?>

<form method="post" action="schedule_form.php">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

    <label>Мастер *<br>
        <select name="master_id" required>
            <option value="">— выберите мастера —</option>
            <?php foreach ($masters as $m): ?>
                <option value="<?= (int)$m['id'] ?>"><?= e($m['fio']) ?> (ID <?= (int)$m['id'] ?>)</option>
            <?php endforeach; ?>
        </select>
    </label>

    <label>Дата *<br><input type="date" name="work_date" value="<?= e(date('Y-m-d')) ?>" required></label>
    <label>Начало смены *<br><input type="time" name="start_time" value="09:00" required></label>
    <label>Конец смены *<br><input type="time" name="end_time" value="18:00" required></label>

    <button type="submit">Добавить смену</button>
</form>

<h2>Существующие смены</h2>
<table>
    <thead>
    <tr>
        <th>ID</th>
        <th>Мастер</th>
        <th>Дата</th>
        <th>Начало</th>
        <th>Конец</th>
    </tr>
    </thead>
    <tbody>
    <?php foreach ($shifts as $s): ?>
        <tr>
            <td><?= (int)$s['id'] ?></td>
            <td><?= e($s['master_fio']) ?> (ID <?= (int)$s['master_id'] ?>)</td>
            <td><?= e($s['work_date']) ?></td>
            <td><?= e($s['start_time']) ?></td>
            <td><?= e($s['end_time']) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</body>
</html>
