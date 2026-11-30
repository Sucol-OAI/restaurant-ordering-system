@php
$terminalSettings = [
    'account' => (string) auth()->id(),
    'role' => auth()->user()->role,
    'session' => hash('sha256', session()->getId()),
    'idleSeconds' => \App\Services\TerminalSession::idleSeconds(),
    'statusUrl' => route('terminal.status'),
    'activityUrl' => route('terminal.activity'),
    'logoutUrl' => route('logout'),
    'signInUrl' => route('login'),
];
@endphp
<script type="application/json" id="terminal-session-config">@json($terminalSettings)</script>
<script src="{{ asset('restaurant-ui/terminal-session.js') }}" defer></script>
