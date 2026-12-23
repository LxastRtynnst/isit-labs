INSERT INTO users (name, email, role, password_hash) VALUES
('Анна Петрова', 'anna@example.com', 'manager', '$2y$10$pKXe.fBfSgwzJH55xSvR6eT1pBRgGQ6uBKZvEeg.1bJLB5xbTH//a'),
('Иван Сидоров', 'ivan@example.com', 'user', '$2y$10$pKXe.fBfSgwzJH55xSvR6eT1pBRgGQ6uBKZvEeg.1bJLB5xbTH//a');

INSERT INTO areas (name, description, area_type) VALUES
('Футбольное поле №1', 'Газон, 22 игрока', 'football'),
('Теннисный корт №2', 'Грунт, 4 игрока', 'tennis');

INSERT INTO bookings (area_id, user_id, title, status, priority, due_date) VALUES
(1, 1, 'Утренняя игра', 'confirmed', 'high', '2026-10-15'),
(2, 2, 'Тренировка', 'new', 'medium', '2026-10-16');