<?php

namespace App\Console\Commands;

use App\Jobs\StampAuditIntegrityCheckpoint;
use App\Models\AuditIntegrityCheckpoint;
use App\Support\AuditIntegrityChain;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class CreateAuditIntegrityCheckpoint extends Command
{
    protected $signature = 'audit:integrity-checkpoint';

    protected $description = 'Create and queue an external timestamp proof for the current audit chain head';

    public function handle(AuditIntegrityChain $chain): int
    {
        if (! config('audit_integrity.anchoring.enabled')) {
            $this->warn('External audit timestamp anchoring is disabled.');

            return self::SUCCESS;
        }

        try {
            $verification = $chain->verify();

            if (! $verification['valid']) {
                throw new RuntimeException('Refusing to checkpoint an invalid audit chain: '.$verification['reason']);
            }

            $head = DB::table('audit_integrity_heads')->where('id', 1)->first();

            if ($head === null || (int) $head->last_sequence === 0) {
                $this->info('No audit chain entries exist; no checkpoint is required.');

                return self::SUCCESS;
            }

            $existing = AuditIntegrityCheckpoint::query()
                ->where('sequence', $head->last_sequence)
                ->first();

            if ($existing !== null) {
                if ($existing->status === 'pending') {
                    StampAuditIntegrityCheckpoint::dispatch($existing->id);
                }

                $this->info('Checkpoint already exists for the current chain sequence.');

                return self::SUCCESS;
            }

            $createdAt = now('UTC')->toISOString();
            $keyVersion = (string) config('audit_integrity.key_version');
            $document = json_encode([
                'application' => (string) config('audit_integrity.anchoring.application_id'),
                'sequence' => (int) $head->last_sequence,
                'head_hash' => (string) $head->last_hash,
                'key_version' => $keyVersion,
                'created_at' => $createdAt,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            $hash = hash('sha256', $document);
            $directory = trim((string) config('audit_integrity.anchoring.path'), '/');
            $documentPath = $directory.'/'.sprintf('%020d-%s.json', $head->last_sequence, $hash);

            $disk = Storage::disk(config('audit_integrity.anchoring.disk'));

            if (! $disk->exists($documentPath)) {
                $disk->put($documentPath, $document);
            }

            $checkpoint = AuditIntegrityCheckpoint::query()->create([
                'sequence' => $head->last_sequence,
                'head_hash' => $head->last_hash,
                'checkpoint_hash' => $hash,
                'key_version' => $keyVersion,
                'document_path' => $documentPath,
                'status' => 'pending',
            ]);

            StampAuditIntegrityCheckpoint::dispatch($checkpoint->id);

            $this->info('Audit checkpoint created and queued for external timestamping.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Unable to create audit checkpoint: '.$exception::class);

            return self::FAILURE;
        }
    }
}
