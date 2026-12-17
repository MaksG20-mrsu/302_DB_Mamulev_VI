PRAGMA foreign_keys = ON;

BEGIN TRANSACTION;

DROP TABLE IF EXISTS work_order_items;
DROP TABLE IF EXISTS work_orders;
DROP TABLE IF EXISTS appointment_services;
DROP TABLE IF EXISTS appointments;
DROP TABLE IF EXISTS master_shifts;
DROP TABLE IF EXISTS master_services;
DROP TABLE IF EXISTS services;
DROP TABLE IF EXISTS clients;
DROP TABLE IF EXISTS employees;

CREATE TABLE employees (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    last_name TEXT NOT NULL,
    first_name TEXT NOT NULL,
    middle_name TEXT,
    phone TEXT NOT NULL UNIQUE,
    email TEXT UNIQUE,
    position TEXT NOT NULL DEFAULT 'master'
        CHECK (position IN ('master', 'manager', 'admin')),
    hire_date TEXT NOT NULL DEFAULT (DATE('now', 'localtime')),
    dismissal_date TEXT,
    commission_percent REAL NOT NULL DEFAULT 0
        CHECK (commission_percent >= 0 AND commission_percent <= 100),
    CHECK (dismissal_date IS NULL OR dismissal_date >= hire_date)
);

CREATE TABLE clients (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    last_name TEXT NOT NULL,
    first_name TEXT NOT NULL,
    phone TEXT NOT NULL UNIQUE,
    email TEXT UNIQUE,
    created_at TEXT NOT NULL DEFAULT (DATETIME('now', 'localtime'))
);

CREATE TABLE services (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    duration_min INTEGER NOT NULL CHECK (duration_min > 0),
    price REAL NOT NULL CHECK (price >= 0),
    description TEXT,
    is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1))
);

CREATE TABLE master_services (
    master_id INTEGER NOT NULL REFERENCES employees(id) ON DELETE CASCADE,
    service_id INTEGER NOT NULL REFERENCES services(id) ON DELETE RESTRICT,
    PRIMARY KEY (master_id, service_id)
);

CREATE TABLE master_shifts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    master_id INTEGER NOT NULL REFERENCES employees(id) ON DELETE RESTRICT,
    work_date TEXT NOT NULL,
    start_time TEXT NOT NULL,
    end_time TEXT NOT NULL,
    CHECK (end_time > start_time),
    UNIQUE (master_id, work_date, start_time)
);

CREATE TABLE appointments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE RESTRICT,
    master_id INTEGER NOT NULL REFERENCES employees(id) ON DELETE RESTRICT,
    start_datetime TEXT NOT NULL,
    end_datetime TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'planned'
        CHECK (status IN ('planned', 'completed', 'cancelled', 'no_show')),
    notes TEXT,
    created_at TEXT NOT NULL DEFAULT (DATETIME('now', 'localtime')),
    CHECK (end_datetime > start_datetime)
);

CREATE TABLE appointment_services (
    appointment_id INTEGER NOT NULL REFERENCES appointments(id) ON DELETE CASCADE,
    service_id INTEGER NOT NULL REFERENCES services(id) ON DELETE RESTRICT,
    price_at_booking REAL NOT NULL CHECK (price_at_booking >= 0),
    duration_at_booking INTEGER NOT NULL CHECK (duration_at_booking > 0),
    PRIMARY KEY (appointment_id, service_id)
);

CREATE TABLE work_orders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    appointment_id INTEGER UNIQUE REFERENCES appointments(id) ON DELETE SET NULL,
    client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE RESTRICT,
    master_id INTEGER NOT NULL REFERENCES employees(id) ON DELETE RESTRICT,
    completed_at TEXT NOT NULL DEFAULT (DATETIME('now', 'localtime')),
    total_amount REAL NOT NULL DEFAULT 0 CHECK (total_amount >= 0),
    notes TEXT
);

