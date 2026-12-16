PRAGMA foreign_keys = ON;
BEGIN TRANSACTION;

-- Справочники: гарантируем наличие нужных значений без привязки к id
INSERT OR IGNORE INTO occupations (name) VALUES ('student');
INSERT OR IGNORE INTO genres (name) VALUES ('Comedy'), ('Drama'), ('Sci-Fi');

-- 1. Пять новых пользователей: себя и 4 соседей по списку группы.
-- Замените ФИО/email/профессию на реальные данные вашей группы.
-- Дата регистрации берётся из системного времени.
INSERT INTO users (first_name, last_name, email, gender, register_date, occupation_id)
VALUES ('Vladislav', 'Mamulev', 'mamulev.vladislav@example.com', 'male', DATE('now','localtime'),
        (SELECT id FROM occupations WHERE name = 'student'));

INSERT INTO users (first_name, last_name, email, gender, register_date, occupation_id)
VALUES ('Ivan', 'Ivanov', 'ivanov.ivan@example.com', 'male', DATE('now','localtime'),
        (SELECT id FROM occupations WHERE name = 'student'));

INSERT INTO users (first_name, last_name, email, gender, register_date, occupation_id)
VALUES ('Petr', 'Petrov', 'petrov.petr@example.com', 'male', DATE('now','localtime'),
        (SELECT id FROM occupations WHERE name = 'student'));

INSERT INTO users (first_name, last_name, email, gender, register_date, occupation_id)
VALUES ('Anna', 'Sidorova', 'sidorova.anna@example.com', 'female', DATE('now','localtime'),
        (SELECT id FROM occupations WHERE name = 'student'));

INSERT INTO users (first_name, last_name, email, gender, register_date, occupation_id)
VALUES ('Elena', 'Kuznetsova', 'kuznetsova.elena@example.com', 'female', DATE('now','localtime'),
        (SELECT id FROM occupations WHERE name = 'student'));

-- 2. Три новых фильма разных жанров
INSERT INTO movies (title, year) VALUES ('Lab Movie Alpha', 2024);
INSERT INTO movie_genres (movie_id, genre_id)
SELECT (SELECT id FROM movies WHERE title = 'Lab Movie Alpha' AND year = 2024),
       (SELECT id FROM genres WHERE name = 'Comedy');

INSERT INTO movies (title, year) VALUES ('Lab Movie Beta', 2024);
INSERT INTO movie_genres (movie_id, genre_id)
SELECT (SELECT id FROM movies WHERE title = 'Lab Movie Beta' AND year = 2024),
       (SELECT id FROM genres WHERE name = 'Drama');

INSERT INTO movies (title, year) VALUES ('Lab Movie Gamma', 2024);
INSERT INTO movie_genres (movie_id, genre_id)
SELECT (SELECT id FROM movies WHERE title = 'Lab Movie Gamma' AND year = 2024),
       (SELECT id FROM genres WHERE name = 'Sci-Fi');

-- 3. Три новых отзыва от себя о добавленных фильмах
INSERT INTO ratings (user_id, movie_id, rating, timestamp)
SELECT (SELECT id FROM users WHERE email = 'mamulev.vladislav@example.com'),
       (SELECT id FROM movies WHERE title = 'Lab Movie Alpha' AND year = 2024),
       4.5,
       CAST(strftime('%s','now') AS INTEGER);

INSERT INTO ratings (user_id, movie_id, rating, timestamp)
SELECT (SELECT id FROM users WHERE email = 'mamulev.vladislav@example.com'),
       (SELECT id FROM movies WHERE title = 'Lab Movie Beta' AND year = 2024),
       5.0,
       CAST(strftime('%s','now') AS INTEGER);

INSERT INTO ratings (user_id, movie_id, rating, timestamp)
SELECT (SELECT id FROM users WHERE email = 'mamulev.vladislav@example.com'),
       (SELECT id FROM movies WHERE title = 'Lab Movie Gamma' AND year = 2024),
       3.5,
       CAST(strftime('%s','now') AS INTEGER);

COMMIT;
