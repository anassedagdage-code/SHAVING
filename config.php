<?php
// ============================================================
//  SHAVING PRO — Configuration
//  Change the admin password hash before going live!
//  Generate a new one:  php -r "echo password_hash('YourPassword', PASSWORD_DEFAULT);"
// ============================================================
return [
    'site_name'   => 'ANASS & SALON',
    'currency'    => 'MAD',
    // SQLite database file (auto-created). For MySQL see database/schema.sql
    'db_path'     => __DIR__ . '/data/shaving.sqlite',
    // Default admin password: Admin123!  (CHANGE IT)
    'admin_user'  => 'anass-salon',
    'admin_hash'  => '$2y$10$1uIPyJQdOEGHnLR8hpMpBulZCZ1S49W3/IVyxQLqwdWjtTcfS53v.',
    'slot_capacity' => 3, // chairs per time slot (from the original site)
    'time_slots'  => ['09:00','10:00','11:00','12:00','14:00','15:00','16:00','17:00','18:00','19:00','20:00'],
];
