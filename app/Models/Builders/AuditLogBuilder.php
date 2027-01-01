<?php

namespace App\Models\Builders;

use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * Enforces tenant ownership and append-only semantics for generic audit history.
 *
 * @template TModel of \App\Models\AuditLog
 *
 * @extends Builder<TModel>
 */
class AuditLogBuilder extends Builder
{
    public function update(array $values)
    {
        throw new LogicException('Audit records are append-only.');
    }

    public function delete()
    {
        throw new LogicException('Audit records are append-only.');
    }

    public function truncate()
    {
        throw new LogicException('Audit records are append-only.');
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        throw new LogicException('Audit records are append-only.');
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        throw new LogicException('Audit records are append-only.');
    }

    public function incrementEach(array $columns, array $extra = [])
    {
        throw new LogicException('Audit records are append-only.');
    }

    public function decrementEach(array $columns, array $extra = [])
    {
        throw new LogicException('Audit records are append-only.');
    }

    public function touch($column = null)
    {
        throw new LogicException('Audit records are append-only.');
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        throw new LogicException('Audit records are append-only.');
    }

    public function updateOrInsert(array $attributes, array|callable $values = []): bool
    {
        throw new LogicException('Audit records are append-only.');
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
        throw new LogicException('Audit records require explicit tenant-scoped insertion.');
    }

    public function insertOrIgnoreUsing(array $columns, $query)
    {
        throw new LogicException('Audit records require explicit tenant-scoped insertion.');
    }

    public function insertOrIgnoreReturning(array $values, array $returning = ['*'], array|string|null $uniqueBy = null)
    {
        throw new LogicException('Audit records require explicit tenant-scoped insertion.');
    }

}
