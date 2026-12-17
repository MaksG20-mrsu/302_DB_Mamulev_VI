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

if (!$masters) {
    echo "В базе данных нет мастеров.\n";
    exit(0);
}

echo "Доступные мастера:\n";
foreach ($masters as $m) {
    $fio = trim($m['last_name'] . ' ' . $m['first_name'] . ' ' . ($m['middle_name'] ?? ''));
    echo sprintf("  %d — %s\n", (int)$m['id'], $fio);
}

echo "Введите номер мастера для фильтрации (Enter — показать всех): ";

$selectedMasterId = null;
while (true) {
    $line = fgets(STDIN);
    if ($line === false) {
        break;
    }
    $input = trim($line);
    if ($input === '') {
        break;
    }
    if (!ctype_digit($input)) {
        echo "Ошибка: номер мастера должен быть целым положительным числом. Повторите ввод (Enter — все): ";
        continue;
    }
    $id = (int)$input;
    $found = false;
    foreach ($masters as $m) {
        if ((int)$m['id'] === $id) {
            $found = true;
            break;
        }
    }
    if (!$found) {
        echo "Ошибка: мастер с номером {$id} не найден. Повторите ввод (Enter — все): ";
        continue;
    }
    $selectedMasterId = $id;
    break;
}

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

if (!$rows) {
    echo "\nНет данных об оказанных услугах.\n";
    exit(0);
}

function utf8Length(string $s): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($s, 'UTF-8');
    }
    return (int)preg_match_all('/./us', $s, $m);
}

function padUtf8(string $s, int $width): string
{
    $len = utf8Length($s);
    if ($len >= $width) {
        return $s;
    }
    return $s . str_repeat(' ', $width - $len);
}

$headers = ['Номер', 'ФИО мастера', 'Дата работы', 'Услуга', 'Стоимость'];
$tableRows = [];
foreach ($rows as $r) {
    $tableRows[] = [
        (string)$r['master_id'],
        trim((string)$r['master_fio']),
        (string)$r['work_date'],
        (string)$r['service_name'],
        number_format((float)$r['cost'], 2, '.', ' '),
    ];
}

$widths = [];
foreach ($headers as $i => $h) {
    $widths[$i] = utf8Length($h);
}
foreach ($tableRows as $row) {
    foreach ($row as $i => $cell) {
        $l = utf8Length($cell);
        if ($l > $widths[$i]) {
            $widths[$i] = $l;
        }
    }
}

$lineTop = '┌' . implode('┬', array_map(static fn(int $w): string => str_repeat('─', $w + 2), $widths)) . '┐';
$lineMid = '├' . implode('┼', array_map(static fn(int $w): string => str_repeat('─', $w + 2), $widths)) . '┤';
$lineBot = '└' . implode('┴', array_map(static fn(int $w): string => str_repeat('─', $w + 2), $widths)) . '┘';

echo "\n" . $lineTop . "\n";
$headerCells = [];
foreach ($headers as $i => $h) {
    $headerCells[] = ' ' . padUtf8($h, $widths[$i]) . ' ';
}
echo '│' . implode('│', $headerCells) . "│\n";
echo $lineMid . "\n";
foreach ($tableRows as $row) {
    $cells = [];
    foreach ($row as $i => $cell) {
        $cells[] = ' ' . padUtf8($cell, $widths[$i]) . ' ';
    }
    echo '│' . implode('│', $cells) . "│\n";
}
echo $lineBot . "\n";
