@extends('layouts.master')
@section('title', 'Orders')
@section('contents')
@php
    $paymentGroups = $paymentGroups ?? \App\Domain\Payments\PaymentMethodType::grouped();
    $hasCustomQrPhImage = file_exists(public_path('images/qrph-merchant.png'));
@endphp

<style>
    .pos-modal-backdrop {
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.65);
        display: none;
        align-items: center;
        justify-content: center;
        z-index: 9999;
        padding: 1rem;
    }
    .pos-modal-backdrop.is-open {
        display: flex;
    }
    .pos-modal-card {
        background: #ffffff;
        color: #0f172a;
        width: 100%;
        max-width: 660px;
        max-height: 92vh;
        overflow-y: auto;
        border-radius: 0.75rem;
        box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.35);
    }
    .pos-modal-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 1rem 1.25rem;
        border-bottom: 1px solid #e2e8f0;
    }
    .pos-modal-body {
        padding: 1.25rem;
    }
    .pos-summary-banner {
        display: flex;
        justify-content: space-between;
        align-items: center;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 0.5rem;
        padding: 0.875rem 1rem;
        margin-bottom: 1rem;
    }
    .pos-total-display {
        font-size: 1.5rem;
        font-weight: 700;
        color: #15803d;
    }
    .pos-group-label {
        font-size: 0.75rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        margin: 0.75rem 0 0.4rem;
    }
    .pos-method-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(135px, 1fr));
        gap: 0.5rem;
    }
    .pos-method-btn {
        border: 2px solid #cbd5e1;
        background: #ffffff;
        color: #1e293b;
        border-radius: 0.5rem;
        padding: 0.6rem 0.75rem;
        font-size: 0.85rem;
        font-weight: 600;
        text-align: center;
        cursor: pointer;
        transition: all 0.15s ease;
    }
    .pos-method-btn:hover {
        border-color: #2563eb;
        background: #eff6ff;
    }
    .pos-method-btn.is-active {
        border-color: #2563eb;
        background: #2563eb;
        color: #ffffff;
    }
    .pos-qr-panel {
        display: none;
        margin-top: 1rem;
        padding: 1rem;
        border: 2px dashed #0284c7;
        border-radius: 0.75rem;
        background: #f0f9ff;
        text-align: center;
    }
    .pos-qr-badge {
        display: inline-block;
        background: #0369a1;
        color: #ffffff;
        font-size: 0.75rem;
        font-weight: 700;
        letter-spacing: 0.04em;
        padding: 0.25rem 0.65rem;
        border-radius: 999px;
        margin-bottom: 0.5rem;
    }
    .pos-qr-frame {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: #ffffff;
        padding: 0.75rem;
        border-radius: 0.5rem;
        border: 1px solid #bae6fd;
        margin: 0.5rem auto;
        min-width: 196px;
        min-height: 196px;
    }
    .pos-qr-frame img,
    .pos-qr-frame canvas {
        display: block;
        max-width: 180px;
        max-height: 180px;
    }
    .pos-quick-cash {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
        margin-top: 0.5rem;
    }
    .pos-bill-btn {
        border: 1px solid #cbd5e1;
        background: #f1f5f9;
        color: #0f172a;
        border-radius: 0.375rem;
        padding: 0.35rem 0.65rem;
        font-size: 0.8rem;
        font-weight: 600;
        cursor: pointer;
    }
    .pos-bill-btn:hover {
        background: #e2e8f0;
    }
    .pos-status-box {
        margin-top: 0.75rem;
        padding: 0.75rem 1rem;
        border-radius: 0.5rem;
        font-size: 0.9rem;
        font-weight: 600;
    }
    .pos-status-ok {
        background: #dcfce7;
        color: #166534;
        border: 1px solid #86efac;
    }
    .pos-status-short {
        background: #fee2e2;
        color: #991b1b;
        border: 1px solid #fca5a5;
    }
    .pos-status-info {
        background: #eff6ff;
        color: #1e40af;
        border: 1px solid #bfdbfe;
    }
    .pos-modal-footer {
        display: flex;
        justify-content: flex-end;
        gap: 0.5rem;
        padding: 1rem 1.25rem;
        border-top: 1px solid #e2e8f0;
        background: #f8fafc;
        border-bottom-left-radius: 0.75rem;
        border-bottom-right-radius: 0.75rem;
    }
