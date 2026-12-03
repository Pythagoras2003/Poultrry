<?php
$isAdmin = is_admin();
$isCustomer = is_customer();
$notifications = $isAdmin
    ? get_rows($pdo, 'SELECT * FROM notifications ORDER BY created_at DESC')
    : ($isCustomer && !empty($_SESSION['customer_id'])
        ? get_rows($pdo, 'SELECT * FROM notifications WHERE audience = ? AND (customer_id IS NULL OR customer_id = ?) ORDER BY created_at DESC', ['customers', (int)$_SESSION['customer_id']])
        : get_rows($pdo, 'SELECT * FROM notifications WHERE audience = ? AND customer_id IS NULL ORDER BY created_at DESC', ['customers']));
?>
<?php show_flash(); ?>
<div class="grid">
    <?php if ($isAdmin): ?>
    <div class="card small-card">
        <h2>Publish customer update</h2>
        <form action="index.php?page=notifications&action=send" method="post">
            <label for="notificationTitle">Title</label>
            <input id="notificationTitle" type="text" name="title" required>
            <label for="notificationMessage">Message</label>
            <textarea id="notificationMessage" name="message" required></textarea>
            <button type="submit">Publish update</button>
        </form>
    </div>
    <?php endif; ?>
    <div class="card small-card">
        <h2><?php echo $isAdmin ? 'Notification log' : 'Farm updates & order notifications'; ?></h2>
        <?php if (!$notifications): ?>
            <p class="hint">There are no updates to show yet.</p>
        <?php else: ?>
            <div class="table-scroll">
                <table>
                    <thead>
                    <tr>
                        <th>Date</th>
                        <?php if ($isAdmin): ?><th>Audience</th><?php endif; ?>
                        <th>Title</th>
                        <th>Message</th>
                        <?php if ($isAdmin): ?><th>Share</th><?php endif; ?>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($notifications as $note): ?>
                        <tr>
                            <td><?php echo h($note['created_at']); ?></td>
                            <?php if ($isAdmin): ?>
                                <td><?php echo $note['audience'] === 'admin' ? 'Admin alert' : (!empty($note['customer_id']) ? 'Customer order update' : 'Customer update'); ?></td>
                            <?php endif; ?>
                            <td><?php echo h($note['title']); ?></td>
                            <td><?php echo h($note['message']); ?></td>
                            <?php if ($isAdmin): ?>
                                <td>
                                    <?php if ($note['audience'] === 'customers' && empty($note['customer_id'])): ?>
                                        <?php $waText = rawurlencode($note['title'] . ' - ' . $note['message']); ?>
                                        <a class="button whatsapp-button" href="https://wa.me/?text=<?php echo $waText; ?>" target="_blank" rel="noopener">Share</a>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
