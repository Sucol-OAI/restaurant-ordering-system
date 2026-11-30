# Restaurant Ordering and Management System

A Laravel 13 application for Group 01’s CS06 OOP final project. It supports restaurant staff accounts, ordering, Cash, e-wallet, debit card, and credit card payments, kitchen fulfillment, table management, reporting, and the Activity Trail.

## Local installation

Use PHP 8.3 or later with the MySQL PDO extension, Composer 2, MySQL 8.4, and Node.js 22.12 or later. The automated suite also uses the SQLite PDO and GD extensions.

1. From a fresh checkout, run `composer install` and `npm ci`.
2. Copy `.env.example` to `.env`. On PowerShell, run `Copy-Item .env.example .env`. On macOS or Linux, run `cp .env.example .env`.
3. Create a **new, empty** MySQL database. The template suggests `restaurant_ordering`. If that name already exists, create another database with a unique name. Set `DB_DATABASE` in `.env` to the new database and set the `DB_HOST`, `DB_PORT`, `DB_USERNAME`, and `DB_PASSWORD` for your local MySQL installation. Keep `DB_TIMEZONE=+00:00` for UTC storage. The application uses `Asia/Manila` for restaurant business dates.
4. Run the following from the project directory.

   ```sh
   php artisan key:generate
   php artisan migrate
   php artisan storage:link
   npm run build
   ```

   Run `php artisan db:seed` if you want the sample catalog, menu variants, and tables. The default seeder leaves the staff directory empty.

## User Manual

Task and What to do
Sign in and update a profile	Open the app and sign in with an active staff account. Use My Profile to edit personal settings. Use the notification bell or Notifications for activity addressed to the account.
Manage staff	As Admin or Manager, open Staff Accounts. Create or edit eligible accounts and use the status action to activate or deactivate them. Admin handles protected roles and account-deletion reviews.
Maintain catalog and tables	Use Categories, Menu Items, and Tables. Add records, adjust prices and availability, and use filters to find records. Admin can delete eligible entries. Release occupied tables through the table controls once all their active orders are closed.
Take an order	From Orders, open the new-order workspace. Choose Dine-in or Takeout. For Dine-in, select an eligible table. Select items, quantities, and any variants, then save. Open the order details to review the recorded total.
Record payment	Open the saved order and choose the payment action. For Cash, enter the tender and verify the change. For GCash, enter the exact total and the payment reference. Confirm payment before sending the order through preparation.
Prepare and hand off	Open the Kitchen Display System as Kitchen Staff, Admin, or Manager. Advance a paid order from Pending to Preparing, then Ready. Counter staff complete the order after handoff.
Report and audit	As Admin or Manager, open Reports, apply dates, and choose Sales, Menu Performance, or Payments. Use Print report to open the printable view. Use Activity Trail to search or filter the logged events available to your role.
