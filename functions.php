<?php
$adminEmail = getenv('SIMGCI_ADMIN_EMAIL');
if ($adminEmail !== false && filter_var($adminEmail, FILTER_VALIDATE_EMAIL) && !defined('ADMIN_EMAIL')) {
    define('ADMIN_EMAIL', $adminEmail);
}

function init_db() {
    $dbDir = __DIR__ . '/data';
    if (!is_dir($dbDir)) {
        mkdir($dbDir, 0755, true);
    }
    $dbFile = $dbDir . '/farm.db';
    $pdo = new PDO('sqlite:' . $dbFile);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY,
        username TEXT UNIQUE,
        password TEXT
    )");
    // Ensure users table has role and customer_id columns
    $userCols = $pdo->query('PRAGMA table_info(users)')->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('role', $userCols, true)) {
        $pdo->exec('ALTER TABLE users ADD COLUMN role TEXT');
        $pdo->exec("UPDATE users SET role = 'admin' WHERE role IS NULL");
    }
    if (!in_array('customer_id', $userCols, true)) {
        $pdo->exec('ALTER TABLE users ADD COLUMN customer_id INTEGER');
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS customers (
        id INTEGER PRIMARY KEY,
        name TEXT,
        phone TEXT,
        source TEXT,
        notes TEXT,
        created_at TEXT
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS products (
        id INTEGER PRIMARY KEY,
        name TEXT UNIQUE,
        description TEXT,
        price REAL,
        unit TEXT,
        category TEXT,
        stock INTEGER,
        created_at TEXT,
        is_active INTEGER NOT NULL DEFAULT 1,
        low_stock_threshold INTEGER NOT NULL DEFAULT 5,
        low_stock_notified INTEGER NOT NULL DEFAULT 0
    )");
    $productCols = $pdo->query('PRAGMA table_info(products)')->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('is_active', $productCols, true)) {
        $pdo->exec('ALTER TABLE products ADD COLUMN is_active INTEGER NOT NULL DEFAULT 1');
    }
    if (!in_array('low_stock_threshold', $productCols, true)) {
        $pdo->exec('ALTER TABLE products ADD COLUMN low_stock_threshold INTEGER NOT NULL DEFAULT 5');
    }
    if (!in_array('low_stock_notified', $productCols, true)) {
        $pdo->exec('ALTER TABLE products ADD COLUMN low_stock_notified INTEGER NOT NULL DEFAULT 0');
    }
    $pdo->prepare('UPDATE products SET is_active = 0 WHERE name = ?')->execute(['Egg crate 60']);

    $pdo->exec("CREATE TABLE IF NOT EXISTS orders (
        id INTEGER PRIMARY KEY,
        customer_id INTEGER,
        product_id INTEGER,
        quantity INTEGER,
        total REAL,
        status TEXT,
        delivery_instructions TEXT,
        pickup_date TEXT,
        delivery_date TEXT,
        created_at TEXT,
        FOREIGN KEY(customer_id) REFERENCES customers(id),
        FOREIGN KEY(product_id) REFERENCES products(id)
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS broiler_batches (
        id INTEGER PRIMARY KEY,
        name TEXT,
        start_date TEXT,
        age_weeks INTEGER,
        pending_count INTEGER,
        expected_sell_date TEXT,
        notes TEXT,
        created_at TEXT
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS egg_collections (
        id INTEGER PRIMARY KEY,
        collected_at TEXT,
        crate_30 INTEGER,
        crate_60 INTEGER,
        singles INTEGER,
        notes TEXT
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS notifications (
        id INTEGER PRIMARY KEY,
        title TEXT,
        message TEXT,
        created_at TEXT,
        audience TEXT NOT NULL DEFAULT 'customers',
        customer_id INTEGER
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS expenses (
        id INTEGER PRIMARY KEY,
        expense_date TEXT NOT NULL,
        category TEXT NOT NULL,
        amount REAL NOT NULL CHECK(amount > 0),
        notes TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL
    )");
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_expenses_expense_date ON expenses(expense_date)');
    $notificationCols = $pdo->query('PRAGMA table_info(notifications)')->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('audience', $notificationCols, true)) {
        $pdo->exec("ALTER TABLE notifications ADD COLUMN audience TEXT NOT NULL DEFAULT 'customers'");
    }
    if (!in_array('customer_id', $notificationCols, true)) {
        $pdo->exec('ALTER TABLE notifications ADD COLUMN customer_id INTEGER');
    }

    $stmt = $pdo->query('SELECT COUNT(*) FROM users');
    if ($stmt->fetchColumn() == 0) {
        $password = password_hash('farm1234', PASSWORD_DEFAULT);
        $pdo->prepare('INSERT INTO users (username, password) VALUES (?, ?)')->execute(['admin', $password]);
    }

    $columns = $pdo->query('PRAGMA table_info(products)')->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('created_at', $columns, true)) {
        $pdo->exec('ALTER TABLE products ADD COLUMN created_at TEXT');
    }

    // Ensure orders table has pickup_date and delivery_date columns (safe for existing DBs)
    $orderCols = $pdo->query('PRAGMA table_info(orders)')->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('pickup_date', $orderCols, true)) {
        $pdo->exec('ALTER TABLE orders ADD COLUMN pickup_date TEXT');
    }
    if (!in_array('delivery_date', $orderCols, true)) {
        $pdo->exec('ALTER TABLE orders ADD COLUMN delivery_date TEXT');
    }
    if (!in_array('delivery_instructions', $orderCols, true)) {
        $pdo->exec('ALTER TABLE orders ADD COLUMN delivery_instructions TEXT');
    }

    $stmt = $pdo->query('SELECT COUNT(*) FROM products');
    if ($stmt->fetchColumn() == 0) {
        $products = [
            ['Broiler bird', 'Live broiler ready to sell', 100.00, 'bird', 'broiler', 0],
            ['Egg crate 30', '30-pack eggs', 70.00, 'crate', 'eggs', 0],
            ['Single egg', 'Individual egg', 3.00, 'egg', 'eggs', 0],
        ];
        $insert = $pdo->prepare('INSERT INTO products (name, description, price, unit, category, stock, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
        foreach ($products as $product) {
            $insert->execute([
                $product[0],
                $product[1],
                $product[2],
                $product[3],
                $product[4],
                $product[5],
                date('Y-m-d H:i:s'),
            ]);
        }
    }

    sync_low_stock_alerts($pdo);
    return $pdo;
}

function h($value) {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function flash($message, $type = 'success') {
    if (!isset($_SESSION)) {
        session_start();
    }
    $_SESSION['flash'][] = ['message' => $message, 'type' => $type];
}

function show_flash() {
    if (empty($_SESSION['flash'])) {
        return;
    }
    foreach ($_SESSION['flash'] as $flash) {
        $class = $flash['type'] === 'error' ? 'alert' : 'success';
        echo '<div class="' . $class . '">' . h($flash['message']) . '</div>';
    }
    unset($_SESSION['flash']);
}

function get_rows($pdo, $sql, $params = []) {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function get_row($pdo, $sql, $params = []) {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function create_notification(PDO $pdo, string $title, string $message, string $audience = 'customers', ?int $customerId = null): int {
    if (!in_array($audience, ['admin', 'customers'], true)) {
        throw new InvalidArgumentException('Unsupported notification audience.');
    }
    if ($customerId !== null && $audience !== 'customers') {
        throw new InvalidArgumentException('Customer notifications must use the customer audience.');
    }

    $stmt = $pdo->prepare('INSERT INTO notifications (title, message, created_at, audience, customer_id) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$title, $message, date('Y-m-d H:i:s'), $audience, $customerId]);
    return (int)$pdo->lastInsertId();
}

function sync_low_stock_alerts(PDO $pdo): void {
    $products = get_rows(
        $pdo,
        'SELECT id, name, COALESCE(stock, 0) AS stock, low_stock_threshold, low_stock_notified FROM products WHERE is_active = 1 AND ((low_stock_notified = 0 AND COALESCE(stock, 0) <= low_stock_threshold) OR (low_stock_notified = 1 AND COALESCE(stock, 0) > low_stock_threshold))'
    );
    if (!$products) {
        return;
    }

    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) {
        $pdo->beginTransaction();
    }

    try {
        foreach ($products as $product) {
            if ((int)$product['low_stock_notified'] === 1) {
                $reset = $pdo->prepare('UPDATE products SET low_stock_notified = 0 WHERE id = ? AND is_active = 1 AND low_stock_notified = 1 AND COALESCE(stock, 0) > low_stock_threshold');
                $reset->execute([(int)$product['id']]);
                continue;
            }

            $claim = $pdo->prepare('UPDATE products SET low_stock_notified = 1 WHERE id = ? AND is_active = 1 AND low_stock_notified = 0 AND COALESCE(stock, 0) <= low_stock_threshold');
            $claim->execute([(int)$product['id']]);
            if ($claim->rowCount() === 1) {
                $message = sprintf(
                    '%s has %d units in stock (alert threshold: %d).',
                    $product['name'],
                    (int)$product['stock'],
                    (int)$product['low_stock_threshold']
                );
                create_notification($pdo, 'Low stock: ' . $product['name'], $message, 'admin');
            }
        }

        if ($ownsTransaction) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownsTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function get_expense_categories(): array {
    return ['Feed', 'Medication', 'Vaccines', 'Veterinary care', 'Transport', 'Packaging', 'Utilities', 'Labour', 'Other'];
}

function is_valid_calendar_date($value): bool {
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return false;
    }

    [$year, $month, $day] = array_map('intval', explode('-', $value));
    return checkdate($month, $day, $year);
}

function handle_expense_submission(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_POST['action'] ?? '') !== 'add_expense') {
        return;
    }
    if (!is_admin()) {
        http_response_code(403);
        exit('Admin access required.');
    }

    $expenseDate = $_POST['expense_date'] ?? '';
    $category = $_POST['category'] ?? '';
    $amount = filter_var($_POST['amount'] ?? '', FILTER_VALIDATE_FLOAT);
    $amountValue = $amount === false ? 0.0 : round((float)$amount, 2);
    $notes = $_POST['notes'] ?? '';

    if (
        !is_valid_calendar_date($expenseDate)
        || !is_string($category)
        || !in_array($category, get_expense_categories(), true)
        || $amount === false
        || !is_finite((float)$amount)
        || $amountValue <= 0
        || !is_string($notes)
        || strlen($notes) > 500
    ) {
        flash('Enter a valid date, category, and positive amount. Notes may be up to 500 characters.', 'error');
        header('Location: index.php?page=expenses');
        exit;
    }

    $stmt = $pdo->prepare('INSERT INTO expenses (expense_date, category, amount, notes, created_at) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$expenseDate, $category, $amountValue, trim($notes), date('Y-m-d H:i:s')]);
    flash('Expense recorded.');
    header('Location: index.php?page=expenses');
    exit;
}

function handle_expense_export(PDO $pdo): void {
    if (($_GET['action'] ?? '') !== 'export_csv') {
        return;
    }
    if (!is_admin()) {
        http_response_code(403);
        exit('Admin access required.');
    }

    $rows = get_rows($pdo, 'SELECT id, expense_date, category, amount, notes, created_at FROM expenses ORDER BY expense_date DESC, id DESC');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="expenses.csv"');
    $output = fopen('php://output', 'w');
    if ($output === false) {
        throw new RuntimeException('Could not open the expense CSV export stream.');
    }
    fputcsv($output, ['id', 'expense_date', 'category', 'amount', 'notes', 'created_at']);
    foreach ($rows as $row) {
        $notes = (string)$row['notes'];
        if (preg_match('/^[\t\r\n ]*[=+\-@]/', $notes)) {
            $notes = "'" . $notes;
        }
        fputcsv($output, [$row['id'], $row['expense_date'], $row['category'], $row['amount'], $notes, $row['created_at']]);
    }
    fclose($output);
    exit;
}

function get_database_backup_directory(?string $databaseFile = null): string {
    $databaseFile = $databaseFile ?? __DIR__ . '/data/farm.db';
    return dirname($databaseFile) . DIRECTORY_SEPARATOR . 'backups';
}

function is_database_backup_filename(string $filename): bool {
    return preg_match('/^farm-(?:daily-\d{8}|manual-\d{8}-\d{6}-[a-f0-9]{12}|pre-restore-\d{8}-\d{6}-[a-f0-9]{12})\.sqlite$/D', $filename) === 1;
}

function get_database_backup_files(?string $databaseFile = null): array {
    $directory = get_database_backup_directory($databaseFile);
    if (!is_dir($directory)) {
        return [];
    }

    $files = [];
    foreach (new DirectoryIterator($directory) as $entry) {
        $filename = $entry->getFilename();
        if (!$entry->isFile() || !is_database_backup_filename($filename)) {
            continue;
        }

        if (strpos($filename, 'farm-daily-') === 0) {
            $type = 'Daily';
        } elseif (strpos($filename, 'farm-manual-') === 0) {
            $type = 'Manual';
        } else {
            $type = 'Pre-restore safety';
        }

        $files[] = [
            'filename' => $filename,
            'type' => $type,
            'created_at' => date('Y-m-d H:i:s', $entry->getMTime()),
            'size' => $entry->getSize(),
            'modified_at' => $entry->getMTime(),
        ];
    }

    usort($files, function ($left, $right) {
        return $right['modified_at'] <=> $left['modified_at'];
    });

    return $files;
}

function prune_database_backups(?string $databaseFile = null, $preserveFilename = null): void {
    $directory = get_database_backup_directory($databaseFile);
    $files = get_database_backup_files($databaseFile);
    $preserveFilenames = is_array($preserveFilename) ? $preserveFilename : [$preserveFilename];
    $preserveFilenames = array_values(array_unique(array_filter($preserveFilenames, 'is_string')));
    $existingPreserved = array_intersect($preserveFilenames, array_column($files, 'filename'));
    $kept = 0;
    $limit = max(0, 30 - count($existingPreserved));
    foreach ($files as $file) {
        if (in_array($file['filename'], $existingPreserved, true)) {
            continue;
        }
        if ($kept < $limit) {
            $kept++;
            continue;
        }

        $path = $directory . DIRECTORY_SEPARATOR . $file['filename'];
        if (is_file($path) && !unlink($path) && is_file($path)) {
            throw new RuntimeException('Could not remove an expired database backup.');
        }
    }
}

function is_valid_sqlite_file(string $path): bool {
    if (!is_file($path) || !class_exists('SQLite3')) {
        return false;
    }

    $database = new SQLite3($path, SQLITE3_OPEN_READONLY);
    $database->busyTimeout(5000);
    try {
        $result = @$database->querySingle('PRAGMA integrity_check');
    } finally {
        $database->close();
    }

    return $result === 'ok';
}

function is_valid_farm_database(string $path): bool {
    if (!is_file($path) || !class_exists('SQLite3')) {
        return false;
    }

    $database = new SQLite3($path, SQLITE3_OPEN_READONLY);
    $database->busyTimeout(5000);
    try {
        if (@$database->querySingle('PRAGMA integrity_check') !== 'ok') {
            return false;
        }
        return (int)@$database->querySingle(
            "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name IN ('users', 'customers', 'products', 'orders', 'broiler_batches', 'egg_collections', 'notifications')"
        ) === 7;
    } finally {
        $database->close();
    }
}

function create_database_backup(
    PDO $pdo,
    string $type = 'manual',
    ?string $databaseFile = null,
    ?string $preserveFilename = null
): string {
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
        throw new RuntimeException('Database backups are only supported for SQLite databases.');
    }
    if (!class_exists('SQLite3') || !method_exists('SQLite3', 'backup')) {
        throw new RuntimeException('The PHP SQLite3 extension is required for database backups.');
    }
    if (!in_array($type, ['daily', 'manual', 'pre-restore'], true)) {
        throw new InvalidArgumentException('Unsupported database backup type.');
    }

    $databaseFile = $databaseFile ?? __DIR__ . '/data/farm.db';
    if (!is_file($databaseFile)) {
        throw new RuntimeException('The farm database file could not be found.');
    }

    $directory = get_database_backup_directory($databaseFile);
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Could not create the database backup directory.');
    }

    $date = date('Ymd');
    if ($type === 'daily') {
        $filename = 'farm-daily-' . $date . '.sqlite';
        $finalPath = $directory . DIRECTORY_SEPARATOR . $filename;
        if (is_file($finalPath)) {
            if (filesize($finalPath) > 0) {
                prune_database_backups($databaseFile, array_filter([$preserveFilename, $filename], 'is_string'));
                return $filename;
            }
            if (!unlink($finalPath)) {
                throw new RuntimeException('Could not replace an incomplete daily database backup.');
            }
        }
    } else {
        $prefix = $type === 'manual' ? 'manual' : 'pre-restore';
        $filename = 'farm-' . $prefix . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(6)) . '.sqlite';
        $finalPath = $directory . DIRECTORY_SEPARATOR . $filename;
    }

    $temporaryPath = $directory . DIRECTORY_SEPARATOR . '.farm-backup-' . bin2hex(random_bytes(8)) . '.tmp';
    $source = null;
    $destination = null;
    try {
        $source = new SQLite3($databaseFile, SQLITE3_OPEN_READONLY);
        $source->busyTimeout(5000);
        $destination = new SQLite3($temporaryPath);
        $destination->busyTimeout(5000);
        if (!$source->backup($destination)) {
            throw new RuntimeException('SQLite could not copy the farm database: ' . $source->lastErrorMsg());
        }
        $destination->close();
        $destination = null;
        $source->close();
        $source = null;

        if (!is_valid_sqlite_file($temporaryPath)) {
            throw new RuntimeException('The generated database backup did not pass its integrity check.');
        }
        if (!rename($temporaryPath, $finalPath)) {
            if ($type !== 'daily' || !is_file($finalPath) || filesize($finalPath) === 0 || !is_valid_sqlite_file($finalPath)) {
                throw new RuntimeException('Could not finalize the database backup file.');
            }
            if (!unlink($temporaryPath)) {
                throw new RuntimeException('Could not remove a duplicate daily backup file.');
            }
        }

        prune_database_backups($databaseFile, array_filter([$preserveFilename, $filename], 'is_string'));
        return $filename;
    } catch (Throwable $e) {
        if ($destination instanceof SQLite3) {
            $destination->close();
        }
        if ($source instanceof SQLite3) {
            $source->close();
        }
        if (is_file($temporaryPath) && !unlink($temporaryPath)) {
            error_log('Simgci could not remove an incomplete database backup file.');
        }
        throw $e;
    }
}

function run_daily_database_backup(PDO $pdo): void {
    create_database_backup($pdo, 'daily');
}

function resolve_database_backup_path(string $filename, ?string $databaseFile = null): string {
    if (basename($filename) !== $filename || !is_database_backup_filename($filename)) {
        throw new InvalidArgumentException('Invalid database backup selection.');
    }

    $directory = realpath(get_database_backup_directory($databaseFile));
    if ($directory === false) {
        throw new RuntimeException('The database backup directory does not exist.');
    }
    $path = realpath($directory . DIRECTORY_SEPARATOR . $filename);
    if ($path === false || dirname($path) !== $directory || !is_file($path)) {
        throw new RuntimeException('The selected database backup could not be found.');
    }

    return $path;
}

function copy_sqlite_database(string $sourcePath, string $destinationPath): void {
    $source = new SQLite3($sourcePath, SQLITE3_OPEN_READONLY);
    $destination = null;
    $source->busyTimeout(5000);
    try {
        $destination = new SQLite3($destinationPath);
        $destination->busyTimeout(5000);
        if (!$source->backup($destination)) {
            throw new RuntimeException('SQLite could not restore the selected database: ' . $source->lastErrorMsg());
        }
    } finally {
        $source->close();
        if ($destination instanceof SQLite3) {
            $destination->close();
        }
    }

    if (!is_valid_farm_database($destinationPath)) {
        throw new RuntimeException('The restored database failed its integrity or farm-schema check.');
    }
}

function restore_database_backup(PDO $pdo, string $filename, ?string $databaseFile = null): string {
    $databaseFile = $databaseFile ?? __DIR__ . '/data/farm.db';
    $backupPath = resolve_database_backup_path($filename, $databaseFile);
    if (!is_valid_farm_database($backupPath)) {
        throw new RuntimeException('The selected backup failed its integrity or farm-schema check.');
    }

    $safetyBackup = create_database_backup($pdo, 'pre-restore', $databaseFile, $filename);
    try {
        copy_sqlite_database($backupPath, $databaseFile);
        return $safetyBackup;
    } catch (Throwable $restoreError) {
        try {
            $safetyPath = resolve_database_backup_path($safetyBackup, $databaseFile);
            copy_sqlite_database($safetyPath, $databaseFile);
        } catch (Throwable $rollbackError) {
            throw new RuntimeException(
                'Restore and automatic recovery failed. Keep the pre-restore safety backup: ' . $safetyBackup,
                0,
                $rollbackError
            );
        }
        throw new RuntimeException(
            'Restore failed; the current database was recovered from safety backup: ' . $safetyBackup,
            0,
            $restoreError
        );
    }
}

function handle_database_backup_actions(PDO $pdo): void {
    if (($_GET['action'] ?? '') === 'download') {
        if (!is_admin()) {
            http_response_code(403);
            exit('Admin access required.');
        }

        $filename = $_GET['file'] ?? '';
        if (!is_string($filename)) {
            http_response_code(404);
            exit('Backup not found.');
        }
        try {
            $path = resolve_database_backup_path($filename);
        } catch (Throwable $e) {
            http_response_code(404);
            exit('Backup not found.');
        }

        header('Content-Type: application/vnd.sqlite3');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($path));
        if (readfile($path) === false) {
            throw new RuntimeException('Could not read the selected database backup.');
        }
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }
    if (!is_admin()) {
        http_response_code(403);
        exit('Admin access required.');
    }

    $action = $_POST['action'] ?? '';
    if ($action === 'create_backup') {
        try {
            $filename = create_database_backup($pdo, 'manual');
            flash('Backup created: ' . $filename);
        } catch (Throwable $e) {
            error_log('Simgci manual database backup failed: ' . $e->getMessage());
            flash('Backup could not be completed. Check the PHP error log.', 'error');
        }
        header('Location: index.php?page=backups');
        exit;
    }

    if ($action === 'restore_backup') {
        $filename = $_POST['backup_filename'] ?? '';
        $confirmed = ($_POST['confirm_restore'] ?? '') === '1'
            && ($_POST['restore_confirmation'] ?? '') === 'RESTORE';
        if (!$confirmed || !is_string($filename)) {
            flash('Confirm the restore by checking the box and typing RESTORE.', 'error');
            header('Location: index.php?page=backups');
            exit;
        }

        try {
            $safetyBackup = restore_database_backup($pdo, $filename);
            flash('Database restored. A pre-restore safety backup was saved as ' . $safetyBackup . '.');
        } catch (Throwable $e) {
            error_log('Simgci database restore failed: ' . $e->getMessage());
            flash($e->getMessage(), 'error');
        }
        header('Location: index.php?page=backups');
        exit;
    }
}

function handle_public_order_submission(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_POST['action'] ?? '') !== 'public_order') {
        return;
    }

    $isAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest'
        || ($_POST['ajax'] ?? '') === '1';
    $respond = function (bool $success, string $message, array $extra = []) use ($isAjax): void {
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(array_merge(['success' => $success, 'message' => $message], $extra));
            exit;
        }

        flash($message, $success ? 'success' : 'error');
        header('Location: index.php?page=' . ($success ? 'orders' : 'public'));
        exit;
    };

    if (!is_customer()) {
        $respond(false, 'Please login to place orders.', [
            'redirect' => true,
            'url' => 'index.php?page=login',
        ]);
    }

    $customerId = (int)($_SESSION['customer_id'] ?? 0);
    $customer = $customerId > 0
        ? get_row($pdo, 'SELECT * FROM customers WHERE id = ?', [$customerId])
        : false;
    if (!$customer) {
        $respond(false, 'Your customer profile could not be found. Please contact the farm.');
    }

    $productId = (int)($_POST['product_id'] ?? 0);
    $quantity = (int)($_POST['quantity'] ?? 0);
    $deliveryInstructions = trim($_POST['delivery_instructions'] ?? '');
    if ($productId <= 0 || $quantity <= 0) {
        $respond(false, 'Select a product and enter a quantity greater than zero.');
    }

    $product = get_row($pdo, 'SELECT * FROM products WHERE id = ? AND is_active = 1', [$productId]);
    if (!$product || !in_array($product['category'], ['broiler', 'eggs'], true)) {
        $respond(false, 'The selected product is not available.');
    }
    $availableStock = (int)$product['stock'];
    if ($availableStock <= 0) {
        $respond(false, 'This product is out of stock.');
    }
    if ($availableStock < $quantity) {
        $respond(false, 'Only ' . $availableStock . ' units are currently in stock.');
    }

    try {
        $pdo->beginTransaction();
        $stockUpdate = $pdo->prepare('UPDATE products SET stock = stock - ? WHERE id = ? AND is_active = 1 AND stock >= ?');
        $stockUpdate->execute([$quantity, $productId, $quantity]);
        if ($stockUpdate->rowCount() !== 1) {
            $pdo->rollBack();
            $respond(false, 'Stock changed while you were ordering. Please try again.');
        }

        $total = (float)$product['price'] * $quantity;
        $stmt = $pdo->prepare('INSERT INTO orders (customer_id, product_id, quantity, total, status, delivery_instructions, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([
            $customerId,
            $productId,
            $quantity,
            $total,
            'pending',
            $deliveryInstructions !== '' ? $deliveryInstructions : null,
            date('Y-m-d H:i:s'),
        ]);
        $orderId = (int)$pdo->lastInsertId();

        $customerName = (string)$customer['name'];
        $customerPhone = (string)$customer['phone'];
        $alertMessage = sprintf(
            '%s ordered %d x %s (E%s). Contact: %s (%s).',
            $customerName,
            $quantity,
            $product['name'],
            number_format($total, 2),
            $customerName,
            $customerPhone
        );
        create_notification($pdo, 'New customer order #' . $orderId, $alertMessage, 'admin');
        sync_low_stock_alerts($pdo);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $emailConfigured = defined('ADMIN_EMAIL') && filter_var(ADMIN_EMAIL, FILTER_VALIDATE_EMAIL);
    $emailSent = false;
    if ($emailConfigured) {
        $subject = 'New customer order #' . $orderId;
        $body = "Order ID: {$orderId}\nProduct: {$product['name']}\nQuantity: {$quantity}\nTotal: E" . number_format($total, 2)
            . "\nCustomer: {$customerName} ({$customerPhone})\nDelivery instructions: {$deliveryInstructions}\n";
        $headers = 'Content-Type: text/plain; charset=utf-8';
        try {
            $emailSent = @mail(ADMIN_EMAIL, $subject, $body, $headers);
        } catch (Throwable $e) {
            error_log('Simgci admin order email failed: ' . $e->getMessage());
        }
        if (!$emailSent) {
            error_log('Simgci admin order email could not be sent.');
        }
    }

    $waText = "Order #{$orderId}: {$product['name']} x{$quantity} - E" . number_format((float)$product['price'], 2)
        . ". Customer: {$customerName} ({$customerPhone}). Delivery: {$deliveryInstructions}.";
    $respond(true, 'Order placed. The farm admin has been notified.', [
        'order_id' => $orderId,
        'wa' => 'https://wa.me/?text=' . rawurlencode($waText),
        'admin_notified' => true,
        'email_configured' => (bool)$emailConfigured,
        'email_sent' => (bool)$emailSent,
    ]);
}

