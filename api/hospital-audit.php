<?php
// POST only. Reuse the website's existing IP limit, optional outbox and mail delivery.
define('TOTEM_LOCAL_AUDIT', true);
require_once __DIR__ . '/hospital-audit-lib.php';
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && empty($_POST['website'])) {
    try {
        $_POST = totem_audit_normalize($_POST);
    } catch (InvalidArgumentException $error) {
        totem_audit_reply(422, $error->getMessage());
    }
}
require __DIR__ . '/contact.php';
