<?php

use Illuminate\Support\Facades\Schedule;

// Zamówienia odnowienia usług kończących się w ciągu hub.renewal_days dni.
Schedule::command('hub:renewals')->dailyAt('06:15');
