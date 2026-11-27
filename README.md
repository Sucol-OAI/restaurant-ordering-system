# Restaurant Ordering and Management System

A Laravel 13 application for Group 01’s CS06 OOP final project. It supports restaurant staff accounts, ordering, Cash and GCash payments, kitchen fulfillment, table management, reporting, and the Activity Trail.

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

## Staff setup

- For a disposable demo database, set `APP_ENV=local` or `APP_ENV=testing` and run `php artisan db:seed --class=DemoStaffSeeder`. Use the sample credentials defined in that seeder only for the demo.
- For a fresh non-demo installation, keep the staff directory empty and run `php artisan staff:bootstrap-admin` in an interactive terminal. Enter the first Admin’s name, email, and a private password at the prompts. Use Staff Accounts to add the other roles after signing in.

Run `php artisan serve` and open the local address it prints. Set `APP_URL` in `.env` to that address so uploaded images resolve correctly. The built assets support normal use without a separate Vite server. Run `npm run dev` if you are actively editing frontend assets. Run `php artisan queue:work` in a separate terminal when testing queued mail with the database queue.

## Automated tests

Run `php artisan test --compact` for the default suite, which uses SQLite in memory. The MySQL-specific tests are opt-in. Create and migrate two separate disposable schemas with names beginning `restaurant_stage102_` and `restaurant_stage10317_tests_`. Set `STAGE102_MYSQL_TEST_DATABASE` and `ACCOUNT_DELETION_TEST_DATABASE` to those names and set `STAGE102_MYSQL_WORKLOAD=1` to include the kitchen workload case. The kit for these MySQL tests expects a local Laragon-compatible test server on port 3306. Keep these schemas separate from the application database and all operational or legacy databases.

See the [development summary](docs/DEVELOPMENT_SUMMARY.md) for the project history and [approved design](approved-design/index.html) for the design reference.
