@extends('layouts.master')
@section('title', 'Sales Reports')
@section('contents')
    <h4>Sales Reports</h4>
    @include('restaurant.partials.alerts')

    <div class="box mb-4">
        <div class="box-body">
            <form method="GET" action="{{ route('restaurant.reports') }}" class="grid md:grid-cols-4 gap-3 items-end">
                <div>
                    <label class="block text-sm font-semibold mb-1">From Date</label>
                    <input type="date" name="from" value="{{ $from }}" class="form-control">
                </div>
                <div>
                    <label class="block text-sm font-semibold mb-1">To Date</label>
                    <input type="date" name="to" value="{{ $to }}" class="form-control">
                </div>
                <div>
                    <label class="block text-sm font-semibold mb-1">Payment Method</label>
                    <select name="payment_method" class="form-control">
                        <option value="">All Payment Methods</option>
                        @foreach ($paymentMethods as $method)
                            <option value="{{ $method->value }}" @selected($selectedMethod === $method->value)>
                                {{ $method->label() }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="flex gap-2">
                    <button type="submit" class="ti-btn ti-btn-primary">Filter Report</button>
                    <a href="{{ route('restaurant.reports') }}" class="ti-btn ti-btn-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="grid md:grid-cols-2 gap-4 mb-4">
        <div class="box">
            <div class="box-body">
                <small class="text-muted">Total Net Sales ({{ $from }} to {{ $to }})</small>
                <h3 style="margin: 0.25rem 0 0; font-weight: 700;">₱{{ number_format((float) $totalSales, 2) }}</h3>
            </div>
        </div>
        <div class="box">
            <div class="box-body">
                <small class="text-muted">Paid Transactions</small>
                <h3 style="margin: 0.25rem 0 0; font-weight: 700;">{{ $payments->count() }}</h3>
            </div>
        </div>
    </div>

    <div class="box mb-4">
        <div class="box-header">
            <h5>Sales Breakdown by Payment Method</h5>
        </div>
        <div class="box-body overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>Payment Method</th>
                        <th>Category</th>
                        <th>Transactions</th>
                        <th>Net Sales</th>
                        <th>Share</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($methodBreakdown as $row)
                        @php
                            $share = $totalSales > 0 ? ($row->net_total / $totalSales) * 100 : 0;
                        @endphp
                        <tr>
                            <td><strong>{{ $row->label }}</strong></td>
                            <td>{{ $row->group }}</td>
                            <td>{{ $row->transaction_count }}</td>
                            <td><strong>₱{{ number_format($row->net_total, 2) }}</strong></td>
                            <td>{{ number_format($share, 1) }}%</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center py-3">No payments found for this filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="box mb-4">
        <div class="box-header">
            <h5>Paid Transactions</h5>
        </div>
        <div class="box-body overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>Paid At</th>
                        <th>Order No.</th>
                        <th>Cashier</th>
                        <th>Payment Method</th>
                        <th>Reference / Approval</th>
                        <th>Received</th>
                        <th>Change</th>
                        <th>Net Paid</th>
                        <th>Receipt</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($payments as $p)
                        @php
                            $netPaid = (float) $p->amount_received - (float) $p->change_amount;
                        @endphp
                        <tr>
                            <td>{{ $p->paid_at?->format('M d, Y h:i A') }}</td>
                            <td><strong>{{ $p->order?->order_number ?? '—' }}</strong></td>
                            <td>{{ $p->order?->cashier?->name ?? '—' }}</td>
                            <td><strong>{{ $p->payment_method_label }}</strong></td>
                            <td>{{ $p->reference_number ?: '—' }}</td>
                            <td>₱{{ number_format((float) $p->amount_received, 2) }}</td>
                            <td>₱{{ number_format((float) $p->change_amount, 2) }}</td>
                            <td><strong>₱{{ number_format($netPaid, 2) }}</strong></td>
                            <td>
                                @if ($p->order && $p->supportsPrintableReceipt())
                                    <a href="{{ route('restaurant.orders.receipt', $p->order) }}" target="_blank"
                                        class="ti-btn ti-btn-primary"
                                        style="display: inline-block; font-size: 0.75rem; padding: 0.25rem 0.55rem;">
                                        Print POS Receipt
                                    </a>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center py-4">No paid transactions found.</td>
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
                        <th>Item Name</th>
                        <th>Quantity Sold</th>
                        <th>Revenue</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($best as $item)
                        <tr>
                            <td><strong>{{ $item->item_name }}</strong></td>
                            <td>{{ $item->quantity_sold }}</td>
                            <td><strong>₱{{ number_format((float) $item->revenue, 2) }}</strong></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="text-center py-4">No menu sales found for this filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
