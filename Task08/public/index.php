<?php
declare(strict_types=1);
require __DIR__ . '/db.php';
$pdo = get_pdo();

$counts = [
    'masters'      => (int)$pdo->query("SELECT COUNT(*) FROM employees WHERE position = 'master' AND dismissal_date IS NULL")->fetchColumn(),
    'services'     => (int)$pdo->query("SELECT COUNT(*) FROM services WHERE is_active = 1")->fetchColumn(),
    'shifts'       => (int)$pdo->query("SELECT COUNT(*) FROM master_shifts")->fetchColumn(),
    'appointments' => (int)$pdo->query("SELECT COUNT(*) FROM appointments")->fetchColumn(),
];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>СТО — панель управления</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 24px; max-width: 900px; }
        h1 { margin-bottom: 8px; }
        ul { line-height: 1.8; }
        .stats { margin: 16px 0; padding: 12px; background: #f5f5f5; border: 1px solid #ddd; }
        a { color: #0056b3; }
    </style>
</head>
<body>
<h1>Автоматизация работы СТО</h1>
<p>Лабораторная работа №8. Выберите форму для ввода данных:</p>
<ul>
    <li><a href="master_form.php">Добавить мастера и привязать услуги</a></li>
    <li><a href="schedule_form.php">Добавить смену в график мастера</a></li>
    <li><a href="appointment_form.php">Оформить предварительную запись</a></li>
</ul>
<div class="stats">
    Работающих мастеров: <strong><?= $counts['masters'] ?></strong><br>
    Активных услуг: <strong><?= $counts['services'] ?></strong><br>
    Записей в графике: <strong><?= $counts['shifts'] ?></strong><br>
    Всего записей на приём: <strong><?= $counts['appointments'] ?></strong>
</div>
</body>
</html>
