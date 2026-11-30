@extends('layouts.restaurant')

@section('title', 'Customer Analytics')

@push('restaurant-styles')
    <link rel="stylesheet" href="{{ asset('restaurant-ui/report-workspaces.css') }}">
@endpush

@section('contents')
@php
    $printParameters = ['section' => 'customers'] + $period->parameters(freezeDates: true);
    $from = $period->from->toDateString();
    $to = $period->to->toDateString();
    $scopeLabel = 'Completion dates';
    $scopeFallback = 'Philippine time';
    $appliedFilters = [];
@endphp
<section class="admin-screen admin-screen-reports operational-reports" @if($printing) data-report-print @endif>
    <header class="mod-heading">
        <div><h1>{{ $printing ? 'Customer Analytics' : (auth()->user()->role === 'cashier' ? 'My Reports' : 'Reports') }}</h1>
            @unless($printing)<p>Review recorded customer counts on completed orders.</p>@endunless
        </div>
        @if($printing)
            <button class="button button-secondary" type="button" data-print><x-restaurant-icon name="print" /> Print report</button>
        @elseif($period->days() <= $printDays)
            <div class="report-print-action">
                <a class="button button-secondary report-print-link" data-report-print-link href="{{ route('restaurant.reports.print', $printParameters) }}"><x-restaurant-icon name="print" /> Print report</a>
                <p class="report-print-status" data-report-print-status role="status"></p>
            </div>
        @else
            <p class="muted">Select {{ $printDays }} days or fewer to print.</p>
        @endif
    </header>

    @unless($printing)
        <div class="report-navigation">
            <x-restaurant-report-categories active="customers" :dates="$period->parameters()" />
        </div>
        <x-restaurant-errors />
        <x-restaurant-report-date-range :preset="$period->preset" :presets="\App\Services\OperationalReportPeriod::PRESETS" :from="$from" :to="$to" :parameters="['section' => 'customers', 'group' => $period->group]">
            <x-slot:heading>Completion date range</x-slot:heading>
            @include('restaurant.partials.report-scope')
        </x-restaurant-report-date-range>
    @else
        @include('restaurant.partials.report-scope')
    @endunless

    @include('restaurant.partials.customer-analytics')
</section>
@endsection
