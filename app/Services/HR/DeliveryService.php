<?php

namespace App\Services\HR;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

class DeliveryService
{
    public function runOne(): bool
    {
        $job = DB::transaction(function () {
            $j = DB::table('outbox_jobs')->where(fn ($q) => $q->where('status', 'PENDING')->orWhere(fn ($x) => $x->where('status', 'RUNNING')->where('locked_at', '<', now()->subMinutes(10))))->where('available_at', '<=', now())->orderBy('created_at')->lockForUpdate()->first();
            if ($j) {
                DB::table('outbox_jobs')->where('id', $j->id)->update([
                    'status' => 'RUNNING',
                    'locked_at' => now(),
                    'attempts' => $j->attempts + 1,
                ]);
            }

            return $j;
        });
        if (! $job) {
            return false;
        }
        $inv = DB::table('invitations')->where('org_id', $job->org_id)->find($job->invitation_id);
        $a = DB::table('accounts')->where('org_id', $job->org_id)->find($inv->account_id);
        try {
            if (! in_array($a->status, ['CREATED', 'INVITED', 'ACTIVE'])) {
                throw new \RuntimeException;
            }
            $code = Crypt::decryptString(DB::table('flow_credentials')->where('org_id', $job->org_id)->where('account_id', $a->id)->value('ciphertext'));
            $locale = DB::table('organizations')->where('id', $job->org_id)->value('locale') ?? 'fr';
            $text = __('messages.invitation_text', ['code' => $code], $locale);
            $ref = null;
            $status = 'SENT';
            if (config('flow.invitation_delivery') === 'demo' && app()->environment('local', 'testing')) {
                $status = 'SIMULATED';
                $ref = 'demo-'.$inv->id;
            } elseif ($inv->channel === 'EMAIL' && config('flow.invitation_delivery') === 'smtp' && $a->email) {
                Mail::raw($text, fn ($m) => $m->to($a->email)->subject('Flow Connect'));
            } else {
                $url = config('flow.delivery_url');
                $token = config('flow.delivery_token');
                if (! $url || ! $token || ! str_starts_with($url, 'https://') || ! $a->phone) {
                    throw new \RuntimeException;
                }
                $resp = Http::timeout(15)->withToken($token)->withHeaders(['Idempotency-Key' => $inv->id])->post($url, [
                    'channel' => $inv->channel,
                    'recipient' => $a->phone,
                    'text' => $text,
                    'reference' => $inv->id,
                ])->throw()->json();
                $ref = $resp['provider_ref'] ?? null;
                if (! is_string($ref) || strlen($ref) > 190) {
                    throw new \RuntimeException;
                }
            }
            DB::transaction(function () use ($inv, $job, $status, $ref) {
                DB::table('invitations')->where('id', $inv->id)->update([
                    'status' => $status,
                    'provider_ref' => $ref,
                    'sent_at' => now(),
                    'attempts' => $job->attempts + 1,
                ]);
                DB::table('outbox_jobs')->where('id', $job->id)->update(['status' => 'DONE']);
                DB::table('accounts')->where('id', $inv->account_id)->where('status', 'CREATED')->update(['status' => 'INVITED']);
            });
        } catch (\Throwable) {
            $failed = $job->attempts + 1 >= 5;
            DB::table('outbox_jobs')->where('id', $job->id)->update([
                'status' => $failed ? 'FAILED' : 'PENDING',
                'available_at' => now()->addMinutes(2 ** min(5, $job->attempts)),
            ]);
            DB::table('invitations')->where('id', $inv->id)->update([
                'status' => $failed ? 'FAILED' : 'QUEUED',
                'attempts' => $job->attempts + 1,
            ]);
        }

        return true;
    }
}