</style>

<h4>Orders &amp; Payments</h4>
@include('restaurant.partials.alerts')

<div class="box mb-4">
    <div class="box-header">
        <h5>Create New Order</h5>
    </div>
    <div class="box-body">
        <form method="POST" action="{{ route('restaurant.orders.store') }}" class="grid md:grid-cols-4 gap-3">
            @csrf
            <input name="customer_name" value="{{ old('customer_name') }}" class="form-control" placeholder="Customer name (optional)">
            <select name="order_type" class="form-control" required>
                <option value="dine_in" @selected(old('order_type') === 'dine_in')>Dine-in</option>
                <option value="takeout" @selected(old('order_type') === 'takeout')>Takeout</option>
            </select>
            @for($n = 0; $n < 3; $n++)
                <div>
                    <select name="items[{{ $n }}][menu_item_id]" class="form-control">
                        <option value="">Menu item {{ $n + 1 }}</option>
                        @foreach($menuItems as $m)
                            <option value="{{ $m->id }}" @selected(old("items.$n.menu_item_id") == $m->id)>
                                {{ $m->name }} — ₱{{ number_format($m->price, 2) }}
                            </option>
                        @endforeach
                    </select>
                    <input type="number" name="items[{{ $n }}][quantity]" value="{{ old("items.$n.quantity") }}" class="form-control mt-1" min="1" placeholder="Quantity">
                </div>
            @endfor
            <div class="md:col-span-4">
                <button class="ti-btn ti-btn-primary">Create Order</button>
            </div>
        </form>
    </div>
</div>

<form class="mb-3">
    <input name="search" value="{{ request('search') }}" class="form-control" placeholder="Search order number">
</form>

<div class="box">
    <div class="box-body overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>Order</th>
                    <th>Customer / Type</th>
                    <th>Items</th>
                    <th>Total</th>
                    <th>Status</th>
                    <th>Update Status</th>
                    <th>Payment</th>
                </tr>
            </thead>
            <tbody>
                @forelse($orders as $o)
                    <tr>
                        <td>
                            <strong>{{ $o->order_number }}</strong><br>
                            <small>{{ $o->ordered_at->format('M d, Y h:i A') }}</small>
                        </td>
                        <td>
                            {{ $o->customer_name ?: 'Walk-in' }}<br>
                            <small>{{ ucfirst(str_replace('_', ' ', $o->order_type)) }}</small>
                        </td>
                        <td>
                            @foreach($o->items as $line)
                                {{ $line->menuItem->name }} &times; {{ $line->quantity }}<br>
                            @endforeach
                        </td>
                        <td><strong>₱{{ number_format($o->total_amount, 2) }}</strong></td>
                        <td>{{ ucfirst($o->status) }}</td>
                        <td>
                            @if(!in_array($o->status, ['completed', 'cancelled']))
                                <form method="POST" action="{{ route('restaurant.orders.update', $o) }}">
                                    @csrf
                                    @method('PATCH')
                                    <select name="status" class="form-control mb-1">
                                        <option value="preparing" @selected($o->status === 'preparing')>Preparing</option>
                                        <option value="ready" @selected($o->status === 'ready')>Ready</option>
                                        <option value="completed" @selected($o->status === 'completed')>Completed</option>
                                        <option value="cancelled" @selected($o->status === 'cancelled')>Cancelled</option>
                                    </select>
                                    <button class="ti-btn ti-btn-secondary">Update</button>
                                </form>
                            @endif
                        </td>
                        <td>
                            @if($o->payment)
                                <div>
                                    <strong>{{ $o->payment->payment_method_label }}</strong> — Paid
                                </div>
                                @if($o->payment->reference_number)
                                    <small style="display: block;">Ref: {{ $o->payment->reference_number }}</small>
                                @elseif($o->payment->change_amount > 0)
                                    <small style="display: block;">Change: ₱{{ number_format($o->payment->change_amount, 2) }}</small>
                                @endif

                                @if($o->payment->supportsPrintableReceipt())
                                    <a
                                        href="{{ route('restaurant.orders.receipt', $o) }}"
                                        target="_blank"
                                        class="ti-btn ti-btn-primary mt-1"
                                        style="display: inline-block; font-size: 0.78rem; padding: 0.3rem 0.65rem;"
                                    >
                                        Print POS Receipt
                                    </a>
                                @endif
                            @elseif($o->status !== 'cancelled')
                                <button
                                    type="button"
                                    class="ti-btn ti-btn-success open-pos-pay-btn"
                                    data-pay-url="{{ route('restaurant.orders.pay', $o) }}"
                                    data-order-number="{{ $o->order_number }}"
                                    data-customer="{{ $o->customer_name ?: 'Walk-in' }}"
                                    data-order-type="{{ ucfirst(str_replace('_', ' ', $o->order_type)) }}"
                                    data-total="{{ number_format((float) $o->total_amount, 2, '.', '') }}"
                                >
                                    Process Payment
                                </button>
                            @else
                                <span class="text-muted">Cancelled</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center py-4">No orders found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        {{ $orders->links() }}
    </div>
