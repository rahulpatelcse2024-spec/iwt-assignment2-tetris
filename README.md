# Tetris Web Game — IWT Assignment 2

**Student:** Rahul Patel (`0818CS241258`)  
**Branch / Sem / Section:** CSE 3rd Year, 5th Semester, CS-4 (Batch 2026–27)  
**College:** Indore Institute of Science & Technology  
**Subject:** Internet and Web Technology (Guided by Ms. Neha Agrawal)  
**Date of Submission:** 16/12/2026

---

## How to Run Locally (for Viva / Lab Demo)

```powershell
php -S localhost:8000
```

Then open **http://localhost:8000/login.php** in your browser.  
- **Demo Login:** `rahul` / `rahul123` (or create a new account via **Create Account**, or click **Play as Guest**).

---

## Simple File-by-File Explanation (For Viva)

1. **`login.php`, `logout.php`, and `users.json` (PHP Sessions & Authentication)**
   - `login.php` gives users three options: **Sign In**, **Create Account**, or **Play as Guest**.
   - Passwords are hashed securely using `password_hash()` and verified with `password_verify()` against `users.json` (locked via `flock(LOCK_EX)`).
   - Logging in sets `$_SESSION['user']`; clicking **Play as Guest** sets `$_SESSION['guest'] = true`; `logout.php` destroys the session.

2. **`index.php` (HTML5 + PHP SSR + Session Guard)**
   - Checks PHP `$_SESSION`; unauthenticated visitors redirect to `login.php`.
   - Renders the game `<canvas>` (300×600, 10×20 grid), Next Piece preview `<canvas>`, Score/Level/Lines counters, keyboard & touch buttons, and the initial Top 10 Leaderboard from `scores.json` via `htmlspecialchars()`.

3. **`style.css` (CSS3)**
   - Uses CSS Grid and Flexbox for the dark-arcade layout, Login/Register card, Guest/User status badges, glass overlay modal, and responsive mobile layout.

4. **`game.js` (JavaScript + HTML5 Canvas + Fetch API)**
   - Runs the Tetris game loop (`requestAnimationFrame`), 7 Tetromino shapes (`I, O, T, S, Z, J, L`), rotation with wall-kick border checks, ghost preview, line clearing, and progressive level speed-up.
   - Scoring: `100 × level` (1 line), `300 × level` (2 lines), `500 × level` (3 lines), `800 × level` (4 lines), plus `+1` per soft-drop cell and `+2` per hard-drop cell.
   - On Game Over: logged-in players click **Save Score** (`fetch('save_score.php')`), while guests see a **Login to Save Score** prompt.

5. **`save_score.php` & `scores.json` (PHP Backend + JSON Storage)**
   - `GET` returns the current Top 10 scores as JSON.
   - `POST` verifies `$_SESSION['user']` (returning HTTP 401 for guests), validates `score`, `lines`, `level`, locks `scores.json` via `flock(LOCK_EX)`, sorts descending by score, keeps Top 10, and saves back to disk.

6. **`Dockerfile` (Cloud Deployment)**
   - Packages the PHP + HTML/CSS/JS app on `php:8.2-apache` with writable permissions for `scores.json` and `users.json`.
