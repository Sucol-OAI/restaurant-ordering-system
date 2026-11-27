# Restaurant Ordering System Development Summary

## Project overview

The Restaurant Ordering System supports daily restaurant operations and serves as Group 01’s CS06 Object-Oriented Programming final project. Staff take dine-in and takeout orders for guest customers, record payments, track kitchen preparation and handoff, manage tables and the menu, and review operational and financial history.

The application uses Laravel 13 on PHP 8.3, Eloquent with Laragon MySQL 8.4, and Blade with CSS and JavaScript for the staff interface. Automated verification uses Pest and PHPUnit, with isolated SQLite and MySQL databases. The shared interface is responsive and supports light and dark themes. [Project README](../README.md) · [Approved design](../approved-design/index.html)

## Development history

| Stage | Completed work |
| --- | --- |
| **1** | Established the design foundation and initial interactive prototype for the existing ordering application. |
| **2** | Polished the design across staff interfaces and shared interactions. |
| **3** | Audited the application and prototype, including workflow behavior, role access, data presentation, responsiveness, and accessibility. |
| **4** | Turned audit findings into prioritized recommendations and an approval plan for implementation. |
| **5** | Refined the prototype’s checkout, reporting dates, dashboard scope, management filters, and preferences. Reduced the standalone preview payload and checked responsive and keyboard behavior. |
| **6** | Corrected the mobile Menu Items filter and Order Details focus restoration, then verified and finalized the prototype for approval. |
| **7** | Audited the running Laravel application against the approved prototype and identified the routes, business rules, and permissions to preserve during integration. |
| **8** | Integrated the approved Admin, Manager, and Cashier dashboards with application data, role-specific access, and operational metrics. |
| **9** | Integrated Create Order, Order Details, Staff Accounts, Menu Categories, and Table Management within the approved application design. The combined Stage 8–9 work strengthened active-account enforcement, financial reporting, and record preservation. Later Stage 9 work refined Reports and Activity Trail, including server-side pagination, long-range charts, browser printing, and the table occupancy and release workflow. |
| **10.0** | Reviewed Kitchen Display System (KDS) feasibility and established decisions for payment before preparation, kitchen permissions, synchronization, and notification and sound behavior. |
| **10.1** | Approved interactive proposals for the Kitchen Staff Dashboard and KDS, shared navigation and My Profile, and role-specific notification and sound interactions. Verified sound levels and independent mute and volume controls in the preview. |
| **10.2** | Implemented the Kitchen Staff role, payment-gated preparation, notification delivery rules, and workspace revisions. Backed up the operational data, migrated the authoritative SQLite records to Laragon MySQL, and verified record and financial integrity. |
| **10.3** | Delivered the Kitchen Staff Dashboard and KDS in Blade using live data. Preserved shared navigation and My Profile, corrected Kitchen Staff account management and historical item names, and implemented staff account deletion requests with Admin review. |
| **10.4** | Integrated revision-based synchronization across workspaces and notifications. Visibility-aware polling and retry backoff reduced unnecessary requests, while changes refreshed authorized content and preserved active work such as payment entry. |
| **10.5** | Verified integration, performance, security, and regressions. Corrected Reports creator eligibility while preserving historical attribution. Stage 10.5.18 added an explicit Boolean guard to the deletion-request lookup and a regression test for the missing-record path. |
| **10.6** | Applied `Asia/Manila` business dates and display times while retaining UTC storage and MySQL session time. Verified midnight boundaries for dashboards, reports, and Activity Trail, and elapsed time in KDS. Renamed the Activity Trail heading to **Role** and retained its current-role explanation. |
| **11.0** | Audited the integrated system across workflows, security, data integrity, performance, and design fidelity. |
| **11.2** | Assessed the running application against the official CS06 assignment, including all four OOP principles in application code. This audit preceded the authorized corrections. |
| **11.1** | Resolved the six authorized security, validation, audit, seeding, and cleanup findings. |
| **11.3** | Resolved the seventh finding by extracting staff-account mutations into `StaffManagementService`. |
| **11.4** | Passed the final automated, MySQL, browser, and PHP checks. The project owner personally approved all three acceptance checks. |

The early stage briefs and repository history establish the sequence and major outcomes. Detailed execution records for every early prototype change and test were unavailable.

## Final implemented functionality

- **Roles and access.** Admin oversees staff, catalog, tables, orders, reporting, Activity Trail, and deletion reviews. Manager handles restaurant operations and authorized Cashier accounts, with scoped reporting and activity access. Cashier takes orders, records payment, manages handoff, and updates table occupancy. Kitchen Staff views the Kitchen Dashboard and KDS and handles preparation. Admin and Manager can also handle preparation. All four roles share My Profile and receive notifications scoped to their access. [Application routes](../routes/web.php) · [Staff account service](../app/Services/StaffAccountAccess.php)
- **Orders, payments, and tables.** Staff order available items and variants for dine-in or takeout. Orders retain historical item names and prices. Cash records tender and change. GCash requires the exact total and a reference. Payment gates preparation, and the normal progression is Pending → Preparing → Ready → Completed, with cancellation controlled by status and permission. Successful dine-in orders occupy the selected table. Authorized staff release it explicitly after active orders close. [Order service](../app/Services/OrderService.php) · [Payment service](../app/Services/PaymentService.php) · [Table status service](../app/Services/TableStatusService.php)
- **Operational oversight.** The system provides role-specific dashboards, menu item and category management, staff account controls, KDS queues, a notification bell and history, and independent interface and notification sound preferences. Reports cover sales and order trends, payment records, and menu performance with filters and printable output. Activity Trail records authorized events. Staff can submit or withdraw eligible deletion requests, and Admin review protects account continuity and historical records. [Reporting and dashboard queries](../app/Services/RestaurantReadService.php) · [Order notifications](../app/Services/OrderNotificationService.php) · [Deletion request service](../app/Services/AccountDeletionService.php)

