#!/bin/bash
chcp 65001

sqlite3 movies_rating.db < db_init.sql

echo "1. Найти все пары пользователей, оценивших один и тот же фильм. Устранить дубликаты, проверить отсутствие пар с самим собой. Для каждой пары указать имена пользователей и название фильма. Оставить первые 100 записей."
echo "--------------------------------------------------"
sqlite3 movies_rating.db -box -echo "
SELECT DISTINCT
    u1.name AS user1,
    u2.name AS user2,
    m.title
FROM ratings r1
JOIN ratings r2
    ON r1.movie_id = r2.movie_id
   AND r1.user_id < r2.user_id
JOIN users u1 ON u1.id = r1.user_id
JOIN users u2 ON u2.id = r2.user_id
JOIN movies m ON m.id = r1.movie_id
ORDER BY user1, user2, m.title
LIMIT 100;
"
echo " "

echo "2. Найти 10 самых свежих оценок от разных пользователей, вывести названия фильмов, имена пользователей, оценку, дату отзыва в формате ГГГГ-ММ-ДД."
echo "--------------------------------------------------"
sqlite3 movies_rating.db -box -echo "
WITH latest AS (
    SELECT
        r.*,
        ROW_NUMBER() OVER (
            PARTITION BY r.user_id
            ORDER BY r.timestamp DESC
        ) AS rn
    FROM ratings r
)
SELECT
    m.title,
    u.name AS user_name,
    l.rating,
    date(l.timestamp, 'unixepoch') AS rating_date
FROM latest l
JOIN users u ON u.id = l.user_id
JOIN movies m ON m.id = l.movie_id
WHERE l.rn = 1
ORDER BY l.timestamp DESC
LIMIT 10;
"
echo " "

echo "3. Вывести в одном списке все фильмы с максимальным средним рейтингом и все фильмы с минимальным средним рейтингом. Отсортировать по году выпуска и названию. В колонке Рекомендуем написать Да или Нет."
echo "--------------------------------------------------"
sqlite3 movies_rating.db -box -echo "
WITH avg_ratings AS (
    SELECT
        movie_id,
        AVG(rating) AS avg_rating
    FROM ratings
    GROUP BY movie_id
),
extremes AS (
    SELECT
        MAX(avg_rating) AS max_avg,
        MIN(avg_rating) AS min_avg
    FROM avg_ratings
)
SELECT
    m.title,
    m.year,
    ROUND(ar.avg_rating, 2) AS avg_rating,
    CASE
        WHEN ar.avg_rating = e.max_avg THEN 'Да'
        ELSE 'Нет'
    END AS \"Рекомендуем\"
FROM avg_ratings ar
JOIN movies m ON m.id = ar.movie_id
CROSS JOIN extremes e
WHERE ar.avg_rating = e.max_avg
   OR ar.avg_rating = e.min_avg
ORDER BY m.year, m.title;
"
echo " "

echo "4. Вычислить количество оценок и среднюю оценку, которую дали фильмам пользователи-женщины в период с 2010 по 2012 год."
echo "--------------------------------------------------"
sqlite3 movies_rating.db -box -echo "
SELECT
    COUNT(*) AS ratings_count,
    ROUND(AVG(r.rating), 2) AS avg_rating
FROM ratings r
JOIN users u ON u.id = r.user_id
WHERE u.gender = 'female'
  AND strftime('%Y', r.timestamp, 'unixepoch') BETWEEN '2010' AND '2012';
"
echo " "

echo "5. Составить список фильмов с указанием их средней оценки и места в рейтинге по средней оценке. Отсортировать по году выпуска и названию. Оставить первые 20 записей."
echo "--------------------------------------------------"
sqlite3 movies_rating.db -box -echo "
WITH avg_ratings AS (
    SELECT
        movie_id,
        AVG(rating) AS avg_rating
    FROM ratings
    GROUP BY movie_id
)
SELECT
    m.title,
    m.year,
    ROUND(ar.avg_rating, 2) AS avg_rating,
    RANK() OVER (ORDER BY ar.avg_rating DESC) AS rating_rank
FROM avg_ratings ar
JOIN movies m ON m.id = ar.movie_id
ORDER BY m.year, m.title
LIMIT 20;
"
echo " "

echo "6. Вывести список из 10 последних зарегистрированных пользователей в формате Фамилия Имя|Дата регистрации."
echo "--------------------------------------------------"
sqlite3 movies_rating.db -box -echo "
SELECT
    CASE
        WHEN instr(u.name, ' ') > 0 THEN
            substr(u.name, instr(u.name, ' ') + 1)
            || ' '
            || substr(u.name, 1, instr(u.name, ' ') - 1)
        ELSE u.name
    END
    || '|'
    || u.register_date AS user_info
FROM users u
ORDER BY u.register_date DESC
LIMIT 10;
"
echo " "

echo "7. С помощью рекурсивного CTE составить таблицу умножения для чисел от 1 до 10."
echo "--------------------------------------------------"
sqlite3 movies_rating.db -box -echo "
WITH RECURSIVE
nums(n) AS (
    SELECT 1
    UNION ALL
    SELECT n + 1 FROM nums WHERE n < 10
)
SELECT
    a.n || 'x' || b.n || '=' || (a.n * b.n) AS multiplication
FROM nums a
CROSS JOIN nums b
ORDER BY a.n, b.n;
"
echo " "

echo "8. С помощью рекурсивного CTE выделить все жанры фильмов, имеющиеся в таблице movies, каждый жанр в отдельной строке."
echo "--------------------------------------------------"
sqlite3 movies_rating.db -box -echo "
WITH RECURSIVE
split_genres(movie_id, genre, rest) AS (
    SELECT
        id,
        '',
        genres || '|'
    FROM movies
    WHERE genres IS NOT NULL
      AND genres <> ''
    UNION ALL
    SELECT
        movie_id,
        substr(rest, 1, instr(rest, '|') - 1),
        substr(rest, instr(rest, '|') + 1)
    FROM split_genres
    WHERE rest <> ''
)
SELECT DISTINCT genre
FROM split_genres
WHERE genre <> ''
ORDER BY genre;
"
echo " "
