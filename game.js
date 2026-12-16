/**
 * game.js
 * Vanilla JavaScript Tetris Engine + PHP Leaderboard Integration.
 * Uses HTML5 Canvas for rendering and Fetch API to submit authenticated scores to save_score.php.
 */

const COLS = 10;
const ROWS = 20;
const BLOCK = 30;
const NEXT_BLOCK = 24;
const LINE_POINTS = [0, 100, 300, 500, 800];

const SHAPES = {
    I: [
        [0, 0, 0, 0],
        ['I', 'I', 'I', 'I'],
        [0, 0, 0, 0],
        [0, 0, 0, 0]
    ],
    O: [
        ['O', 'O'],
        ['O', 'O']
    ],
    T: [
        [0, 'T', 0],
        ['T', 'T', 'T'],
        [0, 0, 0]
    ],
    S: [
        [0, 'S', 'S'],
        ['S', 'S', 0],
        [0, 0, 0]
    ],
    Z: [
        ['Z', 'Z', 0],
        [0, 'Z', 'Z'],
        [0, 0, 0]
    ],
    J: [
        ['J', 0, 0],
        ['J', 'J', 'J'],
        [0, 0, 0]
    ],
    L: [
        [0, 0, 'L'],
        ['L', 'L', 'L'],
        [0, 0, 0]
    ]
};

const COLORS = {
    I: '#22d3ee',
    O: '#facc15',
    T: '#c084fc',
    S: '#4ade80',
    Z: '#f87171',
    J: '#60a5fa',
    L: '#fb923c'
};

// DOM Elements
const isLoggedIn = document.body.dataset.loggedIn === '1';
const sessionUsername = document.body.dataset.username || '';

const boardCanvas = document.getElementById('board');
const ctx = boardCanvas.getContext('2d');
const nextCanvas = document.getElementById('next-canvas');
const nextCtx = nextCanvas.getContext('2d');

const scoreEl = document.getElementById('score');
const levelEl = document.getElementById('level');
const linesEl = document.getElementById('lines');

const overlay = document.getElementById('overlay');
const overlayTitle = document.getElementById('overlay-title');
const overlaySubtitle = document.getElementById('overlay-subtitle');
const overlayStartBtn = document.getElementById('overlay-start-btn');

const scoreForm = document.getElementById('score-form');
const saveScoreBtn = document.getElementById('save-score-btn');
const saveStatusEl = document.getElementById('save-status');
const guestSavePrompt = document.getElementById('guest-save-prompt');
const leaderboardBody = document.getElementById('leaderboard-body');

const btnStart = document.getElementById('btn-start');
const btnPause = document.getElementById('btn-pause');
const btnRestart = document.getElementById('btn-restart');

// Game State
let board = createMatrix(ROWS, COLS);
let player = { pos: { x: 0, y: 0 }, matrix: null, type: 'T' };
let nextType = randomType();

let score = 0;
let lines = 0;
let level = 1;

let isRunning = false;
let isPaused = false;
let isGameOver = false;
let dropCounter = 0;
let lastTime = 0;
let animationId = null;

function createMatrix(rows, cols) {
    return Array.from({ length: rows }, () => Array(cols).fill(0));
}

function randomType() {
    const types = 'IOTSZJL';
    return types[Math.floor(Math.random() * types.length)];
}

function createPiece(type) {
    return SHAPES[type].map((row) => [...row]);
}

function getDropInterval() {
    return Math.max(120, 800 - (level - 1) * 70);
}

function collide(grid, pieceObj) {
    const { matrix, pos } = pieceObj;
    for (let y = 0; y < matrix.length; y++) {
        for (let x = 0; x < matrix[y].length; x++) {
            if (matrix[y][x] === 0) {
                continue;
            }
            const boardY = y + pos.y;
            const boardX = x + pos.x;
            if (
                boardX < 0 ||
                boardX >= COLS ||
                boardY >= ROWS ||
                (boardY >= 0 && grid[boardY][boardX] !== 0)
            ) {
                return true;
            }
        }
    }
    return false;
}

