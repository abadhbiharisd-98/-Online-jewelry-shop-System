<?php
/**
 * 1-Click Aiven Cloud MySQL Database Importer & Health Check Tool
 * For Online Jewelry Shop System
 */

ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/admin/db_connect.php';

$sqlFilePath = __DIR__ . '/database/jewelry_db.sql';
$sqlExists = is_file($sqlFilePath);
$expectedTables = ['cart', 'categories', 'colours', 'orders', 'order_items', 'products', 'sizes', 'users'];

/**
 * Split SQL dump into executable statements safely without breaking on semicolons inside quotes.
 */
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
            // Check backslash escape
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

function get_db_inspection(?mysqli $conn, array $expectedTables): array {
    $info = [
        'tables' => [],
        'missing' => $expectedTables,
        'admin_exists' => false,
        'admin_email' => null,
        'server_version' => null,
        'ssl_cipher' => null,
    ];

    if (!$conn || !($conn instanceof mysqli)) {
        return $info;
    }

    $info['server_version'] = $conn->server_info;
    $sslRes = db_safe_query($conn, "SHOW STATUS LIKE 'Ssl_cipher'");
    if ($sslRes && $sslRes instanceof mysqli_result && $sslRes->num_rows > 0) {
        $row = $sslRes->fetch_assoc();
        $info['ssl_cipher'] = $row['Value'] ?? null;
    }

    $tblRes = db_safe_query($conn, "SHOW TABLES");
    $found = [];
    if ($tblRes && $tblRes instanceof mysqli_result) {
        while ($r = $tblRes->fetch_array(MYSQLI_NUM)) {
            $tblName = $r[0];
            $cntRes = db_safe_query($conn, "SELECT COUNT(*) AS c FROM `" . $conn->real_escape_string($tblName) . "`");
            $cnt = 0;
            if ($cntRes && $cntRes instanceof mysqli_result) {
                $cntRow = $cntRes->fetch_assoc();
                $cnt = (int)($cntRow['c'] ?? 0);
            }
            $found[$tblName] = $cnt;
        }
    }

    $info['tables'] = $found;
    $info['missing'] = array_values(array_diff($expectedTables, array_keys($found)));

    if (array_key_exists('users', $found)) {
        $admRes = db_safe_query($conn, "SELECT id, email, firstname, lastname FROM users WHERE type = 1 LIMIT 1");
        if ($admRes && $admRes instanceof mysqli_result && $admRes->num_rows > 0) {
            $adm = $admRes->fetch_assoc();
            $info['admin_exists'] = true;
            $info['admin_email'] = $adm['email'] ?? null;
        }
    }

    return $info;
}

$importResult = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'import_db') {
    $cleanReimport = isset($_POST['clean_reimport']) && $_POST['clean_reimport'] === '1';
    $executed = 0;
    $skipped = 0;
    $errors = [];

    if (!$conn || !($conn instanceof mysqli)) {
        $errors[] = 'Cannot import: Database connection failed (' . ($dbInstance->getLastError() ?: 'Unknown error') . ').';
    } elseif (!$sqlExists) {
        $errors[] = 'SQL dump file not found at database/jewelry_db.sql.';
    } else {
        $rawSql = file_get_contents($sqlFilePath);
        if ($rawSql === false) {
            $errors[] = 'Failed to read database/jewelry_db.sql.';
        } else {
            // Normalize zero dates for MySQL 8.x strict mode
            $rawSql = str_replace("'0000-00-00 00:00:00'", "'2020-11-12 00:00:00'", $rawSql);
            $statements = parse_sql_statements($rawSql);

            $conn->query("SET FOREIGN_KEY_CHECKS = 0");
            $conn->query("SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO'");

            if ($cleanReimport) {
                foreach ($expectedTables as $tbl) {
                    $conn->query("DROP TABLE IF EXISTS `" . $conn->real_escape_string($tbl) . "`");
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
                    // Ignore duplicate entry or duplicate PK when not clean re-importing
                    if (!$cleanReimport && in_array($conn->errno, [1062, 1068, 1050], true)) {
                        $skipped++;
                    } else {
                        $errors[] = "Statement #" . ($idx + 1) . " failed ({$conn->errno}): " . $conn->error;
                    }
                }
            }

            $conn->query("SET FOREIGN_KEY_CHECKS = 1");
        }
    }

    $importResult = [
        'success' => count($errors) === 0,
        'executed' => $executed,
        'skipped' => $skipped,
        'errors' => $errors,
    ];
}

