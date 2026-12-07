<?php
/**
 * 1-Click Aiven Cloud MySQL Database Importer & Health Check Tool
 * Supports creating a separate database (e.g. jewelry_db alongside defaultdb) + 1-click schema import.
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

function get_server_databases(?mysqli $serverConn): array {
    $dbs = [];
    if (!$serverConn || !($serverConn instanceof mysqli)) {
        return $dbs;
    }
    $res = db_safe_query($serverConn, "SHOW DATABASES");
    $skip = ['information_schema', 'mysql', 'performance_schema', 'sys'];
    if ($res && $res instanceof mysqli_result) {
        while ($row = $res->fetch_array(MYSQLI_NUM)) {
            $name = $row[0];
            if (!in_array(strtolower($name), $skip, true)) {
                $dbs[] = $name;
            }
        }
    }
    return $dbs;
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

$configuredDb = $dbInstance->getDatabase();
$activeDb = $configuredDb;
$serverConn = $conn ?: $dbInstance->connectWithoutDatabase();
$serverReachable = ($serverConn instanceof mysqli);

$actionResult = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $postAction = $_POST['action'];
    $targetDb = trim((string)($_POST['target_db'] ?? $configuredDb));
    $cleanReimport = isset($_POST['clean_reimport']) && $_POST['clean_reimport'] === '1';
    $executed = 0;
    $skipped = 0;
    $errors = [];
    $createdDbMsg = null;

    if (!preg_match('/^[a-zA-Z0-9_]{1,64}$/', $targetDb)) {
        $errors[] = 'Invalid database name. Use only letters, numbers, and underscores (max 64 chars).';
    } elseif (!$serverReachable) {
        $errors[] = 'Cannot connect to MySQL server: ' . ($dbInstance->getLastError() ?: 'Unknown error');
    } else {
        // Step A: Create database if requested or if importing into a not-yet-created DB
        if ($postAction === 'create_db' || $postAction === 'create_and_import' || $postAction === 'import_db') {
            $safeDb = $serverConn->real_escape_string($targetDb);
            $createOk = @$serverConn->query("CREATE DATABASE IF NOT EXISTS `{$safeDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            if (!$createOk) {
                $errors[] = "Failed to create database '{$targetDb}': " . $serverConn->error;
            } else {
                $createdDbMsg = "Database '{$targetDb}' is ready on Aiven MySQL.";
                if (!@$serverConn->select_db($targetDb)) {
                    $errors[] = "Could not select database '{$targetDb}': " . $serverConn->error;
                } else {
                    $activeDb = $targetDb;
                    if ($targetDb === $configuredDb) {
                        $conn = $serverConn;
                    }
                }
            }
        }

        // Step B: Import schema if requested
        if (count($errors) === 0 && ($postAction === 'import_db' || $postAction === 'create_and_import')) {
            if (!$sqlExists) {
                $errors[] = 'SQL dump file not found at database/jewelry_db.sql.';
            } else {
                $rawSql = file_get_contents($sqlFilePath);
                if ($rawSql === false) {
                    $errors[] = 'Failed to read database/jewelry_db.sql.';
                } else {
                    $rawSql = str_replace("'0000-00-00 00:00:00'", "'2020-11-12 00:00:00'", $rawSql);
                    $statements = parse_sql_statements($rawSql);

                    $serverConn->query("SET FOREIGN_KEY_CHECKS = 0");
                    $serverConn->query("SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO'");

                    if ($cleanReimport) {
                        foreach ($expectedTables as $tbl) {
                            $serverConn->query("DROP TABLE IF EXISTS `" . $serverConn->real_escape_string($tbl) . "`");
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

                        $ok = @$serverConn->query($stmt);
                        if ($ok) {
                            $executed++;
                        } else {
                            if (!$cleanReimport && in_array($serverConn->errno, [1062, 1068, 1050], true)) {
                                $skipped++;
                            } else {
                                $errors[] = "Statement #" . ($idx + 1) . " failed ({$serverConn->errno}): " . $serverConn->error;
                            }
                        }
                    }

                    $serverConn->query("SET FOREIGN_KEY_CHECKS = 1");
                }
            }
        }
    }

    $actionResult = [
        'action' => $postAction,
        'target_db' => $targetDb,
        'created_msg' => $createdDbMsg,
        'success' => count($errors) === 0,
        'executed' => $executed,
        'skipped' => $skipped,
        'errors' => $errors,
    ];
}

$isDbConnected = ($conn instanceof mysqli && @mysqli_ping($conn));
$existingDbs = get_server_databases($serverConn);
$inspectionConn = ($actionResult && $actionResult['success'] && $serverReachable) ? $serverConn : $conn;
$inspection = get_db_inspection($inspectionConn, $expectedTables);
$serverVersion = $serverReachable ? $serverConn->server_info : null;
$sslCipher = $inspection['ssl_cipher'];
if (!$sslCipher && $serverReachable) {
    $sslRes = db_safe_query($serverConn, "SHOW STATUS LIKE 'Ssl_cipher'");
    if ($sslRes && $sslRes instanceof mysqli_result && $sslRes->num_rows > 0) {
        $sslRow = $sslRes->fetch_assoc();
        $sslCipher = $sslRow['Value'] ?? null;
    }
}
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
            max-width: 960px;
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
                <small class="text-light">Create Separate Aiven Database &amp; 1-Click Schema Importer</small>
            </div>
            <div>
                <?php if ($isDbConnected): ?>
                    <span class="status-pill bg-success text-white"><i class="fas fa-check-circle"></i> DB Connected (<?php echo htmlspecialchars($configuredDb); ?>)</span>
                <?php elseif ($serverReachable): ?>
                    <span class="status-pill bg-warning text-dark"><i class="fas fa-server"></i> Server Ready (Create DB Below)</span>
                <?php else: ?>
                    <span class="status-pill bg-danger text-white"><i class="fas fa-times-circle"></i> Connection Failed</span>
                <?php endif; ?>
            </div>
        </div>

        <div class="card-body">
            <?php if ($actionResult !== null): ?>
                <?php if ($actionResult['success']): ?>
                    <div class="alert alert-success">
                        <h5><i class="fas fa-check-circle mr-1"></i> Success!</h5>
                        <?php if ($actionResult['created_msg']): ?>
                            <p class="mb-1"><?php echo htmlspecialchars($actionResult['created_msg']); ?></p>
                        <?php endif; ?>
                        <?php if ($actionResult['action'] !== 'create_db'): ?>
                            <p class="mb-1">Executed <strong><?php echo $actionResult['executed']; ?></strong> SQL statements into <code><?php echo htmlspecialchars($actionResult['target_db']); ?></code> (Skipped: <?php echo $actionResult['skipped']; ?>).</p>
                        <?php endif; ?>
                        <?php if ($inspection['admin_exists']): ?>
                            <p class="mb-1">Admin user verified: <strong><?php echo htmlspecialchars((string)$inspection['admin_email']); ?></strong> (Default password: <code>admin123</code>)</p>
                        <?php endif; ?>
                        <?php if ($actionResult['target_db'] !== $configuredDb): ?>
                            <hr>
                            <p class="mb-0 text-dark"><strong>Important:</strong> You imported into <code><?php echo htmlspecialchars($actionResult['target_db']); ?></code>, while Render's <code>DB_NAME</code> is currently <code><?php echo htmlspecialchars($configuredDb); ?></code>. Update Render's <code>DB_NAME</code> environment variable to <code><?php echo htmlspecialchars($actionResult['target_db']); ?></code> so the live app uses this new database.</p>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="alert alert-danger">
                        <h5><i class="fas fa-exclamation-triangle mr-1"></i> Operation Failed / Completed With Errors</h5>
                        <ul class="mb-0 pl-3">
                            <?php foreach (array_slice($actionResult['errors'], 0, 10) as $err): ?>
                                <li><small><?php echo htmlspecialchars($err); ?></small></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            <?php endif; ?>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <div class="card h-100 border">
                        <div class="card-header bg-light"><strong><i class="fas fa-server mr-1"></i> Aiven Server &amp; SSL Health Check</strong></div>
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
                                    <th>Configured DB_NAME</th>
                                    <td>
                                        <code><?php echo htmlspecialchars($configuredDb); ?></code>
                                        <?php if ($serverReachable && !in_array($configuredDb, $existingDbs, true)): ?>
                                            <span class="badge badge-warning ml-1">Not created yet</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <tr>
                                    <th>Existing Databases</th>
                                    <td>
                                        <?php if (count($existingDbs) > 0): ?>
                                            <?php foreach ($existingDbs as $d): ?>
                                                <span class="badge <?php echo $d === $configuredDb ? 'badge-success' : 'badge-secondary'; ?> mr-1"><?php echo htmlspecialchars($d); ?></span>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <span class="text-muted">N/A</span>
                                        <?php endif; ?>
                                    </td>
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
                                    <td><code><?php echo htmlspecialchars($sslCipher ?: 'N/A'); ?></code></td>
                                </tr>
                                <tr>
                                    <th>MySQL Version</th>
                                    <td><code><?php echo htmlspecialchars($serverVersion ?: 'Not connected'); ?></code></td>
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
                        <div class="card-header bg-light"><strong><i class="fas fa-table mr-1"></i> Tables &amp; Admin Verification (<?php echo htmlspecialchars($activeDb); ?>)</strong></div>
                        <div class="card-body">
                            <?php if (!$serverReachable): ?>
                                <div class="alert alert-danger mb-0">
                                    <strong>Server Connection Error:</strong><br>
                                    <?php echo htmlspecialchars($dbInstance->getLastError() ?: 'Could not connect to MySQL.'); ?>
                                    <hr>
                                    <small>Check Render env vars: <code>DB_SERVER</code>, <code>DB_PORT</code>, <code>DB_USERNAME</code>, <code>DB_PASSWORD</code>, <code>DB_NAME</code>, <code>DB_SSL=true</code>.</small>
                                </div>
                            <?php elseif (!$isDbConnected && (!$actionResult || !$actionResult['success'])): ?>
                                <div class="alert alert-warning mb-0">
                                    <strong>Separate Database Not Created Yet:</strong><br>
                                    Aiven MySQL server connected hai, lekin database <code><?php echo htmlspecialchars($configuredDb); ?></code> abhi create nahi hua hai.<br><br>
                                    Neeche target database name (jaise <code>jewelry_db</code>) enter karke <strong>Create Database &amp; Import Now</strong> par click karein — <code>defaultdb</code> bilkul untouched rahega!
                                </div>
                            <?php else: ?>
                                <?php if (count($inspection['tables']) === 0): ?>
                                    <div class="alert alert-warning">
                                        Database <code><?php echo htmlspecialchars($activeDb); ?></code> ready hai, lekin abhi <strong>0 tables</strong> hain. Neeche <strong>Create Database &amp; Import Now</strong> click karein.
                                    </div>
                                <?php else: ?>
                                    <div class="table-responsive" style="max-height: 210px; overflow-y: auto;">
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
                <div class="card-header bg-light">
                    <strong><i class="fas fa-plus-circle mr-1"></i> Create New Separate Database &amp; 1-Click Import</strong>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <div class="form-row align-items-end">
                            <div class="col-md-4 mb-2">
                                <label for="target_db" class="small font-weight-bold mb-1">Database Name (Separate from defaultdb)</label>
                                <input type="text" class="form-control" id="target_db" name="target_db" value="<?php echo htmlspecialchars($configuredDb === 'defaultdb' ? 'jewelry_db' : $configuredDb); ?>" pattern="[a-zA-Z0-9_]{1,64}" required>
                            </div>
                            <div class="col-md-4 mb-2">
                                <div class="custom-control custom-checkbox mt-2">
                                    <input type="checkbox" class="custom-control-input" id="cleanReimport" name="clean_reimport" value="1">
                                    <label class="custom-control-label" for="cleanReimport">Clean Re-import (Drop tables first)</label>
                                </div>
                            </div>
                            <div class="col-md-4 mb-2 text-md-right">
                                <button type="submit" name="action" value="create_and_import" class="btn btn-primary btn-block" <?php echo (!$serverReachable || !$sqlExists) ? 'disabled' : ''; ?>>
                                    <i class="fas fa-database mr-1"></i> Create Database &amp; Import Now
                                </button>
                            </div>
                        </div>
                        <small class="text-muted">Tip: Render Environment Variables me <code>DB_NAME</code> ki value isi database name (e.g. <code>jewelry_db</code>) ke barabar set karein.</small>
                    </form>

                    <hr>
                    <div class="d-flex justify-content-end flex-wrap">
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
