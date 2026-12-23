CREATE INDEX idx_bookings_area_id ON bookings(area_id,id);
CREATE INDEX idx_bookings_date ON bookings(due_date,id);
CREATE INDEX idx_bookings_title ON bookings USING gin(title gin_trgm_ops);
CREATE INDEX idx_bookings_user ON bookings(user_id);
CREATE INDEX idx_bookings_status_date ON bookings(status,due_date,id);
