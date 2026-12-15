<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('pixelforge:poll')->everyMinute()->withoutOverlapping(5);
