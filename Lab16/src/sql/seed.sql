INSERT INTO employees (name,email,role,password_hash) VALUES
('Анна Петрова','anna@example.com','manager','$2y$10$MR6Rb8Xjvy/Y6fBO.7olyOTGEZ7LY1A7IwRn.ongWgKO.gLtV/Vsa'),
('Игорь Смирнов','igor@example.com','user','$2y$10$MR6Rb8Xjvy/Y6fBO.7olyOTGEZ7LY1A7IwRn.ongWgKO.gLtV/Vsa'),
('Мария Волкова','maria@example.com','user','$2y$10$MR6Rb8Xjvy/Y6fBO.7olyOTGEZ7LY1A7IwRn.ongWgKO.gLtV/Vsa');
INSERT INTO categories (title,description) VALUES
('Компьютеры','Настольные компьютеры и ноутбуки'),
('Мониторы','Мониторы рабочих мест'),
('Принтеры','Принтеры и МФУ');
INSERT INTO equipment (category_id,employee_id,inventory_number,title,description,status) VALUES
(1,1,'INV-001','Компьютер Lenovo','Рабочее место руководителя','archived'),
(1,2,'INV-002','Ноутбук HP','Ноутбук сотрудника','in_repair'),
(1,3,'INV-003','Компьютер Dell','','in_use'),
(2,1,'INV-004','Монитор Dell','Монитор руководителя','archived'),
(2,2,'INV-005','Монитор Samsung','','in_repair'),
(2,3,'INV-006','Монитор LG','','in_use'),
(3,2,'INV-007','Принтер HP','','in_use');
