<?php
// auth.php — sessions, login guards and CSRF protection.
// Include AFTER db.php. Every protected page starts with require_citizen()
// or require_admin().
session_start();

// --- CSRF token (one per session, checked on every POST form) ---
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}
function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}
function csrf_check() {
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        die('Invalid form submission. Please go back and try again.');
    }
}

// --- who is logged in ---
function citizen_id() { return $_SESSION['user_id'] ?? null; }
function citizen_name() { return $_SESSION['user_name'] ?? null; }
function admin_id() { return $_SESSION['admin_id'] ?? null; }
function admin_name() { return $_SESSION['admin_name'] ?? null; }
function admin_role() { return $_SESSION['admin_role'] ?? null; }
function admin_category_id() { return $_SESSION['admin_category_id'] ?? null; }

// --- guards: send strangers back to the right login page ---
function require_citizen() {
    if (!citizen_id()) { header('Location: ../login.php'); exit; }
}
function require_admin() {
    if (!admin_id()) { header('Location: login.php'); exit; }
}
