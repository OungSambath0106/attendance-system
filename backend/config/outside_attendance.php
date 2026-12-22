<?php

return [
    'max_photo_kb' => min(500, max(1, (int) env('OUTSIDE_PHOTO_MAX_KB', 500))),
    'max_location_age_seconds' => max(1, (int) env('OUTSIDE_GPS_MAX_AGE_SECONDS', 60)),
    'location_timeout_seconds' => max(1, (int) env('OUTSIDE_GPS_TIMEOUT_SECONDS', 20)),
];
