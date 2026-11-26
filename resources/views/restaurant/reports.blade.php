@extends('layouts.master')
@section('title', 'Reports')
@section('contents')
@php
    $netSales = $payments->sum(fn ($p) => (float) $p->amount_received - (float) $p->change_amount);
    $methodSummary = $payments
        ->groupBy('payment_method')
        ->map(function ($group) {
            $first = $group->first();
            return [
                'label' => $first->payment_method_label,
                'count' => $group->count(),
                'net_total' => $group->sum(fn ($p) => (float) $p->amount_received - (float) $p->change_amount),
            ];
        })
        ->sortByDesc('net_total');
@endphp

<h4>Operational Reports</h4>
<form method="GET" class="flex gap-3 mb-4">
    <label>From <input type="date" name="from" value="{{ $from }}" class="form-control"></label>
    <label>To <input type="date" name="to" value="{{ $to }}" class="form-control"></label>
    <button class="ti-btn ti-btn-primary self-end">Filter</button>
    <button type="button" onclick="window.print()" class="ti-btn ti-btn-secondary self-end">Print</button>
</form>

<div class="box mb-4">
    <div class="box-header">
        <h5>Sales Breakdown by Payment Method</h5>
    </div>
    <div class="box-body overflow-x-auto">
        <p class="mb-3">
            <strong>Net Total Sales: ₱{{ number_format($netSales, 2) }}</strong>
            ({{ $payments->count() }} paid {{ \Illuminate\Support\Str::plural('transaction', $payments->count()) }})
        </p>
        <table class="table">
            <thead>
                <tr>
                    <th>Payment Method</th>
                    <th>Transactions</th>
                    <th>Net Sales</th>
                </tr>
            </thead>
            <tbody>
                @forelse($methodSummary as $row)
                    <tr>
                        <td>{{ $row['label'] }}</td>
                        <td>{{ $row['count'] }}</td>
                        <td>₱{{ number_format($row['net_total'], 2) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="text-center py-3">No paid transactions in this date range.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="box mb-4">
    <div class="box-header">
        <h5>Daily Sales / Payment Log</h5>
    </div>
    <div class="box-body overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Order</th>
                    <th>Method</th>
                    <th>Reference / Approval</th>
                    <th>Tendered</th>
                    <th>Change</th>
                    <th>Net Paid</th>
                </tr>
            </thead>
            <tbody>
                @forelse($payments as $p)
                    <tr>
                        <td>{{ $p->paid_at?->format('Y-m-d H:i') }}</td>
                        <td>{{ $p->order->order_number }}</td>
                        <td>{{ $p->payment_method_label }}</td>
                        <td>{{ $p->reference_number ?: '—' }}</td>
                        <td>₱{{ number_format($p->amount_received, 2) }}</td>
                        <td>₱{{ number_format($p->change_amount, 2) }}</td>
                        <td><strong>₱{{ number_format((float) $p->amount_received - (float) $p->change_amount, 2) }}</strong></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center py-3">No payment records found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="box">
    <div class="box-header">
        <h5>Best-Selling Menu Items</h5>
    </div>
    <div class="box-body overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>Item</th>
                    <th>Quantity Sold</th>
                    <th>Revenue</th>
                </tr>
            </thead>
            <tbody>
                @forelse($best as $b)
                    <tr>
                        <td>{{ $b->item_name }}</td>
                        <td>{{ $b->quantity_sold }}</td>
                        <td>₱{{ number_format($b->revenue, 2) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="text-center py-3">No item sales in this date range.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection