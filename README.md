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

The Restaurant Ordering and Management System helps staff manage dine-in and takeout orders, record payments, coordinate kitchen preparation, and review restaurant activity.

### 1. Sign in

1. Open the application and enter your staff email and password.
2. Select **Sign in**. Your dashboard and navigation show the workspaces available to your role.
3. Open **My Profile** to update your account details, or use **Notifications** to review activity addressed to you.

| Role | Main responsibilities |
| --- | --- |
| Admin | Manage staff, catalog records, and tables. Review reports, the Activity Trail, and account-deletion requests. |
| Manager | Oversee restaurant operations, manage eligible Cashier accounts, maintain the catalog, and review reports. |
| Cashier | Take orders, record payments, complete customer handoffs, and manage table occupancy. |
| Kitchen Staff | View the kitchen queue and update preparation status. |

### 2. Set up the menu and tables

1. Open **Categories** to create or update menu categories.
2. Open **Menu Items** to add items, set prices, define size or other variants, and control availability.
3. Open **Tables** to review table status. Authorized staff can add or edit table records and change their availability.
4. Use search and filters to find records. If an item stops being offered, mark it unavailable so staff cannot add it to new orders.

### 3. Create an order

1. Open **Orders** and choose the new-order action.
2. Select **Dine-in** or **Takeout**. For dine-in, choose an eligible table.
3. Add menu items and quantities. Choose variants and enter preparation instructions when applicable. Enter the party size for dine-in or the number of people the customer says the order will serve for takeout.
4. Review the items and total, then save the order.
5. Open the saved order in **Orders** to review its details and track its status.

### 4. Record a payment

1. Open the saved order and choose its payment action.
2. For **Cash**, enter the amount received and verify the change shown by the system.
3. For **GCash**, confirm that the customer has made the transfer, then enter the exact order total and payment reference.
4. Confirm the payment and check that it appears in the order details. The system records the GCash payment details. The customer makes the transfer separately.

### 5. Prepare and hand off an order

1. Open the **Kitchen Display System** to see the preparation queue.
2. When work begins on a paid order, move it from **Pending** to **Preparing**.
3. Once the items are ready for handoff, mark the order **Ready**.
4. Counter staff mark the order **Completed** after handing it to the customer.
5. For dine-in, release the table from **Tables** once the party has left and all active orders for that table are closed.

### 6. Manage staff accounts

1. Open **Staff Accounts** as an Admin or Manager.
2. Create or edit an account within your role's permissions. Assign the appropriate role and activate or deactivate access as needed.
3. Eligible staff can submit or withdraw an account-deletion request from their profile. Admin reviews these requests from **Staff Accounts**.

### 7. Review reports and the Activity Trail

1. Admin and Manager use **Reports** for business or service reports. Cashiers use **My Reports** for their own orders.
2. Use **Customer Analytics** for recorded counts on completed orders. Dine-in and takeout are shown separately. The same party can be counted on multiple orders.
3. Admin and Manager see restaurant-wide **Payment mix** totals. Cashiers see totals for payments they recorded and a separate ledger for orders they created.
4. Select **Print report** to open a printable view with the applied filters.
5. Admin and Manager can use **Activity Trail** to find authorized events such as order creation, payment recording, and status changes.
