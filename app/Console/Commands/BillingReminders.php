<?php

namespace App\Console\Commands;

use App\Services\Company\BillingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class BillingReminders extends Command
{
    private const DAYS = [7, 1];

    protected $signature = 'flow:billing-reminders';

    protected $description = 'Email company admins 7 days and 1 day before the trial or subscription ends (run once a day)';

    public function handle(BillingService $billing): int
    {
        // Sans SMTP configuré, seul le bandeau de l'espace entreprise prévient.
        if (config('flow.invitation_delivery') !== 'smtp') {
            return self::SUCCESS;
        }
        $sent = 0;
        foreach (DB::table('organizations')->where('status', 'ACTIVE')->orderBy('id')->lazy() as $org) {
            $s = $billing->status($org->id);
            $days = $s->end && ! $s->next ? (int) today()->diffInDays($s->end->startOfDay()) : null;
            if (! in_array($days, self::DAYS, true)) {
                continue;
            }
            $text = __('messages.billing_reminder', ['company' => $org->name, 'date' => $s->end->setTimezone($org->timezone)->format('d/m/Y')], $org->locale);
            foreach (DB::table('accounts')->where('org_id', $org->id)->where('role', 'COMPANY_ADMIN')->where('status', 'ACTIVE')->pluck('email') as $email) {
                try {
                    Mail::raw($text, fn ($m) => $m->to($email)->subject(__('messages.billing_reminder_subject', [], $org->locale)));
                    $sent++;
                } catch (\Throwable $e) {
                    report($e); // Une adresse en échec ne prive pas les autres entreprises.
                }
            }
        }
        $this->info("Sent: $sent");

        return self::SUCCESS;
    }
}
