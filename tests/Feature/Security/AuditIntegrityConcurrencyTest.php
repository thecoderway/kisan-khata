<?php

namespace Tests\Feature\Security;

use App\Models\Shop;
use App\Models\User;
use App\Support\AuditIntegrityChain;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;
use Throwable;

#[Group('mysql-locking')]
class AuditIntegrityConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'audit_integrity.hmac_key' => 'test-only-audit-hmac-key-with-at-least-32-characters',
            'audit_integrity.key_version' => 'v1',
            'audit_integrity.keys' => [],
        ]);
    }

    public function test_concurrent_appends_serialize_on_the_global_chain_head(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql' || ! function_exists('pcntl_fork')) {
            $this->markTestSkipped('Audit chain concurrency requires MySQL and pcntl.');
        }

        $shop = Shop::factory()->create();
        $actor = User::factory()->create([
            'shop_id' => $shop->id,
            'role' => User::ROLE_OWNER,
        ]);

        $primary = DB::connection();
        $primary->beginTransaction();

        $firstId = DB::table('audit_logs')->insertGetId([
            'shop_id' => $shop->id,
            'user_id' => $actor->id,
            'action' => 'security.concurrent.first',
            'entity_type' => 'test',
            'entity_id' => 1,
            'created_at' => now(),
        ]);
        app(AuditIntegrityChain::class)->append('audit_logs', $firstId);

        $workerConnectionName = 'audit_integrity_concurrency_worker';
        $workerConnectionConfig = config('database.connections.'.DB::getDefaultConnection());
        $observerConnectionName = 'audit_integrity_concurrency_observer';
        config(["database.connections.{$observerConnectionName}" => $workerConnectionConfig]);
        DB::purge($observerConnectionName);
        $observer = DB::connection($observerConnectionName);

        [$parentSocket, $childSocket] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $pid = pcntl_fork();

        if ($pid === -1) {
            $primary->rollBack();
            fclose($parentSocket);
            fclose($childSocket);
            $this->fail('Unable to fork the audit integrity worker.');
        }

        if ($pid === 0) {
            fclose($parentSocket);

            try {
                config([
                    'database.default' => $workerConnectionName,
                    "database.connections.{$workerConnectionName}" => $workerConnectionConfig,
                ]);
                DB::setDefaultConnection($workerConnectionName);
                DB::purge($workerConnectionName);
                DB::connection($workerConnectionName);

                $connectionId = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
                fwrite($childSocket, json_encode(['connection_id' => $connectionId], JSON_THROW_ON_ERROR)."\n");

                DB::transaction(function () use ($shop, $actor): void {
                    $id = DB::table('audit_logs')->insertGetId([
                        'shop_id' => $shop->id,
                        'user_id' => $actor->id,
                        'action' => 'security.concurrent.second',
                        'entity_type' => 'test',
                        'entity_id' => 2,
                        'created_at' => now(),
                    ]);

                    app(AuditIntegrityChain::class)->append('audit_logs', $id);
                });

                fwrite($childSocket, json_encode(['result' => 'appended'], JSON_THROW_ON_ERROR)."\n");
                fclose($childSocket);
                pcntl_exec(PHP_BINARY, ['-r', 'exit(0);']);
                exit(1);
            } catch (Throwable $exception) {
                fwrite($childSocket, json_encode([
                    'error' => $exception::class,
                    'message' => $exception->getMessage(),
                ], JSON_THROW_ON_ERROR)."\n");
                fclose($childSocket);
                pcntl_exec(PHP_BINARY, ['-r', 'exit(1);']);
                exit(1);
            }
        }

        fclose($childSocket);
        $status = 0;

        try {
            stream_set_timeout($parentSocket, 15);
            $worker = json_decode((string) fgets($parentSocket), true, 512, JSON_THROW_ON_ERROR);
            $workerConnectionId = (int) $worker['connection_id'];
            $deadline = microtime(true) + 10;
            $observedHeadLockWait = false;

            do {
                $waiting = $observer->selectOne(
                    'SELECT COUNT(*) AS aggregate
                     FROM performance_schema.data_lock_waits AS waits
                     INNER JOIN performance_schema.threads AS requesting_thread
                       ON requesting_thread.THREAD_ID = waits.REQUESTING_THREAD_ID
                     WHERE requesting_thread.PROCESSLIST_ID = ?',
                    [$workerConnectionId],
                );

                if ((int) $waiting->aggregate > 0) {
                    $observedHeadLockWait = true;
                    break;
                }

                usleep(20_000);
            } while (microtime(true) < $deadline);

            $this->assertTrue($observedHeadLockWait, 'The second connection did not wait on the locked global audit-chain head.');

            $primary->commit();

            $line = fgets($parentSocket);
            $result = $line === false ? null : json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            pcntl_waitpid($pid, $status);

            $this->assertSame(['result' => 'appended'], $result);
            $this->assertSame(0, pcntl_wexitstatus($status));
            $this->assertSame(2, DB::table('audit_integrity_entries')->count());
            $this->assertSame([1, 2], DB::table('audit_integrity_entries')->orderBy('sequence')->pluck('sequence')->map(fn ($sequence): int => (int) $sequence)->all());
            $this->assertTrue(app(AuditIntegrityChain::class)->verify()['valid']);
        } finally {
            if ($primary->transactionLevel() > 0) {
                $primary->rollBack();
            }

            if (isset($pid) && $pid > 0 && pcntl_waitpid($pid, $status, WNOHANG) === 0) {
                pcntl_waitpid($pid, $status);
            }

            fclose($parentSocket);
            DB::disconnect($observerConnectionName);
            DB::purge($observerConnectionName);
            DB::purge($workerConnectionName);
        }
    }
}
