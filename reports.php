<?php
$reportDate = $_GET['date'] ?? date('Y-m-d');
$dateIsValid = false;
if (is_string($reportDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $reportDate)) {
    [$year, $month, $day] = array_map('intval', explode('-', $reportDate));
    $dateIsValid = checkdate($month, $day, $year);
}
$dateError = !$dateIsValid;
if ($dateError) {
    $reportDate = date('Y-m-d');
}

$dailySales = get_row(
    $pdo,
    "SELECT
        SUM(CASE WHEN COALESCE(status, '') <> 'cancelled' THEN 1 ELSE 0 END) AS sales_orders,
        SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_orders,
        IFNULL(SUM(CASE WHEN COALESCE(status, '') <> 'cancelled' THEN total ELSE 0 END), 0) AS revenue
     FROM orders
     WHERE DATE(created_at) = ?",
    [$reportDate]
);
$dailyProducts = get_rows(
    $pdo,
    "SELECT p.name AS product_name, SUM(o.quantity) AS quantity, COUNT(*) AS order_count, IFNULL(SUM(o.total), 0) AS revenue
     FROM orders o
     LEFT JOIN products p ON o.product_id = p.id
     WHERE DATE(o.created_at) = ? AND COALESCE(o.status, '') <> 'cancelled'
     GROUP BY o.product_id, p.name
     ORDER BY revenue DESC, product_name",
    [$reportDate]
);
$dailyExpenses = get_row($pdo, 'SELECT IFNULL(SUM(amount), 0) AS total FROM expenses WHERE expense_date = ?', [$reportDate]);
$dailyOrders = get_rows(
    $pdo,
    'SELECT o.*, c.name AS customer_name, p.name AS product_name
     FROM orders o
     LEFT JOIN customers c ON o.customer_id = c.id
     LEFT JOIN products p ON o.product_id = p.id
     WHERE DATE(o.created_at) = ?
     ORDER BY o.created_at DESC',
    [$reportDate]
);
$weekly_sales = get_rows($pdo, "SELECT DATE(created_at) AS day, COUNT(*) AS orders, IFNULL(SUM(total), 0) AS revenue FROM orders WHERE created_at >= DATE('now','-6 days') AND COALESCE(status, '') <> 'cancelled' GROUP BY DATE(created_at) ORDER BY day DESC");
$monthStart = date('Y-m-01', strtotime($reportDate));
$nextMonthStart = date('Y-m-01', strtotime($monthStart . ' +1 month'));
$monthlySales = get_row(
    $pdo,
    "SELECT COUNT(*) AS order_count, IFNULL(SUM(total), 0) AS revenue
     FROM orders
     WHERE created_at >= ? AND created_at < ? AND COALESCE(status, '') <> 'cancelled'",
    [$monthStart, $nextMonthStart]
);
$monthlyExpenses = get_row(
    $pdo,
    'SELECT IFNULL(SUM(amount), 0) AS total FROM expenses WHERE expense_date >= ? AND expense_date < ?',
    [$monthStart, $nextMonthStart]
);
$growth_notes = get_rows($pdo, 'SELECT * FROM broiler_batches ORDER BY created_at DESC LIMIT 5');
$egg_inventory = get_row($pdo, "SELECT IFNULL(SUM(stock),0) AS total_egg_stock FROM products WHERE category = 'eggs' AND is_active = 1");
?>
<?php if ($dateError): ?>
    <div class="alert">Choose a valid date. Showing today's report.</div>
<?php endif; ?>
<div class="card">
    <h2>Daily sales report</h2>
    <form action="index.php" method="get" class="form-row">
        <input type="hidden" name="page" value="reports">
        <div>
            <label for="salesReportDate">Report date</label>
            <input id="salesReportDate" type="date" name="date" value="<?php echo h($reportDate); ?>" required>
        </div>
        <div>
            <button type="submit">View report</button>
        </div>
    </form>
</div>
<div class="grid stats-grid">
    <div class="card stat-card">
        <h3>Non-cancelled orders</h3>
        <span><?php echo h($dailySales['sales_orders'] ?? 0); ?></span>
    </div>
    <div class="card stat-card">
        <h3>Booked revenue</h3>
        <span>E<?php echo number_format((float)($dailySales['revenue'] ?? 0), 2); ?></span>
    </div>
    <div class="card stat-card">
        <h3>Cancelled</h3>
        <span><?php echo h($dailySales['cancelled_orders'] ?? 0); ?></span>
    </div>
    <div class="card stat-card">
        <h3>Expenses</h3>
        <span>E<?php echo number_format((float)($dailyExpenses['total'] ?? 0), 2); ?></span>
    </div>
    <div class="card stat-card">
        <h3>Net profit</h3>
        <span>E<?php echo number_format((float)($dailySales['revenue'] ?? 0) - (float)($dailyExpenses['total'] ?? 0), 2); ?></span>
    </div>
