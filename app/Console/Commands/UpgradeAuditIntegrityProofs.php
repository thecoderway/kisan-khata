<?php

namespace App\Console\Commands;

use App\Models\AuditIntegrityCheckpoint;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Throwable;

class UpgradeAuditIntegrityProofs extends Command
{
    protected $signature = 'audit:integrity-upgrade-proofs';

    protected $description = 'Upgrade pending OpenTimestamps proofs after calendar aggregation';

    public function handle(): int
    {
        if (! config('audit_integrity.anchoring.enabled')) {
            return self::SUCCESS;
        }

        $disk = Storage::disk(config('audit_integrity.anchoring.disk'));
        $temporaryDirectory = storage_path('app/audit-integrity-tmp');

        if (! is_dir($temporaryDirectory) && ! mkdir($temporaryDirectory, 0700, true) && ! is_dir($temporaryDirectory)) {
            $this->error('Unable to create the private audit proof working directory.');

            return self::FAILURE;
        }

        $failed = 0;

        AuditIntegrityCheckpoint::query()
            ->where('status', 'submitted')
            ->whereNotNull('proof_path')
            ->orderBy('id')
            ->chunkById(50, function ($checkpoints) use ($disk, $temporaryDirectory, &$failed): void {
                foreach ($checkpoints as $checkpoint) {
                    $input = tempnam($temporaryDirectory, 'audit-proof-');

                    if ($input === false) {
                        $failed++;

                        continue;
                    }

                    $proof = $input.'.ots';
                    $backup = $proof.'.bak';

                    try {
                        $contents = $disk->get($checkpoint->proof_path);
                        $document = $disk->get($checkpoint->document_path);

                        if (! hash_equals((string) $checkpoint->checkpoint_hash, hash('sha256', $document))) {
                            throw new \RuntimeException('Stored audit checkpoint document does not match its recorded digest.');
                        }
                        if (file_put_contents($input, $document, LOCK_EX) === false
                            || file_put_contents($proof, $contents, LOCK_EX) === false) {
                            throw new \RuntimeException('Unable to prepare the audit proof for upgrade.');
                        }

                        $process = new Process([
                            config('audit_integrity.anchoring.ots_binary'),
                            'upgrade',
                            $proof,
                        ]);
                        $process->setTimeout(120);
                        $process->run();

                        $upgradeOutput = $process->getOutput().$process->getErrorOutput();
                        $upgraded = file_get_contents($proof);

                        if ($upgraded === false || $upgraded === '') {
                            throw new \RuntimeException('OpenTimestamps returned an empty upgraded proof.');
                        }

                        if (! $process->isSuccessful() && ! str_contains($upgradeOutput, 'Failed! Timestamp not complete')) {
                            throw new \RuntimeException('OpenTimestamps proof upgrade failed.');
                        }

                        if ($disk->put($checkpoint->proof_path, $upgraded) !== true) {
                            throw new \RuntimeException('Unable to persist the upgraded OpenTimestamps proof.');
                        }

                        if (! $process->isSuccessful()) {
                            $checkpoint->forceFill([
                                'last_error' => 'Timestamp is still awaiting calendar aggregation and Bitcoin confirmation.',
                            ])->save();

                            continue;
                        }

                        $bitcoinNode = config('audit_integrity.anchoring.bitcoin_node');

                        if (filled($bitcoinNode)) {
                            $verification = new Process([
                                config('audit_integrity.anchoring.ots_binary'),
                                '--bitcoin-node',
                                $bitcoinNode,
                                'verify',
                                $proof,
                            ]);
                            $verification->setTimeout(120);
                            $verification->run();

                            $verificationOutput = $verification->getOutput().$verification->getErrorOutput();

                            if ($verification->isSuccessful() && str_contains($verificationOutput, 'Success! Bitcoin block')) {
                                $checkpoint->forceFill([
                                    'status' => 'upgraded',
                                    'upgraded_at' => now(),
                                    'last_error' => null,
                                ])->save();
                            } else {
                                $checkpoint->forceFill([
                                    'last_error' => 'OpenTimestamps proof is not yet independently verifiable against the configured Bitcoin node.',
                                ])->save();
                            }
                        }
                    } catch (Throwable $exception) {
                        $failed++;
                        $checkpoint->forceFill([
                            'last_error' => substr($exception->getMessage(), 0, 2000),
                        ])->save();
                        report($exception);
                    } finally {
                        if (is_file($input)) {
                            unlink($input);
                        }

                        if (is_file($proof)) {
                            unlink($proof);
                        }

                        if (is_file($backup)) {
                            unlink($backup);
                        }
                    }
                }
            });

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
