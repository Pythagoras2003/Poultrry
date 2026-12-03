<?php
if (!isset($pdo) || !is_admin()) {
    http_response_code(403);
    exit('Admin access required.');
}

$categories = get_expense_categories();
$startDate = $_GET['start_date'] ?? date('Y-m-01');
$endDate = $_GET['end_date'] ?? date('Y-m-d');
$categoryFilter = $_GET['category'] ?? '';
$filterErrors = [];

if (!is_valid_calendar_date($startDate) || !is_valid_calendar_date($endDate) || $startDate > $endDate) {
    $startDate = date('Y-m-01');
    $endDate = date('Y-m-d');
    $filterErrors[] = 'Choose a valid date range. Showing this month instead.';
}
if (!is_string($categoryFilter) || $categoryFilter !== '' && !in_array($categoryFilter, $categories, true)) {
    $categoryFilter = '';
    $filterErrors[] = 'Choose a valid category. Showing all categories.';
}

$where = ['expense_date >= ?', 'expense_date <= ?'];
$params = [$startDate, $endDate];
if ($categoryFilter !== '') {
    $where[] = 'category = ?';
    $params[] = $categoryFilter;
}
$expenses = get_rows(
    $pdo,
    'SELECT id, expense_date, category, amount, notes FROM expenses WHERE ' . implode(' AND ', $where) . ' ORDER BY expense_date DESC, id DESC',
    $params
);
$expenseTotal = get_row(
    $pdo,
    'SELECT IFNULL(SUM(amount), 0) AS total FROM expenses WHERE ' . implode(' AND ', $where),
    $params
);
?>
<?php if ($filterErrors): ?>
    <div class="alert"><?php echo h(implode(' ', $filterErrors)); ?></div>
<?php endif; ?>
<div class="grid">
    <section class="card small-card">
        <h2>Record an expense</h2>
        <form action="index.php?page=expenses" method="post">
            <input type="hidden" name="action" value="add_expense">
            <label for="expenseDate">Date</label>
            <input id="expenseDate" type="date" name="expense_date" value="<?php echo h(date('Y-m-d')); ?>" required>
            <label for="expenseCategory">Category</label>
            <select id="expenseCategory" name="category" required>
                <option value="">Select a category</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?php echo h($category); ?>"><?php echo h($category); ?></option>
                <?php endforeach; ?>
            </select>
            <label for="expenseAmount">Amount (E)</label>
            <input id="expenseAmount" type="number" name="amount" min="0.01" step="0.01" required>
            <label for="expenseNotes">Notes</label>
            <textarea id="expenseNotes" name="notes" maxlength="500" rows="3"></textarea>
            <button type="submit">Save expense</button>
        </form>
    </section>
    <section class="card">
        <h2>Expense history</h2>
        <form action="index.php" method="get" class="form-row">
            <input type="hidden" name="page" value="expenses">
            <div>
                <label for="expenseStartDate">From</label>
                <input id="expenseStartDate" type="date" name="start_date" value="<?php echo h($startDate); ?>" required>
            </div>
            <div>
                <label for="expenseEndDate">To</label>
                <input id="expenseEndDate" type="date" name="end_date" value="<?php echo h($endDate); ?>" required>
            </div>
            <div>
                <label for="expenseCategoryFilter">Category</label>
                <select id="expenseCategoryFilter" name="category">
                    <option value="">All categories</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?php echo h($category); ?>" <?php echo $categoryFilter === $category ? 'selected' : ''; ?>><?php echo h($category); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <button type="submit">Filter</button>
            </div>
        </form>
        <p><strong>Expenses in this view:</strong> E<?php echo number_format((float)$expenseTotal['total'], 2); ?></p>
        <p><a class="button secondary" href="index.php?page=expenses&amp;action=export_csv">Export all expenses CSV</a></p>
        <div class="table-scroll">
            <table>
                <thead>
                    <tr><th>Date</th><th>Category</th><th>Amount</th><th>Notes</th></tr>
                </thead>
                <tbody>
                <?php if (!$expenses): ?>
                    <tr><td colspan="4">No expenses recorded for this filter.</td></tr>
                <?php else: ?>
                    <?php foreach ($expenses as $expense): ?>
                        <tr>
                            <td><?php echo h($expense['expense_date']); ?></td>
                            <td><?php echo h($expense['category']); ?></td>
                            <td>E<?php echo number_format((float)$expense['amount'], 2); ?></td>
                            <td><?php echo $expense['notes'] !== '' ? h($expense['notes']) : '-'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
