<?php
/**
 * login.php
 * Authentication & Guest Mode entry page for Tetris.
 * Uses PHP Sessions ($_SESSION), password_hash()/password_verify(), and users.json.
 */

session_start();

// Already logged-in users go straight to the game
if (!empty($_SESSION['user'])) {
    header('Location: index.php');
    exit;
}

$usersFile = __DIR__ . DIRECTORY_SEPARATOR . 'users.json';
$error = '';
$activeTab = 'login';

function decodeUsersJson(string $raw): array
{
    $cleaned = ltrim($raw, "\xEF\xBB\xBF");
    if (trim($cleaned) === '') {
        return [];
    }
    $decoded = json_decode($cleaned, true);
    return is_array($decoded) ? $decoded : [];
}

function loadUsers(string $filePath): array
{
    if (!file_exists($filePath)) {
        return [];
    }
    $raw = @file_get_contents($filePath);
    return $raw === false ? [] : decodeUsersJson($raw);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? 'login');

    if ($action === 'guest') {
        unset($_SESSION['user']);
        $_SESSION['guest'] = true;
        header('Location: index.php');
        exit;
    }

    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($action === 'register') {
        $activeTab = 'register';
        if (!preg_match('/^[a-zA-Z0-9_]{3,20}$/', $username)) {
            $error = 'Username must be 3–20 characters (letters, numbers, or _).';
        } elseif (strlen($password) < 4) {
            $error = 'Password must be at least 4 characters.';
        } else {
            $fp = @fopen($usersFile, 'c+');
            if ($fp === false || !flock($fp, LOCK_EX)) {
                if ($fp !== false) {
                    fclose($fp);
                }
                $error = 'Unable to access user storage.';
            } else {
                $existing = stream_get_contents($fp);
                $users = $existing !== false ? decodeUsersJson($existing) : [];
                $duplicate = false;
                foreach ($users as $u) {
                    if (is_array($u) && strcasecmp((string)($u['username'] ?? ''), $username) === 0) {
                        $duplicate = true;
                        break;
                    }
                }

                if ($duplicate) {
                    $error = 'That username is already taken. Please sign in or pick another.';
                } else {
                    $users[] = [
                        'username' => $username,
                        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                        'created_at' => date('Y-m-d'),
                    ];
                    ftruncate($fp, 0);
                    rewind($fp);
                    fwrite($fp, json_encode($users, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n");
                    fflush($fp);
                    flock($fp, LOCK_UN);
                    fclose($fp);

                    session_regenerate_id(true);
                    unset($_SESSION['guest']);
                    $_SESSION['user'] = $username;
                    header('Location: index.php');
                    exit;
                }
                flock($fp, LOCK_UN);
                fclose($fp);
            }
        }
    } else {
        $activeTab = 'login';
        if ($username === '' || $password === '') {
            $error = 'Please enter both username and password.';
        } else {
            $users = loadUsers($usersFile);
            $matchedUser = null;
            foreach ($users as $u) {
                if (
                    is_array($u) &&
                    strcasecmp((string)($u['username'] ?? ''), $username) === 0 &&
                    password_verify($password, (string)($u['password_hash'] ?? ''))
                ) {
                    $matchedUser = (string)$u['username'];
                    break;
                }
            }

            if ($matchedUser !== null) {
                session_regenerate_id(true);
                unset($_SESSION['guest']);
                $_SESSION['user'] = $matchedUser;
                header('Location: index.php');
                exit;
            }
            $error = 'Invalid username or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tetris — Login or Play as Guest</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='6' fill='%230b1120'/%3E%3Cpath d='M6 9h20v6h-7v10h-6V15H6z' fill='%2338bdf8'/%3E%3C/svg%3E">
    <link rel="stylesheet" href="style.css">
</head>
<body class="auth-body">
    <main class="auth-wrapper">
        <div class="card auth-card">
            <div class="auth-header">
                <h1>TETRIS</h1>
                <p>Sign in to save your score to the leaderboard, or jump straight into Guest Mode.</p>
            </div>

            <div class="auth-tabs" role="tablist">
                <button type="button" id="tab-login" class="auth-tab <?= $activeTab === 'login' ? 'active' : '' ?>" data-tab="login">Sign In</button>
                <button type="button" id="tab-register" class="auth-tab <?= $activeTab === 'register' ? 'active' : '' ?>" data-tab="register">Create Account</button>
            </div>

            <?php if ($error !== ''): ?>
                <div id="auth-error" class="auth-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

            <form id="login-form" class="auth-form <?= $activeTab === 'login' ? '' : 'hidden' ?>" method="post" action="login.php">
                <input type="hidden" name="action" value="login">
                <div class="field-group">
                    <label for="login-username">Username</label>
                    <input id="login-username" name="username" type="text" maxlength="20" placeholder="Enter username" required>
                </div>
                <div class="field-group">
                    <label for="login-password">Password</label>
                    <input id="login-password" name="password" type="password" placeholder="Enter password" required>
                </div>
                <button type="submit" id="login-submit-btn" class="btn btn-primary btn-large">Sign In &amp; Play</button>
                <p class="demo-hint">Demo account: <code>rahul</code> / <code>rahul123</code></p>
            </form>

            <form id="register-form" class="auth-form <?= $activeTab === 'register' ? '' : 'hidden' ?>" method="post" action="login.php">
                <input type="hidden" name="action" value="register">
                <div class="field-group">
                    <label for="reg-username">Choose Username (3–20 letters, numbers, _)</label>
                    <input id="reg-username" name="username" type="text" minlength="3" maxlength="20" pattern="[a-zA-Z0-9_]{3,20}" placeholder="e.g. player_one" required>
                </div>
                <div class="field-group">
                    <label for="reg-password">Choose Password (min 4 chars)</label>
                    <input id="reg-password" name="password" type="password" minlength="4" placeholder="Create password" required>
                </div>
                <button type="submit" id="register-submit-btn" class="btn btn-accent btn-large">Create Account &amp; Play</button>
            </form>

            <div class="auth-divider"><span>OR</span></div>

            <form method="post" action="login.php" class="guest-form">
                <input type="hidden" name="action" value="guest">
                <button type="submit" id="guest-btn" class="btn btn-secondary btn-large guest-btn">Play as Guest (No Login)</button>
                <p class="guest-note">Guest players can play freely, but must sign in to save high scores.</p>
            </form>
        </div>
    </main>

    <script>
        const tabLogin = document.getElementById('tab-login');
        const tabRegister = document.getElementById('tab-register');
        const loginForm = document.getElementById('login-form');
        const registerForm = document.getElementById('register-form');

        function switchTab(mode) {
            const isLogin = mode === 'login';
            tabLogin.classList.toggle('active', isLogin);
            tabRegister.classList.toggle('active', !isLogin);
            loginForm.classList.toggle('hidden', !isLogin);
            registerForm.classList.toggle('hidden', isLogin);
        }

        tabLogin.addEventListener('click', () => switchTab('login'));
        tabRegister.addEventListener('click', () => switchTab('register'));
    </script>
</body>
</html>
