<?php
session_start();
require_once __DIR__ . '/functions.php';
$pdo = init_db();
try {
    run_daily_database_backup($pdo);
} catch (Throwable $e) {
    error_log('Simgci automatic daily database backup failed: ' . $e->getMessage());
    if (is_admin()) {
        flash('Automatic daily backup failed. Check the PHP error log.', 'error');
    }
}

$page = $_GET['page'] ?? 'public';
$allowed_pages = ['dashboard', 'customers', 'orders', 'broilers', 'eggs', 'inventory', 'notifications', 'products', 'reports', 'expenses', 'backups', 'public', 'login', 'logout', 'admin_login', 'register'];
if (!in_array($page, $allowed_pages, true)) {
    $page = 'public';
}

// Allow unauthenticated access to the public landing, login, logout, register and the hidden admin login entry
if ($page !== 'login' && $page !== 'logout' && $page !== 'public' && $page !== 'admin_login' && $page !== 'register') {
    require_login();
}

// Prevent non-admin users from accessing admin-only pages
$admin_only_pages = ['dashboard', 'customers', 'inventory', 'broilers', 'eggs', 'reports', 'expenses', 'backups'];
if (in_array($page, $admin_only_pages, true) && (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin')) {
    // If a customer is logged in, redirect to their orders; otherwise go to public
    if (!empty($_SESSION['role']) && $_SESSION['role'] === 'customer') {
        header('Location: index.php?page=orders');
    } else {
        header('Location: index.php?page=public');
    }
    exit;
}

if ($page === 'logout') {
    require __DIR__ . '/logout.php';
    exit;
}

if ($page === 'admin_login') {
    require __DIR__ . '/admin_login.php';
    exit;
}

if ($page === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require __DIR__ . '/login.php';
    exit;
}

if ($page === 'public') {
    handle_public_order_submission($pdo);
}

if ($page === 'orders') {
    handle_admin_order_submission($pdo);
    handle_order_status_update($pdo);
}

if ($page === 'eggs') {
    handle_egg_submission($pdo);
}

if ($page === 'expenses') {
    handle_expense_submission($pdo);
    handle_expense_export($pdo);
}

if ($page === 'backups') {
    handle_database_backup_actions($pdo);
}

if ($page === 'notifications' && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['action'] ?? '') === 'send') {
    if (!is_admin()) {
        http_response_code(403);
        exit('Admin access required.');
    }

    $title = trim($_POST['title'] ?? '');
    $message = trim($_POST['message'] ?? '');
    if ($title === '' || $message === '') {
        flash('Notification title and message are required.', 'error');
    } else {
        create_notification($pdo, $title, $message, 'customers');
        flash('Update published for customers.');
    }
    header('Location: index.php?page=notifications');
    exit;
}

// Render all other pages through the normal header/footer flow for consistent UI
require __DIR__ . '/header.php';
require __DIR__ . '/' . $page . '.php';
require __DIR__ . '/footer.php';