function merge(grid, pieceObj) {
    pieceObj.matrix.forEach((row, y) => {
        row.forEach((value, x) => {
            if (value !== 0) {
                const boardY = y + pieceObj.pos.y;
                if (boardY >= 0 && boardY < ROWS) {
                    grid[boardY][x + pieceObj.pos.x] = value;
                }
            }
        });
    });
}

function rotateMatrix(matrix) {
    const size = matrix.length;
    const rotated = createMatrix(size, size);
    for (let y = 0; y < size; y++) {
        for (let x = 0; x < size; x++) {
            rotated[x][size - 1 - y] = matrix[y][x];
        }
    }
    return rotated;
}

function spawnPiece() {
    const type = nextType;
    nextType = randomType();
    player.type = type;
    player.matrix = createPiece(type);
    player.pos.y = 0;
    player.pos.x = Math.floor((COLS - player.matrix[0].length) / 2);

    if (collide(board, player)) {
        triggerGameOver();
    }
    drawNext();
}

function playerMove(dir) {
    if (!isRunning || isPaused || isGameOver) {
        return;
    }
    player.pos.x += dir;
    if (collide(board, player)) {
        player.pos.x -= dir;
    }
}

function playerRotate() {
    if (!isRunning || isPaused || isGameOver) {
        return;
    }
    const previous = player.matrix;
    const prevX = player.pos.x;
    player.matrix = rotateMatrix(player.matrix);

    // Simple horizontal wall-kick offsets so pieces can rotate near borders
    const offsets = [0, -1, 1, -2, 2];
    for (const offset of offsets) {
        player.pos.x = prevX + offset;
        if (!collide(board, player)) {
            return;
        }
    }

    // Revert if all wall-kick checks fail
    player.matrix = previous;
    player.pos.x = prevX;
}

function sweepLines() {
    let cleared = 0;
    for (let y = ROWS - 1; y >= 0; y--) {
        if (board[y].every((cell) => cell !== 0)) {
            board.splice(y, 1);
            board.unshift(Array(COLS).fill(0));
            cleared++;
            y++;
        }
    }

    if (cleared > 0) {
        lines += cleared;
        score += (LINE_POINTS[cleared] || 800) * level;
        level = Math.floor(lines / 10) + 1;
        updateStats();
    }
}

function playerDrop(fromSoftDrop = false) {
    if (!isRunning || isPaused || isGameOver) {
        return;
    }
    player.pos.y++;
    if (collide(board, player)) {
        player.pos.y--;
        merge(board, player);
        sweepLines();
        spawnPiece();
    } else if (fromSoftDrop) {
        score += 1;
        updateStats();
    }
    dropCounter = 0;
}

function hardDrop() {
    if (!isRunning || isPaused || isGameOver) {
        return;
    }
    let droppedRows = 0;
    while (!collide(board, player)) {
        player.pos.y++;
        droppedRows++;
    }
    player.pos.y--;
    droppedRows = Math.max(0, droppedRows - 1);
    score += droppedRows * 2;
    merge(board, player);
    sweepLines();
    updateStats();
    spawnPiece();
    dropCounter = 0;
}

function getGhostY() {
    let ghostY = player.pos.y;
    while (!collide(board, { matrix: player.matrix, pos: { x: player.pos.x, y: ghostY + 1 } })) {
        ghostY++;
    }
    return ghostY;
}

function drawBlock(context2d, x, y, type, size, isGhost = false) {
    const px = x * size;
    const py = y * size;
    const color = COLORS[type] || '#38bdf8';

    if (isGhost) {
        context2d.strokeStyle = color;
        context2d.lineWidth = 1.5;
        context2d.strokeRect(px + 2, py + 2, size - 4, size - 4);
        return;
    }

    context2d.fillStyle = color;
    context2d.fillRect(px + 1, py + 1, size - 2, size - 2);

    // Subtle inner highlight for arcade block look
    context2d.fillStyle = 'rgba(255, 255, 255, 0.22)';
    context2d.fillRect(px + 2, py + 2, size - 4, 5);
}

function drawMatrix(context2d, matrix, offsetX, offsetY, size, isGhost = false) {
    matrix.forEach((row, y) => {
        row.forEach((value, x) => {
            if (value !== 0) {
                drawBlock(context2d, x + offsetX, y + offsetY, value, size, isGhost);
            }
        });
    });
}

