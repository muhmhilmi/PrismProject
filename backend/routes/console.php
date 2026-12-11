<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Facades\Schedule;

// Laravel membuang keluaran command terjadwal ke /dev/null (termasuk log LOG_CHANNEL=stderr).
// Di container, teruskan ke stderr proses utama agar tercatat di "docker compose logs scheduler"
// (NFR-O04). Di luar container (dev Windows) file ini tidak ada, jadi perilaku bawaan tetap.
$keLogContainer = fn (Event $event) => is_writable('/proc/1/fd/2') ? $event->appendOutputTo('/proc/1/fd/2') : $event;

// Dijalankan oleh container scheduler (`php artisan schedule:work`), FR-070
$keLogContainer(Schedule::command('prism:kedaluwarsakan-akses')->hourly()->withoutOverlapping());
$keLogContainer(Schedule::command('prism:bersihkan-unggahan')->daily()->withoutOverlapping());

// Addendum v2 (PRD Bagian 37)
$keLogContainer(Schedule::command('prism:segel-audit')->everyMinute()->withoutOverlapping());
$keLogContainer(Schedule::command('prism:verifikasi-audit')->dailyAt('19:30')->withoutOverlapping());
$keLogContainer(Schedule::command('prism:pengingat-akses')->hourly()->withoutOverlapping());
$keLogContainer(Schedule::command('prism:retensi-data')->dailyAt('20:00')->withoutOverlapping());
