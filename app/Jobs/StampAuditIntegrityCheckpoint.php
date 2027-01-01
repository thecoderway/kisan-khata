<?php

namespace App\Jobs;

use App\Models\AuditIntegrityCheckpoint;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Throwable;

class StampAuditIntegrityCheckpoint implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public readonly int $checkpointId) {}

    public function handle(): void
    {
        $checkpoint = AuditIntegrityCheckpoint::query()->findOrFail($this->checkpointId);

        if (in_array($checkpoint->status, ['submitted', 'upgraded'], true)) {
            return;
        }

        $disk = Storage::disk(config('audit_integrity.anchoring.disk'));
        $document = $disk->get($checkpoint->document_path);

        if (hash_equals((string) $checkpoint->checkpoint_hash, hash('sha256', $document)) === false) {
            throw new \RuntimeException('Stored audit checkpoint document does not match its recorded digest.');
        }
        $temporaryDirectory = storage_path('app/audit-integrity-tmp');

        if (is_dir($temporaryDirectory) === false && mkdir($temporaryDirectory, 0700, true) === false && is_dir($temporaryDirectory) === false) {
            throw new \RuntimeException('Unable to create the private audit proof working directory.');
        }

        $input = tempnam($temporaryDirectory, 'audit-checkpoint-');

        if ($input === false) {
            throw new \RuntimeException('Unable to allocate a private temporary file for the audit checkpoint.');
        }

        $proof = $input.'.ots';

        try {
            if (file_put_contents($input, $document, LOCK_EX) === false) {
                throw new \RuntimeException('Unable to prepare the audit checkpoint for timestamping.');
            }

            $process = new Process([
                config('audit_integrity.anchoring.ots_binary'),
                'stamp',
                $input,
            ]);
            $process->setTimeout(120);
            $process->run();

            if ($process->isSuccessful() === false || is_file($proof) === false) {
                throw new \RuntimeException('OpenTimestamps stamping failed: '.substr($process->getErrorOutput(), 0, 1000));
            }

            $proofContents = file_get_contents($proof);

            if ($proofContents === false || $proofContents === '') {
                throw new \RuntimeException('OpenTimestamps returned an empty proof.');
            }

            $proofPath = preg_replace('/\.json$/', '.ots', $checkpoint->document_path);
            if ($disk->put($proofPath, $proofContents) !== true) {
                throw new \RuntimeException('Unable to persist the OpenTimestamps proof on the configured proof disk.');
            }

            $checkpoint->forceFill([
                'proof_path' => $proofPath,
                'status' => 'submitted',
                'submitted_at' => now(),
                'attempts' => $checkpoint->attempts + 1,
                'last_error' => null,
            ])->save();
        } catch (Throwable $exception) {
            $checkpoint->forceFill([
                'status' => 'pending',
                'attempts' => $checkpoint->attempts + 1,
                'last_error' => substr($exception->getMessage(), 0, 2000),
            ])->save();

            throw $exception;
        } finally {
            if (is_file($input)) {
                unlink($input);
            }

            if (is_file($proof)) {
                unlink($proof);
            }
        }
    }
}
