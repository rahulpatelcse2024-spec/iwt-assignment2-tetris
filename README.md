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

Then open **http://localhost:8000/index.php** in your browser.

---

## Simple File-by-File Explanation (For Viva)

1. **`index.php` (HTML5 + PHP SSR)**
   - Renders the page layout: game `<canvas>` (300×600, 10×20 grid), Next Piece preview `<canvas>`, Score/Level/Lines counters, keyboard & touch buttons, and the Game Over score form.
   - Uses PHP on page load to read `scores.json` and display the initial Top 10 Leaderboard safely using `htmlspecialchars()`.

2. **`style.css` (CSS3)**
   - Uses CSS Grid and Flexbox for a clean 3-column desktop layout that stacks automatically on mobile screens.
   - Styles the dark-arcade theme, glass overlay modal (Start / Pause / Game Over), keyboard badges, and Top 10 Leaderboard table.

3. **`game.js` (JavaScript + HTML5 Canvas + Fetch API)**
   - Runs the Tetris game loop (`requestAnimationFrame`), 7 standard Tetromino shapes (`I, O, T, S, Z, J, L`), rotation with wall-kick border checks, ghost piece preview, line clearing, and progressive level speed-up.
   - Scoring: `100 × level` (1 line), `300 × level` (2 lines), `500 × level` (3 lines), `800 × level` (4 lines), plus `+1` per soft-drop cell and `+2` per hard-drop cell.
   - On Game Over, sends a `POST` JSON request (`fetch('save_score.php')`) and updates the leaderboard immediately without reloading the page.

4. **`save_score.php` & `scores.json` (PHP Backend + JSON Storage)**
   - `GET` returns the current Top 10 scores as JSON.
   - `POST` validates `score`, `lines`, `level`, strips HTML tags from `name`, locks `scores.json` using `flock(LOCK_EX)` to prevent overwrite races, sorts descending by score, keeps Top 10, and saves back to disk.

5. **`Dockerfile` (Cloud Deployment)**
   - Packages the PHP + HTML/CSS/JS app on `php:8.2-apache` so it runs identically on Render.
