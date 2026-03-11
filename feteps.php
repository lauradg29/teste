<?php
session_start();
// Simple Beach Cleanup / Recycling Points System
// Single-file PHP app using SQLite (data.db). 

$dbFile = __DIR__ . '/data.db';
$init = !file_exists($dbFile);
$pdo = new PDO('sqlite:' . $dbFile);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

if ($init) {
    $pdo->exec("CREATE TABLE users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        email TEXT NOT NULL UNIQUE,
        password_hash TEXT NOT NULL,
        points INTEGER DEFAULT 0,
        created_at TEXT DEFAULT CURRENT_TIMESTAMP
    )");

    $pdo->exec("CREATE TABLE collections (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        kilos REAL NOT NULL,
        points_awarded INTEGER NOT NULL,
        collected_at TEXT DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY(user_id) REFERENCES users(id)
    )");
}

function redirect($url) {
    header("Location: $url");
    exit;
}

$action = $_GET['action'] ?? '';

function current_user($pdo) {
    if (!empty($_SESSION['user_id'])) {
        $stmt = $pdo->prepare('SELECT id, name, email, points FROM users WHERE id = ?');
        $stmt->execute([$_SESSION['user_id']]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    return null;
}

$user = current_user($pdo);
$errors = [];
$messages = [];

// --- Registro ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($action === 'register')) {
    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $password2 = $_POST['password2'] ?? '';

    if ($name === '' || $email === '' || $password === '') {
        $errors[] = 'Preencha todos os campos.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Email inválido.';
    } elseif ($password !== $password2) {
        $errors[] = 'As senhas não conferem.';
    } else {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        try {
            $stmt = $pdo->prepare('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)');
            $stmt->execute([$name, $email, $hash]);
            $messages[] = 'Cadastro realizado com sucesso. Faça login.';
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'UNIQUE') !== false) {
                $errors[] = 'Email já está em uso.';
            } else {
                $errors[] = 'Erro no banco de dados.';
            }
        }
    }
}

// --- Login ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($action === 'login')) {
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $errors[] = 'Preencha email e senha.';
    } else {
        $stmt = $pdo->prepare('SELECT id, password_hash FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row && password_verify($password, $row['password_hash'])) {
            $_SESSION['user_id'] = $row['id'];
            redirect('index.php');
        } else {
            $errors[] = 'Credenciais inválidas.';
        }
    }
}

// --- Logout ---
if ($action === 'logout') {
    session_destroy();
    redirect('index.php');
}

// --- Registrar coleta ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($action === 'collect')) {
    if (!$user) {
        $errors[] = 'Você precisa estar logado para registrar coleta.';
    } else {
        $kilos = floatval($_POST['kilos'] ?? 0);
        if ($kilos <= 0) {
            $errors[] = 'Informe um valor de quilos maior que zero.';
        } else {
            $points = (int) round($kilos * 10);
            $stmt = $pdo->prepare('INSERT INTO collections (user_id, kilos, points_awarded) VALUES (?, ?, ?)');
            $stmt->execute([$user['id'], $kilos, $points]);

            $stmt = $pdo->prepare('UPDATE users SET points = points + ? WHERE id = ?');
            $stmt->execute([$points, $user['id']]);

            $messages[] = "Coleta registrada! Você ganhou $points pontos.";
            $user = current_user($pdo);
        }
    }
}

// --- Ranking ---
$leaderboardStmt = $pdo->query('SELECT id, name, points FROM users ORDER BY points DESC, created_at ASC LIMIT 20');
$leaderboard = $leaderboardStmt->fetchAll(PDO::FETCH_ASSOC);

