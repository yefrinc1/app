<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['clientes', 'users'] as $table) {
            $this->ensureUniqueId($table);
        }
    }

    private function ensureUniqueId(string $table): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'id')) {
            return;
        }

        $uniqueId = DB::selectOne(
            <<<'SQL'
                SELECT INDEX_NAME
                FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND NON_UNIQUE = 0
                GROUP BY INDEX_NAME
                HAVING COUNT(*) = 1 AND MAX(COLUMN_NAME) = 'id'
                LIMIT 1
                SQL,
            [DB::getDatabaseName(), $table]
        );

        if ($uniqueId) {
            return;
        }

        $safeTable = str_replace('`', '``', $table);
        $invalid = DB::selectOne(sprintf(
            'SELECT COUNT(*) total FROM (SELECT `id` FROM `%s` GROUP BY `id` HAVING `id` IS NULL OR COUNT(*) > 1) ids_invalidos',
            $safeTable
        ));

        if ((int) ($invalid->total ?? 0) > 0) {
            throw new RuntimeException("No se puede reparar {$table}.id porque contiene valores nulos o repetidos.");
        }

        $primary = DB::selectOne(
            'SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = ? AND TABLE_NAME = ? AND CONSTRAINT_TYPE = ? LIMIT 1',
            [DB::getDatabaseName(), $table, 'PRIMARY KEY']
        );

        if (! $primary) {
            DB::statement("ALTER TABLE `{$safeTable}` ADD PRIMARY KEY (`id`)");
            return;
        }

        $indexName = str_replace('`', '``', $table.'_id_unique');
        DB::statement("ALTER TABLE `{$safeTable}` ADD UNIQUE INDEX `{$indexName}` (`id`)");
    }

    public function down(): void
    {
        // La clave única repara integridad estructural y no debe eliminarse.
    }
};
