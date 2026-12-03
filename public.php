<?php
$batch = get_row($pdo, 'SELECT * FROM broiler_batches ORDER BY created_at DESC LIMIT 1');
$products = get_rows($pdo, 'SELECT * FROM products WHERE category IN ("broiler", "eggs") AND is_active = 1 ORDER BY category, name');
$notifications = get_rows($pdo, 'SELECT * FROM notifications WHERE audience = ? AND customer_id IS NULL ORDER BY created_at DESC LIMIT 5', ['customers']);
?>
<?php show_flash(); ?>
<div class="card hero-card">
    <div>
        <div class="eyebrow">Live farm overview</div>
        <h2>Fresh produce. Fast replies. Friendly service.</h2>
        <p>Browse available broilers and eggs, place orders quickly, and get notified via WhatsApp — all from your phone. Our live UI keeps you informed with color-driven status updates.</p>
        <div style="margin-top:12px;display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
            <a class="button" href="index.php?page=login">Login</a>
            <a class="button secondary" href="index.php?page=register">Register</a>
            <?php if (!empty($_SESSION['user'])): ?>
                <a class="button" href="index.php?page=orders">My Orders</a>
            <?php endif; ?>
            <a class="button whatsapp-button" href="#" onclick="alert('Share our farm on WhatsApp!');return false;">Share</a>
        </div>
        <div class="hero-pills">
            <span class="hero-pill">Mobile-ready layout</span>
            <span class="hero-pill">Instant WhatsApp sharing</span>
            <span class="hero-pill">Fresh stock updates</span>
        </div>
    </div>
    <div class="hero-metrics">
        <div class="metric-box">
            <strong><?php echo count($products); ?></strong>
            <span>products ready to share</span>
        </div>
        <div class="metric-box">
            <strong><?php echo count($notifications); ?></strong>
            <span>recent updates available</span>
        </div>
    </div>
</div>
<div class="grid">
    <div class="card small-card">
        <div class="section-heading">
            <h2>Current broiler batch</h2>
            <span class="table-pill ready">Live</span>
        </div>
        <?php if ($batch): ?>
            <p><strong>Name:</strong> <?php echo h($batch['name']); ?></p>
            <p><strong>Start date:</strong> <?php echo h($batch['start_date']); ?></p>
            <p><strong>Age:</strong> <?php echo h($batch['age_weeks']); ?> weeks</p>
            <p><strong>Pending:</strong> <?php echo h($batch['pending_count']); ?> birds</p>
            <p><strong>Sell date:</strong> <?php echo h($batch['expected_sell_date']); ?></p>
            <p><strong>Notes:</strong> <?php echo h($batch['notes']); ?></p>
        <?php else: ?>
            <p>The current broiler batch information is not yet available.</p>
        <?php endif; ?>
    </div>
    <div class="card small-card">
        <div class="section-heading">
            <h2>Latest updates</h2>
            <span class="table-pill warning">Fresh</span>
        </div>
        <ul class="item-list">
            <?php foreach ($notifications as $note): ?>
                <?php $shareText = rawurlencode($note['title'] . ' - ' . $note['message']); ?>
                <li>
                    <strong><?php echo h($note['title']); ?></strong>
                    <span><?php echo h($note['message']); ?></span>
                    <a class="button whatsapp-button" href="https://wa.me/?text=<?php echo $shareText; ?>" target="_blank" rel="noopener">Share</a>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>
<div class="card">
    <div class="section-heading">
        <h2>Available products</h2>
        <span class="table-pill ready">Fast share</span>
    </div>
    <div class="product-grid">
        <?php foreach ($products as $product): ?>
            <?php
            $stock = (int)$product['stock'];
            $isAvailable = $stock > 0;
            $status = !$isAvailable ? 'Out of stock' : ($stock > 20 ? 'Ready' : ($stock > 5 ? 'Low' : 'Almost gone'));
            $text = rawurlencode("Farm update: {$product['name']} - E" . number_format($product['price'], 2) . " (Stock: {$product['stock']} - {$status}). Reply to book.");
            ?>
            <article class="product-card">
                <h3><?php echo h($product['name']); ?></h3>
                <div class="price">E<?php echo number_format($product['price'], 2); ?></div>
                <p>
                    <strong>Stock:</strong> <?php echo h($product['stock']); ?>
                    <span class="status-label status-<?php echo strtolower(str_replace(' ', '-', $status)); ?>"><?php echo h($status); ?></span>
                </p>
                <a class="button whatsapp-button" href="https://wa.me/?text=<?php echo $text; ?>" target="_blank" rel="noopener">Share</a>
                <?php if (!empty($_SESSION['role']) && $_SESSION['role'] === 'customer'): ?>
                    <button class="button" type="button" data-product-id="<?php echo h($product['id']); ?>" data-product-name="<?php echo h($product['name']); ?>" data-product-price="<?php echo h(number_format($product['price'], 2, '.', '')); ?>" data-product-stock="<?php echo h($stock); ?>" style="margin-top:10px;" <?php echo $isAvailable ? '' : 'disabled'; ?>>
                        <?php echo $isAvailable ? 'Order this product' : 'Out of stock'; ?>
                    </button>
                <?php else: ?>
                    <?php if ($isAvailable): ?>
                        <a class="button" href="index.php?page=login" style="margin-top:10px;">Login to order</a>
                    <?php else: ?>
                        <button class="button" type="button" disabled style="margin-top:10px;">Out of stock</button>
                    <?php endif; ?>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
</div>