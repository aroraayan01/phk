# pagalhaikya.com storefront

A leather shop where you bargain with a talking wallet.

- `site/` is the website. Plain HTML, CSS and JavaScript, no build step.
- `node serve.mjs` previews it at http://localhost:8180
- `site/js/data.js` has the products, prices, lowest prices and everything the wallet says.
- `studio/` makes the pictures in Blender 4.1 (`grain.py` once, then `wallet.py`, `products.py`), then `node studio/pack.mjs` converts them.

## Before launch
- Product names, prices, lowest prices, sizes and "Pure leather" are placeholders to confirm.
- Product pictures are 3D stand-ins. Replace the files in `site/img/p/` (900 x 1000, transparent WebP) with real photos.
- Bargaining has to move to a server before checkout opens.
- Checkout, payments, orders, accounts and the legal pages are not built.