CREATE TABLE work_order_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_order_id INTEGER NOT NULL REFERENCES work_orders(id) ON DELETE CASCADE,
    service_id INTEGER NOT NULL REFERENCES services(id) ON DELETE RESTRICT,
    quantity REAL NOT NULL DEFAULT 1 CHECK (quantity > 0),
    price_at_performance REAL NOT NULL CHECK (price_at_performance >= 0),
    duration_min INTEGER NOT NULL CHECK (duration_min >= 0)
);

CREATE INDEX idx_employees_last_name ON employees(last_name);
CREATE INDEX idx_services_name ON services(name);
CREATE INDEX idx_master_services_service ON master_services(service_id);
CREATE INDEX idx_master_shifts_master_date ON master_shifts(master_id, work_date);
CREATE INDEX idx_appointments_master_start ON appointments(master_id, start_datetime);
CREATE INDEX idx_appointments_client ON appointments(client_id);
CREATE INDEX idx_work_orders_master_completed ON work_orders(master_id, completed_at);
CREATE INDEX idx_work_order_items_wo ON work_order_items(work_order_id);

CREATE TRIGGER trg_appointments_check_insert
BEFORE INSERT ON appointments
FOR EACH ROW
BEGIN
    SELECT RAISE(ABORT, 'Мастер уволен и не может быть назначен на новую запись')
    WHERE NEW.status = 'planned'
      AND (SELECT dismissal_date FROM employees WHERE id = NEW.master_id) IS NOT NULL;

    SELECT RAISE(ABORT, 'Мастер занят в указанное время')
    WHERE NEW.status IN ('planned', 'completed')
      AND EXISTS (
          SELECT 1
          FROM appointments a
          WHERE a.master_id = NEW.master_id
            AND a.status IN ('planned', 'completed')
            AND NEW.start_datetime < a.end_datetime
            AND NEW.end_datetime > a.start_datetime
      );
END;

CREATE TRIGGER trg_appointments_check_update
BEFORE UPDATE OF master_id, start_datetime, end_datetime, status ON appointments
FOR EACH ROW
BEGIN
    SELECT RAISE(ABORT, 'Мастер уволен и не может быть назначен на новую запись')
    WHERE NEW.status = 'planned'
      AND (SELECT dismissal_date FROM employees WHERE id = NEW.master_id) IS NOT NULL;

    SELECT RAISE(ABORT, 'Мастер занят в указанное время')
    WHERE NEW.status IN ('planned', 'completed')
      AND EXISTS (
          SELECT 1
          FROM appointments a
          WHERE a.master_id = NEW.master_id
            AND a.id <> NEW.id
            AND a.status IN ('planned', 'completed')
            AND NEW.start_datetime < a.end_datetime
            AND NEW.end_datetime > a.start_datetime
      );
END;

CREATE TRIGGER trg_master_shifts_check_insert
BEFORE INSERT ON master_shifts
FOR EACH ROW
BEGIN
    SELECT RAISE(ABORT, 'Смена пересекается с существующей сменой мастера')
    WHERE EXISTS (
        SELECT 1 FROM master_shifts ms
        WHERE ms.master_id = NEW.master_id
          AND ms.work_date = NEW.work_date
          AND NEW.start_time < ms.end_time
          AND NEW.end_time > ms.start_time
    );
END;

-- ================= ТЕСТОВЫЕ ДАННЫЕ =================

INSERT INTO employees (id, last_name, first_name, middle_name, phone, email, position, hire_date, dismissal_date, commission_percent)
VALUES
(1, 'Иванов', 'Иван', 'Иванович', '+79000000001', 'ivanov@sto.ru', 'master', '2023-01-10', NULL, 40),
(2, 'Петров', 'Петр', 'Петрович', '+79000000002', 'petrov@sto.ru', 'master', '2023-03-15', NULL, 35),
(3, 'Сидоров', 'Сергей', 'Сергеевич', '+79000000003', 'sidorov@sto.ru', 'master', '2022-05-01', '2024-12-31', 50),
(4, 'Смирнова', 'Анна', 'Павловна', '+79000000004', 'smirnova@sto.ru', 'manager', '2021-02-01', NULL, 0);

