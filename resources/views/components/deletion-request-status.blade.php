@props(['status'])
@php
    $label = $status === 'pending' ? 'Pending review' : ucfirst($status);
    $tone = match($status) { 'approved' => 'active', 'rejected' => 'inactive', default => $status };
@endphp
<span class="status status-{{ $tone }}">{{ $label }}</span>
