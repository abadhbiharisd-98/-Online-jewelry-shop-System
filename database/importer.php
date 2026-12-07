<?php
/**
 * Shared SQL Parser & Idempotent Schema Importer for Aiven Cloud MySQL 8.x
 */

if (!function_exists('parse_sql_statements')) {
    function parse_sql_statements(string $sql): array {
        $statements = [];
        $buffer = '';
        $len = strlen($sql);
        $inSingleQuote = false;
        $inDoubleQuote = false;
        $inLineComment = false;
        $inBlockComment = false;

        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            $next = ($i + 1 < $len) ? $sql[$i + 1] : '';

            if ($inLineComment) {
                if ($ch === "\n") {
                    $inLineComment = false;
                }
                continue;
            }

            if ($inBlockComment) {
                if ($ch === '*' && $next === '/') {
                    $inBlockComment = false;
                    $i++;
                }
                continue;
            }

            if (!$inSingleQuote && !$inDoubleQuote) {
                if ($ch === '-' && $next === '-' && (($i + 2 < $len && ($sql[$i + 2] === ' ' || $sql[$i + 2] === "\t" || $sql[$i + 2] === "\r" || $sql[$i + 2] === "\n")) || $i + 2 === $len)) {
                    $inLineComment = true;
                    $i++;
                    continue;
                }
                if ($ch === '#') {
                    $inLineComment = true;
                    continue;
                }
                if ($ch === '/' && $next === '*') {
                    $inBlockComment = true;
                    $i++;
                    continue;
                }
            }

            if ($ch === "'" && !$inDoubleQuote) {
                $bsCount = 0;
                for ($j = $i - 1; $j >= 0 && $sql[$j] === '\\'; $j--) {
                    $bsCount++;
                }
                if ($bsCount % 2 === 0) {
                    if ($inSingleQuote && $next === "'") {
                        $buffer .= "''";
                        $i++;
                        continue;
                    }
                    $inSingleQuote = !$inSingleQuote;
                }
            } elseif ($ch === '"' && !$inSingleQuote) {
                $bsCount = 0;
                for ($j = $i - 1; $j >= 0 && $sql[$j] === '\\'; $j--) {
                    $bsCount++;
                }
                if ($bsCount % 2 === 0) {
                    $inDoubleQuote = !$inDoubleQuote;
                }
            }

            if ($ch === ';' && !$inSingleQuote && !$inDoubleQuote) {
                $trimmed = trim($buffer);
                if ($trimmed !== '') {
                    $statements[] = $trimmed;
                }
                $buffer = '';
            } else {
                $buffer .= $ch;
            }
        }

        $trimmed = trim($buffer);
        if ($trimmed !== '') {
            $statements[] = $trimmed;
        }

        return $statements;
    }
}

if (!function_exists('import_jewelry_schema')) {
    function import_jewelry_schema(mysqli $conn, string $sqlFilePath, bool $cleanReimport = false): array {
        $executed = 0;
        $skipped = 0;
        $errors = [];
        $expectedTables = ['cart', 'categories', 'colours', 'orders', 'order_items', 'products', 'sizes', 'users'];

        if (!is_file($sqlFilePath)) {
            return ['success' => false, 'executed' => 0, 'skipped' => 0, 'errors' => ['SQL file not found: ' . $sqlFilePath]];
        }

        $rawSql = file_get_contents($sqlFilePath);
        if ($rawSql === false) {
            return ['success' => false, 'executed' => 0, 'skipped' => 0, 'errors' => ['Failed to read SQL file.']];
        }

        $rawSql = str_replace("'0000-00-00 00:00:00'", "'2020-11-12 00:00:00'", $rawSql);
        $statements = parse_sql_statements($rawSql);

        @$conn->query("SET FOREIGN_KEY_CHECKS = 0");
        @$conn->query("SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO'");
        @$conn->query("SET SESSION sql_require_primary_key = 0");

        if ($cleanReimport) {
            foreach ($expectedTables as $tbl) {
                @$conn->query("DROP TABLE IF EXISTS `" . $conn->real_escape_string($tbl) . "`");
            }
        }

        foreach ($statements as $idx => $stmt) {
            $upper = strtoupper(ltrim($stmt));
            if ($upper === 'START TRANSACTION' || $upper === 'COMMIT') {
                $skipped++;
                continue;
            }
            if (stripos($upper, 'CREATE TABLE `') === 0 && !$cleanReimport) {
                $stmt = preg_replace('/^CREATE TABLE `/i', 'CREATE TABLE IF NOT EXISTS `', $stmt, 1);
            }

            $ok = @$conn->query($stmt);
            if ($ok) {
                $executed++;
            } else {
                if (!$cleanReimport && in_array($conn->errno, [1062, 1068, 1050], true)) {
                    $skipped++;
                } else {
                    $errors[] = "Statement #" . ($idx + 1) . " failed ({$conn->errno}): " . $conn->error;
                }
            }
        }

        @$conn->query("SET FOREIGN_KEY_CHECKS = 1");

        return [
            'success' => count($errors) === 0,
            'executed' => $executed,
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }
}

if (!function_exists('ensure_jewelry_schema_initialized')) {
    function ensure_jewelry_schema_initialized(?mysqli $conn): void {
        if (!$conn || !($conn instanceof mysqli)) {
            return;
        }
        $check = @$conn->query("SHOW TABLES LIKE 'products'");
        if ($check && $check instanceof mysqli_result && $check->num_rows > 0) {
            return;
        }
        import_jewelry_schema($conn, __DIR__ . '/jewelry_db.sql', false);
    }
}
