                @if(isset($details['before']))
                    @foreach(['customer_name' => 'Customer name', 'customer_count' => 'Customer count', 'notes' => 'Notes'] as $key => $label)
                        @if($details['before'][$key] !== $details['after'][$key])
                            <div><dt>{{ $label }}</dt><dd>{{ $details['before'][$key] ?? '—' }} → {{ $details['after'][$key] ?? '—' }}</dd></div>
                        @endif
                    @endforeach
                @endif
                @if(isset($details['difference_cents']))
                    @foreach(['expected_cents' => 'Expected cash', 'counted_cents' => 'Counted cash', 'difference_cents' => 'Difference'] as $key => $label)
                        <div><dt>{{ $label }}</dt><dd>₱{{ number_format($details[$key] / 100, 2) }}</dd></div>
                    @endforeach
                @endif
                @if(isset($details['refund_amount']))
                    <div><dt>Full refund</dt><dd>₱{{ number_format($details['refund_amount'], 2) }} · {{ \App\Domain\Payments\PaymentOption::from($details['payment_method'])->label() }}</dd></div>
                @endif
