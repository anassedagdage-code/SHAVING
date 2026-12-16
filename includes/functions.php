<?php
// Helpers: escaping, CSRF, flash messages
if (session_status() === PHP_SESSION_NONE) session_start();

function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}
function csrf_check(): bool {
    return isset($_POST['csrf'], $_SESSION['csrf'])
        && hash_equals($_SESSION['csrf'], (string)$_POST['csrf']);
}
function flash(string $type, string $msg): void { $_SESSION['flash'] = [$type, $msg]; }
function get_flash(): ?array {
    $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f;
}

// ---- Slot availability (chairs per date+time) ----
// Returns [ 'HH:MM' => ['booked'=>n,'remaining'=>n,'full'=>bool,'past'=>bool], ... ]
// Cancelled bookings do not take a chair. Past slots (today, time already gone
// in Africa/Casablanca) are marked so the form can disable them.
function slot_availability(PDO $pdo, string $date, array $slots, int $capacity): array {
    $st = $pdo->prepare("SELECT booking_time, COUNT(*) AS n FROM bookings
        WHERE booking_date=? AND status!='cancelled' GROUP BY booking_time");
    $st->execute([$date]);
    $booked = [];
    foreach ($st->fetchAll() as $r) $booked[$r['booking_time']] = (int)$r['n'];
    $tz = new DateTimeZone('Africa/Casablanca');
    $now = new DateTimeImmutable('now', $tz);
    $out = [];
    foreach ($slots as $t) {
        $n = $booked[$t] ?? 0;
        $slotDt = DateTimeImmutable::createFromFormat('Y-m-d H:i', "$date $t", $tz);
        $out[$t] = [
            'booked'    => $n,
            'remaining' => max(0, $capacity - $n),
            'full'      => $n >= $capacity,
            'past'      => $slotDt !== false && $slotDt <= $now,
        ];
    }
    return $out;
}

// Summarize slot availability into distinct day states so "full" is not
// confused with "today's slots are simply over" (evening).
// - day_full: at least one non-past slot exists AND every non-past slot is full
// - day_over: no non-past slot remains (all slots are in the past)
// - available_slots: number of slots still bookable (not full, not past)
function availability_summary(array $slots): array {
    $nonPast = 0; $available = 0;
    foreach ($slots as $s) {
        if ($s['past']) continue;
        $nonPast++;
        if (!$s['full']) $available++;
    }
    return [
        'day_full'        => $nonPast > 0 && $available === 0,
        'day_over'        => $nonPast === 0,
        'available_slots' => $available,
    ];
}

// Default date shown in the booking form: today, unless the last slot of
// today has already passed (Africa/Casablanca), then tomorrow — so evening
// visitors see tomorrow's availability instead of a "full/past" today.
function default_booking_date(array $timeSlots, ?DateTimeImmutable $now = null): string {
    $tz = new DateTimeZone('Africa/Casablanca');
    $now = $now ?? new DateTimeImmutable('now', $tz);
    $now = $now->setTimezone($tz);
    $last = end($timeSlots);
    if ($last !== false) {
        $lastDt = DateTimeImmutable::createFromFormat('Y-m-d H:i', $now->format('Y-m-d') . ' ' . $last, $tz);
        if ($lastDt !== false && $now > $lastDt) {
            return $now->modify('+1 day')->format('Y-m-d');
        }
    }
    return $now->format('Y-m-d');
}

// ---- Booking ticket / WhatsApp helpers ----
// Normalize a Moroccan phone number to WhatsApp international format (digits only).
function wa_phone(string $phone): string {
    $digits = preg_replace('/\D+/', '', $phone);
    if (str_starts_with($digits, '00212')) $digits = substr($digits, 2);
    if (str_starts_with($digits, '212')) return $digits;
    if (preg_match('/^0[67]\d{8}$/', $digits)) return '212' . substr($digits, 1);
    if (str_starts_with($digits, '0')) return '212' . substr($digits, 1);
    return $digits;
}

// Ticket message sent to the client on WhatsApp after admin confirmation.
// $b keys: id, customer_name, service, barber (optional), booking_date, booking_time, price
function ticket_message(array $b, string $currency = 'MAD'): string {
    $lines = [
        '🎟️ ANASS & SALON — Ticket de confirmation',
        'Bonjour ' . $b['customer_name'] . ', votre rendez-vous est confirmé ✅',
        '✂️ Service: ' . $b['service'],
    ];
    if (!empty($b['barber'])) $lines[] = '💈 Barbier : ' . $b['barber'];
    $lines[] = '📅 Date: ' . $b['booking_date'] . ' à ' . $b['booking_time'];
    $lines[] = '💰 Prix: ' . (int)$b['price'] . ' ' . $currency;
    $lines[] = '🔖 Référence: #' . (int)$b['id'];
    if (!empty($b['token'])) $lines[] = '🎟️ Téléchargez votre ticket: ' . ticket_url($b);
    $lines[] = 'Merci et à bientôt !';
    return implode("\n", $lines);
}

function wa_ticket_url(array $b, string $currency = 'MAD'): string {
    return 'https://wa.me/' . wa_phone((string)$b['phone'])
        . '?text=' . rawurlencode(ticket_message($b, $currency));
}

// Absolute URL of the downloadable ticket page (secure token link).
function ticket_url(array $b): string {
    global $config;
    $base = rtrim($config['site_url'] ?? 'https://anass-salon.infinityfreeapp.com', '/');
    return $base . '/ticket.php?id=' . (int)$b['id'] . '&t=' . rawurlencode((string)($b['token'] ?? ''));
}
// Generate + store a ticket token for a booking that doesn't have one yet (lazy backfill).
function ensure_booking_token(PDO $pdo, array $b): string {
    if (!empty($b['token'])) return (string)$b['token'];
    $token = bin2hex(random_bytes(16));
    $pdo->prepare("UPDATE bookings SET token=? WHERE id=?")->execute([$token, (int)$b['id']]);
    return $token;
}

// Refusal message sent to the client on WhatsApp when admin cancels/refuses.
function refusal_message(array $b): string {
    return implode("\n", [
        '🚫 ANASS & SALON',
        'Bonjour ' . $b['customer_name'] . ', désolé, votre rendez-vous du '
            . $b['booking_date'] . ' à ' . $b['booking_time']
            . ' (' . $b['service'] . ") n'a pas pu être confirmé.",
        '🔖 Référence: #' . (int)$b['id'],
        'Merci de choisir un autre horaire sur notre site. À bientôt !',
    ]);
}

function wa_refusal_url(array $b): string {
    return 'https://wa.me/' . wa_phone((string)$b['phone'])
        . '?text=' . rawurlencode(refusal_message($b));
}
