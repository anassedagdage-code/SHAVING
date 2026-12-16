<?php
// Downloadable booking ticket — secure token link, no login required.
require __DIR__ . '/includes/db.php';
require __DIR__ . '/includes/functions.php';
global $config;
$pdo = db();
$id = (int)($_GET['id'] ?? 0);
$token = (string)($_GET['t'] ?? '');
$bk = null;
if ($id > 0 && $token !== '') {
    $st = $pdo->prepare("SELECT b.*, s.name AS service, s.price, br.name AS barber
        FROM bookings b JOIN services s ON s.id=b.service_id
        LEFT JOIN barbers br ON br.id=b.barber_id WHERE b.id=?");
    $st->execute([$id]);
    $row = $st->fetch();
    if ($row && !empty($row['token']) && hash_equals((string)$row['token'], $token)) $bk = $row;
}
if (!$bk) {
    http_response_code(404);
    echo '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Ticket introuvable — ANASS &amp; SALON</title></head>'
        . '<body style="font-family:Arial,sans-serif;background:#14161d;color:#eee;text-align:center;padding:60px 20px">'
        . '<h1>🎟️ Ticket introuvable</h1><p>Ce lien de ticket est invalide ou expiré. Vérifiez le lien reçu, ou contactez le salon.</p>'
        . '<p><a href="index.php" style="color:#e8b64c">← Retour au site</a></p></body></html>';
    exit;
}
$statusMap = [
    'confirmed' => ['✅ Confirmé / Confirmed', '#25d366'],
    'pending'   => ['⏳ En attente de confirmation / Pending', '#f5d07a'],
    'cancelled' => ['🚫 Refusé / Cancelled', '#e05252'],
];
[$statusLabel, $statusColor] = $statusMap[$bk['status']] ?? [e($bk['status']), '#f5d07a'];
$ticketData = [
    'salon' => 'ANASS & SALON',
    'title' => 'Ticket de rendez-vous',
    'ref' => '#' . (int)$bk['id'],
    'name' => $bk['customer_name'],
    'service' => $bk['service'],
    'barber' => $bk['barber'] ?? '',
    'date' => $bk['booking_date'],
    'time' => $bk['booking_time'],
    'price' => (int)$bk['price'] . ' ' . $config['currency'],
    'status' => $statusLabel,
    'statusColor' => $statusColor,
];
?>
<!DOCTYPE html>
<html lang="fr"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>🎟️ Ticket #<?= (int)$bk['id'] ?> — <?= e($config['site_name']) ?></title>
<style>
*{box-sizing:border-box}body{margin:0;font-family:Arial,Helvetica,sans-serif;background:#0e1016;color:#f2f3f7;
  min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:24px 16px}
.ticket{width:100%;max-width:520px;background:linear-gradient(160deg,#1c1f28,#14161d);
  border:2px dashed rgba(232,182,76,.75);border-radius:20px;padding:30px 26px;
  box-shadow:0 18px 50px rgba(0,0,0,.55)}
.t-head{text-align:center;border-bottom:1px dashed rgba(232,182,76,.45);padding-bottom:16px;margin-bottom:18px}
.t-salon{font-size:1.7rem;font-weight:900;letter-spacing:1px;color:#e8b64c}
.t-title{font-weight:700;margin-top:6px;color:#d8dbe4}
.row{display:flex;justify-content:space-between;gap:16px;padding:9px 0;border-bottom:1px dotted rgba(255,255,255,.14)}
.row span{color:#b9bdc9}.row b{text-align:right}
.status{text-align:center;margin-top:18px;font-weight:900;font-size:1.08rem;color:<?= $statusColor ?>}
.note{text-align:center;color:#b9bdc9;font-size:.92rem;margin-top:10px}
.actions{display:flex;flex-wrap:wrap;gap:12px;justify-content:center;margin-top:22px;width:100%;max-width:520px}
.btn{flex:1 1 200px;text-align:center;border:0;cursor:pointer;text-decoration:none;font-weight:900;
  font-size:1.05rem;padding:16px 20px;border-radius:999px;color:#14161d;
  background:linear-gradient(135deg,#f5d07a,#e8b64c);box-shadow:0 8px 22px rgba(232,182,76,.35)}
.btn-print{background:#232733;color:#f2f3f7;border:1px solid rgba(255,255,255,.25);box-shadow:none}
.back{margin-top:18px;color:#b9bdc9}.back a{color:#e8b64c}
@media print{body{background:#fff;padding:0}.actions,.back{display:none!important}
  .ticket{box-shadow:none;border-color:#b8860b;color:#111;background:#fff}
  .row span,.note,.t-title{color:#444}.row{border-color:#ccc}}
</style>
</head><body>
<div class="ticket" id="ticket">
  <div class="t-head">
    <div class="t-salon">🎟️ ANASS &amp; SALON</div>
    <div class="t-title">Ticket de rendez-vous / Booking ticket</div>
  </div>
  <div class="row"><span>🔖 Référence</span><b>#<?= (int)$bk['id'] ?></b></div>
  <div class="row"><span>👤 Nom</span><b><?= e($bk['customer_name']) ?></b></div>
  <div class="row"><span>✂️ Service</span><b><?= e($bk['service']) ?></b></div>
  <?php if (!empty($bk['barber'])): ?><div class="row"><span>💈 Barber</span><b><?= e($bk['barber']) ?></b></div><?php endif; ?>
  <div class="row"><span>📅 Date</span><b><?= e($bk['booking_date']) ?></b></div>
  <div class="row"><span>🕘 Heure</span><b><?= e($bk['booking_time']) ?></b></div>
  <div class="row"><span>💰 Prix</span><b><?= (int)$bk['price'] ?> <?= e($config['currency']) ?></b></div>
  <div class="status"><?= e($statusLabel) ?></div>
  <p class="note">Présentez ce ticket au salon. Merci et à bientôt ! 💈</p>
</div>
<div class="actions">
  <button class="btn" id="downloadBtn" type="button">⬇️ Télécharger le ticket</button>
  <button class="btn btn-print" type="button" onclick="window.print()">🖨️ Imprimer / PDF</button>
</div>
<p class="back"><a href="index.php">← Retour au site</a></p>
<script>
var T = <?= json_encode($ticketData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
document.getElementById('downloadBtn').addEventListener('click', function () {
  var W = 900, H = 1180, c = document.createElement('canvas');
  c.width = W; c.height = H;
  var x = c.getContext('2d');
  var g = x.createLinearGradient(0, 0, W, H);
  g.addColorStop(0, '#1c1f28'); g.addColorStop(1, '#14161d');
  x.fillStyle = g; x.fillRect(0, 0, W, H);
  x.strokeStyle = '#e8b64c'; x.lineWidth = 5; x.setLineDash([16, 12]);
  x.strokeRect(28, 28, W - 56, H - 56); x.setLineDash([]);
  x.textAlign = 'center';
  x.fillStyle = '#e8b64c'; x.font = '900 64px Arial';
  x.fillText(T.salon, W / 2, 140);
  x.fillStyle = '#d8dbe4'; x.font = '700 36px Arial';
  x.fillText(T.title, W / 2, 200);
  x.strokeStyle = 'rgba(232,182,76,.5)'; x.lineWidth = 3; x.setLineDash([10, 10]);
  x.beginPath(); x.moveTo(70, 245); x.lineTo(W - 70, 245); x.stroke(); x.setLineDash([]);
  var rows = [
    ['Reference', T.ref], ['Nom', T.name], ['Service', T.service]
  ];
  if (T.barber) rows.push(['Barber', T.barber]);
  rows.push(['Date', T.date], ['Heure', T.time], ['Prix', T.price]);
  var y = 340;
  rows.forEach(function (r) {
    x.textAlign = 'left'; x.fillStyle = '#b9bdc9'; x.font = '400 38px Arial';
    x.fillText(r[0], 80, y);
    x.textAlign = 'right'; x.fillStyle = '#f2f3f7'; x.font = '700 40px Arial';
    x.fillText(String(r[1]), W - 80, y);
    x.strokeStyle = 'rgba(255,255,255,.16)'; x.lineWidth = 2; x.setLineDash([4, 8]);
    x.beginPath(); x.moveTo(80, y + 26); x.lineTo(W - 80, y + 26); x.stroke(); x.setLineDash([]);
    y += 92;
  });
  x.textAlign = 'center'; x.fillStyle = T.statusColor; x.font = '900 42px Arial';
  x.fillText(T.status, W / 2, y + 50);
  x.fillStyle = '#b9bdc9'; x.font = '400 32px Arial';
  x.fillText('Presentez ce ticket au salon. Merci !', W / 2, y + 125);
  var a = document.createElement('a');
  a.download = 'ticket-anass-salon-' + T.ref.replace('#', '') + '.png';
  a.href = c.toDataURL('image/png');
  document.body.appendChild(a); a.click(); a.remove();
});
</script>
</body></html>
