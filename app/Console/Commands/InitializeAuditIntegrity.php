<?php

namespace App\Console\Commands;

use App\Support\AuditIntegrityChain;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class InitializeAuditIntegrity extends Command
{
    protected $signature = 'audit:integrity-initialize
        {--resume : Continue an interrupted initialization}
        {--acknowledge-write-pause : Confirm all audit-producing writes are paused}';

    protected $description = 'Initialize or resume the HMAC chain for existing audit records';

    public function handle(AuditIntegrityChain $chain): int
    {
        if (! $this->option('acknowledge-write-pause')) {
            $this->error('Pause all audit-producing writes and pass --acknowledge-write-pause.');

            return self::FAILURE;
        }

        if (! app()->isDownForMaintenance()) {
            $this->error('Enable Laravel maintenance mode before initializing the audit chain. Stop queue workers and all other audit-producing processes as well.');

            return self::FAILURE;
        }

        try {
            $chain->assertConfigured();
            $existing = DB::table('audit_integrity_entries')->count();

            if ($existing > 0 && ! $this->option('resume')) {
                $this->error('The chain already contains entries. Use --resume only for an interrupted initialization.');

                return self::FAILURE;
            }

            $sources = [
                ['table' => 'audit_logs', 'query' => DB::table('audit_logs')->selectRaw("'audit_logs' AS source_table, id, created_at")],
                ['table' => 'user_audit_logs', 'query' => DB::table('user_audit_logs')->selectRaw("'user_audit_logs' AS source_table, id, created_at")],
                ['table' => 'platform_admin_audit_events', 'query' => DB::table('platform_admin_audit_events')->selectRaw("'platform_admin_audit_events' AS source_table, id, created_at")],
            ];

            $union = $sources[0]['query']
                ->unionAll($sources[1]['query'])
                ->unionAll($sources[2]['query']);

            $records = DB::query()
                ->fromSub($union, 'audit_sources')
                ->orderBy('created_at')
                ->orderBy('source_table')
                ->orderBy('id')
                ->cursor();

            $processed = 0;

            foreach ($records as $record) {
                DB::transaction(function () use ($chain, $record): void {
                    $chain->append((string) $record->source_table, (int) $record->id);
                });

                $processed++;
            }

            $result = $chain->verify();

            if (! $result['valid']) {
                $this->error(sprintf('Initialization verification failed at sequence %d (%s).', $result['sequence'], $result['reason']));

                return self::FAILURE;
            }

            $this->info(sprintf('Initialized/resumed %d source rows. Verified %d chain entries.', $processed, $result['sequence']));

            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Audit integrity initialization failed: '.$exception::class);

            return self::FAILURE;
        }
    }
}
