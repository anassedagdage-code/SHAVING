<?php
require __DIR__ . '/includes/db.php';
require __DIR__ . '/includes/functions.php';
global $config;
$pdo = db();
$error = '';

// Login / logout
if (($_GET['action'] ?? '') === 'logout') { $_SESSION = []; session_destroy(); header('Location: admin.php?logged_out=1'); exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'login') {
    if (csrf_check()
        && hash_equals($config['admin_user'], $_POST['user'] ?? '')
        && password_verify($_POST['password'] ?? '', $config['admin_hash'])) {
        $_SESSION['admin'] = true; header('Location: admin.php'); exit;
    }
    $error = 'Nom d\'utilisateur ou mot de passe incorrect.';
}
$logged = !empty($_SESSION['admin']);

// Booking actions
if ($logged && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'booking_action') {
    if (csrf_check()) {
        $id = (int)$_POST['id']; $act = $_POST['act'] ?? '';
        if ($act === 'delete') {
            $pdo->prepare("DELETE FROM bookings WHERE id=?")->execute([$id]);
            flash('success', 'Réservation supprimée.');
        } elseif (in_array($act, ['confirmed','cancelled','pending'], true)) {
            $pdo->prepare("UPDATE bookings SET status=? WHERE id=?")->execute([$act, $id]);
            if ($act === 'confirmed') {
                // Offer the WhatsApp confirmation ticket for this client right away
                $st = $pdo->prepare("SELECT b.*, s.name AS service, s.price, br.name AS barber
                    FROM bookings b JOIN services s ON s.id=b.service_id
                    LEFT JOIN barbers br ON br.id=b.barber_id WHERE b.id=?");
                $st->execute([$id]);
                if ($bk = $st->fetch()) {
                    $bk['token'] = ensure_booking_token($pdo, $bk);
                    $_SESSION['wa_ticket'] = [
                        'url'  => wa_ticket_url($bk, $config['currency']),
                        'name' => $bk['customer_name'],
                    ];
                }
                flash('success', '✅ Réservation confirmée ! Envoyez le ticket de confirmation au client sur WhatsApp 👇');
            } elseif ($act === 'cancelled') {
                // Offer the WhatsApp refusal message for this client right away
                $st = $pdo->prepare("SELECT b.*, s.name AS service, s.price, br.name AS barber
                    FROM bookings b JOIN services s ON s.id=b.service_id
                    LEFT JOIN barbers br ON br.id=b.barber_id WHERE b.id=?");
                $st->execute([$id]);
                if ($bk = $st->fetch()) {
                    $_SESSION['wa_refusal'] = [
                        'url'  => wa_refusal_url($bk),
                        'name' => $bk['customer_name'],
                    ];
                }
                flash('success', '🚫 Réservation refusée. Envoyez le message de refus au client sur WhatsApp 👇');
            } else {
                flash('success', 'Réservation mise à jour.');
            }
        }
    }
    header('Location: admin.php'); exit;
}
if ($logged && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'message_delete') {
    if (csrf_check()) $pdo->prepare("DELETE FROM messages WHERE id=?")->execute([(int)$_POST['id']]);
    header('Location: admin.php'); exit;
}

// Change admin password (owner sets his own; hash stored in config.php)
if ($logged && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'change_password') {
    if (!csrf_check()) {
        flash('error', 'Jeton de sécurité expiré. Veuillez réessayer.');
    } else {
        $current = (string)($_POST['current_password'] ?? '');
        $new     = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        if (!password_verify($current, $config['admin_hash'])) {
            flash('error', 'Le mot de passe actuel est incorrect.');
        } elseif (strlen($new) < 8) {
            flash('error', 'Le nouveau mot de passe doit contenir au moins 8 caractères.');
        } elseif (!hash_equals($new, $confirm)) {
            flash('error', 'Le nouveau mot de passe et sa confirmation ne correspondent pas.');
        } elseif (hash_equals($new, $current)) {
            flash('error', 'Le nouveau mot de passe doit être différent de l\'actuel.');
        } else {
            $configFile = __DIR__ . '/config.php';
            $contents = @file_get_contents($configFile);
            $newHash  = password_hash($new, PASSWORD_DEFAULT);
            $updated  = $contents === false ? null : preg_replace_callback(
                "/('admin_hash'\s*=>\s*')[^']*(')/",
                static fn($m) => $m[1] . $newHash . $m[2],
                $contents,
                1,
                $replacements
            );
            if ($updated === null || empty($replacements)) {
                flash('error', 'Impossible de mettre à jour config.php (admin_hash introuvable). Mot de passe inchangé.');
            } elseif (!is_writable($configFile)) {
                flash('error', 'config.php n\'est pas modifiable sur le serveur. Mot de passe inchangé — rendez config.php modifiable ou contactez votre hébergeur.');
            } else {
                $tmp = $configFile . '.tmp-' . bin2hex(random_bytes(4));
                if (@file_put_contents($tmp, $updated, LOCK_EX) !== false && @rename($tmp, $configFile)) {
                    if (function_exists('opcache_invalidate')) @opcache_invalidate($configFile, true);
                    flash('success', '✅ Mot de passe modifié. Utilisez votre nouveau mot de passe à la prochaine connexion.');
                } else {
                    @unlink($tmp);
                    flash('error', 'Impossible d\'écrire dans config.php. Mot de passe inchangé.');
                }
            }
        }
    }
    header('Location: admin.php#change-password'); exit;
}

$bookings = $messages = []; $stats = [];
if ($logged) {
    $bookings = $pdo->query("SELECT b.*, s.name AS service, s.price, br.name AS barber
        FROM bookings b JOIN services s ON s.id=b.service_id
        LEFT JOIN barbers br ON br.id=b.barber_id
        ORDER BY b.booking_date DESC, b.booking_time DESC")->fetchAll();
    foreach ($bookings as &$bkRow) $bkRow['token'] = ensure_booking_token($pdo, $bkRow);
    unset($bkRow);
    $messages = $pdo->query("SELECT * FROM messages ORDER BY id DESC")->fetchAll();
    $stats = [
        'total'    => (int)$pdo->query("SELECT COUNT(*) FROM bookings")->fetchColumn(),
        'pending'  => (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE status='pending'")->fetchColumn(),
        'today'    => (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE booking_date=date('now') AND status!='cancelled'")->fetchColumn(),
        'messages' => count($messages),
    ];
}
$flash = get_flash();
$waTicket = $_SESSION['wa_ticket'] ?? null; unset($_SESSION['wa_ticket']);
$waRefusal = $_SESSION['wa_refusal'] ?? null; unset($_SESSION['wa_refusal']);
?>
<!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin — <?= e($config['site_name']) ?></title>
<link rel="stylesheet" href="assets/css/style.css">
<style>
/* Prominent logout (nav is hidden on mobile in main CSS, so keep these visible) */
.btn-logout{display:inline-block;background:linear-gradient(135deg,#e05252,#b91c1c);color:#fff!important;
  font-weight:800;text-decoration:none;border:2px solid var(--gold,#e8b64c);border-radius:999px;
  padding:10px 20px;font-size:1rem;line-height:1.2;box-shadow:0 6px 18px rgba(185,28,28,.45)}
.btn-logout:hover{filter:brightness(1.12)}
.btn-wa{display:inline-block;background:linear-gradient(135deg,#25d366,#128c4a);color:#fff!important;
  font-weight:800;text-decoration:none;border-radius:999px;padding:8px 16px;font-size:.92rem;line-height:1.2;
  box-shadow:0 6px 18px rgba(18,140,74,.45);white-space:nowrap}
.btn-wa:hover{filter:brightness(1.1)}
.btn-wa-lg{padding:15px 30px;font-size:1.1rem}
.btn-wa-refusal{background:linear-gradient(135deg,#e05252,#b91c1c);box-shadow:0 6px 18px rgba(185,28,28,.45)}
.wa-ticket-bar{display:flex;justify-content:center;margin:16px 0 4px}
.logout-bar{display:flex;justify-content:center;margin:18px 0 6px}
.logout-bar .btn-logout{padding:14px 34px;font-size:1.1rem}
@media(max-width:820px){
  .header{flex-wrap:wrap;gap:12px}
  .header nav{display:flex!important;gap:12px;align-items:center}
  .logout-bar .btn-logout{width:100%;text-align:center;padding:16px;font-size:1.15rem}
}
</style>
</head><body>
<header class="header">
  <a class="logo" href="index.php"><span class="logo-mark">✂</span> ANASS<span class="amp">&amp;</span>SALON</a>
  <nav><a href="index.php">← Back to site</a>
</nav>
</header>
<div class="pole"></div>
<main class="block">
<?php if (!$logged): ?>
  <div class="section-head"><div class="eyebrow">Admin</div><h2>Login</h2></div>
  <?php if (($_GET['logged_out'] ?? '') === '1'): ?><div class="alert alert-success">🚪 Déconnecté. À bientôt !</div><?php endif; ?>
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
  <?php if ($waTicket): ?>
  <div class="wa-ticket-bar"><a class="btn-wa btn-wa-lg" href="<?= e($waTicket['url']) ?>" target="_blank" rel="noopener">🎟️ Envoyer ticket WhatsApp à <?= e($waTicket['name']) ?></a></div>
  <?php endif; ?>
  <?php if ($waRefusal): ?>
  <div class="wa-ticket-bar"><a class="btn-wa btn-wa-lg btn-wa-refusal" href="<?= e($waRefusal['url']) ?>" target="_blank" rel="noopener">🚫 Envoyer refus WhatsApp à <?= e($waRefusal['name']) ?></a></div>
  <?php endif; ?>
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
        <button name="act" value="delete" title="Delete" onclick="return confirm('Supprimer cette réservation ?')">🗑️</button>
      </form>
      <?php if ($b['status'] === 'confirmed'): ?>
      <div style="margin-top:8px"><a class="btn-wa" href="<?= e(wa_ticket_url($b, $config['currency'])) ?>" target="_blank" rel="noopener" title="Renvoyer le ticket de confirmation sur WhatsApp">🎟️ Ticket WhatsApp</a>
      <a class="btn-wa" style="background:linear-gradient(135deg,#e8b64c,#b8860b);margin-top:6px" href="ticket.php?id=<?= (int)$b['id'] ?>&amp;t=<?= e($b['token'] ?? '') ?>" target="_blank" rel="noopener" title="Voir / télécharger le ticket">🎟️ Ticket</a></div>
      <?php elseif ($b['status'] === 'cancelled'): ?>
      <div style="margin-top:8px"><a class="btn-wa btn-wa-refusal" href="<?= e(wa_refusal_url($b)) ?>" target="_blank" rel="noopener" title="Renvoyer le message de refus sur WhatsApp">🚫 Refus WhatsApp</a></div>
      <?php endif; ?>
      </td>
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
        <button title="Delete" onclick="return confirm('Supprimer ce message ?')">🗑️</button></form></td></tr>
    <?php endforeach; ?>
    <?php if (!$messages): ?><tr><td colspan="7">No messages yet.</td></tr><?php endif; ?>
  </table></div>

  <h3 class="admin-h" id="change-password">🔐 Change password</h3>
  <form class="form form-narrow" method="post" autocomplete="off">
    <?= csrf_field() ?><input type="hidden" name="form" value="change_password">
    <label>Current password<input name="current_password" type="password" required autocomplete="current-password"></label>
    <label>New password (min. 8 characters)<input name="new_password" type="password" required minlength="8" autocomplete="new-password"></label>
    <label>Confirm new password<input name="confirm_password" type="password" required minlength="8" autocomplete="new-password"></label>
    <button class="btn btn-gold btn-lg" type="submit">Change password</button>
  </form>
  <div class="logout-bar"><a class="btn-logout" href="admin.php?action=logout" onclick="return confirm('Tu es sûr de vouloir te déconnecter ?')">🚪 Déconnecter</a></div>
<?php endif; ?>
</main>
</body></html>
