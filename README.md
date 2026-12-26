# TS Shop — SaaS E-Commerce, Koombiyo COD & WhatsApp Bot Platform

## Features
- **Live Storefront (`index.php` / `index.html`)**: Fetches live products from `api/products.php`, supports 1-Click COD Checkout, Bank Slip Upload, and Shopping Bag.
- **Powerful Admin Panel (`/admin`)**: Password-protected (`admin123` default, change in Settings or `ADMIN_PASSWORD` env var). Upload product photos, edit/delete products, manage Koombiyo/Domex orders, and view Customers CRM.
- **GitHub Auto-Sync -> Railway Auto-Deploy**: Uploading a product photo or saving products commits `uploads/products/*` and `data/products_catalog.json` to your GitHub repo via `api/github_sync.php`, triggering Railway auto-deploy.
- **WhatsApp Business Bot (`/api/whatsapp_bot.php`)**: Connects to your Railway `whatsapp-api-server` to answer customer catalog/product/tracking queries automatically.
- **Browser Extension SaaS API (`/api/extension.php`)**: Secured with `X-API-Key` for connecting your Chrome Extension to Railway (`?action=products`, `?action=orders`, `?action=stats`, `POST ?action=quick_order`).

## Railway Deployment Steps
1. Push `ts-shop` to a new GitHub repository.
2. Create a new project on **Railway** -> **Deploy from GitHub repo**.
3. (Optional) Add a **Railway MySQL** service (automatically detected via `MYSQL_URL` / `MYSQLHOST`), or use built-in SQLite + GitHub Catalog Sync.
4. Set environment variables in Railway:
   - `ADMIN_PASSWORD` (your admin password)
   - `GITHUB_TOKEN`, `GITHUB_REPO` (`owner/repo`), `GITHUB_BRANCH` (`main`)
   - `WHATSAPP_API_URL` (e.g. `https://web-production-b6781.up.railway.app/send-message`)
   - `EXTENSION_API_KEY` (your secret key for the browser extension)
5. Add your **Custom Domain** in Railway Settings -> Networking -> Custom Domain.
