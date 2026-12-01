<?php

namespace App\Support;

use App\Models\ScheduledJob;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class ScheduledCommands
{
    public static function all(): array
    {
        try {
            $schedule = new Schedule(config('app.timezone'));
            (fn (Schedule $s) => $this->schedule($s))->call(app(Kernel::class), $schedule);
        } catch (\Throwable) {
            return [];
        }

        $jobIds = [];
        foreach ($schedule->events() as $event) {
            if (preg_match('/^automations:job:(\d+)$/', (string) $event->description, $m)) {
                $jobIds[] = (int) $m[1];
            }
        }
        $jobs = $jobIds === [] ? collect() : ScheduledJob::query()->whereIn('id', $jobIds)->get()->keyBy('id');

        $rows = [];
        foreach ($schedule->events() as $event) {
            $job = preg_match('/^automations:job:(\d+)$/', (string) $event->description, $m) ? $jobs->get((int) $m[1]) : null;
            $command = trim(Str::after((string) $event->command, 'artisan'), "' ");

            try {
                $next = Carbon::instance($event->nextRunDate())->timezone(config('app.timezone'));
            } catch (\Throwable) {
                $next = null;
            }

            $rows[] = [
                'name' => $job?->display_name,
                'command' => $command !== '' ? $command : (string) $event->description,
                'expression' => $event->expression,
                'next' => $next,
                'last' => $job?->last_run_at,
                'ok' => $job?->last_run_ok,
            ];
        }

        return $rows;
    }
}
