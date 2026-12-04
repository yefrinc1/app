<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'correo_globales',
            'correo_juegos',
            'codigo_verificacion',
        ] as $table) {
            $this->repairPrimaryAutoIncrement($table);
        }
    }

    private function repairPrimaryAutoIncrement(string $table): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'id')) {
            return;
        }

        $column = DB::selectOne(
            'SELECT COLUMN_TYPE, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [DB::getDatabaseName(), $table, 'id']
        );

        if (! $column) {
            return;
        }

        $columnType = strtolower((string) $column->COLUMN_TYPE);
        // MySQL anteriores a 8.0.17 incluyen el ancho de visualización en
        // COLUMN_TYPE (por ejemplo, bigint(20) unsigned). Sigue siendo un
        // entero válido y el ancho no cambia su capacidad ni su signo.
        if (! preg_match('/^(tinyint|smallint|mediumint|int|bigint)(\(\d+\))?( unsigned)?$/', $columnType)) {
            throw new RuntimeException("No se puede reparar {$table}.id porque su tipo es {$columnType}.");
        }

        $primaryColumns = DB::select(
            <<<'SQL'
                SELECT kcu.COLUMN_NAME
                FROM information_schema.TABLE_CONSTRAINTS tc
                INNER JOIN information_schema.KEY_COLUMN_USAGE kcu
                    ON kcu.CONSTRAINT_SCHEMA = tc.CONSTRAINT_SCHEMA
                    AND kcu.TABLE_NAME = tc.TABLE_NAME
                    AND kcu.CONSTRAINT_NAME = tc.CONSTRAINT_NAME
                WHERE tc.CONSTRAINT_SCHEMA = ?
                    AND tc.TABLE_NAME = ?
                    AND tc.CONSTRAINT_TYPE = 'PRIMARY KEY'
                ORDER BY kcu.ORDINAL_POSITION
                SQL,
            [DB::getDatabaseName(), $table]
        );

        if ($primaryColumns === []) {
            $safeTable = $this->escapeIdentifier($table);
            $invalidIds = DB::selectOne(sprintf(
                'SELECT COUNT(*) AS total FROM (SELECT `id` FROM `%s` GROUP BY `id` HAVING `id` IS NULL OR COUNT(*) > 1) AS invalid_ids',
                $safeTable
            ));

            if ((int) ($invalidIds->total ?? 0) > 0) {
                throw new RuntimeException("No se puede reparar {$table}.id porque contiene valores nulos o repetidos.");
            }

            DB::statement(sprintf('ALTER TABLE `%s` ADD PRIMARY KEY (`id`)', $safeTable));
        } elseif (count($primaryColumns) !== 1 || $primaryColumns[0]->COLUMN_NAME !== 'id') {
            throw new RuntimeException("No se puede reparar {$table}.id porque la tabla tiene otra clave primaria.");
        }

        if (str_contains(strtolower((string) $column->EXTRA), 'auto_increment')) {
            return;
        }

        $safeTable = $this->escapeIdentifier($table);
        $foreignKeys = $this->incomingForeignKeys($table);
        $droppedForeignKeys = [];

        try {
            foreach ($foreignKeys as $foreignKey) {
                DB::statement(sprintf(
                    'ALTER TABLE `%s` DROP FOREIGN KEY `%s`',
                    $this->escapeIdentifier($foreignKey['table']),
                    $this->escapeIdentifier($foreignKey['name'])
                ));
                $droppedForeignKeys[] = $foreignKey;
            }

            DB::statement(sprintf(
                'ALTER TABLE `%s` MODIFY `id` %s NOT NULL AUTO_INCREMENT',
                $safeTable,
                strtoupper($columnType)
            ));
        } finally {
            foreach ($droppedForeignKeys as $foreignKey) {
                $this->restoreForeignKey($foreignKey);
            }
        }
    }

    private function incomingForeignKeys(string $referencedTable): array
    {
        $rows = DB::select(
            <<<'SQL'
                SELECT
                    kcu.CONSTRAINT_NAME,
                    kcu.TABLE_NAME,
                    kcu.COLUMN_NAME,
                    kcu.REFERENCED_COLUMN_NAME,
                    kcu.ORDINAL_POSITION,
                    rc.UPDATE_RULE,
                    rc.DELETE_RULE
                FROM information_schema.KEY_COLUMN_USAGE AS kcu
                INNER JOIN information_schema.REFERENTIAL_CONSTRAINTS AS rc
                    ON rc.CONSTRAINT_SCHEMA = kcu.CONSTRAINT_SCHEMA
                    AND rc.TABLE_NAME = kcu.TABLE_NAME
                    AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
                WHERE kcu.CONSTRAINT_SCHEMA = ?
                    AND kcu.REFERENCED_TABLE_SCHEMA = ?
                    AND kcu.REFERENCED_TABLE_NAME = ?
                    AND kcu.REFERENCED_COLUMN_NAME IS NOT NULL
                ORDER BY kcu.TABLE_NAME, kcu.CONSTRAINT_NAME, kcu.ORDINAL_POSITION
                SQL,
            [DB::getDatabaseName(), DB::getDatabaseName(), $referencedTable]
        );

        $foreignKeys = [];

        foreach ($rows as $row) {
            $key = $row->TABLE_NAME.'|'.$row->CONSTRAINT_NAME;

            if (! isset($foreignKeys[$key])) {
                $foreignKeys[$key] = [
                    'table' => $row->TABLE_NAME,
                    'name' => $row->CONSTRAINT_NAME,
                    'columns' => [],
                    'referenced_table' => $referencedTable,
                    'referenced_columns' => [],
                    'update_rule' => $this->validRule($row->UPDATE_RULE),
                    'delete_rule' => $this->validRule($row->DELETE_RULE),
                ];
            }

            $foreignKeys[$key]['columns'][] = $row->COLUMN_NAME;
            $foreignKeys[$key]['referenced_columns'][] = $row->REFERENCED_COLUMN_NAME;
        }

        return array_values($foreignKeys);
    }

    private function restoreForeignKey(array $foreignKey): void
    {
        $columns = implode(', ', array_map(
            fn (string $column) => '`'.$this->escapeIdentifier($column).'`',
            $foreignKey['columns']
        ));
        $referencedColumns = implode(', ', array_map(
            fn (string $column) => '`'.$this->escapeIdentifier($column).'`',
            $foreignKey['referenced_columns']
        ));

        DB::statement(sprintf(
            'ALTER TABLE `%s` ADD CONSTRAINT `%s` FOREIGN KEY (%s) REFERENCES `%s` (%s) ON UPDATE %s ON DELETE %s',
            $this->escapeIdentifier($foreignKey['table']),
            $this->escapeIdentifier($foreignKey['name']),
            $columns,
            $this->escapeIdentifier($foreignKey['referenced_table']),
            $referencedColumns,
            $foreignKey['update_rule'],
            $foreignKey['delete_rule']
        ));
    }

    private function validRule(string $rule): string
    {
        $rule = strtoupper($rule);
        $allowedRules = ['RESTRICT', 'CASCADE', 'SET NULL', 'NO ACTION', 'SET DEFAULT'];

        if (! in_array($rule, $allowedRules, true)) {
            throw new RuntimeException("Regla de llave foránea no admitida: {$rule}.");
        }

        return $rule;
    }

    private function escapeIdentifier(string $identifier): string
    {
        return str_replace('`', '``', $identifier);
    }

    public function down(): void
    {
        // La reparación restaura integridad estructural y no debe revertirse.
    }
};
