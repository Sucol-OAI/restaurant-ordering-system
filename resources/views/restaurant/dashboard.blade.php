@extends('layouts.master')
@section('title','Dashboard')
@section('contents')
<div class="page-header-breadcrumb mb-4"><h4>Restaurant Dashboard</h4><p>Overview of today's restaurant activity.</p></div>
<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
<div class="box"><div class="box-body"><p>Today's Sales</p><h3>₱{{ number_format($sales,2) }}</h3></div></div>
<div class="box"><div class="box-body"><p>Today's Orders</p><h3>{{ $orders }}</h3></div></div>
<div class="box"><div class="box-body"><p>Active Orders</p><h3>{{ $pending }}</h3></div></div></div>
<div class="box"><div class="box-header"><h5>Recent Orders</h5></div><div class="box-body overflow-x-auto"><table class="table"><thead><tr><th>Order #</th><th>Customer</th><th>Cashier</th><th>Total</th><th>Status</th><th>Payment</th></tr></thead><tbody>@forelse($recent as $o)<tr><td>{{ $o->order_number }}</td><td>{{ $o->customer_name ?: 'Walk-in' }}</td><td>{{ $o->cashier->name }}</td><td>₱{{ number_format($o->total_amount,2) }}</td><td>{{ ucfirst($o->status) }}</td><td>{{ $o->payment?->status ? ucfirst($o->payment->status) : 'Unpaid' }}</td></tr>@empty<tr><td colspan="6">No orders yet.</td></tr>@endforelse</tbody></table></div></div>
@endsection
