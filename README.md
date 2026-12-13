# Global University Management System

A web-based university management system built with PHP and MySQL, with separate admin and student portals.

## Features
- Admin panel with secure login and two-factor authentication (2FA)
- Student portal (profile, results, tuition fee, notices)
- Exam management and PDF transcript generation
- Department pages, faculty, courses and events management
- Event booking for upcoming events
- Multi-language support
- Email support using PHPMailer

## Tech Stack
- PHP
- MySQL
- Bootstrap, HTML, CSS, JavaScript
- XAMPP (local server)
- PHPMailer

## Setup
1. Install [XAMPP](https://www.apachefriends.org/) and start Apache and MySQL.
2. Clone or download this repo into `C:\xampp\htdocs\nexora`.
3. Open phpMyAdmin, create a database, and import `university_management_system.sql`.
4. Create your own `config.php` files (database host, username, password). These files are not included in the repo for security:
   - `config.php`
   - `admin/config.php`
   - `includes/mail-config.php`
   - `includes/exam/config.php`
5. Open `http://localhost/nexora` in your browser.

## Author
Tonmoy Singha
