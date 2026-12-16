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
    if (!empty($b['barber'])) $lines[] = '💈 Barber: ' . $b['barber'];
    $lines[] = '📅 Date: ' . $b['booking_date'] . ' à ' . $b['booking_time'];
    $lines[] = '💰 Prix: ' . (int)$b['price'] . ' ' . $currency;
    $lines[] = '🔖 Référence: #' . (int)$b['id'];
    $lines[] = 'Merci et à bientôt !';
    return implode("\n", $lines);
}

function wa_ticket_url(array $b, string $currency = 'MAD'): string {
    return 'https://wa.me/' . wa_phone((string)$b['phone'])
        . '?text=' . rawurlencode(ticket_message($b, $currency));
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
