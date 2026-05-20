<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use App\Config;
use App\Hasher;
use App\User;

session_name(Config::sessionName());
session_start();

$errors = [];
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = (string) ($_POST['username'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $algo = (string) ($_POST['algo'] ?? Hasher::ALGO_ARGON2ID);

    $options = [];
    if ($algo === Hasher::ALGO_BCRYPT) {
        $options['cost'] = (int) ($_POST['bcrypt_cost'] ?? Config::DEFAULT_BCRYPT_COST);
    } elseif ($algo === Hasher::ALGO_ARGON2ID) {
        $options['memory_cost'] = (int) ($_POST['argon_memory'] ?? Config::DEFAULT_ARGON2ID_MEMORY_COST);
        $options['time_cost'] = (int) ($_POST['argon_time'] ?? Config::DEFAULT_ARGON2ID_TIME_COST);
        $options['threads'] = (int) ($_POST['argon_threads'] ?? Config::DEFAULT_ARGON2ID_THREADS);
    }

    try {
        $id = User::register($username, $password, $algo, $options);
        $success = "User '{$username}' berhasil terdaftar dengan ID {$id} (algoritma {$algo}).";
    } catch (Throwable $e) {
        $errors[] = $e->getMessage();
    }
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Register – Prototype bcrypt vs Argon2id</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header><h1>Register</h1><p><a href="index.php">← Kembali</a></p></header>
<main>
    <?php foreach ($errors as $err): ?>
        <p class="error"><?= htmlspecialchars($err) ?></p>
    <?php endforeach; ?>
    <?php if ($success !== null): ?>
        <p class="success"><?= htmlspecialchars($success) ?></p>
    <?php endif; ?>

    <form method="post" class="card">
        <label>Username
            <input type="text" name="username" maxlength="64" required>
        </label>
        <label>Password (min 8 karakter)
            <input type="password" name="password" required minlength="8">
        </label>

        <fieldset>
            <legend>Algoritma</legend>
            <label><input type="radio" name="algo" value="argon2id" checked> Argon2id</label>
            <label><input type="radio" name="algo" value="bcrypt"> bcrypt</label>
        </fieldset>

        <fieldset>
            <legend>Parameter bcrypt</legend>
            <label>cost (4–31, OWASP min 10)
                <input type="number" name="bcrypt_cost" value="12" min="4" max="31">
            </label>
        </fieldset>

        <fieldset>
            <legend>Parameter Argon2id</legend>
            <label>memory_cost (KiB)
                <input type="number" name="argon_memory" value="47104" min="8">
            </label>
            <label>time_cost (iterasi)
                <input type="number" name="argon_time" value="1" min="1">
            </label>
            <label>threads (parallelism)
                <input type="number" name="argon_threads" value="1" min="1">
            </label>
        </fieldset>

        <button type="submit" class="btn primary">Register</button>
    </form>
</main>
</body>
</html>
