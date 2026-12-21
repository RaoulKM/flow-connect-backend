<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PurgeExports extends Command
{
    protected $signature = 'flow:purge-exports';

    protected $description = 'Remove expired private export files';

    public function handle(): void
    {
        // chunkById : les lignes lues sont supprimées, chunk() en sauterait une page sur deux.
        DB::table('exports')->where('expires_at', '<', now())->chunkById(100, function ($rows) {
            foreach ($rows as $row) {
                Storage::disk('local')->delete($row->path);
                DB::table('export_jobs')->where('export_id', $row->id)->update(['export_id' => null, 'status' => 'EXPIRED']);
                DB::table('exports')->where('id', $row->id)->delete();
            }
        });
    }
}