$isConnected = isset($dbInstance) && $dbInstance->isConnected();
$inspection = get_db_inspection($conn, $expectedTables);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>1-Click Aiven DB Setup | Online Jewelry Shop</title>
    <link rel="stylesheet" href="assets/plugins/fontawesome-free/css/all.min.css">
    <link rel="stylesheet" href="assets/dist/css/adminlte.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #1a1f36 0%, #252b48 100%);
            min-height: 100vh;
            padding: 32px 16px;
        }
        .setup-container {
            max-width: 920px;
            margin: 0 auto;
        }
        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 12px;
            border-radius: 999px;
            font-weight: 600;
            font-size: 0.85rem;
        }
    </style>
</head>
<body>
<div class="setup-container">
    <div class="card shadow-lg border-0">
        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center flex-wrap">
            <div>
                <h4 class="mb-0"><i class="fas fa-gem mr-2"></i>Online Jewelry Shop — Aiven DB Setup</h4>
                <small class="text-light">1-Click Aiven Cloud MySQL SSL Connection &amp; Schema Importer</small>
            </div>
            <div>
                <?php if ($isConnected): ?>
                    <span class="status-pill bg-success text-white"><i class="fas fa-check-circle"></i> Aiven MySQL Connected</span>
                <?php else: ?>
                    <span class="status-pill bg-danger text-white"><i class="fas fa-times-circle"></i> Connection Failed</span>
                <?php endif; ?>
            </div>
        </div>

        <div class="card-body">
            <?php if ($importResult !== null): ?>
                <?php if ($importResult['success']): ?>
                    <div class="alert alert-success">
                        <h5><i class="fas fa-check-circle mr-1"></i> Database Import Successful!</h5>
                        <p class="mb-1">Executed <strong><?php echo $importResult['executed']; ?></strong> SQL statements (Skipped: <?php echo $importResult['skipped']; ?>).</p>
                        <?php if ($inspection['admin_exists']): ?>
                            <p class="mb-0">Admin user verified: <strong><?php echo htmlspecialchars((string)$inspection['admin_email']); ?></strong> (Default password: <code>admin123</code>)</p>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="alert alert-danger">
                        <h5><i class="fas fa-exclamation-triangle mr-1"></i> Import Completed With Errors</h5>
                        <p class="mb-1">Executed: <?php echo $importResult['executed']; ?> | Errors: <?php echo count($importResult['errors']); ?></p>
                        <ul class="mb-0 pl-3">
                            <?php foreach (array_slice($importResult['errors'], 0, 10) as $err): ?>
                                <li><small><?php echo htmlspecialchars($err); ?></small></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            <?php endif; ?>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <div class="card h-100 border">
                        <div class="card-header bg-light"><strong><i class="fas fa-server mr-1"></i> Connection &amp; Health Check</strong></div>
                        <div class="card-body p-0">
                            <table class="table table-sm mb-0">
                                <tr>
                                    <th>DB Host</th>
                                    <td><code><?php echo htmlspecialchars($dbInstance->getHost()); ?></code></td>
                                </tr>
                                <tr>
                                    <th>DB Port</th>
                                    <td><code><?php echo (int)$dbInstance->getPort(); ?></code></td>
                                </tr>
                                <tr>
                                    <th>DB Name</th>
                                    <td><code><?php echo htmlspecialchars($dbInstance->getDatabase()); ?></code></td>
                                </tr>
                                <tr>
                                    <th>DB User</th>
                                    <td><code><?php echo htmlspecialchars($dbInstance->getUser()); ?></code></td>
                                </tr>
                                <tr>
                                    <th>SSL Mode</th>
                                    <td>
                                        <?php if ($dbInstance->isSsl()): ?>
                                            <span class="badge badge-success">Enabled (MYSQLI_CLIENT_SSL)</span>
                                        <?php else: ?>
                                            <span class="badge badge-secondary">Disabled</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <tr>
                                    <th>SSL Cipher</th>
                                    <td><code><?php echo htmlspecialchars($inspection['ssl_cipher'] ?: 'N/A'); ?></code></td>
                                </tr>
                                <tr>
                                    <th>MySQL Version</th>
                                    <td><code><?php echo htmlspecialchars($inspection['server_version'] ?: 'Not connected'); ?></code></td>
                                </tr>
                                <tr>
                                    <th>SQL Dump</th>
                                    <td>
                                        <?php if ($sqlExists): ?>
                                            <span class="badge badge-info">database/jewelry_db.sql (<?php echo number_format(filesize($sqlFilePath) / 1024, 1); ?> KB)</span>
                                        <?php else: ?>
                                            <span class="badge badge-danger">Missing!</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="col-md-6 mb-3">
                    <div class="card h-100 border">
                        <div class="card-header bg-light"><strong><i class="fas fa-table mr-1"></i> Tables &amp; Admin Verification</strong></div>
                        <div class="card-body">
                            <?php if (!$isConnected): ?>
                                <div class="alert alert-danger mb-0">
                                    <strong>Connection Error:</strong><br>
                                    <?php echo htmlspecialchars($dbInstance->getLastError() ?: 'Could not connect to MySQL.'); ?>
                                    <hr>
                                    <small>Check Render environment variables: <code>DB_SERVER</code>, <code>DB_PORT</code>, <code>DB_USERNAME</code>, <code>DB_PASSWORD</code>, <code>DB_NAME</code>, <code>DB_SSL=true</code>.</small>
                                </div>
                            <?php else: ?>
                                <?php if (count($inspection['tables']) === 0): ?>
                                    <div class="alert alert-warning">
                                        Database is connected, but <strong>0 tables</strong> exist yet. Click <strong>Import Database Now</strong> below.
                                    </div>
                                <?php else: ?>
                                    <div class="table-responsive" style="max-height: 220px; overflow-y: auto;">
                                        <table class="table table-sm table-bordered mb-2">
                                            <thead class="thead-light">
                                                <tr>
                                                    <th>Table</th>
                                                    <th class="text-right">Rows</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($inspection['tables'] as $tName => $tCount): ?>
                                                    <tr>
                                                        <td><code><?php echo htmlspecialchars($tName); ?></code></td>
                                                        <td class="text-right"><span class="badge badge-primary"><?php echo (int)$tCount; ?></span></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>

                                <?php if (count($inspection['missing']) > 0): ?>
                                    <p class="text-danger mb-1"><small><strong>Missing tables:</strong> <?php echo htmlspecialchars(implode(', ', $inspection['missing'])); ?></small></p>
                                <?php else: ?>
                                    <p class="text-success mb-1"><small><i class="fas fa-check"></i> All <?php echo count($expectedTables); ?> required tables present.</small></p>
                                <?php endif; ?>

                                <?php if ($inspection['admin_exists']): ?>
                                    <div class="alert alert-light border py-2 px-3 mb-0 mt-2">
                                        <small><i class="fas fa-user-shield text-success mr-1"></i> Admin Account Ready: <strong><?php echo htmlspecialchars((string)$inspection['admin_email']); ?></strong></small>
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card border mt-2">
                <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <form method="POST" class="mb-2 mb-md-0 d-flex align-items-center flex-wrap">
                        <input type="hidden" name="action" value="import_db">
                        <div class="custom-control custom-checkbox mr-3 mb-2 mb-sm-0">
                            <input type="checkbox" class="custom-control-input" id="cleanReimport" name="clean_reimport" value="1">
                            <label class="custom-control-label" for="cleanReimport">Clean Re-import (Drop existing tables first)</label>
                        </div>
                        <button type="submit" class="btn btn-primary" <?php echo (!$isConnected || !$sqlExists) ? 'disabled' : ''; ?>>
                            <i class="fas fa-database mr-1"></i> Import Database Now (1-Click)
                        </button>
                    </form>

                    <div class="d-flex flex-wrap">
                        <a href="index.php" class="btn btn-outline-secondary mr-2 mb-1">
                            <i class="fas fa-store mr-1"></i> Storefront
                        </a>
                        <a href="login.php" class="btn btn-outline-info mr-2 mb-1">
                            <i class="fas fa-user mr-1"></i> Customer Login
                        </a>
                        <a href="admin/login.php" class="btn btn-success mb-1">
                            <i class="fas fa-lock mr-1"></i> Admin Login
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
