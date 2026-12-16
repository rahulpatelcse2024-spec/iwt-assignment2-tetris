<?php
/**
 * save_score.php
 * Simple PHP JSON API for the Tetris Top 10 Leaderboard.
 * - GET:  Returns the current Top 10 scores from scores.json.
 * - POST: Validates and saves a new player score, then returns updated Top 10.
 */

header('Content-Type: application/json; charset=utf-8');

$scoresFile = __DIR__ . DIRECTORY_SEPARATOR . 'scores.json';

/**
 * Decode JSON string safely after stripping any UTF-8 BOM.
 */
function decodeScoresJson(string $raw): array
{
    $cleaned = ltrim($raw, "\xEF\xBB\xBF");
    if (trim($cleaned) === '') {
        return [];
    }
    $decoded = json_decode($cleaned, true);
    return is_array($decoded) ? $decoded : [];
}

/**
 * Safely read and decode the JSON leaderboard file.
 */
function loadScores(string $filePath): array
{
    if (!file_exists($filePath)) {
        return [];
    }

    $content = @file_get_contents($filePath);
    if ($content === false) {
        return [];
    }

    return decodeScoresJson($content);
}

/**
 * Sort entries by score descending (lines as tie-breaker) and keep Top 10.
 */
function sortAndTrimScores(array $scores): array
{
    usort($scores, static function (array $a, array $b): int {
        $scoreDiff = ((int)($b['score'] ?? 0)) <=> ((int)($a['score'] ?? 0));
        if ($scoreDiff !== 0) {
            return $scoreDiff;
        }
        return ((int)($b['lines'] ?? 0)) <=> ((int)($a['lines'] ?? 0));
    });

    return array_slice($scores, 0, 10);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    echo json_encode([
        'ok' => true,
        'scores' => sortAndTrimScores(loadScores($scoresFile)),
    ]);
    exit;
}

if ($method !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'ok' => false,
        'error' => 'Method not allowed.',
    ]);
    exit;
}

$rawBody = file_get_contents('php://input');
$data = json_decode($rawBody ?: '', true);

if (!is_array($data) || !isset($data['score']) || !is_numeric($data['score'])) {
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'error' => 'Invalid JSON payload.',
    ]);
    exit;
}

$score = (int)$data['score'];
$lines = isset($data['lines']) && is_numeric($data['lines']) ? (int)$data['lines'] : 0;
$level = isset($data['level']) && is_numeric($data['level']) ? (int)$data['level'] : 1;

if ($score < 0 || $score > 9999999 || $lines < 0 || $level < 1) {
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'error' => 'Invalid score, lines, or level value.',
    ]);
    exit;
}

// Sanitize player name: remove HTML tags, collapse whitespace, max 20 chars
$rawName = strip_tags((string)($data['name'] ?? ''));
$cleanName = trim((string)preg_replace('/\s+/', ' ', $rawName));
if ($cleanName === '') {
    $cleanName = 'Player';
}
$cleanName = function_exists('mb_substr')
    ? mb_substr($cleanName, 0, 20, 'UTF-8')
    : substr($cleanName, 0, 20);

$fp = @fopen($scoresFile, 'c+');
if ($fp === false) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Unable to open scores storage.',
    ]);
    exit;
}

// Acquire an exclusive lock so concurrent score saves do not overwrite each other
if (!flock($fp, LOCK_EX)) {
    fclose($fp);
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Unable to lock scores storage.',
    ]);
    exit;
}

$existingContent = stream_get_contents($fp);
$scores = $existingContent !== false ? decodeScoresJson($existingContent) : [];

$scores[] = [
    'name' => $cleanName,
    'score' => $score,
    'lines' => $lines,
    'level' => $level,
    'date' => date('Y-m-d'),
];

$scores = sortAndTrimScores($scores);

ftruncate($fp, 0);
rewind($fp);
fwrite($fp, json_encode($scores, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n");
fflush($fp);
flock($fp, LOCK_UN);
fclose($fp);

echo json_encode([
    'ok' => true,
    'scores' => $scores,
]);
