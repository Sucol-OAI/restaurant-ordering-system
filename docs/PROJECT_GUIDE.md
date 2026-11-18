# CS06 Final Project — Student Understanding Guide
## Project
**Restaurant Ordering and Management System** — Group 01. The system lets staff maintain the menu, enter customer orders, record payments, track order progress, and review sales. Customers are walk-in/guest users and do not need to register or log in.

## 1. What the professor is asking us to demonstrate
The assignment is not only asking for a website. It asks the group to analyze a real business problem, design the database and classes, build the application with Laravel MVC, apply the four OOP principles in our own business code, test business rules, document the system, and defend our design individually.

Minimum targets from the assignment:
- At least **5 functional modules**, excluding authentication.
- At least **5 meaningful application-specific classes**.
- At least **5 related business database tables**.
- **2 user roles** with different permissions.
- CRUD for at least **3 major entities**.
- At least one complete business transaction with enforced rules and valid state changes.
- Search, filtering, pagination, and error handling.
- **2 operational reports** with date filters and printable views.
- Responsive UI and automated tests for core business rules.
- Class Diagram and ERD that match the final code, plus an OOP mapping to exact files/classes/methods.

## 2. Our modules
1. **User Management** — Admin creates staff accounts, assigns Admin/Cashier role, and activates/deactivates accounts.
2. **Menu Category Management** — Admin adds and views menu categories.
3. **Menu Management** — Admin adds menu items, sets prices, and controls availability.
4. **Order Management** — Cashier creates dine-in/takeout orders, adds items and quantities, and tracks order status.
5. **Payment Management** — Cashier records Cash or GCash payments.
6. **Reports** — Admin reviews a date-filtered Daily Sales report and Best-Selling Menu Items report.
7. **Audit Trail** — Important order/payment events are logged with the staff member and timestamp.

Authentication is required for security but does **not** count as one of the five modules.

## 3. Roles and guest customers
- **Admin:** manages staff, categories, menu, reports, and audit logs; can also view and process orders.
- **Cashier:** creates orders, records payments, and updates order progress.
- **Customer:** no account and no login. A cashier records an optional customer name and the order type.

Authorization is checked on the server with `RoleMiddleware`; hiding an admin link in the sidebar is not sufficient protection.

## 4. Database overview
| Table | Purpose |
|---|---|
| `users` | Staff login, role, and active status |
| `categories` | Menu groupings |
| `menu_items` | Products offered by the restaurant |
| `orders` | Order header, cashier, order type, total, and status |
| `order_items` | Individual menu items and quantities in an order |
| `payments` | Payment method, amount, change, reference, and status |
| `activity_logs` | Record of important staff actions |

Relationships:
- One Category has many MenuItems; each MenuItem belongs to one Category.
- One User (cashier) can create many Orders; each Order has one cashier.
- One Order has many OrderItems; each OrderItem refers to one MenuItem.
- One Order has zero or one Payment; one Payment belongs to one Order.
- One User can create many ActivityLogs.

`order_items.unit_price` is a price snapshot. If an admin changes the menu price tomorrow, yesterday's order must still show the old price. Use decimal columns for money, not floating-point database columns.

## 5. End-to-end transaction
1. Cashier logs in.
2. Cashier selects dine-in or takeout and enters an optional customer name.
3. Cashier chooses one or more available menu items and positive quantities.
4. `OrderService` checks availability and uses `OrderCalculator` to calculate line subtotals and total.
5. The system saves the order and its order items in a database transaction.
6. Cashier selects Cash or GCash and records payment.
7. `PaymentService` selects the correct payment implementation, validates the payment, saves one payment, and records an activity log.
8. Staff updates the order through Pending → Preparing → Ready → Completed. Cancellation is allowed only from permitted earlier states.

Important validations:
- Empty orders are rejected.
- Unavailable items cannot be ordered.
- Quantity must be at least 1.
- Cash cannot be less than the total; change is returned.
- GCash requires a reference number and exact total.
- An order cannot receive a second payment.
- A cancelled order cannot be paid.
- Invalid status jumps are rejected.

