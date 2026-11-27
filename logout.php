<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

use GlucoGen\Services\Auth;

if (is_post()) {
    verify_csrf();
    Auth::logout();
    session_start();
    flash('success', 'Vous êtes déconnecté.');
}
redirect('login.php');
