<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use App\Config;

session_name(Config::sessionName());
session_start();

$loggedIn = isset($_SESSION['user_id']);
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Prototype bcrypt vs Argon2id</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header>
    <h1>Prototype skripsi: bcrypt vs Argon2id</h1>
    <p>Aplikasi web PHP untuk mengukur ketahanan cracking, latensi login, dan konsumsi memori.</p>
</header>

<main>
    <nav class="actions">
        <?php if ($loggedIn): ?>
            <a class="btn primary" href="dashboard.php">Dashboard</a>
            <a class="btn" href="logout.php">Logout</a>
        <?php else: ?>
            <a class="btn primary" href="register.php">Register</a>
            <a class="btn" href="login.php">Login</a>
        <?php endif; ?>
    </nav>

    <section>
        <h2>Tentang</h2>
        <p>
            Prototype ini mengiringi skripsi <em>Analisis Komparatif bcrypt vs Argon2id pada Aplikasi
            Web Berbasis PHP</em>. Form Register memungkinkan pemilihan algoritma dan parameter,
            form Login mengukur latensi verifikasi, dan tersedia CLI benchmark di
            <code>benchmark/run_benchmark.php</code> untuk eksperimen grid penuh.
        </p>
        <p>
            Lihat <a href="https://github.com/issecrux/skripsi-bcrypt-vs-argon2id-php#readme">README</a>
            untuk panduan setup dan reproduksi eksperimen.
        </p>
    </section>
</main>

<footer>
    <small>Prototype akademis. Tidak untuk produksi.</small>
</footer>
</body>
</html>
