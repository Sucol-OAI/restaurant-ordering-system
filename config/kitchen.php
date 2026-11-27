<?php

return [
    'alert_freshness_seconds' => max(1, (int) env('KITCHEN_ALERT_FRESHNESS_SECONDS', 60)),
];
