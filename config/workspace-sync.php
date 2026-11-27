<?php

return [
    'intervals' => [
        'kds_active' => max(1, (int) env('SYNC_KDS_ACTIVE_SECONDS', 5)),
        'kds_empty' => max(1, (int) env('SYNC_KDS_EMPTY_SECONDS', 15)),
        'kitchen_dashboard' => max(1, (int) env('SYNC_KITCHEN_DASHBOARD_SECONDS', 60)),
        'order_details' => max(1, (int) env('SYNC_ORDER_DETAILS_SECONDS', 10)),
        'orders' => max(1, (int) env('SYNC_ORDERS_SECONDS', 15)),
        'cart_tables' => max(1, (int) env('SYNC_CART_TABLES_SECONDS', 10)),
        'tables' => max(1, (int) env('SYNC_TABLES_SECONDS', 30)),
    ],
    'notifications' => [
        'cashier' => max(1, (int) env('SYNC_CASHIER_NOTIFICATIONS_SECONDS', 15)),
        'kitchen_staff' => max(1, (int) env('SYNC_KITCHEN_NOTIFICATIONS_SECONDS', 15)),
        'admin' => max(1, (int) env('SYNC_ADMIN_NOTIFICATIONS_SECONDS', 30)),
        'manager' => max(1, (int) env('SYNC_MANAGER_NOTIFICATIONS_SECONDS', 30)),
    ],
    'retry_base' => 2,
    'retry_max' => 60,
];
