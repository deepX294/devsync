<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('github:reconcile')->everyFifteenMinutes()->withoutOverlapping();

Schedule::command('queue:prune-failed --hours=168')->daily();
