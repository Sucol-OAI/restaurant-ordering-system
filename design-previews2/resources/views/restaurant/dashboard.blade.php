@extends('layouts.master')
@section('title', 'Dashboard')
@section('contents')
    <h4>Dashboard</h4>
    @include('restaurant.partials.alerts')

    <div class="grid md:grid-cols-3 gap-4 mb-4">
        <div class="box">
            <div class="box-body">
                <small class="text-muted">Today's Net Sales</small>
                <h3 style="margin: 0.25rem 0 0; font-weight: 700;">₱{{ number_format((float) $sales, 2) }}</h3>
            </div>
        </div>
        <div class="box">
            <div class="box-body">
                <small class="text-muted">Today's Orders</small>
                <h3 style="margin: 0.25rem 0 0; font-weight: 700;">{{ $orders }}</h3>
            </div>
        </div>
        <div class="box">
            <div class="box-body">
                <small class="text-muted">Active / Pending Orders</small>
                <h3 style="margin: 0.25rem 0 0; font-weight: 700;">{{ $pending }}</h3>
            </div>
        </div>
    </div>

    <div class="box mb-4">
        <div class="box-header">
            <h5>Today's Sales by Payment Method</h5>
        </div>
        <div class="box-body overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>Payment Method</th>
                        <th>Category</th>
                        <th>Transactions</th>
                        <th>Net Sales</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($todayBreakdown as $row)
                        <tr>
                            <td><strong>{{ $row->label }}</strong></td>
                            <td>{{ $row->group }}</td>
                            <td>{{ $row->transaction_count }}</td>
                            <td><strong>₱{{ number_format($row->net_total, 2) }}</strong></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="text-center py-3">No paid transactions recorded today.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="box">
        <div class="box-header">
            <h5>Recent Orders</h5>
        </div>
        <div class="box-body overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>Order</th>
                        <th>Customer / Type</th>
                        <th>Cashier</th>
                        <th>Total</th>
                        <th>Status</th>
                        <th>Payment</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recent as $o)
                        <tr>
                            <td>
                                <strong>{{ $o->order_number }}</strong><br>
                                <small>{{ $o->ordered_at->format('M d, Y h:i A') }}</small>
                            </td>
                            <td>
                                {{ $o->customer_name ?: 'Walk-in' }}<br>
                                <small>{{ ucfirst(str_replace('_', ' ', $o->order_type)) }}</small>
                            </td>
                            <td>{{ $o->cashier?->name ?? '—' }}</td>
                            <td><strong>₱{{ number_format((float) $o->total_amount, 2) }}</strong></td>
                            <td>{{ ucfirst($o->status) }}</td>
                            <td>
                                @if ($o->payment)
                                    <div><strong>{{ $o->payment->payment_method_label }}</strong></div>
                                    @if ($o->payment->reference_number)
                                        <small style="display: block;">Ref: {{ $o->payment->reference_number }}</small>
                                    @endif
                                    @if ($o->payment->supportsPrintableReceipt())
                                        <a href="{{ route('restaurant.orders.receipt', $o) }}" target="_blank"
                                            class="ti-btn ti-btn-primary mt-1"
                                            style="display: inline-block; font-size: 0.75rem; padding: 0.25rem 0.55rem;">
                                            Print Receipt
                                        </a>
                                    @endif
                                @else
                                    <span class="text-muted">Unpaid</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-4">No orders yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