function drawGridLines() {
    ctx.strokeStyle = 'rgba(148, 163, 184, 0.08)';
    ctx.lineWidth = 1;
    for (let x = 1; x < COLS; x++) {
        ctx.beginPath();
        ctx.moveTo(x * BLOCK, 0);
        ctx.lineTo(x * BLOCK, ROWS * BLOCK);
        ctx.stroke();
    }
    for (let y = 1; y < ROWS; y++) {
        ctx.beginPath();
        ctx.moveTo(0, y * BLOCK);
        ctx.lineTo(COLS * BLOCK, y * BLOCK);
        ctx.stroke();
    }
}

function draw() {
    ctx.fillStyle = '#060a14';
    ctx.fillRect(0, 0, boardCanvas.width, boardCanvas.height);
    drawGridLines();

    drawMatrix(ctx, board, 0, 0, BLOCK);

    if (player.matrix && !isGameOver) {
        const ghostY = getGhostY();
        if (ghostY > player.pos.y) {
            drawMatrix(ctx, player.matrix, player.pos.x, ghostY, BLOCK, true);
        }
        drawMatrix(ctx, player.matrix, player.pos.x, player.pos.y, BLOCK);
    }
}

function drawNext() {
    nextCtx.fillStyle = '#060a14';
    nextCtx.fillRect(0, 0, nextCanvas.width, nextCanvas.height);

    const preview = createPiece(nextType);
    const offsetX = (nextCanvas.width / NEXT_BLOCK - preview[0].length) / 2;
    const offsetY = (nextCanvas.height / NEXT_BLOCK - preview.length) / 2;
    drawMatrix(nextCtx, preview, offsetX, offsetY, NEXT_BLOCK);
}

function updateStats() {
    scoreEl.textContent = String(score);
    levelEl.textContent = String(level);
    linesEl.textContent = String(lines);
}

function update(time = 0) {
    if (!isRunning || isPaused || isGameOver) {
        return;
    }

    const delta = time - lastTime;
    lastTime = time;
    dropCounter += delta;

    if (dropCounter >= getDropInterval()) {
        playerDrop(false);
    }

    draw();
    animationId = requestAnimationFrame(update);
}

function showOverlay(title, subtitle, buttonText, isOver = false) {
    overlayTitle.textContent = title;
    overlaySubtitle.textContent = subtitle;
    overlayStartBtn.textContent = buttonText;
    overlay.classList.remove('hidden');

    if (isOver && isLoggedIn) {
        scoreForm.classList.remove('hidden');
        guestSavePrompt.classList.add('hidden');
        saveStatusEl.textContent = '';
        saveStatusEl.classList.remove('error');
        saveScoreBtn.disabled = false;
    } else if (isOver && !isLoggedIn) {
        scoreForm.classList.add('hidden');
        guestSavePrompt.classList.remove('hidden');
    } else {
        scoreForm.classList.add('hidden');
        guestSavePrompt.classList.add('hidden');
    }
}

function hideOverlay() {
    overlay.classList.add('hidden');
}

function startGame() {
    if (animationId) {
        cancelAnimationFrame(animationId);
    }

    board = createMatrix(ROWS, COLS);
    score = 0;
    lines = 0;
    level = 1;
    dropCounter = 0;
    lastTime = performance.now();
    isRunning = true;
    isPaused = false;
    isGameOver = false;
    nextType = randomType();

    updateStats();
    spawnPiece();
    hideOverlay();
    draw();

    btnStart.disabled = true;
    btnPause.disabled = false;
    btnPause.textContent = 'Pause';
    btnRestart.disabled = false;

    animationId = requestAnimationFrame(update);
}

function togglePause() {
    if (!isRunning || isGameOver) {
        return;
    }

    isPaused = !isPaused;
    if (isPaused) {
        btnPause.textContent = 'Resume';
        showOverlay('Game Paused', 'Press P or click Resume to continue playing.', 'Resume Game', false);
    } else {
        btnPause.textContent = 'Pause';
        hideOverlay();
        lastTime = performance.now();
        animationId = requestAnimationFrame(update);
    }
}

function triggerGameOver() {
    isRunning = false;
    isGameOver = true;
    btnStart.disabled = false;
    btnPause.disabled = true;
    draw();

    showOverlay(
        'Game Over',
        `Final Score: ${score} | Level: ${level} | Lines: ${lines}`,
        'Play Again',
        true
    );
}

