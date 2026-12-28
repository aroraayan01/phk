# pagalhaikya.com

A leather shop where you bargain with a talking wallet.

- `site/` is the only folder the web can see: the shop, `/admin/` and the small API it uses.
- `app/` is the back end: plain PHP 8.1+ and SQLite, no framework.
- `studio/` makes the pictures in Blender 4.1 (`grain.py` once, then `wallet.py`, `products.py`), then `node studio/pack.mjs` converts them.

## Where things live
- Products, prices, stock, orders and settings are in the database, edited in `/admin/`.
- Order steps, delivery dates, courier links, exchanges and refund promises are in `app/journey.php`.
- Customers sign in with a code sent by email, so that only works if the server can send mail.
- Everything the wallet says is in `site/js/data.js`.
- On the server the database is in `~/phk-data/`, outside the website. Uploaded photos are in `site/uploads/`. Neither is in git, so back both up.

## Run it here
    PHK_DATA=/some/empty/folder php -S 127.0.0.1:8181 -t site
    PHK_DATA=/some/empty/folder php bin/create-admin.php you@example.com "Your Name"

## Test it
    sh test/run.sh      (set PHP=/path/to/php if it is not on the PATH)
    node test/cashfree.mjs 8199     a pretend Cashfree; start the shop with PHK_CF=http://127.0.0.1:8199 to try paying by hand
    sh test/walk.sh     every kind of login, a whole life of orders, returns, refunds, reviews, tracking, exchanges, help and customer login

## Backups
The shop copies its database once a day into `phk-data/backups` and keeps 14. The owner can download them, and the product photos, under Team > Backups.
To go back to one: close the shop in Settings, then in `phk-data` replace `phk.sqlite` with the copy and delete `phk.sqlite-wal` and `phk.sqlite-shm` if they are there.

## Update the server (WHM Terminal)
    su -s /bin/bash bookmyvessel -c 'cd ~/public_html/pagalhaikya.com && git pull'

Locked out? Run `php bin/set-password.php "new password"`. With one login, the sign-in page asks only for the password.

## Before opening the shop
- Replace the sample products, then tick "Open for orders" in Settings.
- Fill in the Policies part of Settings, read the five pages, then tick "Show the policy pages".
- Move the bargaining to the server: the lowest price is still visible to anyone who looks at the page's data. Orders below it are already refused.
- Send yourself a test order and check that its email arrives.
- Online payment goes through Cashfree (`app/pay.php`). The owner pastes the keys in Settings; they are kept in `phk-data/cashfree.json`, not in the database or its backups. With test keys only the team sees it. Without keys, orders are cash on delivery, and gifts are paid by UPI by hand (UPI ID in Settings). Courier steps are added by hand on the order page.
