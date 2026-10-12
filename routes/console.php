<?php

use Illuminate\Support\Facades\Schedule;

// Free slots held by bookings that were never paid (see ExpireUnpaidSessions).
Schedule::command('sessions:expire-unpaid')->everyMinute()->withoutOverlapping();
