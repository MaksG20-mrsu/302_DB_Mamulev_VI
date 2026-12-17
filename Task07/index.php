<?php
declare(strict_types=1);

$dbFile = __DIR__ . '/auto_service.db';
$initFile = __DIR__ . '/db_init.sql';

if (!file_exists($dbFile) && file_exists($initFile)) {
    $initPdo = new PDO('sqlite:' . $dbFile);
    $initPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $initPdo->exec(file_get_contents($initFile));
    $initPdo = null;
}

$pdo = new PDO('sqlite:' . $dbFile);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('PRAGMA foreign_keys = ON;');

$hasTable = (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='employees'")->fetchColumn();
if ($hasTable === 0 && file_exists($initFile)) {
    $pdo->exec(file_get_contents($initFile));
}

$mastersStmt = $pdo->query("
    SELECT id, last_name, first_name, middle_name
    FROM employees
    WHERE position = 'master'
    ORDER BY last_name COLLATE NOCASE, first_name COLLATE NOCASE, id
");
$masters = $mastersStmt->fetchAll();

$validMasterIds = array_map(static fn(array $m): int => (int)$m['id'], $masters);

$masterIdRaw = $_GET['master_id'] ?? '';
$selectedMasterId = null;
$error = null;

if ($masterIdRaw !== '') {
    if (!ctype_digit((string)$masterIdRaw)) {
        $error = 'Некорректный номер мастера: ожидается целое положительное число.';
    } else {
        $candidate = (int)$masterIdRaw;
        if (!in_array($candidate, $validMasterIds, true)) {
            $error = "Мастер с номером {$candidate} не найден.";
        } else {
            $selectedMasterId = $candidate;
        }
    }
}

$rows = [];
if ($error === null) {
    $sql = "
        SELECT
            e.id AS master_id,
            e.last_name || ' ' || e.first_name || COALESCE(' ' || e.middle_name, '') AS master_fio,
            DATE(wo.completed_at) AS work_date,
            s.name AS service_name,
            woi.price_at_performance * woi.quantity AS cost
        FROM work_orders wo
        JOIN employees e ON e.id = wo.master_id
        JOIN work_order_items woi ON woi.work_order_id = wo.id
        JOIN services s ON s.id = woi.service_id
        WHERE e.position = 'master'
    ";
    if ($selectedMasterId !== null) {
        $sql .= " AND e.id = :master_id";
    }
    $sql .= "
        ORDER BY e.last_name COLLATE NOCASE,
                 e.first_name COLLATE NOCASE,
                 wo.completed_at,
                 e.id,
                 woi.id
    ";

    $stmt = $pdo->prepare($sql);
    if ($selectedMasterId !== null) {
        $stmt->bindValue(':master_id', $selectedMasterId, PDO::PARAM_INT);
    }
    $stmt->execute();
    $rows = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Услуги мастеров СТО</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 24px; }
        table { border-collapse: collapse; width: 100%; margin-top: 16px; }
        th, td { border: 1px solid #999; padding: 6px 10px; text-align: left; }
        th { background: #eee; }
        .error { color: #b00020; font-weight: bold; }
        form { margin-bottom: 16px; }
        select, button { padding: 4px 8px; font-size: 14px; }
    </style>
</head>
<body>
<h1>Список услуг, оказанных мастерами СТО</h1>

<form method="get" action="">
    <label for="master_id">Мастер:</label>
    <select name="master_id" id="master_id">
        <option value="">— Все мастера —</option>
        <?php foreach ($masters as $m): ?>
            <?php
            $fio = trim($m['last_name'] . ' ' . $m['first_name'] . ' ' . ($m['middle_name'] ?? ''));
            $isSelected = $selectedMasterId !== null && (int)$m['id'] === $selectedMasterId;
            ?>
            <option value="<?= htmlspecialchars((string)$m['id'], ENT_QUOTES, 'UTF-8') ?>"<?= $isSelected ? ' selected' : '' ?>>
                <?= htmlspecialchars((int)$m['id'] . ' — ' . $fio, ENT_QUOTES, 'UTF-8') ?>
            </option>
        <?php endforeach; ?>
    </select>
    <button type="submit">Показать</button>
</form>

<?php if ($error !== null): ?>
    <p class="error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
<?php elseif (empty($rows)): ?>
    <p>Нет данных об оказанных услугах.</p>
<?php else: ?>
    <table>
        <thead>
        <tr>
            <th>Номер мастера</th>
            <th>ФИО мастера</th>
            <th>Дата работы</th>
            <th>Услуга</th>
            <th>Стоимость</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td><?= htmlspecialchars((string)$r['master_id'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars(trim((string)$r['master_fio']), ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars((string)$r['work_date'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars((string)$r['service_name'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars(number_format((float)$r['cost'], 2, '.', ' '), ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
</body>
</html>
