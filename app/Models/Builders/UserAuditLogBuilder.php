<?php

namespace App\Models\Builders;

use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * Enforce tenant ownership and append-only behavior for user audit history.
 *
 * @template TModel of \App\Models\UserAuditLog
 *
 * @extends Builder<TModel>
 */
class UserAuditLogBuilder extends Builder
{
    public function update(array $values)
    {
        throw new LogicException('User audit records are append-only.');
    }

    public function delete()
    {
        throw new LogicException('User audit records are append-only.');
    }

    public function truncate()
    {
        throw new LogicException('User audit records are append-only.');
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        throw new LogicException('User audit records are append-only.');
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        throw new LogicException('User audit records are append-only.');
    }

    public function incrementEach(array $columns, array $extra = [])
    {
        throw new LogicException('User audit records are append-only.');
    }

    public function decrementEach(array $columns, array $extra = [])
    {
        throw new LogicException('User audit records are append-only.');
    }

    public function touch($column = null)
    {
        throw new LogicException('User audit records are append-only.');
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        throw new LogicException('User audit records are append-only.');
    }

    public function updateOrInsert(array $attributes, array|callable $values = []): bool
    {
        throw new LogicException('User audit records are append-only.');
    }

    public function insert(array $values)
    {
        throw new LogicException('Audit records must be written through AuditRecordWriter.');
    }

    public function insertOrIgnore(array $values)
    {
        throw new LogicException('Audit records must be written through AuditRecordWriter.');
    }

    public function insertGetId(array $values, $sequence = null)
    {
        throw new LogicException('Audit records must be written through AuditRecordWriter.');
    }

    public function insertUsing(array $columns, $query)
    {
        throw new LogicException('User audit records must be inserted with an explicit current shop context.');
    }

    public function insertOrIgnoreUsing(array $columns, $query)
    {
        throw new LogicException('User audit records must be inserted with an explicit current shop context.');
    }

    public function insertOrIgnoreReturning(array $values, array $returning = ['*'], array|string|null $uniqueBy = null)
    {
        throw new LogicException('User audit records must be inserted through tenant-scoped insert operations.');
    }

}
