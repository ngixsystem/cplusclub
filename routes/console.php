<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\{Cache, Schedule, Hash, Validator};
use App\Models\User;

Artisan::command('cclub:admin {email} {--name=Владелец}', function () {
    $password = $this->secret('Пароль (не менее 6 символов)');
    $data = ['email' => $this->argument('email'), 'password' => $password];
    $validation = Validator::make($data, ['email' => 'required|email|unique:users,email', 'password' => 'required|string|min:6']);
    if ($validation->fails()) { $this->error($validation->errors()->first()); return 1; }
    $user = new User();
    $user->name = $this->option('name'); $user->email = $data['email'];
    $user->password = Hash::make($password); $user->role = 'owner'; $user->save();
    $this->info('Владелец создан. Публичная регистрация отсутствует.');
});
Artisan::command('cclub:scheduler-health', function () {
    return Cache::get('scheduler-heartbeat', 0) > time() - 150 ? 0 : 1;
});
Schedule::call(fn () => Cache::put('scheduler-heartbeat', time(), 180))->name('scheduler-heartbeat')->everyMinute()->withoutOverlapping();
Schedule::command('horizon:snapshot')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('cclub:telemetry-maintain')->hourly()->withoutOverlapping();
Schedule::call(function(){
    \App\Models\Equipment::where('type','pc')->whereNotNull('next_inspection_date')->with('club')->chunkById(200,function($rows){foreach($rows as $e){$today=now($e->club->timezone)->toDateString();$soon=now($e->club->timezone)->addDays(7)->toDateString();if($e->next_inspection_date<=$soon){$phase=$e->next_inspection_date<$today?'overdue':'due';app(\App\Domain\Monitoring\EvaluateSample::class)->event($e->club_id,'inspection_due','inspection:'.$e->id.':'.$e->next_inspection_date.':'.$phase,['equipment_id'=>$e->id,'due'=>$e->next_inspection_date,'state'=>$phase]);}}});
})->name('inspection-reminders')->daily()->withoutOverlapping();
Schedule::call(fn()=>app(\App\Domain\Notifications\DispatchOutbox::class)->execute())->name('outbox')->everyMinute()->withoutOverlapping();
Schedule::call(function(){foreach(\Illuminate\Support\Facades\DB::table('game_subscriptions')->distinct()->pluck('app_id') as $id)\App\Jobs\CheckGameVersion::dispatch($id);})->name('published-builds')->everyFiveMinutes()->withoutOverlapping();
Schedule::call(function(){
    foreach(\App\Models\Club::whereNotNull('icafe_license')->whereNotNull('icafe_token')->pluck('id') as $id)\App\Jobs\CollectIcafeBootTelemetry::dispatch($id);
})->name('icafe-boot-telemetry')->everyMinute()->withoutOverlapping();
Artisan::command('cclub:icafe-boot {club}', function () {
    $club = \App\Models\Club::findOrFail($this->argument('club'));
    $r = app(\App\Domain\Monitoring\IcafeBootTelemetry::class)->collect($club);
    $this->info(sprintf('%s: Boot %s, matched %d PCs, unmatched %d.', $club->name, $r['supported'] ? 'on' : 'off', $r['matched'], $r['unmatched']));
})->purpose('Pull CPU/GPU temperatures for a club from iCafeCloud Boot once');
Schedule::call(fn () => app(\App\Domain\Games\SteamStatus::class)->run())->name('steam-status')->everyTwoMinutes()->withoutOverlapping();
Schedule::call(fn () => \App\Domain\Sales\Rates::fetch())->name('cbu-rate')->dailyAt('04:10')->withoutOverlapping();
Schedule::call(fn () => \App\Domain\Sales\Rates::fetch())->name('cbu-rate-retry')->dailyAt('06:40')->withoutOverlapping();
Schedule::call(fn () => \App\Domain\Telegram\ChatLog::prune())->name('chat-prune')->dailyAt('21:40')->withoutOverlapping();
// Training reminders in personal Telegram chats: 10:10 Tashkent.
Schedule::call(fn () => app(\App\Domain\Knowledge\TrainingAssignments::class)->remind())->name('training-reminders')->dailyAt('05:10')->withoutOverlapping();
Artisan::command('cclub:training-reminders', function () {
    $this->info('Sent: '.app(\App\Domain\Knowledge\TrainingAssignments::class)->remind());
})->purpose('Send training reminders now (deadlines, overdue, inactivity)');
Schedule::call(fn () => \App\Jobs\PollTelegram::dispatch())->name('telegram-poll')->everyMinute()->withoutOverlapping();
Schedule::call(fn () => app(\App\Domain\Telegram\LinkFollowups::class)->sweep())->name('link-followups')->everyMinute()->withoutOverlapping();
Schedule::call(function () {
    // Reports for the month that just ended; clubs with no activity at all are skipped.
    foreach (\App\Models\Club::where('status', 'active')->get() as $club) {
        $month = now($club->timezone ?: 'Asia/Tashkent')->subMonthNoOverflow()->format('Y-m');
        $r = app(\App\Domain\Reports\MonthlyReport::class)->build($club, $month);
        if (! $r['tickets']['created'] && ! $r['service']['visits'] && ! $r['monitoring']['link'] && ! $r['monitoring']['temperature']) continue;
        app(\App\Domain\Monitoring\EvaluateSample::class)->event($club->id, 'monthly_report', 'monthly-report:'.$club->id.':'.$month,
            ['month' => $month, 'message' => \App\Domain\Reports\MonthlyReport::telegram($r)."\n\nПодробный отчёт: ".rtrim(config('app.url'), '/').'/reports/monthly?club_id='.$club->id.'&month='.$month]);
        // The full presentation (with money) for the owner's channel, as a PDF.
        app(\App\Domain\Monitoring\EvaluateSample::class)->event($club->id, 'monthly_deck', 'monthly-deck:'.$club->id.':'.$month,
            ['month' => $month, 'message' => '📊 '.$club->name.' · отчёт за '.mb_strtolower($r['label']).' — презентация во вложении.']);
    }
})->name('monthly-reports')->monthlyOn(1, '04:07')->withoutOverlapping();
Schedule::call(function () {
    foreach (\App\Models\Club::whereNotNull('icafe_license')->whereNotNull('icafe_token')->pluck('id') as $id) \App\Jobs\SyncBootHardware::dispatch($id);
})->name('boot-hardware')->hourlyAt(17)->withoutOverlapping();
Schedule::call(function () {
    foreach (\App\Models\Club::whereNotNull('icafe_license')->whereNotNull('icafe_token')->pluck('id') as $id) \App\Jobs\SyncIcafeGames::dispatch($id);
})->name('icafe-games')->hourlyAt(23)->withoutOverlapping();
Schedule::call(fn () => \App\Domain\Remote\Presence::refresh())->name('remote-presence')->everyMinute()->withoutOverlapping();

