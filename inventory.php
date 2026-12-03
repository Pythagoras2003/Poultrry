<?php
// Export CSV (admin only)
if (isset($_GET['action']) && $_GET['action'] === 'export_csv' && is_admin()) {
    $rows = get_rows($pdo, 'SELECT id, name, price, stock, category, low_stock_threshold FROM products WHERE is_active = 1 ORDER BY category, name');
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="inventory.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['id','name','price','stock','category','low_stock_threshold']);
    foreach ($rows as $r) fputcsv($out, [$r['id'], $r['name'], $r['price'], $r['stock'], $r['category'], $r['low_stock_threshold']]);
    fclose($out);
    exit;
}

// Handle admin update/delete/create/import actions (supports AJAX)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && is_admin()) {
    $isAjax = (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest') || (!empty($_POST['ajax']) && $_POST['ajax'] == '1');
    // Create new product
    if (($_POST['action'] ?? '') === 'create') {
        $name = trim($_POST['name'] ?? '');
        $price = floatval($_POST['price'] ?? 0);
        $stock = filter_var($_POST['stock'] ?? '0', FILTER_VALIDATE_INT);
        $lowStockThreshold = filter_var($_POST['low_stock_threshold'] ?? '5', FILTER_VALIDATE_INT);
        $category = trim($_POST['category'] ?? 'eggs');
        if ($name !== '' && $stock !== false && $stock >= 0 && $lowStockThreshold !== false && $lowStockThreshold >= 0) {
            $stmt = $pdo->prepare('INSERT INTO products (name, price, stock, category, low_stock_threshold, created_at) VALUES (?, ?, ?, ?, ?, datetime("now"))');
            $stmt->execute([$name, $price, $stock, $category, $lowStockThreshold]);
            sync_low_stock_alerts($pdo);
            $id = $pdo->lastInsertId();
            if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['success' => true, 'message' => 'Product created', 'id' => $id, 'name' => $name, 'price' => $price, 'stock' => $stock, 'category' => $category, 'low_stock_threshold' => $lowStockThreshold]); exit; }
            flash('Product added to inventory.', 'success'); header('Location: index.php?page=inventory'); exit;
        }
        if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['success' => false, 'message' => 'Product name, stock, and alert threshold must be valid.']); exit; }
        flash('Product name, stock, and alert threshold must be valid.', 'error');
        header('Location: index.php?page=inventory');
        exit;
    }
    // Import CSV
    if (($_POST['action'] ?? '') === 'import_csv') {
        if (!empty($_FILES['csvfile']) && $_FILES['csvfile']['error'] === UPLOAD_ERR_OK) {
            $tmp = $_FILES['csvfile']['tmp_name'];
            $handle = fopen($tmp, 'r');
            if ($handle === false) {
                $message = 'Could not read the uploaded CSV file.';
                if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['success' => false, 'message' => $message]); exit; }
                flash($message, 'error'); header('Location: index.php?page=inventory'); exit;
            }
            $headers = fgetcsv($handle);
            $requiredHeaders = ['name', 'price', 'stock', 'category'];
            if (!$headers || array_diff($requiredHeaders, $headers)) {
                fclose($handle);
                $message = 'CSV must include name, price, stock, and category columns.';
                if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['success' => false, 'message' => $message]); exit; }
                flash($message, 'error'); header('Location: index.php?page=inventory'); exit;
            }

            $count = 0;
            $importRows = [];
            $importError = '';
            while (($row = fgetcsv($handle)) !== false) {
                // Expecting columns: id,name,price,stock,category,low_stock_threshold (id optional)
                if (count($row) !== count($headers)) {
                    $importError = 'A CSV row has a different number of values than the header.';
                    break;
                }
                $data = array_combine($headers, $row);
                $name = trim($data['name'] ?? '');
                if ($name === '') continue;
                $price = floatval($data['price'] ?? 0);
                $stock = intval($data['stock'] ?? 0);
                $category = trim($data['category'] ?? 'eggs');
                $thresholdValue = trim($data['low_stock_threshold'] ?? '');
                $lowStockThreshold = null;
                if ($thresholdValue !== '') {
                    $lowStockThreshold = filter_var($thresholdValue, FILTER_VALIDATE_INT);
                    if ($lowStockThreshold === false || $lowStockThreshold < 0) {
                        $importError = 'Low-stock thresholds in the CSV must be non-negative whole numbers.';
                        break;
                    }
                }
                $importRows[] = [
                    'id' => (int)($data['id'] ?? 0),
                    'name' => $name,
                    'price' => $price,
                    'stock' => $stock,
                    'category' => $category,
                    'low_stock_threshold' => $lowStockThreshold,
                ];
            }
            fclose($handle);

            if ($importError !== '') {
                if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['success' => false, 'message' => $importError]); exit; }
                flash($importError, 'error'); header('Location: index.php?page=inventory'); exit;
            }

            foreach ($importRows as $row) {
                if ($row['id'] > 0) {
                    if ($row['low_stock_threshold'] === null) {
                        $pdo->prepare('UPDATE products SET name = ?, price = ?, stock = ?, category = ? WHERE id = ? AND is_active = 1')
                            ->execute([$row['name'], $row['price'], $row['stock'], $row['category'], $row['id']]);
                    } else {
                        $pdo->prepare('UPDATE products SET name = ?, price = ?, stock = ?, category = ?, low_stock_threshold = ? WHERE id = ? AND is_active = 1')
                            ->execute([$row['name'], $row['price'], $row['stock'], $row['category'], $row['low_stock_threshold'], $row['id']]);
                    }
                } elseif ($row['low_stock_threshold'] === null) {
                    $pdo->prepare('INSERT INTO products (name, price, stock, category, created_at) VALUES (?, ?, ?, ?, datetime("now"))')
                        ->execute([$row['name'], $row['price'], $row['stock'], $row['category']]);
                } else {
                    $pdo->prepare('INSERT INTO products (name, price, stock, category, low_stock_threshold, created_at) VALUES (?, ?, ?, ?, ?, datetime("now"))')
                        ->execute([$row['name'], $row['price'], $row['stock'], $row['category'], $row['low_stock_threshold']]);
                }
                $count++;
            }

            sync_low_stock_alerts($pdo);
            if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['success' => true, 'message' => 'Imported', 'count' => $count]); exit; }
            flash('Imported ' . $count . ' products.', 'success'); header('Location: index.php?page=inventory'); exit;
        }
        if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['success' => false, 'message' => 'No file uploaded']); exit; }
    }
    if (($_POST['action'] ?? '') === 'update') {
        $id = intval($_POST['product_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $price = floatval($_POST['price'] ?? 0);
        $stock = filter_var($_POST['stock'] ?? '0', FILTER_VALIDATE_INT);
        $lowStockThreshold = filter_var($_POST['low_stock_threshold'] ?? '', FILTER_VALIDATE_INT);
        if ($id > 0 && $name !== '' && $stock !== false && $stock >= 0 && $lowStockThreshold !== false && $lowStockThreshold >= 0) {
            $pdo->prepare('UPDATE products SET name = ?, price = ?, stock = ?, low_stock_threshold = ? WHERE id = ? AND is_active = 1')->execute([$name, $price, $stock, $lowStockThreshold, $id]);
            sync_low_stock_alerts($pdo);
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'message' => 'Product updated', 'id' => $id, 'name' => $name, 'price' => $price, 'stock' => $stock, 'low_stock_threshold' => $lowStockThreshold]);
                exit;
            }
            flash('Product updated.', 'success');
            header('Location: index.php?page=inventory');
            exit;
        }
        if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['success' => false, 'message' => 'Product, stock, and alert threshold must be valid.']); exit; }
        flash('Product, stock, and alert threshold must be valid.', 'error');
        header('Location: index.php?page=inventory');
        exit;
    }
    if (($_POST['action'] ?? '') === 'delete') {
        $id = intval($_POST['product_id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$id]);
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'message' => 'Product deleted', 'id' => $id]);
                exit;
            }
            flash('Product removed from inventory.', 'success');
            header('Location: index.php?page=inventory');
            exit;
        }
        if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['success' => false, 'message' => 'Invalid product id']); exit; }
    }
}

