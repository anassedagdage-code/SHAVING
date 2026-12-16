# 💈 SHAVING PRO — ANASS & SALON

Professional barbershop website with **online booking** and a **real database**.

🌐 **Live demo (GitHub Pages):** https://anassedagdage-code.github.io/SHAVING/

> The Pages version (`index.html`) is the static edition: booking is confirmed
> in the browser and sent to the salon via WhatsApp. The full **PHP + database**
> edition (`index.php` + `admin.php`) saves bookings/messages server-side and
> needs PHP hosting (see *Run locally* below).
Improved version of the original SHAVING site: same identity, same menu and prices,
now fully functional (PHP + PDO + SQLite, MySQL schema included).

![PHP](https://img.shields.io/badge/PHP-8-777BB4?style=for-the-badge&logo=php&logoColor=white)
![SQLite](https://img.shields.io/badge/SQLite-003B57?style=for-the-badge&logo=sqlite&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-4479A1?style=for-the-badge&logo=mysql&logoColor=white)
![JavaScript](https://img.shields.io/badge/JavaScript-F7DF1E?style=for-the-badge&logo=javascript&logoColor=black)

## ✨ Features

- 🎨 Modern responsive design: hero, animated barber-pole divider, scroll-reveal animations
- ✂️ Services & prices loaded **from the database** (Skin Fade, Classic Taper, Buzz Cut,
  Beard Sculpt, Hot Towel Shave, Kids Cut)
- 💈 Barbers / chairs section, gallery, testimonials
- 📅 **Online booking**: name, phone, email, service, barber, date, time slot —
  saved to the database with validation and a **3-chairs-per-slot capacity rule**
  (a full slot is rejected automatically)
- ✉️ Contact form — messages saved to the database
- 🔐 **Admin dashboard** (`admin.php`): stats, list bookings, confirm / cancel / delete,
  read & delete messages
- 🛡️ Security: PDO prepared statements (no SQL injection), XSS escaping,
  CSRF tokens, hashed admin password (`password_hash`)

## ▶️ Run locally

Requirements: PHP 8+ with the `pdo_sqlite` extension.

```bash
cd shaving-pro
php -S localhost:8000
```

Then open <http://localhost:8000> — the SQLite database
(`data/shaving.sqlite`) is **created and seeded automatically** on first visit.

## 🔐 Admin access

- URL: <http://localhost:8000/admin.php>
- Username: `admin`
- Default password: `Admin123!` — **change it before going live!**

Generate a new hash and paste it into `config.php` (`admin_hash`):

```bash
php -r "echo password_hash('YourNewPassword', PASSWORD_DEFAULT);"
```

## 🗄️ Database

- **SQLite (default, zero setup):** tables `services`, `barbers`, `bookings`, `messages`
  are auto-created and seeded by `includes/db.php`.
- **MySQL (optional):** import `database/schema.sql`, then switch the PDO DSN in
  `includes/db.php` to your MySQL connection.

## 📁 Project structure

```
shaving-pro/
├── index.html           # Static edition for GitHub Pages (WhatsApp booking)
├── index.php            # PHP edition: site + booking/contact handling
├── admin.php            # Admin dashboard (login protected)
├── config.php           # Settings + admin password hash
├── includes/
│   ├── db.php           # PDO connection, schema + seed data
│   └── functions.php    # Escaping, CSRF, flash messages
├── assets/css/style.css # Theme
├── assets/images/       # Original hero illustration + service head portraits
├── assets/js/app.js     # Reveal animations, service pre-select
├── database/schema.sql  # MySQL version of the schema
└── data/                # SQLite file (auto-created, web-protected)
```

## 🛠️ Tech stack

HTML5 · CSS3 · JavaScript · PHP 8 · PDO · SQLite / MySQL

## 📸 Photo credits

Hero: original barber illustration from the SHAVING repository (kept unchanged).
Service images: AI-generated head-only portraits showing each haircut result
(no barber in frame), created for this project.

---
*ANASS & SALON — book your chair: 06 89 69 33 83 (WhatsApp).*
