<?php

namespace App\Console\Commands;

use App\Services\Employee\ReminderService;
use App\Support\Store;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ScanReminders extends Command
{
    protected $signature = 'flow:reminders';

    protected $description = 'Remind employees to check in or out according to their schedule (run every minute)';

    /* shortcut: quelques requêtes par employé et par minute, à grouper par entreprise au-delà de quelques milliers d'employés. */
    public function handle(ReminderService $reminders): int
    {
        $sent = 0;
        $accounts = DB::table('accounts')
            ->join('organizations', 'organizations.id', '=', 'accounts.org_id')
            ->where('organizations.status', 'ACTIVE')
            ->where('organizations.notifications_enabled', true)
            ->where('accounts.role', 'EMPLOYEE')
            ->where('accounts.status', 'ACTIVE')
            ->select('accounts.*')
            ->lazyById(200, 'accounts.id', 'id');
        foreach ($accounts as $account) {
            try {
                if ($due = $reminders->due($account)) {
                    $sent += Store::notify($account->org_id, $account->id, $due['key'], $due['params'], $due['ref']);
                }
            } catch (\Throwable $e) {
                report($e); // Un horaire illisible ne prive pas les autres employés.
            }
        }
        $this->info("Sent: $sent");

        return self::SUCCESS;
    }
}
