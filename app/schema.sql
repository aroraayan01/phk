-- Money is whole rupees. Times are UTC.
CREATE TABLE users (
  id INTEGER PRIMARY KEY, email TEXT NOT NULL UNIQUE COLLATE NOCASE, name TEXT NOT NULL, hash TEXT NOT NULL,
  last_login TEXT, created_at TEXT NOT NULL DEFAULT (datetime('now')));

CREATE TABLE attempts (what TEXT NOT NULL, ip TEXT NOT NULL, at TEXT NOT NULL DEFAULT (datetime('now')));
CREATE INDEX attempts_i ON attempts (what, ip, at);

CREATE TABLE settings (key TEXT PRIMARY KEY, value TEXT NOT NULL);

CREATE TABLE products (
  id INTEGER PRIMARY KEY, slug TEXT NOT NULL UNIQUE, name TEXT NOT NULL, what TEXT NOT NULL,
  price INTEGER NOT NULL, floor INTEGER NOT NULL,         -- floor: the lowest the wallet goes
  bg TEXT NOT NULL DEFAULT 'sky', says TEXT NOT NULL DEFAULT '', size TEXT NOT NULL DEFAULT '', fits TEXT NOT NULL DEFAULT '',
  eyes TEXT NOT NULL DEFAULT '[]',                        -- [x1, y1, x2, y2, radius] as shares of the picture
  sizes TEXT NOT NULL DEFAULT '[]', active INTEGER NOT NULL DEFAULT 1, sort INTEGER NOT NULL DEFAULT 0,
  sample INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL DEFAULT (datetime('now')));

CREATE TABLE colours (
  product_id INTEGER NOT NULL REFERENCES products(id) ON DELETE CASCADE, ckey TEXT NOT NULL, name TEXT NOT NULL, hex TEXT NOT NULL,
  img TEXT NOT NULL, flat INTEGER NOT NULL DEFAULT 0, sort INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (product_id, ckey));

-- no row: stock is not counted for that colour and size
CREATE TABLE stock (
  product_id INTEGER NOT NULL REFERENCES products(id) ON DELETE CASCADE, ckey TEXT NOT NULL, size TEXT NOT NULL DEFAULT '',
  qty INTEGER NOT NULL CHECK (qty >= 0), PRIMARY KEY (product_id, ckey, size));

CREATE TABLE orders (
  id INTEGER PRIMARY KEY, ref TEXT NOT NULL UNIQUE, token TEXT NOT NULL UNIQUE, once TEXT NOT NULL UNIQUE,
  name TEXT NOT NULL, phone TEXT NOT NULL, email TEXT NOT NULL DEFAULT '', line TEXT NOT NULL, landmark TEXT NOT NULL DEFAULT '',
  city TEXT NOT NULL, state TEXT NOT NULL, pincode TEXT NOT NULL,
  payment TEXT NOT NULL DEFAULT 'cod', subtotal INTEGER NOT NULL, delivery INTEGER NOT NULL, total INTEGER NOT NULL,
  status TEXT NOT NULL DEFAULT 'new', courier TEXT NOT NULL DEFAULT '', tracking TEXT NOT NULL DEFAULT '', note TEXT NOT NULL DEFAULT '',
  test INTEGER NOT NULL DEFAULT 0, ip TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL DEFAULT (datetime('now')));
CREATE INDEX orders_status ON orders (status, id);

-- a copy of what was bought, so later product edits never change old orders
CREATE TABLE order_items (
  id INTEGER PRIMARY KEY, order_id INTEGER NOT NULL REFERENCES orders(id) ON DELETE CASCADE, product_id INTEGER,
  name TEXT NOT NULL, what TEXT NOT NULL, ckey TEXT NOT NULL, colour TEXT NOT NULL, size TEXT NOT NULL DEFAULT '', img TEXT NOT NULL,
  qty INTEGER NOT NULL, list_price INTEGER NOT NULL, unit_price INTEGER NOT NULL);
CREATE INDEX order_items_o ON order_items (order_id);

CREATE TABLE order_events (
  id INTEGER PRIMARY KEY, order_id INTEGER NOT NULL REFERENCES orders(id) ON DELETE CASCADE, status TEXT NOT NULL,
  note TEXT NOT NULL DEFAULT '', by_who TEXT NOT NULL DEFAULT '', at TEXT NOT NULL DEFAULT (datetime('now')));
