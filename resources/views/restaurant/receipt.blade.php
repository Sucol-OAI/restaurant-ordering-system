<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>POS Receipt — {{ $order->order_number }}</title>
    <style>
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'Courier New', Courier, monospace;
            background: #e2e8f0;
            color: #0f172a;
            margin: 0;
            padding: 1.5rem 1rem;
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        .receipt-actions {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 1rem;
        }
        .receipt-btn {
            border: none;
            border-radius: 0.375rem;
            padding: 0.5rem 1rem;
            font-family: system-ui, sans-serif;
            font-size: 0.875rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
        }
        .receipt-btn-primary {
            background: #2563eb;
            color: #ffffff;
        }
        .receipt-btn-secondary {
            background: #ffffff;
            color: #0f172a;
            border: 1px solid #cbd5e1;
        }
        .receipt-paper {
            width: 80mm;
            background: #ffffff;
            padding: 14px 12px;
            box-shadow: 0 10px 25px rgba(15, 23, 42, 0.15);
            font-size: 12px;
            line-height: 1.45;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .bold { font-weight: 700; }
        .store-title {
            font-size: 16px;
            font-weight: 700;
            letter-spacing: 0.5px;
            margin: 0;
        }
        .divider {
            border-top: 1px dashed #334155;
            margin: 8px 0;
        }
        .meta-row, .total-row {
            display: flex;
            justify-content: space-between;
            gap: 8px;
        }
        table.items {
            width: 100%;
            border-collapse: collapse;
            margin: 4px 0;
        }
        table.items th, table.items td {
            padding: 3px 0;
            vertical-align: top;
        }
        table.items th {
            border-bottom: 1px dashed #334155;
            font-size: 11px;
            text-align: left;
        }
        .grand-total {
            font-size: 15px;
            font-weight: 700;
            margin-top: 4px;
        }
        .slip-badge {
            display: inline-block;
            border: 1px solid #0f172a;
            padding: 2px 6px;
            font-size: 11px;
            font-weight: 700;
            margin-top: 4px;
        }
        @media print {
            @page {
                size: 80mm auto;
                margin: 0;
            }
            body {
                background: #ffffff;
                padding: 0;
            }
            .receipt-actions {
                display: none !important;
            }
            .receipt-paper {
                width: 80mm;
                box-shadow: none;
                padding: 8px 10px;
            }
        }
    </style>
</head>
<body>
    <div class="receipt-actions">
        <button type="button" class="receipt-btn receipt-btn-primary" onclick="window.print()">Print POS Receipt</button>
        <a href="{{ route('restaurant.orders') }}" class="receipt-btn receipt-btn-secondary">Back to Orders</a>
    </div>

    <div class="receipt-paper">
        <div class="text-center">
            <p class="store-title">{{ strtoupper(config('app.name', 'RESTAURANT POS')) }}</p>
            <div>Official Payment Confirmation Slip</div>
            <div class="slip-badge">{{ strtoupper($order->payment->payment_method_label) }} RECEIPT</div>
        </div>

        <div class="divider"></div>

        <div class="meta-row">
            <span>Order No:</span>
            <span class="bold">{{ $order->order_number }}</span>
        </div>
        <div class="meta-row">
            <span>Date/Time:</span>
            <span>{{ ($order->payment->paid_at ?? now())->format('M d, Y h:i A') }}</span>
        </div>
        <div class="meta-row">
            <span>Order Type:</span>
            <span>{{ ucfirst(str_replace('_', ' ', $order->order_type)) }}</span>
        </div>
        <div class="meta-row">
            <span>Customer:</span>
            <span>{{ $order->customer_name ?: 'Walk-in' }}</span>
        </div>
        <div class="meta-row">
            <span>Cashier:</span>
            <span>{{ $order->cashier?->name ?? 'Counter Staff' }}</span>
        </div>

        <div class="divider"></div>

        <table class="items">
            <thead>
                <tr>
                    <th>Item</th>
                    <th class="text-center">Qty</th>
                    <th class="text-right">Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach($order->items as $line)
                    <tr>
                        <td>{{ $line->menuItem?->name ?? 'Menu Item' }}</td>
                        <td class="text-center">{{ $line->quantity }}</td>
                        <td class="text-right">₱{{ number_format((float) $line->subtotal, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="divider"></div>

        <div class="total-row grand-total">
            <span>TOTAL PAID</span>
            <span>₱{{ number_format((float) $order->total_amount, 2) }}</span>
        </div>
        <div class="meta-row" style="margin-top: 6px;">
            <span>Method:</span>
            <span class="bold">{{ $order->payment->payment_method_label }}</span>
        </div>
        <div class="meta-row">
            <span>Ref / Approval:</span>
            <span class="bold">{{ $order->payment->reference_number }}</span>
        </div>
        <div class="meta-row">
            <span>Status:</span>
            <span class="bold">PAID / VERIFIED</span>
        </div>

        <div class="divider"></div>

        <div class="text-center">
            <div>Thank you for dining with us!</div>
            <div style="font-size: 11px; margin-top: 2px;">Please keep this slip for your records.</div>
        </div>
    </div>
</body>
</html>