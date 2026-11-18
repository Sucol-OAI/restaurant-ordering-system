# Quick Defense Cheat Sheet

**System:** Restaurant Ordering and Management System (Group 01)

**Problem solved:** Staff need one system to manage menu items, record customer orders and payments, track order preparation, and review sales.

**Users:** Admin and Cashier log in. Customers are guests; they do not create accounts.

**Modules:** Staff/User Management, Categories, Menu Management, Orders, Payments, Reports, Activity Trail. Login is security, not a counted module.

**Tables:** users, categories, menu_items, orders, order_items, payments, activity_logs.

**Main transaction:** Cashier selects items → system validates availability and quantity → calculates total → saves order and item price snapshots → cashier records Cash/GCash → system validates and saves payment → staff updates order status.

**OOP:**
- Encapsulation: `OrderCalculator` keeps `$lines` private and exposes validated methods.
- Abstraction: `PaymentMethodInterface` defines the common `process()` contract.
- Inheritance: `CashPayment` and `GCashPayment` extend abstract `PaymentMethod`.
- Polymorphism: `PaymentService` calls `process()` through the common interface; the selected payment class supplies its own behavior.

**MVC:** Route receives URL → middleware checks login/role → controller validates request → service/domain class applies business rules → Eloquent model reads/writes database → Blade view displays result.

**Reports:** Daily Sales / Payment Report; Best-Selling Menu Items.

**Important rules:** no empty order; only available items; quantity ≥ 1; cash ≥ total and change calculated; GCash needs reference and exact total; one payment per order; paid before preparation; only allowed status transitions.

**Defense reminder:** Be able to open the files and explain the code. Do not claim a test passes until you have run it.
