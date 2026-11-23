'use strict';

// Fictional data shared by the six standalone views.
const dishes = {
    salmon: { name: 'Seared salmon', price: 690 },
    steak: { name: 'Grilled sirloin', price: 980 },
    pasta: { name: 'Wild mushroom pappardelle', price: 560 },
    salad: { name: 'Burrata and heirloom tomato', price: 420 },
    soup: { name: 'Roasted squash soup', price: 280 },
    dessert: { name: 'Dark chocolate tart', price: 320 },
    tea: { name: 'Jasmine iced tea', price: 160 },
};

function demoOrder(number, customer, type, time, status, selections, method, received, reference = '') {
    const items = selections.map(([dish, qty]) => ({ ...dishes[dish], qty }));
    const total = items.reduce((sum, item) => sum + item.price * item.qty, 0);
    return {
        id: `ORD-${number}`, customer, type, time, status, total, items,
        payment: method ? { method, received: received ?? total, change: (received ?? total) - total, reference } : null,
    };
}

window.PreviewData = {
    orders: [
        demoOrder(1048, 'M. Reyes', 'Dine-in', '12:42 PM', 'Pending', [['salmon', 1], ['tea', 2]]),
        demoOrder(1047, 'Walk-in', 'Takeout', '12:38 PM', 'Preparing', [['pasta', 1], ['soup', 1]], 'GCash', undefined, 'DEMO-7462'),
        demoOrder(1046, 'L. Cruz', 'Dine-in', '12:33 PM', 'Ready', [['steak', 1], ['salad', 1]], 'Cash', 1500),
        demoOrder(1045, 'A. Santos', 'Takeout', '12:29 PM', 'Completed', [['salmon', 2], ['tea', 2]], 'GCash', undefined, 'DEMO-7428'),
        demoOrder(1044, 'Walk-in', 'Dine-in', '12:18 PM', 'Pending', [['pasta', 1], ['dessert', 1]], 'Cash', 1000),
        demoOrder(1043, 'P. Lim', 'Takeout', '12:10 PM', 'Completed', [['salad', 1], ['dessert', 2]], 'Cash', 1100),
        demoOrder(1042, 'J. Navarro', 'Dine-in', '12:04 PM', 'Cancelled', [['steak', 1]]),
        demoOrder(1041, 'Walk-in', 'Dine-in', '11:56 AM', 'Completed', [['soup', 2], ['tea', 2]], 'GCash', undefined, 'DEMO-7401'),
    ],
    people: {
        admin: { name: 'Isabel Garcia', initials: 'IG', label: 'Admin' },
        manager: { name: 'Mateo Cruz', initials: 'MC', label: 'Manager' },
        cashier: { name: 'Lea Santos', initials: 'LS', label: 'Cashier' },
    },
    notifications: [
        { title: 'Order ORD-1046 is ready', detail: 'Dine-in · L. Cruz', time: '2 min ago', icon: 'check', read: false },
        { title: 'Payment recorded for ORD-1047', detail: 'GCash · ₱840.00', time: '6 min ago', icon: 'wallet', read: false },
        { title: 'Order ORD-1045 completed', detail: 'Takeout · A. Santos', time: '18 min ago', icon: 'orders', read: true },
    ],
};
