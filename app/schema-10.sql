-- Version 10: online payment through Cashfree.
CREATE TABLE payments (                                   -- one Cashfree order. It covers every parcel of a checkout
  id INTEGER PRIMARY KEY, cf_order TEXT NOT NULL UNIQUE, basket TEXT NOT NULL, orders TEXT NOT NULL,   -- orders: JSON list of order ids
  amount INTEGER NOT NULL, live INTEGER NOT NULL, session TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'ACTIVE',                  -- ACTIVE, PAID, EXPIRED, TERMINATED. EXTRA: paid, but the orders were already paid
  cf_payment TEXT NOT NULL DEFAULT '', method TEXT NOT NULL DEFAULT '', bank_ref TEXT NOT NULL DEFAULT '',
  expires INTEGER NOT NULL, created_at TEXT NOT NULL DEFAULT (datetime('now')), paid_at TEXT);
CREATE INDEX payments_b ON payments (basket);
CREATE TABLE refunds (                                    -- money sent back through Cashfree. orders.refund says how much, this says how it went
  id TEXT PRIMARY KEY, order_id INTEGER NOT NULL REFERENCES orders(id) ON DELETE CASCADE, payment_id INTEGER NOT NULL REFERENCES payments(id), amount INTEGER NOT NULL,
  status TEXT NOT NULL DEFAULT 'SENDING',                 -- SENDING: no answer from Cashfree yet. PENDING, ONHOLD, PENDING_APPROVAL, SUCCESS. FAILED, CANCELLED, REJECTED: no money moved
  arn TEXT NOT NULL DEFAULT '', said TEXT NOT NULL DEFAULT '', at TEXT NOT NULL DEFAULT (datetime('now')), checked_at TEXT NOT NULL DEFAULT (datetime('now')));
CREATE INDEX refunds_o ON refunds (order_id);
CREATE INDEX refunds_s ON refunds (status, checked_at);