$egg_stock = get_row($pdo, "SELECT IFNULL(SUM(stock),0) AS total_egg_stock FROM products WHERE category = 'eggs' AND is_active = 1");
$broiler_stock = get_row($pdo, "SELECT IFNULL(SUM(stock),0) AS total_broiler_stock FROM products WHERE category = 'broiler' AND is_active = 1");
$breakdown = get_rows($pdo, 'SELECT id, name, stock, price, low_stock_threshold FROM products WHERE is_active = 1 ORDER BY category, name');
?>
<div class="grid stats-grid">
    <div class="card stat-card">
        <h3>Total broilers</h3>
        <span><?php echo h($broiler_stock['total_broiler_stock']); ?></span>
    </div>
    <div class="card stat-card">
        <h3>Total eggs</h3>
        <span><?php echo h($egg_stock['total_egg_stock']); ?></span>
    </div>
</div>
<div class="card">
    <h2>Inventory breakdown</h2>
    <div class="table-scroll">
    <table>
        <thead><tr><th>Item</th><th>Stock</th><th>Low-stock alert at</th><th>Price</th><th>Value</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($breakdown as $item): ?>
            <tr data-product-id="<?php echo h($item['id']); ?>">
                <td class="p-name"><?php echo h($item['name']); ?></td>
                <td class="p-stock"><?php echo h($item['stock']); ?></td>
                <td class="p-threshold"><?php echo h($item['low_stock_threshold']); ?></td>
                <td class="p-price">E<?php echo number_format($item['price'], 2); ?></td>
                <td class="p-value">E<?php echo number_format($item['stock'] * $item['price'], 2); ?></td>
                <td>
                    <?php if (is_admin()): ?>
                        <button class="button" data-inv-edit-id="<?php echo h($item['id']); ?>" data-inv-name="<?php echo h($item['name']); ?>" data-inv-price="<?php echo number_format($item['price'], 2, '.', ''); ?>" data-inv-stock="<?php echo h($item['stock']); ?>" data-inv-low-stock-threshold="<?php echo h($item['low_stock_threshold']); ?>">Edit</button>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<div class="grid">
    <div class="card">
        <h2>Fast actions</h2>
        <div class="action-grid">
            <a class="button" href="index.php?page=eggs">Record eggs</a>
            <a class="button" href="index.php?page=orders">New order</a>
            <a class="button" href="index.php?page=broilers">Update batch</a>
            <?php if (is_admin()): ?>
                <button class="button" id="addProductBtn">Add product</button>
                <a class="button" href="index.php?page=inventory&action=export_csv">Export CSV</a>
                <button class="button" id="importCsvBtn">Import CSV</button>
                <form id="csvImportForm" action="index.php?page=inventory" method="post" enctype="multipart/form-data" style="display:none;">
                    <input type="hidden" name="action" value="import_csv">
                    <input type="file" name="csvfile" id="csvFileInput" accept=".csv">
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
