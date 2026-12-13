<?php
require_once __DIR__ . '/includes/connect.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !require_csrf_post()) {
    safe_redirect('index.php');
}

logout_user_session();
safe_redirect('index.php');
