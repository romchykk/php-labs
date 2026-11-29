<?php
/**
 * logout.php — вихід лише POST-формою з CSRF-токеном
 * (інакше сторонній сайт міг би «розлогінити» користувача картинкою <img src=".../logout.php">)
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

require_post();
csrf_verify();

$_SESSION = [];
regenerate_session();
flash('Ви вийшли із системи.');
redirect('index.php');
