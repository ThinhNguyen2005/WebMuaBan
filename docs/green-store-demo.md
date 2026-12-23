# Local green-store demo

`data/seeds/green_storefront_demo.sql` is a guarded, explicit reset for the disposable `muabandocu_staging` database. It is not part of Docker initialization or normal migrations. The seed removes existing marketplace and demo business rows, then installs one admin, a curated green-store catalog, editorial content, promotions, newsletter state, and synthetic guest COD orders. It preserves schema/settings and geography tables; uploaded product files are not deleted. The seed uses a transaction and rolls back on SQL errors.

The target must already have the current schema, including `data/migrations/004_green_storefront.sql` for editorial content and `data/migrations/006_newsletter_subscriptions.sql` for newsletter subscribers. Review the SQL before running it. Do not point it at production.

## Install or reset

Take a full `mysqldump` backup first. From the repository root, copy the UTF-8 seed into the local database container and run it against the explicitly named staging database:

```powershell
docker cp data/seeds/green_storefront_demo.sql wmb_green-db-1:/tmp/green_storefront_demo.sql
docker exec wmb_green-db-1 sh -lc 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" muabandocu_staging < /tmp/green_storefront_demo.sql; result=$?; rm -f /tmp/green_storefront_demo.sql; exit $result'
```

The stored procedure refuses any database other than `muabandocu_staging`. The container-copy workflow avoids PowerShell native-pipe transcoding. Rebuild the local app image after pulling the product image files so the web container serves them. Invalidate PHP sessions in the local app container after reset because account and cart data has been replaced.

## Local demo account

The existing admin login remains `admin@webmuaban.local`; its password and recovery details remain in `D:\website\backups\wmb-green-demo-credentials.txt`. The seed recreates the admin as user ID `9001` with the same password hash. There is no seeded marketplace customer account; all sample orders are synthetic guest orders.

## Catalog, content, and dashboard data

Ten nature-inspired Vietnamese home and lifestyle products use stable IDs `101`–`110`, which match the homepage preview links. Product names and descriptions are written for their corresponding local photos in `public/assets/images/green-home/products/`; the canvas tote remains paired with `canvas-bag.jpg`. Product `106` is active with two units for low-stock QA. Product `110` is sold with zero stock and is not featured. Photo source and attribution details remain in [green-store-photo-sources.md](green-store-photo-sources.md). The home hero assets are `public/assets/images/green-home/hero.webp` and `hero-lifestyle.jpg`.

Three published articles cover woven storage, care for handmade ceramics, and choosing a potted plant. The active promotion codes are `MOCNHA12` (12%, max 50,000 VND, minimum 250,000 VND) and `GOCXANH15` (15%, max 75,000 VND, minimum 350,000 VND).

Four synthetic guest COD orders provide two paid/successful and two pending states for dashboard QA. Their order items match each subtotal. No VNPay orders or transactions are seeded. Products, categories, newsletter subscribers, prior orders, and dependent demo rows are reset together; product upload files are kept.

## Homepage QA

Check the storefront at desktop and mobile widths, including hero, product rail, category links, promotions, articles, image fallbacks, and keyboard focus. The product preview route is `/product?id=101`. Keep copy factual and do not add delivery, sustainability certification, or product guarantees beyond the seeded product descriptions.
