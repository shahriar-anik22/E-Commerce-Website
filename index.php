<?php
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);
const SHIPPING = 60;
const STATUSES = ['Pending', 'Processing', 'Shipped', 'Delivered', 'Cancelled'];

/* ---------- database (created on first run) ---------- */
$db = new PDO('sqlite:' . __DIR__ . '/.ht.sqlite'); // Apache blocks .ht* files
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec("
CREATE TABLE IF NOT EXISTS users(id INTEGER PRIMARY KEY, name TEXT, email TEXT UNIQUE, password_hash TEXT, role TEXT DEFAULT 'customer');
CREATE TABLE IF NOT EXISTS products(id INTEGER PRIMARY KEY, title TEXT, category TEXT, price INTEGER CHECK(price>=0), stock INTEGER CHECK(stock>=0));
CREATE TABLE IF NOT EXISTS orders(id INTEGER PRIMARY KEY, user_id INTEGER, address TEXT, total INTEGER, status TEXT DEFAULT 'Pending', created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS order_items(id INTEGER PRIMARY KEY, order_id INTEGER, product_id INTEGER, quantity INTEGER, unit_price INTEGER);
");
function q($sql, $args = []) { global $db; $s = $db->prepare($sql); $s->execute($args); return $s; }
if (!q('SELECT COUNT(*) FROM users')->fetchColumn()) {
    q('INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,?)', ['Admin', 'admin@shop.com', password_hash('admin123', PASSWORD_DEFAULT), 'admin']);
    foreach ([['Cotton T-shirt', 'Clothing', 450, 20], ['Denim Jacket', 'Clothing', 1800, 4], ['Wireless Mouse', 'Electronics', 650, 15], ['Headphones', 'Electronics', 1200, 8], ['Notebook Set', 'Stationery', 220, 30], ['Water Bottle', 'Home', 350, 12]] as $p)
        q('INSERT INTO products(title,category,price,stock) VALUES(?,?,?,?)', $p);
}

/* ---------- helpers ---------- */
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES); }
function go($page, $msg = '') { $_SESSION['msg'] = $msg; header("Location: ?page=$page"); exit; }
$_SESSION['csrf'] ??= bin2hex(random_bytes(16));
function form($action) { return '<form method="post"><input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '"><input type="hidden" name="action" value="' . $action . '">'; }
$user = isset($_SESSION['uid']) ? q('SELECT * FROM users WHERE id=?', [$_SESSION['uid']])->fetch() : null;
$admin = $user && $user['role'] === 'admin';

/* ---------- actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) { http_response_code(403); exit('Invalid request'); }
    $a = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $qty = max(0, (int)($_POST['qty'] ?? 1));
    $email = strtolower(trim($_POST['email'] ?? ''));
    $pass = $_POST['password'] ?? '';

    if ($a === 'register') {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 6 || !trim($_POST['name'])) go('login', 'Enter a name, a valid email and 6+ character password.');
        if (q('SELECT 1 FROM users WHERE email=?', [$email])->fetch()) go('login', 'That email is already registered.');
        q('INSERT INTO users(name,email,password_hash) VALUES(?,?,?)', [trim($_POST['name']), $email, password_hash($pass, PASSWORD_DEFAULT)]);
        go('login', 'Account created. Please log in.');
    }
    if ($a === 'login') {
        $u = q('SELECT * FROM users WHERE email=?', [$email])->fetch();
        if (!$u || !password_verify($pass, $u['password_hash'])) go('login', 'Wrong email or password.');
        session_regenerate_id(true);
        $_SESSION['uid'] = $u['id'];
        go('home', 'Welcome, ' . $u['name']);
    }
    if ($a === 'logout') { session_destroy(); header('Location: ?'); exit; }
    if ($a === 'add' || $a === 'update') {
        $stock = (int)q('SELECT stock FROM products WHERE id=?', [$id])->fetchColumn();
        $new = $qty + ($a === 'add' ? ($_SESSION['cart'][$id] ?? 0) : 0);
        if ($new > $stock) go('cart', "Only $stock in stock.");
        if ($new) $_SESSION['cart'][$id] = $new; else unset($_SESSION['cart'][$id]);
        go($a === 'add' ? 'home' : 'cart', 'Cart updated.');
    }
    if ($a === 'checkout') {
        if (!$user) go('login', 'Log in to place your order.');
        $address = trim($_POST['address'] ?? '');
        if (!$address || empty($_SESSION['cart'])) go('cart', 'Add items and a delivery address.');
        try {
            $db->beginTransaction();
            q('INSERT INTO orders(user_id,address,total) VALUES(?,?,0)', [$user['id'], $address]);
            $order = $db->lastInsertId();
            $total = SHIPPING;
            foreach ($_SESSION['cart'] as $pid => $n) {
                // Conditional update stops two buyers taking the last item
                if (!q('UPDATE products SET stock=stock-? WHERE id=? AND stock>=?', [$n, $pid, $n])->rowCount()) throw new Exception('Not enough stock.');
                $price = q('SELECT price FROM products WHERE id=?', [$pid])->fetchColumn(); // never trust browser prices
                q('INSERT INTO order_items(order_id,product_id,quantity,unit_price) VALUES(?,?,?,?)', [$order, $pid, $n, $price]);
                $total += $price * $n;
            }
            q('UPDATE orders SET total=? WHERE id=?', [$total, $order]);
            $db->commit();
        } catch (Exception $x) {
            $db->rollBack();
            go('cart', 'Order failed. Check the quantities and try again.');
        }
        unset($_SESSION['cart']);
        go('orders', "Order #$order placed.");
    }
    if (!$admin) { http_response_code(403); exit('Forbidden'); }
    if ($a === 'product') {
        $data = [trim($_POST['title']), trim($_POST['category']), max(0, (int)$_POST['price']), max(0, (int)$_POST['stock'])];
        if ($id) q('UPDATE products SET title=?,category=?,price=?,stock=? WHERE id=?', [...$data, $id]);
        else q('INSERT INTO products(title,category,price,stock) VALUES(?,?,?,?)', $data);
        go('admin', 'Product saved.');
    }
    if ($a === 'status' && in_array($_POST['status'], STATUSES, true)) {
        $db->beginTransaction();
        $changed = q("UPDATE orders SET status=? WHERE id=? AND status!='Cancelled'", [$_POST['status'], $id])->rowCount();
        if ($changed && $_POST['status'] === 'Cancelled')
            foreach (q('SELECT * FROM order_items WHERE order_id=?', [$id]) as $i)
                q('UPDATE products SET stock=stock+? WHERE id=?', [$i['quantity'], $i['product_id']]);
        $db->commit();
        go('admin', $changed ? 'Status updated.' : 'Cancelled orders cannot be changed.');
    }
    go('home');
}
$page = $_GET['page'] ?? 'home';
$msg = $_SESSION['msg'] ?? '';
unset($_SESSION['msg']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>My Shop</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<header><b><a href="?">My Shop</a></b>
<a href="?page=cart">Cart (<?= array_sum($_SESSION['cart'] ?? []) ?>)</a>
<?php if ($user): ?><a href="?page=orders">My orders</a><?php if ($admin): ?><a href="?page=admin">Admin</a><?php endif; ?><?= form('logout') ?><button>Log out</button></form>
<?php else: ?><a href="?page=login">Log in</a><?php endif; ?>
</header>
<main>
<?php if ($msg): ?><p class="msg"><?= e($msg) ?></p><?php endif; ?>

<?php if ($page === 'login'): ?>
<h2>Log in</h2>
<?= str_replace('<form ', '<form class="auth" ', form('login')) ?><input type="email" name="email" placeholder="Email" required><input type="password" name="password" placeholder="Password" required><button>Log in</button></form>
<h2>Create account</h2>
<?= str_replace('<form ', '<form class="auth" ', form('register')) ?><input name="name" placeholder="Name" required><input type="email" name="email" placeholder="Email" required><input type="password" name="password" placeholder="Password (6+ characters)" minlength="6" required><button>Create account</button></form>

<?php elseif ($page === 'cart'): $total = 0; ?>
<h2>Your cart</h2>
<?php foreach ($_SESSION['cart'] ?? [] as $pid => $n): $p = q('SELECT * FROM products WHERE id=?', [$pid])->fetch(); $total += $p['price'] * $n; ?>
<div class="line"><span><?= e($p['title']) ?><br><span class="muted">৳<?= $p['price'] ?> each</span></span>
<?= form('update') ?><input type="hidden" name="id" value="<?= $pid ?>"><input type="number" name="qty" min="0" max="<?= $p['stock'] ?>" value="<?= $n ?>"><button>Update</button></form></div>
<?php endforeach; ?>
<?php if ($total): ?><p>Delivery ৳<?= SHIPPING ?><br><b>Total ৳<?= $total + SHIPPING ?></b></p>
<?= form('checkout') ?><input name="address" placeholder="Delivery address" required><button>Place order</button></form>
<?php else: ?><p class="muted">Your cart is empty. <a href="?">Browse products</a></p><?php endif; ?>

<?php elseif ($page === 'orders' && $user): ?>
<h2>My orders</h2>
<?php foreach (q('SELECT * FROM orders WHERE user_id=? ORDER BY id DESC', [$user['id']]) as $o): ?>
<div class="line"><span>Order #<?= $o['id'] ?><br><span class="muted"><?= e($o['created_at']) ?> UTC</span></span><span>৳<?= $o['total'] ?></span><b><?= e($o['status']) ?></b></div>
<?php endforeach; ?>

<?php elseif ($page === 'admin' && $admin): $sales = q("SELECT COALESCE(SUM(total),0) FROM orders WHERE status!='Cancelled'")->fetchColumn(); ?>
<h2>Admin</h2><p>Total order value: <b>৳<?= $sales ?></b></p>
<h3>Orders</h3>
<?php foreach (q('SELECT * FROM orders ORDER BY id DESC') as $o): ?>
<div class="line"><span>#<?= $o['id'] ?> · ৳<?= $o['total'] ?><br><span class="muted"><?= e($o['address']) ?></span></span>
<?= form('status') ?><input type="hidden" name="id" value="<?= $o['id'] ?>"><select name="status"><?php foreach (STATUSES as $s): ?><option <?= $s === $o['status'] ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select><button>Update</button></form></div>
<?php endforeach; ?>
<h3>Products (name, category, price, stock)</h3>
<?php $list = q('SELECT * FROM products')->fetchAll(); $list[] = ['id' => 0, 'title' => '', 'category' => '', 'price' => '', 'stock' => ''];
foreach ($list as $p): ?>
<div class="line"><?= form('product') ?><input type="hidden" name="id" value="<?= $p['id'] ?>"><input name="title" value="<?= e($p['title']) ?>" placeholder="New product" required><input name="category" value="<?= e($p['category']) ?>" placeholder="Category" required><input type="number" name="price" min="0" value="<?= $p['price'] ?>" placeholder="Price" required><input type="number" name="stock" min="0" value="<?= $p['stock'] ?>" placeholder="Stock" required><button><?= $p['id'] ? 'Save' : 'Add' ?></button></form>
<?php if ($p['id'] && $p['stock'] < 5): ?><b>Low stock</b><?php endif; ?></div>
<?php endforeach; ?>

<?php else: $s = trim($_GET['s'] ?? ''); $c = $_GET['c'] ?? ''; ?>
<form><input name="s" value="<?= e($s) ?>" placeholder="Search products">
<select name="c"><option value="">All categories</option><?php foreach (q('SELECT DISTINCT category FROM products') as $r): ?><option <?= $c === $r['category'] ? 'selected' : '' ?>><?= e($r['category']) ?></option><?php endforeach; ?></select><button>Search</button></form>
<div class="grid">
<?php foreach (q("SELECT * FROM products WHERE title LIKE ? AND (?='' OR category=?)", ["%$s%", $c, $c]) as $p): ?>
<div class="card"><span class="muted"><?= e($p['category']) ?></span><h3><?= e($p['title']) ?></h3><p>৳<?= $p['price'] ?></p>
<?php if ($p['stock']): ?><?= form('add') ?><input type="hidden" name="id" value="<?= $p['id'] ?>"><button>Add to cart</button></form>
<?php else: ?><span class="muted">Out of stock</span><?php endif; ?></div>
<?php endforeach; ?>
</div>
<?php endif; ?>
</main>
<script src="script.js"></script>
</body>
</html>
