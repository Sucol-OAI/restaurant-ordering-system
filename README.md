# Restaurant Ordering and Management System

A Laravel 13 / PHP / MySQL application for Group 01's CS06 Object-Oriented Programming final project.

## Current implementation scope
- Staff authentication; public registration is disabled.
- Admin and Cashier roles with server-side role middleware.
- Menu categories and menu item availability.
- Cashier order creation for dine-in and takeout; customer accounts are not required.
- Cash and GCash payment recording.
- Order status workflow and validation.
- Daily sales and best-selling menu reports.
- Activity log records for order and payment events.
- Seed data for initial testing.

## Requirements
- PHP 8.3+
- Composer
- Node.js and npm
- MySQL or MariaDB
- Laravel 13 compatible local environment (Laragon is suitable)

## Installation (Laragon / Windows)
1. Extract the project folder into `C:\laragon\www\approj`.
2. Open a terminal in that folder.
3. Install PHP dependencies: `composer install`.
4. Copy `.env.example` to `.env` if `.env` does not exist.
5. Generate the application key: `php artisan key:generate`.
6. Create a MySQL database named `restaurant_ordering`.
7. Update `.env` with `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=restaurant_ordering`, `DB_USERNAME=root`, and your local database password.
8. Run `php artisan migrate --seed`.
9. Install frontend dependencies and compile assets: `npm install` then `npm run build`.
10. Run `php artisan serve` or use Laragon's local virtual host.

Do not replace a working `.env` with the example file. Never commit `.env`, credentials, or production database data.

## Seed accounts
- Admin: `admin@restaurant.test` / `password`
- Cashier: `cashier@restaurant.test` / `password`

Change these passwords immediately in any shared/demo environment. These are development-only seed credentials.

## Useful commands
```bash
php artisan migrate
php artisan migrate:fresh --seed
php artisan test
php artisan route:list
php artisan optimize:clear
npm run build
```
`migrate:fresh` deletes existing database tables and data. Use it only on a disposable development database.

## Main code locations
- `app/Models`: Eloquent models and relationships.
- `app/Http/Controllers/RestaurantController.php`: HTTP actions; validates requests and delegates business operations.
- `app/Http/Middleware/RoleMiddleware.php`: role and active-account authorization.
- `app/Services`: order, payment, and audit workflow services.
- `app/Domain/Orders/OrderCalculator.php`: encapsulated order calculation.
- `app/Domain/Payments`: payment interface, abstract parent, and Cash/GCash implementations.
- `database/migrations`: relational schema.
- `database/seeders/DatabaseSeeder.php`: development seed data.
- `resources/views/restaurant`: restaurant pages.

## Important business rules
- Each order must contain at least one menu item.
- Only available menu items can be ordered.
- Quantity must be a positive integer.
- Menu item price is copied to `order_items.unit_price` at order time so future menu price changes do not rewrite old receipts.
- Cash received must cover the order total; change is calculated.
- GCash must have a reference number and match the exact total.
- An order may have only one payment record.
- Order status changes follow the allowed workflow in `OrderService`.
- Admin-only pages are protected by middleware; hiding a menu link is not security.

## Notes before submission
This is a working project foundation prepared from the supplied starter ZIP, not a substitute for group review and testing. Run migrations and tests in your local environment, verify every screen, add the final diagrams/screenshots, and make sure each member can explain and defend the code they personally contributed. See `docs/PROJECT_GUIDE.md`.
