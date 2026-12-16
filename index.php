<?php
/**
 * index.php
 * Main HTML5 + PHP entry page for the Tetris web game.
 * Requires either an authenticated user ($_SESSION['user']) or Guest Mode ($_SESSION['guest']).
 * Server-side PHP reads scores.json to render the initial Top 10 Leaderboard.
 */

session_start();

if (empty($_SESSION['user']) && empty($_SESSION['guest'])) {
    header('Location: login.php');
    exit;
}

$loggedInUser = !empty($_SESSION['user']) ? (string)$_SESSION['user'] : null;
$isLoggedIn = $loggedInUser !== null;

$scoresFile = __DIR__ . DIRECTORY_SEPARATOR . 'scores.json';
$topScores = [];

if (file_exists($scoresFile)) {
    $raw = @file_get_contents($scoresFile);
    $raw = is_string($raw) ? ltrim($raw, "\xEF\xBB\xBF") : '';
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        usort($decoded, static function (array $a, array $b): int {
            $diff = ((int)($b['score'] ?? 0)) <=> ((int)($a['score'] ?? 0));
            return $diff !== 0 ? $diff : (((int)($b['lines'] ?? 0)) <=> ((int)($a['lines'] ?? 0)));
        });
        $topScores = array_slice($decoded, 0, 10);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tetris</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='6' fill='%230b1120'/%3E%3Cpath d='M6 9h20v6h-7v10h-6V15H6z' fill='%2338bdf8'/%3E%3C/svg%3E">
    <link rel="stylesheet" href="style.css">
</head>
<body data-logged-in="<?= $isLoggedIn ? '1' : '0' ?>" data-username="<?= htmlspecialchars($loggedInUser ?? '', ENT_QUOTES, 'UTF-8') ?>">
    <div class="page-wrapper">
        <header class="top-bar">
            <div class="brand">
                <h1>TETRIS</h1>
            </div>
            <div class="top-actions">
                <?php if ($isLoggedIn): ?>
                    <span id="user-badge" class="user-badge">@<?= htmlspecialchars($loggedInUser, ENT_QUOTES, 'UTF-8') ?></span>
                    <a id="auth-link" href="logout.php" class="btn btn-secondary">Logout</a>
                <?php else: ?>
                    <span id="user-badge" class="user-badge guest-badge">Guest Mode</span>
                    <a id="auth-link" href="login.php" class="btn btn-accent">Login</a>
                <?php endif; ?>
                <button id="btn-start" type="button" class="btn btn-primary">Start</button>
                <button id="btn-pause" type="button" class="btn btn-secondary" disabled>Pause</button>
                <button id="btn-restart" type="button" class="btn btn-secondary" disabled>Restart</button>
            </div>
        </header>

        <main class="game-layout">
            <!-- Left/Center: HTML5 Canvas Game Board + Overlay + Touch Controls -->
            <section class="board-section" aria-label="Tetris Game Board">
                <div class="board-container">
                    <canvas id="board" width="300" height="600"></canvas>

                    <div id="overlay" class="overlay">
                        <div class="overlay-card">
                            <h2 id="overlay-title">Ready to Play?</h2>
                            <p id="overlay-subtitle">Stack falling Tetrominoes, complete horizontal lines, and beat the Top 10 score!</p>

                            <form id="score-form" class="score-form hidden">
                                <p class="saving-as">
                                    Save score as <strong>@<?= htmlspecialchars($loggedInUser ?? 'player', ENT_QUOTES, 'UTF-8') ?></strong>
                                </p>
                                <button id="save-score-btn" type="submit" class="btn btn-accent">Save Score</button>
                                <p id="save-status" class="save-status" aria-live="polite"></p>
                            </form>

                            <div id="guest-save-prompt" class="score-form hidden">
                                <p class="guest-prompt-text">Guest scores are not saved. Sign in to record your score!</p>
                                <a id="guest-login-link" href="login.php" class="btn btn-accent">Login to Save Score</a>
                            </div>

                            <button id="overlay-start-btn" type="button" class="btn btn-primary btn-large">Start Game</button>
                        </div>
                    </div>
                </div>

                <div class="touch-controls" aria-label="On-screen game controls">
                    <button id="touch-left" type="button" class="touch-btn" title="Move Left">&#9664; Left</button>
                    <button id="touch-rotate" type="button" class="touch-btn" title="Rotate">&#8635; Rotate</button>
                    <button id="touch-down" type="button" class="touch-btn" title="Soft Drop">&#9660; Down</button>
                    <button id="touch-right" type="button" class="touch-btn" title="Move Right">Right &#9654;</button>
                    <button id="touch-drop" type="button" class="touch-btn touch-drop" title="Hard Drop">&#10515; Drop</button>
                </div>
            </section>

            <!-- Middle: Next Piece, Live Score/Level/Lines, Controls & Scoring -->
            <aside class="hud-section" aria-label="Game Stats and Controls">
                <div class="card next-card">
                    <h3>Next Piece</h3>
                    <canvas id="next-canvas" width="120" height="120"></canvas>
                </div>

                <div class="stats-grid">
                    <div class="card stat-card">
                        <span class="stat-label">Score</span>
                        <strong id="score" class="stat-value">0</strong>
                    </div>
                    <div class="card stat-card">
                        <span class="stat-label">Level</span>
                        <strong id="level" class="stat-value">1</strong>
                    </div>
                    <div class="card stat-card">
                        <span class="stat-label">Lines</span>
                        <strong id="lines" class="stat-value">0</strong>
                    </div>
                </div>

                <div class="card info-card">
                    <h3>How to Play</h3>
                    <ul class="key-list">
                        <li><span><kbd>&larr;</kbd> <kbd>&rarr;</kbd> / <kbd>A</kbd> <kbd>D</kbd></span><span>Move</span></li>
                        <li><span><kbd>&uarr;</kbd> / <kbd>W</kbd></span><span>Rotate 90&deg;</span></li>
                        <li><span><kbd>&darr;</kbd> / <kbd>S</kbd></span><span>Soft Drop (+1 pt)</span></li>
                        <li><span><kbd>Space</kbd></span><span>Hard Drop (+2/row)</span></li>
                        <li><span><kbd>P</kbd></span><span>Pause / Resume</span></li>
                    </ul>
                    <div class="scoring-mini">
                        <strong>Line Clear Points:</strong> 1L = 100, 2L = 300, 3L = 500, 4L = 800 (&times; Level). Level rises every 10 lines.
                    </div>
                </div>
            </aside>

            <!-- Right: PHP-Powered Top 10 Leaderboard -->
            <aside class="leaderboard-section" aria-label="Top 10 Leaderboard">
                <div class="card leaderboard-card">
                    <div class="leaderboard-header">
                        <h3>Top 10 Leaderboard</h3>
                        <span class="badge">PHP + JSON</span>
                    </div>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Player</th>
                                    <th>Score</th>
                                    <th>Lvl</th>
                                </tr>
                            </thead>
                            <tbody id="leaderboard-body">
                                <?php if (empty($topScores)): ?>
                                    <tr>
                                        <td colspan="4" class="empty-row">No scores saved yet. Play to set a record!</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($topScores as $index => $entry): ?>
                                        <tr class="<?= $index === 0 ? 'top-rank' : '' ?>">
                                            <td><?= $index + 1 ?></td>
                                            <td><?= htmlspecialchars((string)($entry['name'] ?? 'Player'), ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= number_format((int)($entry['score'] ?? 0)) ?></td>
                                            <td><?= (int)($entry['level'] ?? 1) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </aside>
        </main>

        <footer class="footer">
            Indore Institute of Science &amp; Technology &bull; Internet &amp; Web Technology (Assignment 2) &bull; Guided by Ms. Neha Agrawal
        </footer>
    </div>

    <script src="game.js"></script>
</body>
</html>
