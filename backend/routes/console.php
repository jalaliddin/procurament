<?php

use Illuminate\Support\Facades\Schedule;

// F5: muddat nazorati — har kuni 09:00 (Toshkent vaqti)
Schedule::command('procurement:check-deadlines')->dailyAt('09:00')->timezone('Asia/Tashkent')->withoutOverlapping();
