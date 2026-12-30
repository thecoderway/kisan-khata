<?php

namespace App\Console\Commands;

use App\Support\AuditIntegrityChain;
use Illuminate\Console\Command;
use Throwable;

class VerifyAuditIntegrity extends Command
{
    protected $signature = 'audit:integrity-verify';

    protected $description = 'Verify the append-only audit HMAC chain';

    public function handle(AuditIntegrityChain $chain): int
    {
        try {
            $result = $chain->verify();
        } catch (Throwable $exception) {
            $this->error('Audit integrity verification could not complete: '.$exception::class);

            return self::FAILURE;
        }

        if (! $result['valid']) {
            $this->error(sprintf(
                'Audit integrity verification failed at sequence %d (%s).',
                $result['sequence'],
                $result['reason'],
            ));

            return self::FAILURE;
        }

        $this->info(sprintf('Audit integrity chain verified: %d entr(y/ies).', $result['sequence']));

        return self::SUCCESS;
    }
}
