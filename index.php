<?php
require __DIR__ . '/includes/db.php';
require __DIR__ . '/includes/functions.php';
global $config;
$pdo = db();

// ---------- Availability JSON endpoint ----------
// GET index.php?availability=YYYY-MM-DD
// -> {"date":..., "capacity":3, "day_full":bool, "day_over":bool,
//     "available_slots":n,
//     "slots":{"09:00":{"booked":n,"remaining":n,"full":bool,"past":bool}, ...}}
// day_full = every non-past slot is booked full; day_over = all slots past
// (evening) — the day is NOT full, it is simply over.
if (isset($_GET['availability'])) {
    $date = (string)$_GET['availability'];
    header('Content-Type: application/json; charset=utf-8');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
        || !DateTimeImmutable::createFromFormat('Y-m-d', $date)) {
        http_response_code(400);
        echo json_encode(['error' => 'invalid date']);
        exit;
    }
    $slots = slot_availability($pdo, $date, $config['time_slots'], (int)$config['slot_capacity']);
    $summary = availability_summary($slots);
    echo json_encode([
        'date'            => $date,
        'capacity'        => (int)$config['slot_capacity'],
        'day_full'        => $summary['day_full'],
        'day_over'        => $summary['day_over'],
        'available_slots' => $summary['available_slots'],
        'slots'           => $slots,
    ]);
    exit;
}

$services = $pdo->query("SELECT * FROM services WHERE active=1 ORDER BY id")->fetchAll();
$barbers  = $pdo->query("SELECT * FROM barbers WHERE active=1 ORDER BY id")->fetchAll();
$errors = [];

