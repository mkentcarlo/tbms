{{-- Automatic backup status and setup steps (super admin only, like the rest of this page). --}}
<div class="bg-white rounded-xl border {{ $auto['running'] && !$auto['stale_days'] ? 'border-green-200' : 'border-amber-300' }} p-5 mb-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="text-lg font-semibold text-gray-900">Automatic backups</h2>
            <p class="mt-1 text-sm text-gray-500">
                Every day at {{ $auto['time'] }}, keeping the last {{ $auto['keep_days'] }} days. If the PC is off at {{ $auto['time'] }},
                the backup is made as soon as it is on again.
            </p>
        </div>
        @if($auto['running'])
            <span class="inline-flex items-center gap-1.5 rounded-full bg-green-100 px-3 py-1 text-sm font-medium text-green-800">
                <span class="h-2 w-2 rounded-full bg-green-500"></span> Running
            </span>
        @else
            <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-3 py-1 text-sm font-medium text-amber-800">
                <span class="h-2 w-2 rounded-full bg-amber-500"></span> Not running
            </span>
        @endif
    </div>

    <dl class="mt-4 grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
        <div>
            <dt class="text-gray-500">Last automatic backup</dt>
            <dd class="font-medium text-gray-900 break-all">
                @if($auto['latest'])
                    {{ $auto['latest']['time']->format('M j, Y g:i A') }}<br><span class="text-xs text-gray-500">{{ $auto['latest']['name'] }}</span>
                @else
                    None yet
                @endif
            </dd>
        </div>
        <div>
            <dt class="text-gray-500">Next automatic backup</dt>
            <dd class="font-medium text-gray-900">
                @if(!$auto['running'])
                    Waiting for the scheduler to be turned on
                @elseif($auto['next'])
                    {{ $auto['next']->format('M j, Y g:i A') }}
                @else
                    Within 15 minutes
                @endif
            </dd>
        </div>
        <div>
            <dt class="text-gray-500">Scheduler last checked in</dt>
            <dd class="font-medium text-gray-900">{{ $auto['last_heartbeat'] ? $auto['last_heartbeat']->diffForHumans() : 'Never' }}</dd>
        </div>
    </dl>

    @if($auto['stale_days'])
        <div class="mt-4 rounded-lg bg-red-50 border border-red-200 p-3 text-sm text-red-800">
            No automatic backup for {{ $auto['stale_days'] }} days. Check that the PC, Laragon (MySQL) and the scheduler are running, then press Create Backup to make one now.
        </div>
    @endif

    <details class="mt-4" {{ $auto['running'] ? '' : 'open' }}>
        <summary class="cursor-pointer text-sm font-medium text-primary-700">How to turn on automatic backups on this PC</summary>
        <ol class="mt-3 ml-5 list-decimal space-y-2 text-sm text-gray-700">
            <li>Open the TBMS folder: <code class="rounded bg-gray-100 px-1.5 py-0.5 text-xs break-all">{{ $auto['folder'] }}</code></li>
            <li>Double-click <code class="rounded bg-gray-100 px-1.5 py-0.5 text-xs">setup-backup-scheduler.bat</code>, type <b>1</b> and press Enter.
                It creates a Windows task named <b>TBMS-Scheduler</b> that runs quietly in the background every minute.</li>
            <li>Wait a minute, then reload this page. The badge above should say <b>Running</b>.</li>
            <li>Keep the PC on and Laragon started (MySQL must be running) for backups to be made. The task runs while you are signed in to Windows.</li>
            <li>To check a backup works now, press <b>Create Backup</b>, or choose <b>3</b> in the setup file.</li>
        </ol>
        <p class="mt-3 text-xs text-gray-500">
            To turn it off, run the same file and choose <b>2</b>. Backups are saved in
            <code class="rounded bg-gray-100 px-1 py-0.5 break-all">{{ \App\Support\BackupSchedule::path() }}</code>; copy them to a USB drive or another PC now and then.
        </p>
    </details>
</div>
