<?php
// Database connection (PDO + SQLite, prepared statements everywhere)
$config = require __DIR__ . '/../config.php';

function db(): PDO {
    static $pdo = null;
    global $config;
    if ($pdo === null) {
        $dir = dirname($config['db_path']);
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        $pdo = new PDO('sqlite:' . $config['db_path']);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        init_schema($pdo);
    }
    return $pdo;
}

function init_schema(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS services (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL, description TEXT, price INTEGER NOT NULL,
        duration TEXT, icon TEXT, active INTEGER DEFAULT 1)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS barbers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL, specialty TEXT, active INTEGER DEFAULT 1)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS bookings (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        customer_name TEXT NOT NULL, phone TEXT NOT NULL, email TEXT,
        service_id INTEGER NOT NULL REFERENCES services(id),
        barber_id INTEGER REFERENCES barbers(id),
        booking_date TEXT NOT NULL, booking_time TEXT NOT NULL,
        status TEXT DEFAULT 'pending', token TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
    // Migration: ticket token column for existing databases
    $cols = array_column($pdo->query("PRAGMA table_info(bookings)")->fetchAll(), 'name');
    if (!in_array('token', $cols, true)) $pdo->exec("ALTER TABLE bookings ADD COLUMN token TEXT");
    $pdo->exec("CREATE TABLE IF NOT EXISTS messages (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL, email TEXT, phone TEXT, message TEXT NOT NULL,
        created_at TEXT DEFAULT CURRENT_TIMESTAMP)");

    // Seed services (same menu & prices as the original site)
    if ((int)$pdo->query("SELECT COUNT(*) FROM services")->fetchColumn() === 0) {
        $seed = [
            ['Skin Fade','Bald-to-blend fade, sharp neckline, styled finish.',90,'40 min','✂️'],
            ['Classic Taper','Timeless taper with scissor work on top.',90,'35 min','💈'],
            ['Buzz Cut','Even, all-over clipper cut. Quick and clean.',70,'20 min','⚡'],
            ['Beard Sculpt','Line-up, taper and shape with a straight razor edge.',60,'25 min','🧔'],
            ['Hot Towel Shave','Traditional lather shave with a warm towel finish.',120,'1 h','🪒'],
            ['Kids Cut','Patient, gentle cut for young gentlemen.',50,'25 min','⭐'],
        ];
        $st = $pdo->prepare("INSERT INTO services (name,description,price,duration,icon) VALUES (?,?,?,?,?)");
        foreach ($seed as $s) $st->execute($s);
    }
    if ((int)$pdo->query("SELECT COUNT(*) FROM barbers")->fetchColumn() === 0) {
        $st = $pdo->prepare("INSERT INTO barbers (name,specialty) VALUES (?,?)");
        foreach ([['Chair 1 — Master Barber','Fades & razor work'],
                  ['Chair 2 — Senior Barber','Classic cuts & beard'],
                  ['Chair 3 — Barber','Kids & buzz cuts']] as $b) $st->execute($b);
    }
}
