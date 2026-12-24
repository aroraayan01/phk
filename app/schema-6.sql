-- Version 6: reviews, returning part of an order, invoices that keep what they said.
-- SQLite gives a deleted product's number to the next one, so old orders must let go of products that are gone.
UPDATE order_items SET product_id = NULL WHERE product_id NOT IN (SELECT id FROM products);
ALTER TABLE invoices ADD COLUMN data TEXT NOT NULL DEFAULT '';          -- who sold it, the lines and the rates on the day it was made
ALTER TABLE orders ADD COLUMN split_from TEXT NOT NULL DEFAULT '';      -- the order this part was taken out of, for a return
CREATE TABLE reviews (
  id INTEGER PRIMARY KEY, product_id INTEGER NOT NULL REFERENCES products(id) ON DELETE CASCADE, order_ref TEXT NOT NULL,
  name TEXT NOT NULL, city TEXT NOT NULL DEFAULT '', stars INTEGER NOT NULL CHECK (stars BETWEEN 1 AND 5), text TEXT NOT NULL DEFAULT '', reply TEXT NOT NULL DEFAULT '',
  status TEXT NOT NULL DEFAULT 'pending',              -- pending, shown, hidden
  at TEXT NOT NULL DEFAULT (datetime('now')), UNIQUE (order_ref, product_id));
CREATE INDEX reviews_p ON reviews (product_id, status);
