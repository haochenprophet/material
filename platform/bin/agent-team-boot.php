<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$root = dirname(__DIR__, 3);
$configPath = $root . '/material/platform/config/agent-team.json';
$args = getopt('', ['validate', 'plan', 'json', 'markdown']);
$raw = is_file($configPath) ? file_get_contents($configPath) : false;
if ($raw === false) { fwrite(STDERR, "missing registry: {$configPath}\n"); exit(1); }
$team = json_decode($raw, true);
if (!is_array($team)) { fwrite(STDERR, "invalid registry JSON\n"); exit(1); }
$agents = $team['agents'] ?? [];
$errors = [];
if (($team['schema'] ?? 0) !== 1) { $errors[] = 'schema must be 1'; }
if (!is_array($agents) || count($agents) !== 30) { $errors[] = 'agent count must be 30'; }
$seen = [];
foreach ($agents as $a) {
    $name = (string) ($a['name'] ?? '');
    if ($name === '') { $errors[] = 'empty agent name'; continue; }
    if (isset($seen[$name])) { $errors[] = "duplicate agent {$name}"; }
    $seen[$name] = true;
    foreach (['title', 'category', 'status', 'mission', 'capsule', 'spawn_prompt'] as $k) {
        if (trim((string) ($a[$k] ?? '')) === '') { $errors[] = "{$name}: missing {$k}"; }
    }
    $capsule = $root . '/' . (string) ($a['capsule'] ?? '');
    if (!is_file($capsule)) { $errors[] = "{$name}: capsule missing"; }
    if (($a['auto_load'] ?? false) !== true) { $errors[] = "{$name}: auto_load not true"; }
}
if (isset($args['validate'])) {
    echo json_encode(['ok' => $errors === [], 'agents' => count($agents), 'errors' => $errors], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
    exit($errors === [] ? 0 : 1);
}
$waves = [];
$size = max(1, (int) ($team['launch_policy']['waves'] ?? 6));
$batch = [];
foreach ($agents as $a) {
    if (($a['auto_load'] ?? false) !== true) { continue; }
    $batch[] = ['name' => $a['name'], 'title' => $a['title'], 'capsule' => $a['capsule'], 'spawn_prompt' => $a['spawn_prompt']];
    if (count($batch) >= $size) { $waves[] = $batch; $batch = []; }
}
if ($batch !== []) { $waves[] = $batch; }
$plan = ['saved_at' => $team['saved_at'] ?? null, 'trigger' => $team['launch_policy']['trigger'] ?? '', 'waves' => $waves, 'agent_count' => count($agents), 'errors' => $errors];
if (isset($args['json']) || !isset($args['markdown'])) {
    echo json_encode($plan, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
}
if (isset($args['markdown'])) {
    echo '# Agent Team Boot Plan' . PHP_EOL . PHP_EOL;
    echo 'Agents: ' . count($agents) . ' · Waves: ' . count($waves) . PHP_EOL . PHP_EOL;
    foreach ($waves as $i => $wave) {
        echo '## Wave ' . ($i + 1) . PHP_EOL . PHP_EOL;
        foreach ($wave as $a) { echo '- `' . $a['name'] . '` — ' . $a['title'] . PHP_EOL; }
        echo PHP_EOL;
    }
}
exit($errors === [] ? 0 : 1);