// Owner insights: shifts kept locally, cash control, hall occupancy, morning digest.
Schedule::call(function () {
    foreach (\App\Models\Club::whereNotNull('icafe_license')->whereNotNull('icafe_token')->get() as $club) {
        try {
            app(\App\Domain\Icafe\ShiftSync::class)->sync($club);
            app(\App\Domain\Icafe\CashControl::class)->evaluate($club);
        } catch (\Throwable $e) { report($e); }
    }
})->name('icafe-shifts')->everyFifteenMinutes()->withoutOverlapping();
Schedule::call(function () {
    foreach (\App\Models\Club::whereNotNull('icafe_license')->whereNotNull('icafe_token')->get() as $club) {
        try { app(\App\Domain\Icafe\Occupancy::class)->sample($club); } catch (\Throwable $e) { report($e); }
    }
})->name('hall-occupancy')->everyFiveMinutes()->withoutOverlapping();
Schedule::call(function () {
    foreach (\App\Models\Club::get() as $club) {
        $local = now($club->timezone ?: 'Asia/Tashkent');
        if ((int) $local->format('G') !== 9) continue;
        $day = \Carbon\CarbonImmutable::parse($local->toDateString(), $local->getTimezone())->subDay();
        $d = app(\App\Domain\Reports\DailyDigest::class)->build($club, $day);
        app(\App\Domain\Monitoring\EvaluateSample::class)->event($club->id, 'daily_digest', 'daily-digest:'.$club->id.':'.$d['date'],
            ['date' => $d['date'], 'message' => \App\Domain\Reports\DailyDigest::telegram($d)]);
    }
})->name('daily-digest')->hourlyAt(2)->withoutOverlapping();
Schedule::call(function () {
    foreach (\App\Models\Club::whereNotNull('icafe_license')->whereNotNull('icafe_token')->pluck('id') as $id) \App\Jobs\SyncBillingLogs::dispatch($id);
})->name('icafe-billing-logs')->everyMinute()->withoutOverlapping();
// Keeps /api/ext/v1/pcs answering from memory (data at most ~15 s old).
Schedule::call(fn () => app(\App\Domain\Icafe\PcSnapshot::class)->refreshActive())->name('pc-snapshot')->everyFifteenSeconds()->withoutOverlapping();
