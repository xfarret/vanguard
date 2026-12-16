CREATE TABLE products (id serial PRIMARY KEY, name text NOT NULL);
INSERT INTO products (name) VALUES ('Disque'), ('Bande'), ('Nuage');
CREATE TABLE sessions (id serial PRIMARY KEY, payload text);
INSERT INTO sessions (payload) VALUES ('à exclure');
