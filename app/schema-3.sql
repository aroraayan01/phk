-- Version 3: team roles, sellers, stock history, coupons, returns and refunds, invoices, visitors.
-- Money is whole rupees. Times are UTC unless a column says otherwise.

-- owner: everything. staff: only the areas ticked for them. seller: only their own products and orders.
ALTER TABLE users ADD COLUMN role TEXT NOT NULL DEFAULT 'owner';
ALTER TABLE users ADD COLUMN areas TEXT NOT NULL DEFAULT '[]';
ALTER TABLE users ADD COLUMN seller_id INTEGER;
ALTER TABLE users ADD COLUMN disabled INTEGER NOT NULL DEFAULT 0;      -- 1: cannot sign in
ALTER TABLE users ADD COLUMN seen_at TEXT;

CREATE TABLE sellers (
  id INTEGER PRIMARY KEY, name TEXT NOT NULL, person TEXT NOT NULL DEFAULT '', phone TEXT NOT NULL DEFAULT '', email TEXT NOT NULL DEFAULT '',
  city TEXT NOT NULL DEFAULT '', state TEXT NOT NULL DEFAULT '', address TEXT NOT NULL DEFAULT '', gstin TEXT NOT NULL DEFAULT '',
  about TEXT NOT NULL DEFAULT '',                      -- what they make, from the application form
  commission INTEGER NOT NULL DEFAULT 20,              -- percent of the item price the shop keeps
  pay_to TEXT NOT NULL DEFAULT '',                     -- UPI ID or bank details, as the seller gave them
  status TEXT NOT NULL DEFAULT 'active',               -- applied, active, paused, refused
  note TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL DEFAULT (datetime('now')));

ALTER TABLE products ADD COLUMN seller_id INTEGER;     -- empty: the shop's own
ALTER TABLE products ADD COLUMN review TEXT NOT NULL DEFAULT '';        -- '', pending, refused. Only '' is on sale.
ALTER TABLE products ADD COLUMN review_note TEXT NOT NULL DEFAULT '';
ALTER TABLE products ADD COLUMN cost INTEGER NOT NULL DEFAULT 0;        -- what one piece costs the shop
ALTER TABLE products ADD COLUMN hsn TEXT NOT NULL DEFAULT '4202';
ALTER TABLE products ADD COLUMN gst TEXT NOT NULL DEFAULT '';           -- percent; empty: the shop's default

ALTER TABLE stock ADD COLUMN sku TEXT NOT NULL DEFAULT '';
ALTER TABLE stock ADD COLUMN low_at INTEGER;           -- empty: the shop's default

-- every change to a stock count, and why
CREATE TABLE stock_moves (
  id INTEGER PRIMARY KEY, product_id INTEGER NOT NULL, ckey TEXT NOT NULL, size TEXT NOT NULL DEFAULT '',
  change INTEGER NOT NULL, qty_after INTEGER NOT NULL, why TEXT NOT NULL, ref TEXT NOT NULL DEFAULT '', by_who TEXT NOT NULL DEFAULT '',
  at TEXT NOT NULL DEFAULT (datetime('now')));
CREATE INDEX stock_moves_p ON stock_moves (product_id, id);

ALTER TABLE orders ADD COLUMN seller_id INTEGER;       -- who ships it; empty: the shop
ALTER TABLE orders ADD COLUMN basket TEXT NOT NULL DEFAULT '';          -- orders placed together share this
ALTER TABLE orders ADD COLUMN coupon TEXT NOT NULL DEFAULT '';
ALTER TABLE orders ADD COLUMN discount INTEGER NOT NULL DEFAULT 0;
ALTER TABLE orders ADD COLUMN return_reason TEXT NOT NULL DEFAULT '';
ALTER TABLE orders ADD COLUMN refund_to TEXT NOT NULL DEFAULT '';       -- UPI ID the customer gave for a refund
ALTER TABLE orders ADD COLUMN refund INTEGER NOT NULL DEFAULT 0;
ALTER TABLE orders ADD COLUMN refund_note TEXT NOT NULL DEFAULT '';
ALTER TABLE orders ADD COLUMN refunded_on TEXT NOT NULL DEFAULT '';     -- YYYY-MM-DD, India time
CREATE INDEX orders_basket ON orders (basket);
CREATE INDEX orders_seller ON orders (seller_id, id);
CREATE INDEX orders_phone ON orders (phone);

ALTER TABLE order_items ADD COLUMN fee INTEGER NOT NULL DEFAULT 0;      -- the shop's commission on a seller's item
ALTER TABLE order_items ADD COLUMN gst TEXT NOT NULL DEFAULT '';
ALTER TABLE order_items ADD COLUMN hsn TEXT NOT NULL DEFAULT '';
ALTER TABLE order_items ADD COLUMN sku TEXT NOT NULL DEFAULT '';

CREATE TABLE invoices (order_id INTEGER PRIMARY KEY REFERENCES orders(id) ON DELETE CASCADE, number TEXT NOT NULL UNIQUE, at TEXT NOT NULL DEFAULT (datetime('now')));

-- money paid to a seller (or, negative, received from one)
CREATE TABLE payouts (
  id INTEGER PRIMARY KEY, seller_id INTEGER NOT NULL, amount INTEGER NOT NULL, paid_on TEXT NOT NULL, ref TEXT NOT NULL DEFAULT '',
  note TEXT NOT NULL DEFAULT '', by_who TEXT NOT NULL DEFAULT '', at TEXT NOT NULL DEFAULT (datetime('now')));
CREATE INDEX payouts_s ON payouts (seller_id, paid_on);

CREATE TABLE coupons (
  code TEXT PRIMARY KEY COLLATE NOCASE, kind TEXT NOT NULL DEFAULT 'pct',  -- pct or flat
  value INTEGER NOT NULL, min_total INTEGER NOT NULL DEFAULT 0, max_off INTEGER NOT NULL DEFAULT 0,  -- 0: no cap
  uses INTEGER NOT NULL DEFAULT 0,                     -- how many orders can use it; 0: no limit
  per_phone INTEGER NOT NULL DEFAULT 1, stack INTEGER NOT NULL DEFAULT 0,  -- stack 1: also works on bargained prices
  ends TEXT NOT NULL DEFAULT '',                       -- last day it works, YYYY-MM-DD India time; empty: no end
  active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL DEFAULT (datetime('now')));

-- who did what in the admin
CREATE TABLE activity (id INTEGER PRIMARY KEY, user_id INTEGER, who TEXT NOT NULL, what TEXT NOT NULL, link TEXT NOT NULL DEFAULT '', ip TEXT NOT NULL DEFAULT '', at TEXT NOT NULL DEFAULT (datetime('now')));

-- one row per browser per day (India time). vid is a random number kept in the browser; no IP address is stored.
CREATE TABLE visitors (
  vid TEXT NOT NULL, day TEXT NOT NULL, first_at TEXT NOT NULL, seen_at TEXT NOT NULL, page TEXT NOT NULL DEFAULT '', product TEXT NOT NULL DEFAULT '',
  bag INTEGER NOT NULL DEFAULT 0, bag_value INTEGER NOT NULL DEFAULT 0, views INTEGER NOT NULL DEFAULT 0, haggles INTEGER NOT NULL DEFAULT 0,
  checkout INTEGER NOT NULL DEFAULT 0, source TEXT NOT NULL DEFAULT '', device TEXT NOT NULL DEFAULT '', PRIMARY KEY (vid, day));
CREATE INDEX visitors_seen ON visitors (seen_at);
CREATE TABLE product_views (day TEXT NOT NULL, slug TEXT NOT NULL, n INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (day, slug));
