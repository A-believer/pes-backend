<?php

use App\Models\Invoice;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Update quotes and unpaid invoices that still reference the legacy default bank account.
     */
    public function up(): void {
        if (!Schema::hasTable('invoices')) {
            return;
        }

        DB::table('invoices')
            ->where(function ($query) {
                $query->where('document_type', 'quote')
                    ->orWhere(function ($unpaid) {
                        $unpaid->where('document_type', '!=', 'receipt')
                            ->where('status', '!=', 'paid')
                            ->where('amount_paid', '<=', 0);
                    });
            })
            ->orderBy('id')
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    $bank = json_decode($row->bank_details_json ?? '', true);
                    if (!is_array($bank)) {
                        continue;
                    }

                    if (($bank['sort_code'] ?? null) === '40-12-63' && ($bank['account_number'] ?? null) === '11744895') {
                        $updated = array_merge($bank, Invoice::DEFAULT_BANK_DETAILS);
                        DB::table('invoices')
                            ->where('id', $row->id)
                            ->update(['bank_details_json' => json_encode($updated)]);
                    }
                }
            });
    }

    public function down(): void {
        // Intentional no-op: do not revert unpaid documents back to legacy account details.
    }
};