</div>
<div class="card">
    <h2>Monthly profit summary — <?php echo h(date('F Y', strtotime($reportDate))); ?></h2>
    <div class="grid stats-grid">
        <div class="card stat-card">
            <h3>Revenue</h3>
            <span>E<?php echo number_format((float)($monthlySales['revenue'] ?? 0), 2); ?></span>
        </div>
        <div class="card stat-card">
            <h3>Expenses</h3>
            <span>E<?php echo number_format((float)($monthlyExpenses['total'] ?? 0), 2); ?></span>
        </div>
        <div class="card stat-card">
            <h3>Net profit</h3>
            <span>E<?php echo number_format((float)($monthlySales['revenue'] ?? 0) - (float)($monthlyExpenses['total'] ?? 0), 2); ?></span>
        </div>
    </div>
</div>
<div class="grid">
    <div class="card">
        <h2>Sales by product</h2>
        <div class="table-scroll">
            <table>
                <thead><tr><th>Product</th><th>Quantity</th><th>Orders</th><th>Revenue</th></tr></thead>
                <tbody>
                <?php if (!$dailyProducts): ?>
                    <tr><td colspan="4">No sales recorded for this date.</td></tr>
                <?php else: ?>
                    <?php foreach ($dailyProducts as $item): ?>
                        <tr>
                            <td><?php echo h($item['product_name'] ?? 'Product removed'); ?></td>
                            <td><?php echo h($item['quantity']); ?></td>
                            <td><?php echo h($item['order_count']); ?></td>
                            <td>E<?php echo number_format((float)$item['revenue'], 2); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="card">
        <h2>Orders for <?php echo h($reportDate); ?></h2>
        <div class="table-scroll">
            <table>
                <thead><tr><th>Time</th><th>Customer</th><th>Product</th><th>Qty</th><th>Total</th><th>Status</th></tr></thead>
                <tbody>
                <?php if (!$dailyOrders): ?>
                    <tr><td colspan="6">No orders recorded for this date.</td></tr>
                <?php else: ?>
                    <?php foreach ($dailyOrders as $order): ?>
                        <tr>
                            <td><?php echo h($order['created_at']); ?></td>
                            <td><?php echo h($order['customer_name'] ?: 'Walk-in'); ?></td>
                            <td><?php echo h($order['product_name'] ?? 'Product removed'); ?></td>
                            <td><?php echo h($order['quantity']); ?></td>
                            <td>E<?php echo number_format((float)$order['total'], 2); ?></td>
                            <td><?php echo h(get_order_status_label((string)$order['status'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<div class="grid">
    <div class="card small-card">
        <h2>Weekly sales</h2>
        <div class="table-scroll">
            <table>
                <thead><tr><th>Date</th><th>Orders</th><th>Revenue</th></tr></thead>
                <tbody>
                <?php if (!$weekly_sales): ?>
                    <tr><td colspan="3">No sales recorded in the last seven days.</td></tr>
                <?php else: ?>
                    <?php foreach ($weekly_sales as $row): ?>
                        <tr>
                            <td><?php echo h($row['day']); ?></td>
                            <td><?php echo h($row['orders']); ?></td>
                            <td>E<?php echo number_format((float)$row['revenue'], 2); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="card small-card">
        <h2>Egg inventory</h2>
        <p><strong>Total egg stock:</strong> <?php echo h($egg_inventory['total_egg_stock']); ?></p>
        <p>Track how many crates and singles are still available for sale.</p>
    </div>
</div>
<div class="card">
    <h2>Broiler growth log</h2>
    <table>
        <thead><tr><th>Name</th><th>Start</th><th>Age</th><th>Pending</th><th>Sell date</th></tr></thead>
        <tbody>
        <?php foreach ($growth_notes as $note): ?>
            <tr>
                <td><?php echo h($note['name']); ?></td>
                <td><?php echo h($note['start_date']); ?></td>
                <td><?php echo h($note['age_weeks']); ?> weeks</td>
                <td><?php echo h($note['pending_count']); ?></td>
                <td><?php echo h($note['expected_sell_date']); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
