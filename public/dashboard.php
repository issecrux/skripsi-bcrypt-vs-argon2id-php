<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use App\Config;
use App\Hasher;
use App\User;

session_name(Config::sessionName());
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$record = User::findByUsername($_SESSION['username']);
$info = $record !== null ? Hasher::info($record['password_hash']) : [];
$lastLatency = $_SESSION['last_login_latency_ms'] ?? null;
$lastAlgo = $_SESSION['last_login_algo'] ?? null;
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Dashboard – Prototype bcrypt vs Argon2id</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header>
    <h1>Dashboard</h1>
    <p>Selamat datang, <strong><?= htmlspecialchars($_SESSION['username']) ?></strong>.</p>
    <p><a href="logout.php">Logout</a> · <a href="index.php">Home</a></p>
</header>
<main>
    <section class="card">
        <h2>Info Hash Akun</h2>
        <table>
            <?php foreach ($info as $k => $v): ?>
                <tr><th><?= htmlspecialchars((string) $k) ?></th><td><?= htmlspecialchars((string) $v) ?></td></tr>
            <?php endforeach; ?>
            <?php if ($record !== null): ?>
                <tr><th>created_at</th><td><?= htmlspecialchars($record['created_at']) ?></td></tr>
                <tr><th>hash_length_bytes</th><td><?= strlen($record['password_hash']) ?></td></tr>
            <?php endif; ?>
        </table>
    </section>

    <?php if ($lastLatency !== null): ?>
    <section class="card">
        <h2>Pengukuran Login Terakhir</h2>
        <p>Latensi <code>password_verify()</code>: <strong><?= number_format($lastLatency, 2) ?> ms</strong>
            (algoritma: <?= htmlspecialchars((string) $lastAlgo) ?>)</p>
        <p class="meta">Untuk replikasi yang reliable, gunakan CLI benchmark
            (<code>php benchmark/run_benchmark.php</code>) yang menjalankan setiap konfigurasi N=30 kali.</p>
    </section>
    <?php endif; ?>
</main>
</body>
</html>
