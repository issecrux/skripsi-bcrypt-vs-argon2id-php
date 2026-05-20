<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use App\Bench;
use App\Config;
use App\Hasher;
use App\User;

session_name(Config::sessionName());
session_start();

$errors = [];
$lastLatencyMs = null;
$lastAlgo = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = (string) ($_POST['username'] ?? '');
    $password = (string) ($_POST['password'] ?? '');

    $user = User::findByUsername($username);

    if ($user === null) {
        // Tetap jalankan verify dummy supaya timing tidak membocorkan user enumeration.
        $measure = Bench::measure(static fn () => Hasher::verify(
            $password,
            '$argon2id$v=19$m=47104,t=1,p=1$ZGVjb3lzYWx0ZGVjb3lzYWx0$ZGVjb3loYXNoZGVjb3loYXNoZGVjb3loYXNoZGVjb3loYXNoMDA'
        ));
        $lastLatencyMs = $measure['duration_ms'];
        $lastAlgo = 'argon2id (decoy)';
        $errors[] = 'Username atau password salah.';
    } else {
        $hash = $user['password_hash'];
        $algo = Hasher::detectAlgo($hash);
        $measure = Bench::measure(static fn () => Hasher::verify($password, $hash));
        $lastLatencyMs = $measure['duration_ms'];
        $lastAlgo = $algo;

        if ($measure['result'] === true) {
            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['last_login_latency_ms'] = $lastLatencyMs;
            $_SESSION['last_login_algo'] = $algo;
            header('Location: dashboard.php');
            exit;
        }

        $errors[] = 'Username atau password salah.';
    }
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Login – Prototype bcrypt vs Argon2id</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header><h1>Login</h1><p><a href="index.php">← Kembali</a></p></header>
<main>
    <?php foreach ($errors as $err): ?>
        <p class="error"><?= htmlspecialchars($err) ?></p>
    <?php endforeach; ?>
    <?php if ($lastLatencyMs !== null): ?>
        <p class="meta">Latensi verifikasi terakhir: <strong><?= number_format($lastLatencyMs, 2) ?> ms</strong>
            (algoritma: <?= htmlspecialchars((string) $lastAlgo) ?>)</p>
    <?php endif; ?>

    <form method="post" class="card">
        <label>Username <input type="text" name="username" required></label>
        <label>Password <input type="password" name="password" required></label>
        <button type="submit" class="btn primary">Login</button>
    </form>
</main>
</body>
</html>
