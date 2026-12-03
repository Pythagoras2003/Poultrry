<?php
if (!isset($pdo) || !is_admin()) {
    http_response_code(403);
    exit('Admin access required.');
}

$backups = get_database_backup_files();
?>
<div class="card">
    <h2>Database backups</h2>
    <p>The system creates a daily backup on the first application request each day and keeps the latest 30 backup files.</p>
    <form action="index.php?page=backups" method="post">
        <input type="hidden" name="action" value="create_backup">
        <button type="submit">Back up now</button>
    </form>
</div>
<div class="card">
    <h2>Available backups</h2>
    <?php if (!$backups): ?>
        <p>No database backups are available yet.</p>
    <?php else: ?>
        <div class="table-scroll">
            <table>
                <thead>
                    <tr><th>Backup</th><th>Type</th><th>Created</th><th>Size</th><th></th></tr>
                </thead>
                <tbody>
                <?php foreach ($backups as $backup): ?>
                    <tr>
                        <td><?php echo h($backup['filename']); ?></td>
                        <td><?php echo h($backup['type']); ?></td>
                        <td><?php echo h($backup['created_at']); ?></td>
                        <td><?php echo number_format($backup['size'] / 1048576, 2); ?> MB</td>
                        <td><a class="button secondary" href="index.php?page=backups&amp;action=download&amp;file=<?php echo rawurlencode($backup['filename']); ?>">Download</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<div class="card">
    <h2>Restore a backup</h2>
    <p>Restoring replaces the current database, including orders, customers, stock, and expenses. A safety backup of the current database is created first.</p>
    <?php if ($backups): ?>
        <form action="index.php?page=backups" method="post">
            <input type="hidden" name="action" value="restore_backup">
            <label for="backupFilename">Backup to restore</label>
            <select id="backupFilename" name="backup_filename" required>
                <option value="">Select a backup</option>
                <?php foreach ($backups as $backup): ?>
                    <option value="<?php echo h($backup['filename']); ?>"><?php echo h($backup['filename']); ?></option>
                <?php endforeach; ?>
            </select>
            <label>
                <input type="checkbox" name="confirm_restore" value="1" required style="width:auto;margin-right:8px;">
                I understand that restoring replaces the current database.
            </label>
            <label for="restoreConfirmation">Type RESTORE to confirm</label>
            <input id="restoreConfirmation" type="text" name="restore_confirmation" pattern="RESTORE" autocomplete="off" required>
            <button type="submit" class="secondary">Restore selected backup</button>
        </form>
    <?php else: ?>
        <p>Create or wait for a backup before restoring.</p>
    <?php endif; ?>
</div>
