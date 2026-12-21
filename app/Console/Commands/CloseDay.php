<?php

namespace App\Console\Commands;

use App\Services\HR\ScheduleService;
use App\Support\Store;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CloseDay extends Command
{
    protected $signature = 'flow:close-day {date}';

    protected $description = 'Close scheduled attendance days after their planned end';

    public function handle(ScheduleService $schedule): int
    {
        $date = $this->argument('date');
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return self::FAILURE;
        }
        $absent = 0;
        DB::table('accounts')->where('role', 'EMPLOYEE')->where('status', 'ACTIVE')->orderBy('id')
            ->chunk(100, function ($accounts) use ($schedule, $date, &$absent) {
                foreach ($accounts as $account) {
                    $absent += DB::transaction(fn () => $this->close($account, $schedule, $date));
                }
            });
        $this->info("Closed: $absent");

        return self::SUCCESS;
    }

    /** Renvoie 1 si une absence est créée, sinon 0. */
    private function close(object $account, ScheduleService $schedule, string $date): int
    {
        DB::table('accounts')->where('id', $account->id)->lockForUpdate()->first();
        $site = DB::table('member_sites')
            ->join('sites', 'sites.id', '=', 'member_sites.site_id')
            ->where('member_sites.account_id', $account->id)
            ->where('member_sites.org_id', $account->org_id)
            ->where('sites.status', 'ACTIVE')
            ->orderBy('sites.id')
            ->select('sites.*')
            ->first();
        $window = $site ? $schedule->resolve($account, $date, $site->timezone) : null;
        if (! $window || CarbonImmutable::parse($window['expected_end'], 'UTC')->isFuture()) {
            return 0;
        }
        $day = DB::table('attendance_days')->where('account_id', $account->id)->where('work_date', $date)->first();
        if (! $day) {
            Store::add('attendance_days', [
                'org_id' => $account->org_id,
                'site_id' => $site->id,
                'account_id' => $account->id,
                'work_date' => $date,
                'status' => 'ABSENT',
            ] + $window);

            return 1;
        }
        if ($day->first_in && ! $day->last_out) {
            DB::table('attendance_days')->where('id', $day->id)->update(['status' => 'INCOMPLETE']);
        }

        return 0;
    }
}