// --- Histórico do usuário ---
$recentCollections = [];
if ($user) {
    $stmt = $pdo->prepare('SELECT kilos, points_awarded, collected_at FROM collections WHERE user_id = ? ORDER BY collected_at DESC LIMIT 10');
    $stmt->execute([$user['id']]);
    $recentCollections = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$rewards = [
    ['name' => 'Camiseta do Canal', 'points' => 1000],
    ['name' => 'Kit de Reciclagem (sacos + luvas)', 'points' => 500],
    ['name' => 'Caneca ecológica', 'points' => 250],
    ['name' => 'Adesivo digital', 'points' => 50],
];
?>

<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Canal de Coleta — Limpeza da Praia</title>
    <style>
        :root{font-family: Inter, system-ui, -apple-system, 'Segoe UI', Roboto, Arial;}
        body{margin:0;padding:0;background:#f3f7f2;color:#122;display:flex;justify-content:center;min-height:100vh;padding:32px}
        .container{width:100%;max-width:980px;background:white;border-radius:12px;box-shadow:0 6px 30px rgba(255, 94, 0, 1);padding:20px}
        header{display:flex;justify-content:space-between;align-items:center}
        h1{margin:0;font-size:20px}
        .grid{display:grid;grid-template-columns:1fr 320px;gap:18px;margin-top:18px}
        .card{padding:14px;border-radius:10px;background:#fbfffc;border:1px solid rgba(179, 12, 12, 0.96)}
        form input, form button{width:100%;padding:10px;border-radius:6px;border:1px solid #ccd;margin-top:8px}
        form button{cursor:pointer;background:#0b8457;color:white;border:none}
        .muted{color:#556; font-size:13px}
        .leaderboard li{margin-bottom:8px}
        .small{font-size:13px}
        .msgs{margin-top:12px}
        .error{color:#9b1c1c}
        .success{color:#0b7a3f}
        footer{margin-top:18px;text-align:center;font-size:13px;color:#667}
        nav a{margin-left:8px}
    </style>
</head>
<body>
    <div class="container">
        <header>
            <h1>Canal de Coleta — Limpeza das Praias</h1>
            <div>
                <?php if ($user): ?>
                    Olá, <strong><?=htmlspecialchars($user['name'])?></strong> — <?= (int)$user['points'] ?> pts
                    <a href="?action=logout">(Sair)</a>
                <?php else: ?>
                    <a href="#login">Entrar</a>
                    <a href="#register">Cadastrar</a>
                <?php endif; ?>
            </div>
        </header>

        <div class="grid">
            <div>
                <?php if (!empty($errors)): ?>
                    <div class="card msgs error">
                        <?php foreach ($errors as $e) echo '<div>'.htmlspecialchars($e).'</div>'; ?>
                    </div>
                <?php endif; ?>
                <?php if (!empty($messages)): ?>
                    <div class="card msgs success">
                        <?php foreach ($messages as $m) echo '<div>'.htmlspecialchars($m).'</div>'; ?>
                    </div>
                <?php endif; ?>

                <?php if (!$user): ?>
                <div class="card" id="login">
                    <h3>Entrar</h3>
                    <form method="post" action="?action=login">
                        <input type="email" name="email" placeholder="Email" required>
                        <input type="password" name="password" placeholder="Senha" required>
                        <button type="submit">Entrar</button>
                    </form>
                </div>

                <div class="card" id="register" style="margin-top:12px">
                    <h3>Cadastre-se</h3>
                    <form method="post" action="?action=register">
                        <input type="text" name="name" placeholder="Nome" required>
                        <input type="email" name="email" placeholder="Email" required>
                        <input type="password" name="password" placeholder="Senha" required>
                        <input type="password" name="password2" placeholder="Repita a senha" required>
                        <button type="submit">Cadastrar</button>
                    </form>
                </div>
                <?php else: ?>

                <div class="card">
                    <h3>Registrar coleta</h3>
                    <p class="muted">1 kg de lixo = 10 pontos.</p>
                    <form method="post" action="?action=collect">
                        <input type="number" name="kilos" step="0.1" min="0.1" placeholder="Quilos (kg)" required>
                        <button type="submit">Registrar coleta</button>
                    </form>

                    <hr>
                    <h4>Suas últimas coletas</h4>
                    <?php if (count($recentCollections) === 0): ?>
                        <div class="muted">Nenhuma coleta registrada.</div>
                    <?php else: ?>
                        <ul>
                            <?php foreach ($recentCollections as $c): ?>
                                <li class="small"><?=htmlspecialchars($c['collected_at'])?> — <?= (float)$c['kilos'] ?> kg — <?= (int)$c['points_awarded'] ?> pts</li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>

            <aside>
                <div class="card">
                    <h3>Ranking</h3>
                    <ol class="leaderboard">
                        <?php foreach ($leaderboard as $row): ?>
                            <li><?=htmlspecialchars($row['name'])?> — <strong><?= (int)$row['points'] ?> pts</strong></li>
                        <?php endforeach; ?>
                    </ol>
                </div>

                <div class="card" style="margin-top:12px">
                    <h3>Recompensas</h3>
                    <ul>
                        <?php foreach ($rewards as $r): ?>
                            <li><?=htmlspecialchars($r['name'])?> — <span class="muted"><?= (int)$r['points'] ?> pts</span></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </aside>
        </div>

        <footer>
            Projeto educativo — Limpeza das Praias 🌊 | Desenvolvido em PHP + SQLite.
        </footer>
    </div>
</body>
</html>