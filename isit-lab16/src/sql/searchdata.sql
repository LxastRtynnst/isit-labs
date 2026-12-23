-- Набор для замера по одинаковым данным в PostgreSQL и OpenSearch.
INSERT INTO bookings (area_id, user_id, title, status, priority, due_date)
SELECT 1 + (n / 7) % 2, 1 + n % 2,
       (ARRAY['Утренняя', 'Дневная', 'Вечерняя', 'Открытая', 'Плановая', 'Командная', 'Учебная'])[1 + n % 7]
       || ' ' || (ARRAY['тренировка', 'игра', 'бронь', 'встреча', 'разминка', 'сессия', 'эстафета', 'подготовка', 'практика', 'проба', 'квалификация'])[1 + (n / 7) % 11]
       || ' ' || (ARRAY['по футболу', 'по теннису', 'на поле', 'на корте', 'для команды'])[1 + (n / 77) % 5]
       || ' №' || n,
       (ARRAY['new', 'confirmed', 'cancelled'])[1 + (n / 3) % 3],
       (ARRAY['low', 'medium', 'high'])[1 + (n / 5) % 3],
       CURRENT_DATE + n % 180
FROM generate_series(1, :count) AS numbers(n);

ANALYZE bookings;
