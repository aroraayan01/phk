-- Version 4: categories. The home page shows categories; opening one lists its products.
CREATE TABLE categories (
  id INTEGER PRIMARY KEY, slug TEXT NOT NULL UNIQUE, name TEXT NOT NULL, what TEXT NOT NULL DEFAULT '',   -- name: "Batua", what: "Wallets"
  says TEXT NOT NULL DEFAULT '', bg TEXT NOT NULL DEFAULT 'sky', img TEXT NOT NULL DEFAULT '', flat INTEGER NOT NULL DEFAULT 0,
  eyes TEXT NOT NULL DEFAULT '[]', active INTEGER NOT NULL DEFAULT 1, sort INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL DEFAULT (datetime('now')));
ALTER TABLE products ADD COLUMN category_id INTEGER;
CREATE INDEX products_cat ON products (category_id, sort);