INSERT INTO clients (id, last_name, first_name, phone, email)
VALUES
(1, 'Кузнецов', 'Алексей', '+79000000011', 'kuznetsov@mail.ru'),
(2, 'Орлова', 'Мария', '+79000000012', 'orlova@mail.ru'),
(3, 'Соколов', 'Дмитрий', '+79000000013', 'sokolov@mail.ru');

INSERT INTO services (id, name, duration_min, price, description)
VALUES
(1, 'Замена масла', 30, 1500, 'Замена моторного масла и фильтра'),
(2, 'Диагностика ходовой части', 60, 2500, 'Проверка подвески и рулевого управления'),
(3, 'Замена тормозных колодок', 45, 2000, 'Замена передних тормозных колодок'),
(4, 'Развал-схождение', 40, 1800, 'Регулировка углов установки колес'),
(5, 'Шиномонтаж (4 колеса)', 40, 2000, 'Снятие, монтаж и балансировка 4 колес');

INSERT INTO master_services (master_id, service_id)
VALUES
(1, 1),
(1, 2),
(1, 3),
(2, 1),
(2, 2),
(2, 4),
(2, 5),
(3, 3),
(3, 4);

INSERT INTO master_shifts (master_id, work_date, start_time, end_time)
VALUES
(1, '2025-05-10', '09:00', '18:00'),
(1, '2025-05-12', '09:00', '18:00'),
(2, '2025-05-11', '09:00', '18:00'),
(2, '2025-05-12', '09:00', '18:00'),
(3, '2024-11-20', '09:00', '18:00');

INSERT INTO appointments (id, client_id, master_id, start_datetime, end_datetime, status, notes)
VALUES
(1, 1, 1, '2025-05-12 09:00:00', '2025-05-12 10:30:00', 'planned', 'Замена масла и диагностика'),
(2, 2, 1, '2025-05-10 10:00:00', '2025-05-10 10:45:00', 'completed', 'Замена колодок'),
(3, 3, 2, '2025-05-11 12:00:00', '2025-05-11 12:40:00', 'completed', 'Развал-схождение'),
(4, 1, 3, '2024-11-20 14:00:00', '2024-11-20 15:25:00', 'completed', 'Историческая запись уволенного мастера'),
(5, 2, 2, '2025-05-12 15:00:00', '2025-05-12 15:30:00', 'cancelled', 'Клиент отменил запись');

INSERT INTO appointment_services (appointment_id, service_id, price_at_booking, duration_at_booking)
VALUES
(1, 1, 1500, 30),
(1, 2, 2500, 60),
(2, 3, 2000, 45),
(3, 4, 1800, 40),
(4, 3, 2000, 45),
(4, 4, 1800, 40),
(5, 1, 1500, 30);

INSERT INTO work_orders (id, appointment_id, client_id, master_id, completed_at, total_amount, notes)
VALUES
(1, 2, 2, 1, '2025-05-10 10:45:00', 2000, 'Работа выполнена'),
(2, 3, 3, 2, '2025-05-11 12:40:00', 1800, 'Работа выполнена'),
(3, 4, 1, 3, '2024-11-20 15:25:00', 3800, 'Исторический заказ-наряд'),
(4, NULL, 2, 1, '2025-05-12 16:30:00', 1500, 'Внеплановая работа без предварительной записи');

INSERT INTO work_order_items (work_order_id, service_id, quantity, price_at_performance, duration_min)
VALUES
(1, 3, 1, 2000, 45),
(2, 4, 1, 1800, 40),
(3, 3, 1, 2000, 45),
(3, 4, 1, 1800, 40),
(4, 1, 1, 1500, 30);

COMMIT;
