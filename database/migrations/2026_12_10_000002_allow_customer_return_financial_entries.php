<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return;
        }

        DB::statement(
            "ALTER TABLE financial_transactions
             DROP CHECK ft_type_check,
             ADD CONSTRAINT ft_type_check CHECK (transaction_type IN (
                 'SALE_POSTING',
                 'PAYMENT_POSTING',
                 'INTEREST_POSTING',
                 'CAPITALIZATION',
                 'REVERSAL',
                 'CUSTOMER_RETURN'
             ))"
        );

        DB::statement(
            "ALTER TABLE ledger_entries
             DROP CHECK le_kind_check,
             ADD CONSTRAINT le_kind_check CHECK (entry_kind IN (
                 'SALE',
                 'INTEREST',
                 'PAYMENT',
                 'CAPITALIZATION',
                 'REVERSAL',
                 'CUSTOMER_RETURN'
             ))"
        );
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return;
        }

        if (DB::table('financial_transactions')->where('transaction_type', 'CUSTOMER_RETURN')->exists()
            || DB::table('ledger_entries')->where('entry_kind', 'CUSTOMER_RETURN')->exists()) {
            throw new RuntimeException('Cannot remove Customer Return transaction types while posted history exists.');
        }

        DB::statement(
            "ALTER TABLE financial_transactions
             DROP CHECK ft_type_check,
             ADD CONSTRAINT ft_type_check CHECK (transaction_type IN (
                 'SALE_POSTING',
                 'PAYMENT_POSTING',
                 'INTEREST_POSTING',
                 'CAPITALIZATION',
                 'REVERSAL'
             ))"
        );

        DB::statement(
            "ALTER TABLE ledger_entries
             DROP CHECK le_kind_check,
             ADD CONSTRAINT le_kind_check CHECK (entry_kind IN (
                 'SALE',
                 'INTEREST',
                 'PAYMENT',
                 'CAPITALIZATION',
                 'REVERSAL'
             ))"
        );
    }
};