function handle_admin_order_submission(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_GET['action'] ?? '') !== 'add') {
        return;
    }
    if (!is_admin()) {
        http_response_code(403);
        exit('Admin access required.');
    }

    $customerId = (int)($_POST['customer_id'] ?? 0);
    $productId = (int)($_POST['product_id'] ?? 0);
    $quantity = (int)($_POST['quantity'] ?? 0);
    $deliveryInstructions = trim($_POST['delivery_instructions'] ?? '');
    $customer = $customerId > 0 ? get_row($pdo, 'SELECT * FROM customers WHERE id = ?', [$customerId]) : false;
    $product = $productId > 0 ? get_row($pdo, 'SELECT * FROM products WHERE id = ? AND is_active = 1', [$productId]) : false;

    if (!$customer || !$product || $quantity <= 0) {
        flash('Valid customer, product, and quantity are required.', 'error');
    } else {
        try {
            $pdo->beginTransaction();
            $stockUpdate = $pdo->prepare('UPDATE products SET stock = stock - ? WHERE id = ? AND is_active = 1 AND stock >= ?');
            $stockUpdate->execute([$quantity, $productId, $quantity]);
            if ($stockUpdate->rowCount() !== 1) {
                $pdo->rollBack();
                flash('Stock changed while you were ordering. Please refresh and try again.', 'error');
            } else {
                $total = (float)$product['price'] * $quantity;
                $stmt = $pdo->prepare('INSERT INTO orders (customer_id, product_id, quantity, total, status, delivery_instructions, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute([
                    $customerId,
                    $productId,
                    $quantity,
                    $total,
                    'confirmed',
                    $deliveryInstructions !== '' ? $deliveryInstructions : null,
                    date('Y-m-d H:i:s'),
                ]);
                sync_low_stock_alerts($pdo);
                $pdo->commit();
                flash('Order recorded and inventory updated.');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    header('Location: index.php?page=orders');
    exit;
}

function get_order_status_transitions(string $status): array {
    return [
        'pending' => ['confirmed', 'cancelled'],
        'confirmed' => ['ready', 'cancelled'],
        'ready' => ['collected', 'delivered', 'cancelled'],
    ][$status] ?? [];
}

function get_order_status_label(string $status): string {
    return [
        'pending' => 'Pending',
        'confirmed' => 'Confirmed',
        'ready' => 'Ready',
        'collected' => 'Collected',
        'delivered' => 'Delivered',
        'cancelled' => 'Cancelled',
        'walk-in' => 'Walk-in sale',
    ][$status] ?? ucfirst($status);
}

function handle_order_status_update(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_GET['action'] ?? '') !== 'update_status') {
        return;
    }
    if (!is_admin()) {
        http_response_code(403);
        exit('Admin access required.');
    }

    $orderId = (int)($_POST['order_id'] ?? 0);
    $newStatus = trim($_POST['status'] ?? '');
    if ($orderId <= 0) {
        flash('Select a valid order to update.', 'error');
    } else {
        try {
            $pdo->beginTransaction();
            $order = get_row(
                $pdo,
                'SELECT o.*, p.id AS linked_product_id, p.name AS product_name FROM orders o LEFT JOIN products p ON o.product_id = p.id WHERE o.id = ?',
                [$orderId]
            );
            if (!$order) {
                $pdo->rollBack();
                flash('That order could not be found.', 'error');
            } elseif (!in_array($newStatus, get_order_status_transitions((string)$order['status']), true)) {
                $pdo->rollBack();
                flash('That status change is not allowed.', 'error');
            } else {
                if ($newStatus === 'cancelled') {
                    if (empty($order['linked_product_id'])) {
                        throw new RuntimeException('Cannot restore stock because the order product is missing.');
                    }
                    $restock = $pdo->prepare('UPDATE products SET stock = COALESCE(stock, 0) + ? WHERE id = ?');
                    $restock->execute([(int)$order['quantity'], (int)$order['linked_product_id']]);
                    if ($restock->rowCount() !== 1) {
                        throw new RuntimeException('Could not restore stock for the cancelled order.');
                    }
                }

                $update = $pdo->prepare('UPDATE orders SET status = ? WHERE id = ? AND status = ?');
                $update->execute([$newStatus, $orderId, $order['status']]);
                if ($update->rowCount() !== 1) {
                    throw new RuntimeException('The order changed while its status was being updated.');
                }

                if (!empty($order['customer_id'])) {
                    $message = sprintf(
                        'Your order #%d for %s is now %s.',
                        $orderId,
                        $order['product_name'] ?? 'your product',
                        strtolower(get_order_status_label($newStatus))
                    );
                    create_notification($pdo, 'Order #' . $orderId . ' update', $message, 'customers', (int)$order['customer_id']);
                }

                sync_low_stock_alerts($pdo);
                $pdo->commit();
                flash('Order status updated to ' . get_order_status_label($newStatus) . '.');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    header('Location: index.php?page=orders');
    exit;
}

function handle_egg_submission(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }

    $action = $_GET['action'] ?? '';
    if (!in_array($action, ['collect', 'sell'], true)) {
        return;
    }
    if (!is_admin()) {
        http_response_code(403);
        exit('Admin access required.');
    }

    if ($action === 'collect') {
        $crate30 = (int)($_POST['crate_30'] ?? 0);
        $singles = (int)($_POST['singles'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');

        if ($crate30 < 0 || $singles < 0 || ($crate30 === 0 && $singles === 0)) {
            flash('Enter a valid crate or single-egg count to record collection.', 'error');
        } else {
            try {
                $pdo->beginTransaction();
                update_egg_collection_stock($pdo, $crate30, $singles);
                $stmt = $pdo->prepare('INSERT INTO egg_collections (collected_at, crate_30, crate_60, singles, notes) VALUES (?, ?, 0, ?, ?)');
                $stmt->execute([date('Y-m-d H:i:s'), $crate30, $singles, $notes]);
                sync_low_stock_alerts($pdo);
                $pdo->commit();
                flash('Egg collection recorded and inventory updated.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        }
    } else {
        $productId = (int)($_POST['product_id'] ?? 0);
        $quantity = (int)($_POST['quantity'] ?? 0);
        $unitPrice = (float)($_POST['unit_price'] ?? 0);
        $product = $productId > 0
            ? get_row($pdo, 'SELECT * FROM products WHERE id = ? AND is_active = 1', [$productId])
            : false;

        if (!$product || $quantity <= 0) {
            flash('Select a valid product and quantity to sell.', 'error');
        } elseif ($unitPrice <= 0) {
            flash('Enter a valid unit price.', 'error');
        } else {
            try {
                $pdo->beginTransaction();
                if ($product['name'] === 'Single egg' && !ensure_single_egg_stock($pdo, $quantity)) {
                    $pdo->rollBack();
                    flash('Not enough single eggs available to complete the sale.', 'error');
                } else {
                    $stockUpdate = $pdo->prepare('UPDATE products SET stock = stock - ? WHERE id = ? AND is_active = 1 AND stock >= ?');
                    $stockUpdate->execute([$quantity, $productId, $quantity]);
                    if ($stockUpdate->rowCount() !== 1) {
                        $pdo->rollBack();
                        flash('Not enough stock available for this product.', 'error');
                    } else {
                        $total = $unitPrice * $quantity;
                        $stmt = $pdo->prepare('INSERT INTO orders (customer_id, product_id, quantity, total, status, created_at) VALUES (NULL, ?, ?, ?, ?, ?)');
                        $stmt->execute([$productId, $quantity, $total, 'walk-in', date('Y-m-d H:i:s')]);
                        sync_low_stock_alerts($pdo);
                        $pdo->commit();
                        flash('Walk-in egg sale recorded. Inventory updated.');
                    }
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        }
    }

    header('Location: index.php?page=eggs');
    exit;
}

function get_product_by_name($pdo, $name) {
    return get_row($pdo, 'SELECT * FROM products WHERE name = ? AND is_active = 1', [$name]);
}

function ensure_single_egg_stock($pdo, $needed) {
    $single = get_product_by_name($pdo, 'Single egg');
    if (!$single) {
        return false;
    }
    if ($single['stock'] >= $needed) {
        return true;
    }

    $needed_more = $needed - $single['stock'];
    $crate30 = get_product_by_name($pdo, 'Egg crate 30');
    if ($crate30 && $crate30['stock'] > 0) {
        $use_crates = min($crate30['stock'], (int)ceil($needed_more / 30));
        $pdo->prepare('UPDATE products SET stock = stock - ? WHERE id = ?')->execute([$use_crates, $crate30['id']]);
        $pdo->prepare('UPDATE products SET stock = stock + ? WHERE name = ?')->execute([$use_crates * 30, 'Single egg']);
        $single = get_product_by_name($pdo, 'Single egg');
        if ($single['stock'] >= $needed) {
            return true;
        }
        $needed_more = $needed - $single['stock'];
    }

    return false;
}

function update_egg_collection_stock($pdo, $crate_30, $singles): void {
    $single = get_product_by_name($pdo, 'Single egg');
    if (!$single) {
        throw new RuntimeException('Single egg inventory product is missing.');
    }
    $total_singles = $single['stock'] + $singles;
    $new_crates_from_singles = intdiv($total_singles, 30);
    $remainder_singles = $total_singles % 30;
    $crate30 = get_product_by_name($pdo, 'Egg crate 30');
    if (($crate_30 > 0 || $new_crates_from_singles > 0) && !$crate30) {
        throw new RuntimeException('30-pack crate inventory product is missing.');
    }

    if ($new_crates_from_singles > 0) {
        $pdo->prepare('UPDATE products SET stock = stock + ? WHERE id = ? AND is_active = 1')->execute([$new_crates_from_singles, $crate30['id']]);
    }

    $pdo->prepare('UPDATE products SET stock = ? WHERE id = ? AND is_active = 1')->execute([$remainder_singles, $single['id']]);

    if ($crate_30 > 0) {
        $pdo->prepare('UPDATE products SET stock = stock + ? WHERE id = ? AND is_active = 1')->execute([$crate_30, $crate30['id']]);
    }
}

function require_login() {
    if (empty($_SESSION['user'])) {
        header('Location: index.php?page=login');
        exit;
    }
}

function is_admin() {
    return !empty($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

function is_customer() {
    return !empty($_SESSION['role']) && $_SESSION['role'] === 'customer';
}

function build_menu_item(string $page, string $label): string {
    $current = basename($_GET['page'] ?? 'dashboard');
    $class = $current === $page ? 'active' : '';
    $currentAttribute = $current === $page ? ' aria-current="page"' : '';
    return '<a class="' . $class . '" href="index.php?page=' . $page . '"' . $currentAttribute . '>' . h($label) . '</a>';
}
