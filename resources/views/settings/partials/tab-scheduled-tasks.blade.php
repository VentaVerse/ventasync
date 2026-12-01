@php
    $cronLine = '* * * * * /usr/bin/php ' . base_path('artisan') . ' schedule:run >> /dev/null 2>&1';
    $commands = \App\Support\ScheduledCommands::all();
    $tz = config('app.timezone');
@endphp
<x-ui.settings-sheet title="Cron line" line="Add this line to your hosting panel's cron jobs once, set to every minute. Every task below runs from it.">
    <div class="set-sheet__pad">
        <div class="set-code">
            <textarea id="st-cron-line" class="set-code__text" rows="1" readonly aria-label="Cron line" spellcheck="false" data-select-all>{{ $cronLine }}</textarea>
            <x-ui.button size="row" icon="copy" data-copy="st-cron-line">Copy</x-ui.button>
        </div>
    </div>
</x-ui.settings-sheet>

<x-ui.settings-sheet title="Tasks" :line="'What the cron line starts, and when each runs next. Times are in '.$tz.'.'">
    @if ($commands === [])
        <div class="set-sheet__pad"><p class="note">No task is scheduled.</p></div>
    @else
        <div class="tscroll">
            <table class="table table--phone-columns">
                <thead>
                    <tr>
                        <th>Task</th>
                        <th class="hide-phone">Runs</th>
                        <th class="set-when">Next run</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($commands as $task)
                        <tr>
                            <td>
                                @if (filled($task['name']))
                                    <span class="set-task__name">{{ $task['name'] }}</span>
                                @endif
                                <span class="mono set-task__cmd">{{ $task['command'] }}</span>
                            </td>
                            <td class="hide-phone"><span class="mono">{{ $task['expression'] }}</span></td>
                            <td class="set-when"><span class="mono">{{ $task['next']?->format('M j, H:i') }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-ui.settings-sheet>
