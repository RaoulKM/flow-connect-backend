<?php

namespace App\Console\Commands;

use App\Services\HR\AttendanceExportService;
use App\Services\HR\PermissionService;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class RunExportJobs extends Command
{
    protected $signature = 'flow:export-jobs {--limit=10}';

    protected $description = 'Build the export files waiting in the queue';

    public function handle(AttendanceExportService $exports, PermissionService $permissions): void
    {
        $limit = min(20, (int) $this->option('limit'));
        for ($i = 0; $i < $limit && ($job = $this->next()); $i++) {
            try {
                $result = ['status' => 'READY', 'export_id' => $exports->create($this->request($job, $permissions))];
            } catch (Throwable) {
                $result = ['status' => 'FAILED'];
            }
            DB::table('export_jobs')->where('id', $job->id)->update($result + ['updated_at' => now()]);
        }
    }

    private function next(): ?object
    {
        return DB::transaction(function () {
            $jobs = DB::table('export_jobs');
            $job = $jobs->clone()->where('status', 'PENDING')->orderBy('created_at')->lockForUpdate()->first();
            if ($job) {
                $jobs->where('id', $job->id)->update([
                    'status' => 'RUNNING',
                    'attempts' => $job->attempts + 1,
                    'updated_at' => now(),
                ]);
            }

            return $job;
        });
    }

    /** Rejoue la demande au nom de son auteur, avec ses droits actuels. */
    private function request(object $job, PermissionService $permissions): Request
    {
        $account = DB::table('accounts')->where('org_id', $job->org_id)->where('status', 'ACTIVE')->find($job->account_id);
        if (! $account || ! in_array($account->role, ['HR', 'COMPANY_ADMIN'])) {
            throw new RuntimeException('Export author is no longer allowed');
        }
        $r = Request::create('/api/v1/company/exports', 'POST', json_decode($job->filters, true));
        $r->attributes->set('actor', $account);
        $permissions->check($r, $account);

        return $r;
    }
}