function renderLeaderboard(scores, highlightName = '') {
    leaderboardBody.innerHTML = '';
    if (!Array.isArray(scores) || scores.length === 0) {
        const emptyRow = document.createElement('tr');
        const td = document.createElement('td');
        td.colSpan = 4;
        td.className = 'empty-row';
        td.textContent = 'No scores saved yet. Play to set a record!';
        emptyRow.appendChild(td);
        leaderboardBody.appendChild(emptyRow);
        return;
    }

    let highlighted = false;
    scores.forEach((entry, index) => {
        const tr = document.createElement('tr');
        if (index === 0) {
            tr.classList.add('top-rank');
        }
        if (
            !highlighted &&
            highlightName &&
            entry.name === highlightName &&
            Number(entry.score) === score
        ) {
            tr.classList.add('highlight-row');
            highlighted = true;
        }

        const rankTd = document.createElement('td');
        rankTd.textContent = String(index + 1);

        const nameTd = document.createElement('td');
        nameTd.textContent = String(entry.name || 'Player');

        const scoreTd = document.createElement('td');
        scoreTd.textContent = Number(entry.score || 0).toLocaleString();

        const levelTd = document.createElement('td');
        levelTd.textContent = String(entry.level || 1);

        tr.append(rankTd, nameTd, scoreTd, levelTd);
        leaderboardBody.appendChild(tr);
    });
}

async function submitScore(event) {
    event.preventDefault();
    if (!isLoggedIn) {
        return;
    }

    saveScoreBtn.disabled = true;
    saveStatusEl.classList.remove('error');
    saveStatusEl.textContent = 'Saving score to PHP server...';

    try {
        const response = await fetch('save_score.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                score,
                lines,
                level
            })
        });

        const data = await response.json();
        if (!response.ok || !data.ok) {
            throw new Error(data.error || 'Failed to save score.');
        }

        renderLeaderboard(data.scores, sessionUsername);
        saveStatusEl.textContent = 'Score saved to Top 10 Leaderboard!';
    } catch (err) {
        saveStatusEl.textContent = err.message || 'Could not reach PHP server.';
        saveStatusEl.classList.add('error');
        saveScoreBtn.disabled = false;
    }
}

// Event Listeners
document.addEventListener('keydown', (event) => {
    const activeTag = document.activeElement ? document.activeElement.tagName : '';
    if (activeTag === 'INPUT') {
        return;
    }

    if (['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Space'].includes(event.code)) {
        event.preventDefault();
    }

    if (event.code === 'KeyP') {
        togglePause();
        return;
    }

    if (!isRunning || isPaused || isGameOver) {
        return;
    }

    if (event.code === 'ArrowLeft' || event.code === 'KeyA') {
        playerMove(-1);
    } else if (event.code === 'ArrowRight' || event.code === 'KeyD') {
        playerMove(1);
    } else if (event.code === 'ArrowUp' || event.code === 'KeyW') {
        playerRotate();
    } else if (event.code === 'ArrowDown' || event.code === 'KeyS') {
        playerDrop(true);
    } else if (event.code === 'Space') {
        hardDrop();
    }

    draw();
});

btnStart.addEventListener('click', startGame);
btnRestart.addEventListener('click', startGame);
btnPause.addEventListener('click', togglePause);

overlayStartBtn.addEventListener('click', () => {
    if (isPaused) {
        togglePause();
    } else {
        startGame();
    }
});

scoreForm.addEventListener('submit', submitScore);

// Touch / Mouse Buttons
document.getElementById('touch-left').addEventListener('click', () => {
    playerMove(-1);
    draw();
});
document.getElementById('touch-right').addEventListener('click', () => {
    playerMove(1);
    draw();
});
document.getElementById('touch-rotate').addEventListener('click', () => {
    playerRotate();
    draw();
});
document.getElementById('touch-down').addEventListener('click', () => {
    playerDrop(true);
    draw();
});
document.getElementById('touch-drop').addEventListener('click', () => {
    hardDrop();
    draw();
});

// Initial canvas draw on page load
draw();
drawNext();
