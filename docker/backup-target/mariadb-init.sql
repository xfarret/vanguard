CREATE TABLE products (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL);
INSERT INTO products (name) VALUES ('Disque'), ('Bande'), ('Nuage');
CREATE TABLE sessions (id INT AUTO_INCREMENT PRIMARY KEY, payload TEXT);
INSERT INTO sessions (payload) VALUES ('à exclure');