</div>

{{-- Interactive POS Checkout Modal --}}
<div id="posPaymentModal" class="pos-modal-backdrop" aria-hidden="true">
    <div class="pos-modal-card" role="dialog" aria-modal="true" aria-labelledby="posModalTitle">
        <div class="pos-modal-header">
            <div>
                <h5 id="posModalTitle" style="margin: 0; font-weight: 700;">POS Checkout</h5>
                <small id="posModalMeta" style="color: #64748b;"></small>
            </div>
            <button type="button" id="posModalCloseBtn" class="ti-btn ti-btn-secondary" style="padding: 0.25rem 0.65rem;">&times;</button>
        </div>

        <form id="posPaymentForm" method="POST" action="">
            @csrf
            <input type="hidden" name="payment_method" id="posMethodInput" value="cash">

            <div class="pos-modal-body">
                <div class="pos-summary-banner">
                    <div>
                        <div style="font-size: 0.75rem; text-transform: uppercase; color: #64748b; font-weight: 700;">Amount Due</div>
                        <div id="posOrderNumberDisplay" style="font-weight: 600;"></div>
                    </div>
                    <div id="posTotalDisplay" class="pos-total-display">₱0.00</div>
                </div>

                <div style="font-size: 0.85rem; font-weight: 700; margin-bottom: 0.25rem;">Select Payment Method</div>

                @foreach($paymentGroups as $groupName => $methods)
                    <div class="pos-group-label">{{ $groupName }}</div>
                    <div class="pos-method-grid">
                        @foreach($methods as $method)
                            <button
                                type="button"
                                class="pos-method-btn"
                                data-method="{{ $method->value }}"
                                data-label="{{ $method->label() }}"
                                data-exact="{{ $method->exactAmountOnly() ? '1' : '0' }}"
                                data-requires-ref="{{ $method->requiresReference() ? '1' : '0' }}"
                                data-shows-qr="{{ $method->showsQrCode() ? '1' : '0' }}"
                                data-ref-label="{{ $method->referenceLabel() ?? '' }}"
                                data-ref-placeholder="{{ $method->referencePlaceholder() ?? '' }}"
                            >
                                {{ $method->label() }}
                            </button>
                        @endforeach
                    </div>
                @endforeach

                {{-- Scannable QR Ph Display Panel --}}
                <div id="posQrPhWrap" class="pos-qr-panel">
                    <div class="pos-qr-badge">QR Ph — SCAN TO PAY</div>
                    <div style="font-size: 0.85rem; color: #0c4a6e; font-weight: 600;">
                        Scan using GCash, Maya, BDO, BPI, UnionBank, or any QR Ph app
                    </div>
                    <div class="pos-qr-frame">
                        @if($hasCustomQrPhImage)
                            <img src="{{ asset('images/qrph-merchant.png') }}" alt="Merchant QR Ph Code">
                        @else
                            <div id="posQrCodeCanvas"></div>
                        @endif
                    </div>
                    <div id="posQrAmountNote" style="font-size: 0.9rem; font-weight: 700; color: #0f172a;"></div>
                    <div style="font-size: 0.78rem; color: #475569; margin-top: 0.25rem;">
                        After the customer completes the scan, enter their confirmation reference number below.
                    </div>
                </div>

                <div style="margin-top: 1rem;">
                    <label for="posAmountInput" style="display: block; font-size: 0.85rem; font-weight: 600; margin-bottom: 0.25rem;">
                        Amount Tendered (₱)
                    </label>
                    <input
                        id="posAmountInput"
                        name="amount_received"
                        type="number"
                        step="0.01"
                        min="0.01"
                        class="form-control"
                        placeholder="Enter amount received"
                        required
                    >

                    <div id="posQuickCashWrap" class="pos-quick-cash">
                        <button type="button" class="pos-bill-btn" data-bill="exact">Exact</button>
                        <button type="button" class="pos-bill-btn" data-bill="100">₱100</button>
                        <button type="button" class="pos-bill-btn" data-bill="200">₱200</button>
                        <button type="button" class="pos-bill-btn" data-bill="500">₱500</button>
                        <button type="button" class="pos-bill-btn" data-bill="1000">₱1,000</button>
                        <button type="button" class="pos-bill-btn" data-bill="2000">₱2,000</button>
                    </div>
                </div>

                <div id="posReferenceWrap" style="margin-top: 1rem; display: none;">
                    <label id="posReferenceLabel" for="posReferenceInput" style="display: block; font-size: 0.85rem; font-weight: 600; margin-bottom: 0.25rem;">
                        Reference Number
                    </label>
                    <input
                        id="posReferenceInput"
                        name="reference_number"
                        type="text"
                        maxlength="100"
                        class="form-control"
                        placeholder="Enter reference number"
                    >
                </div>

                <div id="posStatusBox" class="pos-status-box pos-status-info">
                    Enter cash tendered to compute change.
                </div>
            </div>

            <div class="pos-modal-footer">
                <button type="button" id="posModalCancelBtn" class="ti-btn ti-btn-secondary">Cancel</button>
                <button type="submit" id="posSubmitBtn" class="ti-btn ti-btn-success">Confirm Payment</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('posPaymentModal');
    const form = document.getElementById('posPaymentForm');
    const methodInput = document.getElementById('posMethodInput');
    const amountInput = document.getElementById('posAmountInput');
    const refWrap = document.getElementById('posReferenceWrap');
    const refLabel = document.getElementById('posReferenceLabel');
    const refInput = document.getElementById('posReferenceInput');
    const quickCashWrap = document.getElementById('posQuickCashWrap');
    const qrWrap = document.getElementById('posQrPhWrap');
    const qrCanvas = document.getElementById('posQrCodeCanvas');
    const qrAmountNote = document.getElementById('posQrAmountNote');
    const statusBox = document.getElementById('posStatusBox');
    const submitBtn = document.getElementById('posSubmitBtn');
    const totalDisplay = document.getElementById('posTotalDisplay');
    const orderNumDisplay = document.getElementById('posOrderNumberDisplay');
    const metaDisplay = document.getElementById('posModalMeta');
    const methodButtons = Array.from(document.querySelectorAll('.pos-method-btn'));
    const billButtons = Array.from(document.querySelectorAll('.pos-bill-btn'));
    const merchantName = @json(config('app.name', 'Restaurant POS'));

    let currentTotal = 0;
    let currentOrderNumber = '';
    let selectedConfig = {
        method: 'cash',
        label: 'Cash',
        exact: false,
        requiresRef: false,
        showsQr: false,
        refLabel: '',
        refPlaceholder: ''
    };

    function formatPeso(value) {
        return '₱' + Number(value).toLocaleString('en-PH', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function renderQrPhCode() {
        qrAmountNote.textContent = 'Pay Exact Amount: ' + formatPeso(currentTotal) + ' • ' + currentOrderNumber;

        if (!qrCanvas) {
            return;
        }

        qrCanvas.innerHTML = '';

        const qrPayload = [
            'QRPH-PAYMENT',
            'Merchant: ' + merchantName,
            'Order: ' + currentOrderNumber,
            'Amount: PHP ' + currentTotal.toFixed(2)
        ].join('\n');

        if (typeof window.QRCode === 'function') {
            new window.QRCode(qrCanvas, {
                text: qrPayload,
                width: 180,
                height: 180,
                colorDark: '#0f172a',
                colorLight: '#ffffff',
                correctLevel: window.QRCode.CorrectLevel.M
            });
        } else {
            const img = document.createElement('img');
            img.alt = 'QR Ph Payment Code';
            img.width = 180;
            img.height = 180;
            img.src = 'https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=' + encodeURIComponent(qrPayload);
            qrCanvas.appendChild(img);
        }
    }

    function updateStatus() {
        const received = parseFloat(amountInput.value);

        if (selectedConfig.exact) {
            statusBox.className = 'pos-status-box pos-status-info';
            statusBox.textContent = selectedConfig.label + ' settles exact total (' + formatPeso(currentTotal) + '). Enter ' + selectedConfig.refLabel.toLowerCase() + ' to complete.';
            submitBtn.disabled = false;
            return;
        }

        if (isNaN(received) || received <= 0) {
            statusBox.className = 'pos-status-box pos-status-info';
            statusBox.textContent = 'Enter cash received or click a quick bill amount.';
            submitBtn.disabled = true;
            return;
        }

        const diff = Math.round((received - currentTotal) * 100) / 100;

        if (diff < 0) {
            statusBox.className = 'pos-status-box pos-status-short';
            statusBox.textContent = 'Insufficient cash — short by ' + formatPeso(Math.abs(diff));
            submitBtn.disabled = true;
        } else {
            statusBox.className = 'pos-status-box pos-status-ok';
            statusBox.textContent = 'Change Due: ' + formatPeso(diff);
            submitBtn.disabled = false;
        }
    }

    function selectMethod(btn) {
        methodButtons.forEach((b) => b.classList.remove('is-active'));
        btn.classList.add('is-active');

        selectedConfig = {
            method: btn.dataset.method,
            label: btn.dataset.label,
            exact: btn.dataset.exact === '1',
            requiresRef: btn.dataset.requiresRef === '1',
            showsQr: btn.dataset.showsQr === '1',
            refLabel: btn.dataset.refLabel || 'Reference Number',
            refPlaceholder: btn.dataset.refPlaceholder || ''
        };

        methodInput.value = selectedConfig.method;

        if (selectedConfig.showsQr) {
            qrWrap.style.display = 'block';
            renderQrPhCode();
        } else {
            qrWrap.style.display = 'none';
        }

        if (selectedConfig.exact) {
            amountInput.value = currentTotal.toFixed(2);
            amountInput.readOnly = true;
            quickCashWrap.style.display = 'none';
        } else {
            amountInput.readOnly = false;
            amountInput.value = '';
            quickCashWrap.style.display = 'flex';
        }

        if (selectedConfig.requiresRef) {
            refWrap.style.display = 'block';
            refLabel.textContent = selectedConfig.refLabel;
            refInput.placeholder = selectedConfig.refPlaceholder;
            refInput.required = true;
            refInput.focus();
        } else {
            refWrap.style.display = 'none';
            refInput.required = false;
            refInput.value = '';
            amountInput.focus();
        }

        updateStatus();
    }

    function openModal(triggerBtn) {
        currentTotal = parseFloat(triggerBtn.dataset.total || '0');
        currentOrderNumber = triggerBtn.dataset.orderNumber || '';
        form.action = triggerBtn.dataset.payUrl;
        orderNumDisplay.textContent = currentOrderNumber;
        metaDisplay.textContent = triggerBtn.dataset.customer + ' • ' + triggerBtn.dataset.orderType;
        totalDisplay.textContent = formatPeso(currentTotal);

        const defaultCashBtn = methodButtons.find((b) => b.dataset.method === 'cash') || methodButtons[0];
        if (defaultCashBtn) {
            selectMethod(defaultCashBtn);
        }

        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
    }

    function closeModal() {
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
    }

    document.querySelectorAll('.open-pos-pay-btn').forEach((btn) => {
        btn.addEventListener('click', () => openModal(btn));
    });

    methodButtons.forEach((btn) => {
        btn.addEventListener('click', () => selectMethod(btn));
    });

    billButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            if (selectedConfig.exact) return;
            const bill = btn.dataset.bill;
            amountInput.value = bill === 'exact' ? currentTotal.toFixed(2) : Number(bill).toFixed(2);
            updateStatus();
        });
    });

    amountInput.addEventListener('input', updateStatus);

    document.getElementById('posModalCloseBtn').addEventListener('click', closeModal);
    document.getElementById('posModalCancelBtn').addEventListener('click', closeModal);
    modal.addEventListener('click', (e) => {
        if (e.target === modal) closeModal();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && modal.classList.contains('is-open')) closeModal();
    });
});
</script>
@endsection