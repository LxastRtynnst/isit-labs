INSERT INTO bookings (area_id, user_id, title, status, priority, due_date)
SELECT 1 + n % 2,
       1 + (n / 2) % 2,
       'Демо-бронь №' || n,
       (ARRAY['new', 'confirmed', 'cancelled'])[1 + n % 3],
       (ARRAY['low', 'medium', 'high'])[1 + (n / 3) % 3],
       DATE '2026-10-01' + n % 365
FROM generate_series(1, 200000) AS numbers(n);

ANALYZE bookings;
