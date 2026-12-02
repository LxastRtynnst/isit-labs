EXPLAIN ANALYZE SELECT id, title FROM bookings WHERE area_id = 500;
CREATE INDEX idx_bookings_area_id ON bookings (area_id);
EXPLAIN ANALYZE SELECT id, title FROM bookings WHERE area_id = 500;

EXPLAIN ANALYZE SELECT id, title FROM bookings WHERE user_id = 100 AND status = 'confirmed';
CREATE INDEX idx_bookings_user_status ON bookings (user_id, status);
EXPLAIN ANALYZE SELECT id, title FROM bookings WHERE user_id = 100 AND status = 'confirmed';

EXPLAIN ANALYZE SELECT id, title, due_date FROM bookings WHERE status = 'new' ORDER BY due_date LIMIT 20;
CREATE INDEX idx_bookings_status_due_date ON bookings (status, due_date);
EXPLAIN ANALYZE SELECT id, title, due_date FROM bookings WHERE status = 'new' ORDER BY due_date LIMIT 20;