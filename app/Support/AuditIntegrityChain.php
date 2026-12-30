<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class AuditIntegrityChain
{
    private const TABLES = [
        'audit_logs',
        'user_audit_logs',
        'platform_admin_audit_events',
    ];

    private const ZERO_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    public function assertConfigured(): void
    {
        $this->key();
        $this->keyVersion();
    }

    public function append(string $table, int $recordId): void
    {
        if (! in_array($table, self::TABLES, true)) {
            throw new RuntimeException('Unsupported audit source table.');
        }

        if (DB::transactionLevel() < 1) {
            throw new RuntimeException('Audit integrity entries must be appended in the source record transaction.');
        }

        $key = $this->key();
        $version = $this->keyVersion();
        $record = DB::table($table)->where('id', $recordId)->first();

        if ($record === null) {
            throw new RuntimeException('Cannot chain a missing audit record.');
        }

        $payloadHash = hash('sha256', $this->canonicalJson((array) $record));

        // Serialize every append before checking the source reference. Checking
        // first permits two concurrent retries of the same source row to both
        // observe "missing"; the unique index would then abort the second write.
        $head = DB::table('audit_integrity_heads')->where('id', 1)->lockForUpdate()->first();

        if ($head === null) {
            throw new RuntimeException('Audit integrity chain head is missing.');
        }

        $existing = DB::table('audit_integrity_entries')
            ->where('source_table', $table)
            ->where('source_id', $recordId)
            ->first();

        if ($existing !== null) {
            if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                throw new RuntimeException('An existing audit chain entry does not match its source record.');
            }

            return;
        }

        $sequence = (int) $head->last_sequence + 1;
        $previousHash = (string) $head->last_hash;
        $material = $this->canonicalJson([
            'sequence' => $sequence,
            'source_table' => $table,
            'source_id' => $recordId,
            'payload_hash' => $payloadHash,
            'previous_hash' => $previousHash,
            'key_version' => $version,
        ]);
        $entryHash = hash_hmac('sha256', $material, $key);

        DB::table('audit_integrity_entries')->insert([
            'sequence' => $sequence,
            'source_table' => $table,
            'source_id' => $recordId,
            'payload_hash' => $payloadHash,
            'previous_hash' => $previousHash,
            'entry_hash' => $entryHash,
            'key_version' => $version,
            'created_at' => now(),
        ]);

        DB::table('audit_integrity_heads')->where('id', 1)->update([
            'last_sequence' => $sequence,
            'last_hash' => $entryHash,
            'updated_at' => now(),
        ]);
    }

    public function verify(): array
    {
        // A consistent snapshot prevents normal concurrent audit writes from
        // appearing as missing source rows or a mismatched head mid-verification.
        if (DB::transactionLevel() === 0) {
            return DB::transaction(fn (): array => $this->verifyWithinTransaction());
        }

        return $this->verifyWithinTransaction();
    }

    private function verifyWithinTransaction(): array
    {
        $this->assertConfigured();
        $expectedSequence = 1;
        $previousHash = self::ZERO_HASH;

        foreach (DB::table('audit_integrity_entries')->orderBy('sequence')->cursor() as $entry) {
            if ((int) $entry->sequence !== $expectedSequence || ! hash_equals($previousHash, (string) $entry->previous_hash)) {
                return ['valid' => false, 'sequence' => (int) $entry->sequence, 'reason' => 'sequence_or_previous_hash_mismatch'];
            }

            try {
                $key = $this->keyForVersion((string) $entry->key_version);
            } catch (RuntimeException) {
                return ['valid' => false, 'sequence' => (int) $entry->sequence, 'reason' => 'unsupported_key_version'];
            }

            if (! in_array($entry->source_table, self::TABLES, true)) {
                return ['valid' => false, 'sequence' => (int) $entry->sequence, 'reason' => 'unsupported_source_table'];
            }

            $record = DB::table($entry->source_table)->where('id', $entry->source_id)->first();

            if ($record === null) {
                return ['valid' => false, 'sequence' => (int) $entry->sequence, 'reason' => 'source_record_missing'];
            }

            $payloadHash = hash('sha256', $this->canonicalJson((array) $record));

            if (! hash_equals((string) $entry->payload_hash, $payloadHash)) {
                return ['valid' => false, 'sequence' => (int) $entry->sequence, 'reason' => 'source_payload_mismatch'];
            }

            $material = $this->canonicalJson([
                'sequence' => (int) $entry->sequence,
                'source_table' => (string) $entry->source_table,
                'source_id' => (int) $entry->source_id,
                'payload_hash' => $payloadHash,
                'previous_hash' => (string) $entry->previous_hash,
                'key_version' => (string) $entry->key_version,
            ]);
            $calculated = hash_hmac('sha256', $material, $key);

            if (! hash_equals((string) $entry->entry_hash, $calculated)) {
                return ['valid' => false, 'sequence' => (int) $entry->sequence, 'reason' => 'hmac_mismatch'];
            }

            $previousHash = (string) $entry->entry_hash;
            $expectedSequence++;
        }

        $sourceCount = 0;

        foreach (self::TABLES as $table) {
            $sourceCount += DB::table($table)->count();
        }

        if ($sourceCount !== $expectedSequence - 1) {
            return ['valid' => false, 'sequence' => $expectedSequence - 1, 'reason' => 'untracked_source_records'];
        }

        $head = DB::table('audit_integrity_heads')->where('id', 1)->first();

        if ($head === null || (int) $head->last_sequence !== $expectedSequence - 1 || ! hash_equals($previousHash, (string) $head->last_hash)) {
            return ['valid' => false, 'sequence' => $expectedSequence - 1, 'reason' => 'chain_head_mismatch'];
        }

        return ['valid' => true, 'sequence' => $expectedSequence - 1, 'reason' => null];
    }

    private function key(): string
    {
        $key = (string) config('audit_integrity.hmac_key');

        if (strlen($key) < 32) {
            throw new RuntimeException('AUDIT_LOG_HMAC_KEY must contain at least 32 characters.');
        }

        return $key;
    }

    private function keyForVersion(string $version): string
    {
        $currentVersion = $this->keyVersion();

        if ($version === $currentVersion) {
            return $this->key();
        }

        $keys = config('audit_integrity.keys', []);
        $key = is_array($keys) ? ($keys[$version] ?? null) : null;

        if (! is_string($key) || strlen($key) < 32) {
            throw new RuntimeException('No valid audit HMAC key is configured for key version '.$version.'.');
        }

        return $key;
    }

    private function keyVersion(): string
    {
        $version = (string) config('audit_integrity.key_version');

        if ($version === '' || strlen($version) > 32) {
            throw new RuntimeException('AUDIT_LOG_HMAC_KEY_VERSION must contain 1 to 32 characters.');
        }

        return $version;
    }

    private function canonicalJson(array $value): string
    {
        $normalize = function (mixed $item) use (&$normalize): mixed {
            if (! is_array($item)) {
                return $item;
            }

            if (! array_is_list($item)) {
                ksort($item, SORT_STRING);
            }

            foreach ($item as $key => $nested) {
                $item[$key] = $normalize($nested);
            }

            return $item;
        };

        return json_encode($normalize($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