## 6. OOP principles in our actual code
| Principle | Where to show it | How to explain |
|---|---|---|
| Encapsulation | `app/Domain/Orders/OrderCalculator.php`, private `$lines`, `addItem()`, `getSubtotal()`, `getTotal()` | The internal list is private. Other classes cannot freely change it; they use methods that validate quantity and price. |
| Abstraction | `app/Domain/Payments/PaymentMethodInterface.php` and abstract `PaymentMethod.php` | The application depends on a common payment contract rather than needing to know every payment detail. |
| Inheritance | `CashPayment` and `GCashPayment` extend `PaymentMethod` | Both child classes reuse the shared validation behavior from the parent class. |
| Polymorphism | `PaymentService::method()` returns `PaymentMethodInterface`; `pay()` calls `process()` | The service calls the same method through the common contract, while Cash and GCash execute their own implementation. |

Do not just memorize the definitions. Open the files, trace the method calls, and explain why this design is useful in this actual payment workflow. The assignment specifically says Laravel's built-in framework inheritance alone is not enough; the evidence must be our own application logic.

## 7. MVC request flow
**Browser → Route → Middleware → Controller → Service/Domain class → Model → Database → Blade view**

- **Model:** represents data and database relationships.
- **View:** displays pages and forms in Blade.
- **Controller:** receives the HTTP request, validates input, and selects the response.
- **Service/domain class:** contains business operations and rules that should not be placed in a large controller method.
- **Middleware:** checks whether a signed-in staff member has the correct role and active status.

Example: `POST /orders` is routed to `RestaurantController::createOrder()`. The controller validates input and calls `OrderService::create()`. The service checks menu availability, calculates totals, saves the order and items, and logs the event.

## 8. Reports
1. **Daily Sales / Payment Report:** date range, order, payment method, payment time, and sales total.
2. **Best-Selling Menu Items:** item name, quantity sold, and revenue over the selected date range.

Explain that reports help the owner understand sales performance and which menu items sell most.

## 9. Testing checklist before defense
Run `php artisan test`. The starter unit tests cover order calculation, invalid quantity, cash change, insufficient cash, and missing GCash reference. Add feature tests for the remaining workflows, then manually verify:
- Admin can access admin pages; cashier receives 403 on admin-only pages.
- Cashier can create an order with multiple items.
- Empty order, unavailable item, and zero quantity are rejected.
- Order total equals the sum of quantity × saved unit price.
- Insufficient cash is rejected and correct change is calculated.
- GCash without a reference number is rejected.
- Duplicate payment is rejected.
- Invalid order status transition is rejected.
- Reports filter by the selected date range.
- Pagination and search work.
- Deactivated staff cannot log in.

Add automated Pest/PHPUnit tests for these rules and record actual test results. Do not claim tests passed until the group runs them.

## 10. UML deliverables
- **ERD:** show all seven tables, primary keys, foreign keys, relationships, and cardinalities.
- **Class Diagram:** show the application classes, important attributes/methods, visibility, inheritance, interface implementation, and associations.
- Both diagrams must match the final implementation. If code changes, update the diagrams too.
- Add an OOP mapping table with the exact class/file/method for each principle (see Section 6).

## 11. Suggested defense structure
- 3 minutes: problem, objectives, and scope.
- 5 minutes: architecture, ERD, and Class Diagram.
- 10 minutes: live demonstration of staff login, menu setup, order, payment, status tracking, and reports.
- 7 minutes: OOP walkthrough — each principle shown in the source code.
- Remaining time: individual questions and debugging.

Likely questions:
- What is a class vs. an object?
- Where is your encapsulation and what invalid state does it prevent?
- Why do CashPayment and GCashPayment inherit from PaymentMethod?
- How does polymorphism work when PaymentService processes a payment?
- Trace one request from route to controller, service, model, and database.
- How do you prevent a cashier from opening admin pages?
- What happens if an item becomes unavailable while an order is being created?

## 12. Academic integrity and group contribution
The assignment requires verifiable individual contributions in Git history. Divide work, commit under each member's own account, and make sure every member understands the overall system. Disclose AI assistance if your instructor's policy requires it. Do not present generated code as work nobody reviewed; test it, understand it, and be ready to explain and modify it.

## 13. Current development accounts
The seeder creates `admin@restaurant.test` and `cashier@restaurant.test`, both with password `password`. These are for local development only. Change them before sharing or deploying the app.
