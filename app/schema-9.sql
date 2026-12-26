-- Version 9: gifts. The order's name, phone and email stay the buyer's; the address is where the gift goes.
ALTER TABLE orders ADD COLUMN gift INTEGER NOT NULL DEFAULT 0;
ALTER TABLE orders ADD COLUMN gift_fee INTEGER NOT NULL DEFAULT 0;      -- what the gift packing cost, already in the total
ALTER TABLE orders ADD COLUMN gift_name TEXT NOT NULL DEFAULT '';       -- who gets it
ALTER TABLE orders ADD COLUMN gift_phone TEXT NOT NULL DEFAULT '';
ALTER TABLE orders ADD COLUMN gift_note TEXT NOT NULL DEFAULT '';       -- what the card says
ALTER TABLE orders ADD COLUMN paid_on TEXT NOT NULL DEFAULT '';         -- payment = upi: the day the money came, YYYY-MM-DD. Nothing ships before that
ALTER TABLE orders ADD COLUMN paid_note TEXT NOT NULL DEFAULT '';
