<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Log;

class AiDatabaseService
{
    /**
     * Return the list of tables + columns (schema map).
     */
    public function getSchema(): array
    {
        try {
            $tables = DB::select('SHOW TABLES');
            $schema = [];

            foreach ($tables as $row) {
                $table = array_values((array)$row)[0];
                $columns = Schema::getColumnListing($table);
                $schema[$table] = $columns;
            }

            Log::info('AiDatabaseService.getSchema executed', ['tables' => count($schema)]);
            return $schema;
        } catch (\Throwable $e) {
            Log::error('AiDatabaseService.getSchema failed', ['error' => $e->getMessage()]);
            return [];
        }
    }

    /**
     * Execute only safe SELECT queries.
     */
    public function runQuery(string $sql): array|string
    {
        $sql = trim($sql);
        $sql = rtrim($sql, ";");

        $normalized = strtolower($sql);
        if (!str_starts_with($normalized, 'select')) {
            return "❌ Only SELECT queries are allowed.";
        }

        try {
            $result = DB::select($sql);
            return json_decode(json_encode($result), true);
        } catch (\Throwable $e) {
            return "❌ Query failed: " . $e->getMessage();
        }
    }
}