// ---------- Handle booking ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'booking') {
    if (!csrf_check()) { $errors[] = 'Session expirée, veuillez réessayer.'; }
    $name  = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $sid   = (int)($_POST['service_id'] ?? 0);
    $bid   = (int)($_POST['barber_id'] ?? 0) ?: null;
    $date  = $_POST['date'] ?? '';
    $time  = $_POST['time'] ?? '';

    if (mb_strlen($name) < 3) $errors[] = 'Veuillez saisir votre nom complet.';
    if (!preg_match('/^[0-9+\s]{8,15}$/', $phone)) $errors[] = 'Veuillez saisir un numéro de téléphone valide.';
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Adresse e-mail invalide.';
    $svc = null;
    foreach ($services as $s) if ((int)$s['id'] === $sid) $svc = $s;
    if (!$svc) $errors[] = 'Veuillez choisir un service.';
    $tz = new DateTimeZone('Africa/Casablanca');
    $todayCasa = (new DateTimeImmutable('now', $tz))->format('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < $todayCasa)
        $errors[] = 'Veuillez choisir une date valide (aujourd\'hui ou plus tard).';
    if (!in_array($time, $config['time_slots'], true)) {
        $errors[] = 'Veuillez choisir un créneau horaire.';
    } elseif (!$errors || $date >= $todayCasa) {
        $slotDt = DateTimeImmutable::createFromFormat('Y-m-d H:i', "$date $time", $tz);
        if ($slotDt && $slotDt <= new DateTimeImmutable('now', $tz))
            $errors[] = '🚫 Cette heure est déjà passée — choisissez une autre heure.';
    }

    if (!$errors) {
        // Capacity check: max chairs per slot (original site rule)
        $st = $pdo->prepare("SELECT COUNT(*) FROM bookings
            WHERE booking_date=? AND booking_time=? AND status!='cancelled'");
        $st->execute([$date, $time]);
        if ((int)$st->fetchColumn() >= $config['slot_capacity']) {
            $errors[] = "🚫 Ce créneau ($time) est complet — choisissez une autre heure.";
        } else {
            $token = bin2hex(random_bytes(16));
            $st = $pdo->prepare("INSERT INTO bookings
                (customer_name,phone,email,service_id,barber_id,booking_date,booking_time,token)
                VALUES (?,?,?,?,?,?,?,?)");
            $st->execute([$name,$phone,$email,$sid,$bid,$date,$time,$token]);
            $barberName = null;
            foreach ($barbers as $b) if ($bid && (int)$b['id'] === $bid) $barberName = $b['name'];
            // Confirmation ticket shown to the client right after booking (status: pending)
            $_SESSION['ticket'] = [
                'id' => (int)$pdo->lastInsertId(), 'customer_name' => $name,
                'service' => $svc['name'], 'barber' => $barberName,
                'booking_date' => $date, 'booking_time' => $time,
                'price' => (int)$svc['price'], 'token' => $token,
            ];
            flash('success', "✅ Merci $name ! Votre réservation a bien été reçue. Voici votre ticket — le salon va la confirmer, et vous recevrez le ticket de confirmation sur WhatsApp.");
            header('Location: index.php#ticket'); exit;
        }
    }
}

// ---------- Handle contact message ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'contact') {
    if (!csrf_check()) { $errors[] = 'Session expirée, veuillez réessayer.'; }
    $name = trim($_POST['c_name'] ?? ''); $email = trim($_POST['c_email'] ?? '');
    $phone = trim($_POST['c_phone'] ?? ''); $msg = trim($_POST['c_message'] ?? '');
    if (mb_strlen($name) < 3) $errors[] = 'Veuillez saisir votre nom.';
    if (mb_strlen($msg) < 5) $errors[] = 'Veuillez écrire un message.';
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Adresse e-mail invalide.';
    if (!$errors) {
        $st = $pdo->prepare("INSERT INTO messages (name,email,phone,message) VALUES (?,?,?,?)");
        $st->execute([$name,$email,$phone,$msg]);
        flash('success', '✅ Message envoyé ! Nous vous répondrons dès que possible.');
        header('Location: index.php#contact'); exit;
    }
}
$flash = get_flash();
$ticket = $_SESSION['ticket'] ?? null; unset($_SESSION['ticket']);
// Service photos (assets/images/<slug>.jpg)
$service_img = function ($name) {
    return 'assets/images/' . preg_replace('/[^a-z0-9]+/', '-', strtolower($name)) . '.jpg';
};
$tzCasa = new DateTimeZone('Africa/Casablanca');
$nowCasa = new DateTimeImmutable('now', $tzCasa);
$today = $nowCasa->format('Y-m-d');
// After the last slot (20:00) default to tomorrow so evening visitors
// immediately see bookable slots instead of a past/"full" today.
$defaultDate = default_booking_date($config['time_slots'], $nowCasa);
$maxDate = $nowCasa->modify('+30 days')->format('Y-m-d');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($config['site_name']) ?> — Barbershop & Online Booking</title>
<meta name="description" content="Neighborhood barbershop: skin fade, classic taper, beard sculpt, hot towel shave. Book your chair online.">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Anton&family=Work+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css">
<style>
/* Booking confirmation ticket (shown right after the client books) */
.ticket{max-width:560px;margin:26px auto;background:linear-gradient(160deg,#1c1f28,#14161d);
  border:2px dashed var(--gold,#e8b64c);border-radius:18px;padding:26px 28px;text-align:left;
  box-shadow:0 18px 44px rgba(0,0,0,.5)}
.ticket-head{text-align:center;border-bottom:1px dashed rgba(232,182,76,.45);padding-bottom:14px;margin-bottom:16px}
.ticket-head .t-salon{font-family:Anton,sans-serif;font-size:1.5rem;letter-spacing:1px;color:var(--gold,#e8b64c)}
.ticket-head .t-title{font-weight:700;margin-top:4px}
.ticket-row{display:flex;justify-content:space-between;gap:16px;padding:7px 0;border-bottom:1px dotted rgba(255,255,255,.12)}
.ticket-row span{color:#b9bdc9}.ticket-row b{text-align:right}
.ticket-status{text-align:center;margin-top:16px;font-weight:800;color:var(--gold2,#f5d07a)}
.ticket-note{text-align:center;color:#b9bdc9;font-size:.92rem;margin-top:8px}
/* Slot availability */
.availability-msg{display:none;margin:14px 0;padding:14px 16px;border-radius:12px;font-weight:700;text-align:center}
.availability-msg.show{display:block}
.availability-msg.full{background:rgba(220,60,60,.14);border:1px solid rgba(220,60,60,.55);color:#ff9a9a}
.availability-msg.ok{background:rgba(80,200,120,.12);border:1px solid rgba(80,200,120,.45);color:#9fe6b8}
.availability-msg.over{background:rgba(120,140,220,.13);border:1px solid rgba(120,140,220,.5);color:#b9c6ff}
</style>
</head>
<body>
<header class="header">
  <a class="logo" href="#"><span class="logo-mark">✂</span> ANASS<span class="amp">&amp;</span>SALON</a>
  <nav>
    <a href="#services">Services</a><a href="#barbers">Barbers</a>
    <a href="#gallery">Gallery</a><a href="#booking">Booking</a><a href="#contact">Contact</a>
  </nav>
  <a class="btn btn-gold btn-sm" href="#booking">Book now</a>
</header>
<div class="pole" aria-hidden="true"></div>

<section class="hero">
  <div class="hero-text reveal">
    <div class="eyebrow">💈 Neighborhood barbershop</div>
    <h1>Book your seat<br>before it's <span class="accent">gone.</span></h1>
    <p>Three chairs, one queue. Pick your cut, grab an open slot, and fill in your
       details — your seat is confirmed the moment you do.</p>
    <div class="hero-ctas">
      <a class="btn btn-gold" href="#booking">Start booking</a>
      <a class="btn btn-ghost" href="#services">See services &amp; prices</a>
    </div>
    <div class="stats">
      <div><b>3</b><span>chairs per slot</span></div>
      <div><b>6</b><span>cuts on the menu</span></div>
      <div><b>15 min</b><span>chair held for you</span></div>
    </div>
  </div>
  <div class="hero-visual reveal">
    <div class="hero-card">
      <img class="hero-photo" src="assets/images/hero.jpg" alt="ANASS &amp; SALON barber illustration">
      <div class="hero-card-body">
        <div class="hero-card-title">FADE &amp; CO</div>
        <div class="hero-card-sub">Sharp fades · Hot towels · Straight razor</div>
        <div class="hero-badges"><span>Skin Fade</span><span>Beard Sculpt</span><span>Hot Towel</span></div>
      </div>
    </div>
  </div>
</section>
<div class="pole" aria-hidden="true"></div>

<?php if ($flash): ?><div class="alert alert-<?= e($flash[0]) ?>"><?= e($flash[1]) ?></div><?php endif; ?>
<?php foreach ($errors as $err): ?><div class="alert alert-error">⚠️ <?= e($err) ?></div><?php endforeach; ?>

<section class="block" id="services">
  <div class="section-head reveal">
    <div class="eyebrow">Our menu</div><h2>Services &amp; prices</h2>
    <p>Every service includes a straight-razor edge-up and a hot towel finish.</p>
  </div>
  <div class="grid">
    <?php foreach ($services as $s): ?>
    <article class="card service-card reveal">
      <img class="card-photo" src="<?= e($service_img($s['name'])) ?>" alt="<?= e($s['name']) ?>" loading="lazy">
      <h3><?= e($s['name']) ?></h3>
      <p><?= e($s['description']) ?></p>
      <div class="card-foot">
        <span class="price"><?= (int)$s['price'] ?> <?= e($config['currency']) ?></span>
        <span class="duration">⏱ <?= e($s['duration']) ?></span>
      </div>
      <button class="btn btn-gold btn-sm book-service" data-id="<?= (int)$s['id'] ?>">Book this cut</button>
    </article>
    <?php endforeach; ?>
  </div>
</section>

<section class="block alt" id="barbers">
  <div class="section-head reveal">
    <div class="eyebrow">The team</div><h2>Three chairs, three specialists</h2>
  </div>
  <div class="grid grid-3">
    <?php foreach ($barbers as $i => $b): ?>
    <article class="card barber reveal">
      <div class="avatar"><?= ['💈','✂️','🪒'][$i % 3] ?></div>
      <h3><?= e($b['name']) ?></h3><p><?= e($b['specialty']) ?></p>
    </article>
    <?php endforeach; ?>
  </div>
</section>

<section class="block" id="gallery">
  <div class="section-head reveal">
    <div class="eyebrow">Gallery</div><h2>Fresh from the chair</h2>
  </div>
  <div class="grid grid-3">
    <?php foreach ($services as $s): ?>
    <figure class="gallery-item reveal"><img class="gallery-photo" src="<?= e($service_img($s['name'])) ?>" alt="<?= e($s['name']) ?>" loading="lazy">
      <figcaption><?= e($s['name']) ?> — <?= (int)$s['price'] ?> <?= e($config['currency']) ?></figcaption></figure>
    <?php endforeach; ?>
  </div>
  <div class="testimonials">
    <blockquote class="reveal">⭐⭐⭐⭐⭐ “Best skin fade in the neighborhood. Booking online took 30 seconds.”<cite>— Happy customer</cite></blockquote>
    <blockquote class="reveal">⭐⭐⭐⭐⭐ “Hot towel shave like the old days. My chair was ready on time.”<cite>— Regular client</cite></blockquote>
    <blockquote class="reveal">⭐⭐⭐⭐⭐ “Patient with my kid, clean cut, fair price.”<cite>— A dad</cite></blockquote>
  </div>
</section>

<section class="block alt" id="booking">
  <div class="section-head reveal">
    <div class="eyebrow">Online booking</div><h2>Reserve your chair</h2>
    <p>Each slot seats up to <?= (int)$config['slot_capacity'] ?> customers. Once a slot fills, it locks.</p>
  </div>
  <?php if ($ticket): ?>
  <div class="ticket" id="ticket">
    <div class="ticket-head">
      <div class="t-salon">🎟️ ANASS &amp; SALON</div>
      <div class="t-title">Ticket de réservation</div>
    </div>
    <div class="ticket-row"><span>🔖 Référence</span><b>#<?= (int)$ticket['id'] ?></b></div>
    <div class="ticket-row"><span>👤 Nom</span><b><?= e($ticket['customer_name']) ?></b></div>
    <div class="ticket-row"><span>✂️ Service</span><b><?= e($ticket['service']) ?></b></div>
    <?php if (!empty($ticket['barber'])): ?><div class="ticket-row"><span>💈 Barbier</span><b><?= e($ticket['barber']) ?></b></div><?php endif; ?>
    <div class="ticket-row"><span>📅 Date</span><b><?= e($ticket['booking_date']) ?></b></div>
    <div class="ticket-row"><span>🕘 Heure</span><b><?= e($ticket['booking_time']) ?></b></div>
    <div class="ticket-row"><span>💰 Prix</span><b><?= (int)$ticket['price'] ?> <?= e($config['currency']) ?></b></div>
    <div class="ticket-status">⏳ En attente de confirmation</div>
    <p class="ticket-note">Le salon va confirmer votre rendez-vous et vous envoyer le ticket de confirmation sur WhatsApp. Merci ! 💈</p>
    <?php if (!empty($ticket['token'])): ?>
    <div style="text-align:center;margin-top:16px"><a class="btn btn-gold btn-lg" href="ticket.php?id=<?= (int)$ticket['id'] ?>&amp;t=<?= e($ticket['token']) ?>">⬇️ Télécharger mon ticket</a></div>
    <?php endif; ?>
  </div>
  <?php endif; ?>
  <form class="form reveal" method="post" action="index.php#booking">
    <?= csrf_field() ?><input type="hidden" name="form" value="booking">
    <div class="form-grid">
      <label>Full name *<input name="name" required placeholder="First and last name"></label>
      <label>Phone *<input name="phone" type="tel" required placeholder="06 00 00 00 00"></label>
      <label>Email<input name="email" type="email" placeholder="example@gmail.com"></label>
      <label>Service *
        <select name="service_id" id="serviceSelect" required>
          <option value="">— Choose your cut —</option>
          <?php foreach ($services as $s): ?>
          <option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?> — <?= (int)$s['price'] ?> <?= e($config['currency']) ?> (<?= e($s['duration']) ?>)</option>
          <?php endforeach; ?>
        </select></label>
      <label>Barber (optional)
        <select name="barber_id"><option value="">— First available —</option>
          <?php foreach ($barbers as $b): ?>
          <option value="<?= (int)$b['id'] ?>"><?= e($b['name']) ?></option>
          <?php endforeach; ?>
        </select></label>
      <label>Date *<input name="date" id="bookingDate" type="date" required
             value="<?= $defaultDate ?>" min="<?= $today ?>" max="<?= $maxDate ?>"></label>
      <label>Time *
        <select name="time" id="timeSelect" required><option value="">— Choose a slot —</option>
          <?php foreach ($config['time_slots'] as $t): ?><option value="<?= e($t) ?>"><?= e($t) ?></option><?php endforeach; ?>
        </select></label>
    </div>
    <div class="availability-msg" id="availabilityMsg" role="status"></div>
    <button class="btn btn-gold btn-lg" type="submit" id="bookingSubmit">Confirm booking ✂️</button>
  </form>
</section>

<section class="block" id="contact">
  <div class="section-head reveal">
    <div class="eyebrow">Contact</div><h2>Get in touch</h2>
    <p>📞 <a href="tel:0689693383">06 89 69 33 83</a> ·
       💬 <a href="https://wa.me/212689693383">WhatsApp</a> ·
       ✉️ <a href="mailto:anassedagdague@gmail.com">anassedagdague@gmail.com</a></p>
    <p>🕘 Open every day 09:00 – 21:00</p>
  </div>
  <form class="form reveal" method="post" action="index.php#contact">
    <?= csrf_field() ?><input type="hidden" name="form" value="contact">
    <div class="form-grid">
      <label>Your name *<input name="c_name" required></label>
      <label>Email<input name="c_email" type="email"></label>
      <label>Phone<input name="c_phone" type="tel"></label>
    </div>
    <label class="full">Message *<textarea name="c_message" rows="4" required placeholder="Your question..."></textarea></label>
    <button class="btn btn-gold" type="submit">Send message</button>
  </form>
</section>

<footer>
  <div class="logo">ANASS<span class="amp">&amp;</span>SALON</div>
  <p>Thank you for visiting, and we wish you a great haircut. 💈</p>
  <p class="muted"><a href="admin.php">Admin</a></p>
</footer>
<script src="assets/js/app.js"></script>
<script>
// Slot availability: full / past slots are disabled for the chosen date.
(function () {
  var dateInput = document.getElementById('bookingDate');
  var timeSelect = document.getElementById('timeSelect');
  var msg = document.getElementById('availabilityMsg');
  var submit = document.getElementById('bookingSubmit');
  if (!dateInput || !timeSelect) return;

  function render(data) {
    var previous = timeSelect.value;
    var anyAvailable = false;
    Array.prototype.forEach.call(timeSelect.options, function (opt) {
      if (!opt.value) return;
      var s = data.slots[opt.value];
      if (!s) return;
      if (s.past) {
        opt.disabled = true;
        opt.textContent = opt.value + ' — Passée 🚫';
      } else if (s.full) {
        opt.disabled = true;
        opt.textContent = opt.value + ' — Complet 🚫';
      } else {
        opt.disabled = false;
        anyAvailable = true;
        opt.textContent = opt.value + ' — ' + s.remaining
          + (s.remaining === 1 ? ' place' : ' places');
      }
    });
    // Keep the chosen slot if it is still available, else reset.
    var prevOpt = timeSelect.querySelector('option[value="' + previous + '"]');
    timeSelect.value = (prevOpt && !prevOpt.disabled) ? previous : '';
    var availableCount = (typeof data.available_slots === 'number')
      ? data.available_slots
      : Object.keys(data.slots).filter(function (t) {
          return !data.slots[t].full && !data.slots[t].past;
        }).length;
    if (data.day_over) {
      // All slots are in the past (evening) — the day is over, NOT full.
      msg.className = 'availability-msg show over';
      msg.textContent = '🌙 Les créneaux d\'aujourd\'hui sont passés — choisissez demain.';
      submit.disabled = true;
    } else if (data.day_full || !anyAvailable) {
      msg.className = 'availability-msg show full';
      msg.textContent = '🚫 Ce jour est complet — choisissez un autre jour.';
      submit.disabled = true;
    } else {
      msg.className = 'availability-msg show ok';
      msg.textContent = '✅ Il reste des places : ' + availableCount
        + (availableCount === 1 ? ' créneau disponible' : ' créneaux disponibles')
        + ' ce jour-là.';
      submit.disabled = false;
    }
  }

  function refresh() {
    if (!dateInput.value) return;
    fetch('index.php?availability=' + encodeURIComponent(dateInput.value),
          { headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(render)
      .catch(function () { /* server-side check still protects the booking */ });
  }
  dateInput.addEventListener('change', refresh);
  refresh();
})();
</script>
</body>
</html>
