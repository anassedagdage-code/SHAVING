<?php
require __DIR__ . '/includes/db.php';
require __DIR__ . '/includes/functions.php';
global $config;
$pdo = db();
$error = '';

// Login / logout
if (($_GET['action'] ?? '') === 'logout') { session_destroy(); header('Location: admin.php'); exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'login') {
    if (csrf_check()
        && hash_equals($config['admin_user'], $_POST['user'] ?? '')
        && password_verify($_POST['password'] ?? '', $config['admin_hash'])) {
        $_SESSION['admin'] = true; header('Location: admin.php'); exit;
    }
    $error = 'Wrong username or password.';
}
$logged = !empty($_SESSION['admin']);

// Booking actions
if ($logged && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'booking_action') {
    if (csrf_check()) {
        $id = (int)$_POST['id']; $act = $_POST['act'] ?? '';
        if ($act === 'delete') {
            $pdo->prepare("DELETE FROM bookings WHERE id=?")->execute([$id]);
        } elseif (in_array($act, ['confirmed','cancelled','pending'], true)) {
            $pdo->prepare("UPDATE bookings SET status=? WHERE id=?")->execute([$act, $id]);
        }
        flash('success', 'Booking updated.');
    }
    header('Location: admin.php'); exit;
}
if ($logged && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'message_delete') {
    if (csrf_check()) $pdo->prepare("DELETE FROM messages WHERE id=?")->execute([(int)$_POST['id']]);
    header('Location: admin.php'); exit;
}

$bookings = $messages = []; $stats = [];
if ($logged) {
    $bookings = $pdo->query("SELECT b.*, s.name AS service, s.price, br.name AS barber
        FROM bookings b JOIN services s ON s.id=b.service_id
        LEFT JOIN barbers br ON br.id=b.barber_id
        ORDER BY b.booking_date DESC, b.booking_time DESC")->fetchAll();
    $messages = $pdo->query("SELECT * FROM messages ORDER BY id DESC")->fetchAll();
    $stats = [
        'total'    => (int)$pdo->query("SELECT COUNT(*) FROM bookings")->fetchColumn(),
        'pending'  => (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE status='pending'")->fetchColumn(),
        'today'    => (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE booking_date=date('now') AND status!='cancelled'")->fetchColumn(),
        'messages' => count($messages),
    ];
}
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin — <?= e($config['site_name']) ?></title>
<link rel="stylesheet" href="assets/css/style.css">
</head><body>
<header class="header">
  <a class="logo" href="index.php"><span class="logo-mark">✂</span> ANASS<span class="amp">&amp;</span>SALON</a>
  <nav><a href="index.php">← Back to site</a>
  <?php if ($logged): ?><a href="admin.php?action=logout">Logout</a><?php endif; ?></nav>
</header>
<div class="pole"></div>
<main class="block">
<?php if (!$logged): ?>
  <div class="section-head"><div class="eyebrow">Admin</div><h2>Login</h2></div>
  <?php if ($error): ?><div class="alert alert-error">⚠️ <?= e($error) ?></div><?php endif; ?>
  <form class="form form-narrow" method="post">
    <?= csrf_field() ?><input type="hidden" name="form" value="login">
    <label>Username<input name="user" required autocomplete="username"></label>
    <label>Password<input name="password" type="password" required autocomplete="current-password"></label>
    <button class="btn btn-gold btn-lg" type="submit">Login</button>
  </form>
<?php else: ?>
  <div class="section-head"><div class="eyebrow">Dashboard</div><h2>Bookings &amp; messages</h2></div>
  <?php if ($flash): ?><div class="alert alert-<?= e($flash[0]) ?>"><?= e($flash[1]) ?></div><?php endif; ?>
  <div class="stats stats-admin">
    <div><b><?= $stats['total'] ?></b><span>total bookings</span></div>
    <div><b><?= $stats['pending'] ?></b><span>pending</span></div>
    <div><b><?= $stats['today'] ?></b><span>today</span></div>
    <div><b><?= $stats['messages'] ?></b><span>messages</span></div>
  </div>

  <h3 class="admin-h">📅 Bookings</h3>
  <div class="table-wrap"><table>
    <tr><th>#</th><th>Customer</th><th>Phone</th><th>Service</th><th>Barber</th><th>Date</th><th>Time</th><th>Price</th><th>Status</th><th>Actions</th></tr>
    <?php foreach ($bookings as $b): ?>
    <tr>
      <td><?= (int)$b['id'] ?></td><td><?= e($b['customer_name']) ?></td><td><?= e($b['phone']) ?></td>
      <td><?= e($b['service']) ?></td><td><?= e($b['barber'] ?? '—') ?></td>
      <td><?= e($b['booking_date']) ?></td><td><?= e($b['booking_time']) ?></td>
      <td><?= (int)$b['price'] ?> <?= e($config['currency']) ?></td>
      <td><span class="badge badge-<?= e($b['status']) ?>"><?= e($b['status']) ?></span></td>
      <td><form method="post" class="inline-actions">
        <?= csrf_field() ?><input type="hidden" name="form" value="booking_action">
        <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
        <button name="act" value="confirmed" title="Confirm">✅</button>
        <button name="act" value="cancelled" title="Cancel">🚫</button>
        <button name="act" value="delete" title="Delete" onclick="return confirm('Delete this booking?')">🗑️</button>
      </form></td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$bookings): ?><tr><td colspan="10">No bookings yet.</td></tr><?php endif; ?>
  </table></div>

  <h3 class="admin-h">✉️ Messages</h3>
  <div class="table-wrap"><table>
    <tr><th>#</th><th>Name</th><th>Email</th><th>Phone</th><th>Message</th><th>Date</th><th></th></tr>
    <?php foreach ($messages as $m): ?>
    <tr><td><?= (int)$m['id'] ?></td><td><?= e($m['name']) ?></td><td><?= e($m['email']) ?></td>
      <td><?= e($m['phone']) ?></td><td><?= e($m['message']) ?></td><td><?= e($m['created_at']) ?></td>
      <td><form method="post"><?= csrf_field() ?><input type="hidden" name="form" value="message_delete">
        <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
        <button title="Delete" onclick="return confirm('Delete this message?')">🗑️</button></form></td></tr>
    <?php endforeach; ?>
    <?php if (!$messages): ?><tr><td colspan="7">No messages yet.</td></tr><?php endif; ?>
  </table></div>
<?php endif; ?>
</main>
</body></html>