## Architecture and OOP

Laravel routes, middleware, and policies enforce access on the server. Controllers handle request validation and responses, Blade renders the interface, and Eloquent models map persisted business data. Services coordinate order, payment, and staff operations. MySQL transactions, row locks, stale-state checks, and order submission keys protect concurrent updates and repeated submissions. `StaffManagementService` owns transactional staff creation, updates, status changes, and authorized deletion, including continuity checks and audit recording. The controller retains HTTP responsibilities. [Routes](../routes/web.php) · [Restaurant controller](../app/Http/Controllers/RestaurantController.php) · [Staff management service](../app/Services/StaffManagementService.php) · [Migrations](../database/migrations/)

| OOP principle | Application example |
| --- | --- |
| **Encapsulation** | `OrderCalculator` keeps line items and subtotal private and validates additions through `addItem()`. [Order calculator](../app/Domain/Orders/OrderCalculator.php) |
| **Inheritance** | `CashPayment` and `GCashPayment` extend the abstract `PaymentMethod` and reuse its amount coverage check. [Payment base class](../app/Domain/Payments/PaymentMethod.php) · [Cash](../app/Domain/Payments/CashPayment.php) · [GCash](../app/Domain/Payments/GCashPayment.php) |
| **Polymorphism** | `PaymentService` selects the applicable implementation and invokes the same `process()` method for either payment type. [Payment service](../app/Services/PaymentService.php) |
| **Abstraction** | `PaymentMethodInterface` defines the processing contract. The implementations own the cash change and GCash reference rules. [Payment interface](../app/Domain/Payments/PaymentMethodInterface.php) |

## Final audit and corrections

| Finding | Issue and resolution |
| --- | --- |
| **SEC-01** | Public password reset responses could reveal account eligibility. They now return a common acknowledgement with per-IP request throttling and existing broker token safeguards. |
| **SEC-02** | Earlier sessions could survive a successful password reset. Successful resets now rotate the remember token and revoke the affected account’s database sessions. Failed resets preserve sessions. |
| **SYS-01** | Accepted inputs and computed values could exceed MySQL precision or range. Quantity, price, totals, tender, and change now receive schema-aligned validation before persistence. A rejected operation leaves no partial effects. |
| **AUD-01** | Staff role and status audit coverage was incomplete. Actual role changes and activations now write audit events in the staff transaction. Ordinary deactivation retains its existing event with clearer change detail and avoids duplicate events. |
| **SEC-03** | Normal database seeding could create privileged demo accounts with fixed credentials. Demo accounts now require an explicit seeder limited to local or test environments. New non-demo installations can bootstrap the first Admin through a private interactive prompt. |
| **QA-01** | Removed an unused import from `OrderCalculatorTest` and preserved its exception checks. |
| **MVC-01** | Staff account mutations previously lived in the controller. They now use `StaffManagementService` with the established permissions, transactions, and history rules. |

## Final testing and verification

| Evidence | Verified result |
| --- | --- |
| **Final automated suite** | **215 tests and 2,877 assertions**, with **zero failures, errors, or skips**. The suite included all **23 existing MySQL-specific cases** and the Stage 10.5.18 regression. |
| **Focused MySQL rerun** | All **16 new correction cases** passed on isolated MySQL with **185 assertions**. These cases also appear in the final suite count. [Correction tests](../tests/Feature/StageElevenCorrectionsTest.php) |
| **Chrome verification** | All **14 targeted agent-performed checks** passed, covering reset acknowledgement, payment validation, Admin staff changes and activity records, Manager activity visibility, and selected responsive and theme behavior. |
| **PHP checks** | PHP syntax checks and Laravel Pint passed for all **19 changed PHP files**. |
| **Personal acceptance** | The project owner approved all three checks covering password reset acknowledgement, payment validation, and staff administration and audit behavior. All **seven authorized findings** were resolved. |

Earlier verification milestones included **199 tests and 2,692 assertions** at the accepted Stage 10.6 baseline and **18 focused tests and 198 assertions** during the Stage 11 audit. These are separate checkpoints.

## Final development status

Stages **1 through 11.4 are complete and personally accepted**. The CS06 technical review found that the application demonstrated the required module breadth, related database tables and business classes, role separation, CRUD operations, reporting, and an end-to-end ordering workflow. The application code demonstrates encapsulation, inheritance, polymorphism, and abstraction.

Final Git reconciliation and individual contribution verification remain pending. Independent groupmate verification and official academic submission materials remain separate from this acceptance. External email delivery and behavior in other deployment environments remain unverified.

Deferred work includes secondary identifiers for same-name menu items (UX09), Reports tab URL and reload persistence enhancements (UX10), expanded historical Activity Trail metadata (UX14), and the environment follow-up (ENV-01).
