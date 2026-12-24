-- Version 7: tracking steps, delivery dates, exchanges, help requests, customer logins, stock alerts, more photos.
ALTER TABLE order_events ADD COLUMN kind TEXT NOT NULL DEFAULT '';      -- '': the status changed. note: only for the team. Otherwise a step, see STEPS in journey.php
ALTER TABLE orders ADD COLUMN eta TEXT NOT NULL DEFAULT '';             -- the last day it should arrive, YYYY-MM-DD India time
ALTER TABLE orders ADD COLUMN track_url TEXT NOT NULL DEFAULT '';       -- the courier's own page for this parcel, if someone pasted one
ALTER TABLE orders ADD COLUMN want TEXT NOT NULL DEFAULT '';            -- a return: '' for the money back, exchange for another colour or size
ALTER TABLE orders ADD COLUMN want_ckey TEXT NOT NULL DEFAULT '';
ALTER TABLE orders ADD COLUMN want_size TEXT NOT NULL DEFAULT '';
ALTER TABLE orders ADD COLUMN exchange_ref TEXT NOT NULL DEFAULT '';    -- the order that replaced this one
ALTER TABLE orders ADD COLUMN exchange_of TEXT NOT NULL DEFAULT '';     -- the order this one replaces
CREATE INDEX orders_email ON orders (email COLLATE NOCASE);
ALTER TABLE products ADD COLUMN origin TEXT NOT NULL DEFAULT '';        -- country it was made in
ALTER TABLE categories ADD COLUMN size_help TEXT NOT NULL DEFAULT '';   -- how to pick a size
CREATE TABLE photos (id INTEGER PRIMARY KEY, product_id INTEGER NOT NULL REFERENCES products(id) ON DELETE CASCADE, img TEXT NOT NULL, flat INTEGER NOT NULL DEFAULT 0, sort INTEGER NOT NULL DEFAULT 0);
CREATE INDEX photos_p ON photos (product_id, sort);
CREATE TABLE stock_alerts (product_id INTEGER NOT NULL REFERENCES products(id) ON DELETE CASCADE, ckey TEXT NOT NULL, size TEXT NOT NULL DEFAULT '', email TEXT NOT NULL COLLATE NOCASE,
  at TEXT NOT NULL DEFAULT (datetime('now')), PRIMARY KEY (product_id, ckey, size, email));
CREATE TABLE tickets (
  id INTEGER PRIMARY KEY, ref TEXT NOT NULL UNIQUE, token TEXT NOT NULL UNIQUE, order_ref TEXT NOT NULL DEFAULT '', topic TEXT NOT NULL,
  name TEXT NOT NULL, phone TEXT NOT NULL DEFAULT '', email TEXT NOT NULL DEFAULT '' COLLATE NOCASE,
  status TEXT NOT NULL DEFAULT 'open',                 -- open: the shop has to answer. answered. closed.
  test INTEGER NOT NULL DEFAULT 0, at TEXT NOT NULL DEFAULT (datetime('now')), last_at TEXT NOT NULL DEFAULT (datetime('now')));
CREATE INDEX tickets_s ON tickets (status, last_at);
CREATE TABLE ticket_msgs (id INTEGER PRIMARY KEY, ticket_id INTEGER NOT NULL REFERENCES tickets(id) ON DELETE CASCADE, by_who TEXT NOT NULL DEFAULT '', text TEXT NOT NULL, at TEXT NOT NULL DEFAULT (datetime('now')));   -- by_who empty: the customer
CREATE INDEX ticket_msgs_t ON ticket_msgs (ticket_id, id);
CREATE TABLE login_codes (email TEXT PRIMARY KEY COLLATE NOCASE, hash TEXT NOT NULL, tries INTEGER NOT NULL DEFAULT 0, at TEXT NOT NULL DEFAULT (datetime('now')));
CREATE TABLE logins (hash TEXT PRIMARY KEY, email TEXT NOT NULL COLLATE NOCASE, at TEXT NOT NULL DEFAULT (datetime('now')));
