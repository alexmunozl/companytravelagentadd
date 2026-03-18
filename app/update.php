<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
auth_require_login();
require_once __DIR__ . '/src/OhipClient.php';

function h(string $v): string { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); }

$dryRun = ((string)($_POST['dry_run'] ?? '1')) === '1';
$profileType = (string)($_POST['profile_type'] ?? 'Company');
if (!in_array($profileType, ['Company', 'TravelAgent'], true)) {
    $profileType = 'Company';
}

if (!isset($_FILES['csv']) || !is_array($_FILES['csv']) || (int)($_FILES['csv']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo "CSV upload failed.";
    exit;
}

$GLOBALS['logger']->info('batch.csv.uploaded', [
    'name' => (string)($_FILES['csv']['name'] ?? ''),
    'size' => (int)($_FILES['csv']['size'] ?? 0),
    'dryRun' => $dryRun,
    'profileType' => $profileType,
]);

$csvPath = (string)$_FILES['csv']['tmp_name'];
$fh = fopen($csvPath, 'rb');
if ($fh === false) {
    http_response_code(400);
    echo "Unable to open CSV.";
    exit;
}

$header = fgetcsv($fh, 0, ',', '"', '\\');
if (!is_array($header)) {
    http_response_code(400);
    echo "CSV header missing.";
    exit;
}

$cols = array_map(static fn($x) => strtolower(trim((string)$x)), $header);
$idxRes = array_search('reservationid', $cols, true);
$idxProfile = array_search('profileid', $cols, true);
if ($idxProfile === false) {
    $idxProfile = $profileType === 'Company'
        ? array_search('companyprofileid', $cols, true)
        : array_search('travelagentprofileid', $cols, true);
}
if ($idxProfile === false) {
    $idxProfile = array_search('companyprofileid', $cols, true);
}
if ($idxProfile === false) {
    $idxProfile = array_search('travelagentprofileid', $cols, true);
}

$idxName = array_search('profilename', $cols, true);
if ($idxName === false) {
    $idxName = $profileType === 'Company'
        ? array_search('companyname', $cols, true)
        : array_search('travelagentname', $cols, true);
}
if ($idxName === false) {
    $idxName = array_search('companyname', $cols, true);
}
if ($idxName === false) {
    $idxName = array_search('travelagentname', $cols, true);
}

$errors = [];
if ($idxRes === false) $errors[] = "Missing header: reservationId";
if ($idxProfile === false) $errors[] = "Missing header: profileId";

$rows = [];
$lineNo = 1;
while (($row = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
    $lineNo++;
    $reservationId = trim((string)($row[$idxRes] ?? ''));
    $profileId = trim((string)($row[$idxProfile] ?? ''));
    $profileName = ($idxName === false) ? '' : trim((string)($row[$idxName] ?? ''));

    if ($reservationId === '' || $profileId === '') {
        $errors[] = "Line {$lineNo}: reservationId and profileId required";
        continue;
    }

    $rows[] = [
        'reservationId' => $reservationId,
        'profileId' => $profileId,
        'profileName' => $profileName,
    ];
}
fclose($fh);

if ($errors) {
    http_response_code(400);
    echo "<h1>CSV errors</h1><ul>";
    foreach ($errors as $e) echo "<li>" . h($e) . "</li>";
    echo "</ul><p><a href='index.php'>← Back</a></p>";
    exit;
}

$GLOBALS['logger']->info('batch.start', ['rows' => count($rows), 'dryRun' => $dryRun, 'profileType' => $profileType]);
$client = app_client();

header('Content-Type: text/html; charset=utf-8');
header('X-Accel-Buffering: no');
@ini_set('output_buffering', 'off');
@ini_set('zlib.output_compression', '0');
while (ob_get_level() > 0) { @ob_end_flush(); }
ob_implicit_flush(true);

$start = microtime(true);
$success = 0;
$failed = 0;
$processed = 0;
$out = [];

?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Batch Progress</title>
<style>
body{font-family:system-ui;margin:24px;max-width:1100px}
.grid{display:grid;grid-template-columns:repeat(4,minmax(140px,1fr));gap:12px;margin:16px 0}
.card{background:#f6f6f6;padding:12px;border-radius:12px}
.log{white-space:pre-wrap;word-break:break-word;background:#111;color:#0f0;padding:12px;border-radius:12px;min-height:320px;font-family:ui-monospace,monospace}
pre{white-space:pre-wrap;word-break:break-word;background:#f6f6f6;padding:12px;border-radius:12px}
</style>
<script>
function upd(processed, total, success, failed, elapsed, line) {
  document.getElementById('processed').textContent = processed;
  document.getElementById('total').textContent = total;
  document.getElementById('success').textContent = success;
  document.getElementById('failed').textContent = failed;
  document.getElementById('elapsed').textContent = elapsed;
  if (line) {
    const el = document.getElementById('log');
    el.textContent += line + "\n";
    el.scrollTop = el.scrollHeight;
  }
}
</script>
</head>
<body>
<h1>Batch Progress</h1>
<p><a href="index.php">← Back</a> · <a href="health.php">Health</a><?php if (!env_flag('LOG_STDOUT', false)): ?> · <a href="logs.php">Logs</a><?php endif; ?></p>
<div class="grid">
  <div class="card">Processed: <strong id="processed">0</strong></div>
  <div class="card">Total: <strong id="total"><?= (int)count($rows) ?></strong></div>
  <div class="card">Success: <strong id="success">0</strong></div>
  <div class="card">Failed: <strong id="failed">0</strong></div>
  <div class="card">Elapsed: <strong id="elapsed">0.0s</strong></div>
  <div class="card">Mode: <strong><?= h($profileType) ?></strong></div>
  <div class="card">Dry run: <strong><?= $dryRun ? 'Yes' : 'No' ?></strong></div>
  <div class="card">Rows: <strong><?= (int)count($rows) ?></strong></div>
</div>
<div id="log" class="log"></div>
<?php flush(); ?>

<?php
foreach ($rows as $i => $r) {
    $processed++;
    $reservationId = $r['reservationId'];
    $profileId = $r['profileId'];
    $profileName = $r['profileName'] !== '' ? $r['profileName'] : ($profileType === 'Company' ? 'Company' : 'Travel Agent');

    $GLOBALS['logger']->info('batch.row.start', [
        'i' => $i + 1,
        'reservationId' => $reservationId,
        'profileId' => $profileId,
        'profileType' => $profileType,
    ]);

    try {
        if ($dryRun) {
            $payload = $client->buildReservationProfilePayload($reservationId, $profileId, $profileType, $profileName);
            $rowOut = [
                'reservationId' => $reservationId,
                'profileId' => $profileId,
                'profileType' => $profileType,
                'profileName' => $profileName,
                'dryRun' => true,
                'payload' => $payload,
            ];
        } else {
            $resp = $client->putReservationAttachProfile($reservationId, $profileId, $profileType, $profileName);
            $rowOut = [
                'reservationId' => $reservationId,
                'profileId' => $profileId,
                'profileType' => $profileType,
                'status' => $resp['status'],
                'body' => $resp['body'],
            ];
        }

        $success++;
        $out[] = $rowOut;
        $GLOBALS['logger']->info('batch.row.ok', [
            'reservationId' => $reservationId,
            'profileId' => $profileId,
            'profileType' => $profileType,
            'status' => $dryRun ? 0 : ($rowOut['status'] ?? 0),
        ]);

        $line = sprintf('[%d/%d] OK %s %s %s', $processed, count($rows), $profileType, $reservationId, $profileId);
    } catch (Throwable $e) {
        $failed++;
        $out[] = [
            'reservationId' => $reservationId,
            'profileId' => $profileId,
            'profileType' => $profileType,
            'error' => $e->getMessage(),
        ];
        $GLOBALS['logger']->error('batch.row.fail', [
            'reservationId' => $reservationId,
            'profileId' => $profileId,
            'profileType' => $profileType,
            'error' => $e->getMessage(),
        ]);

        $line = sprintf('[%d/%d] FAIL %s %s %s :: %s', $processed, count($rows), $profileType, $reservationId, $profileId, $e->getMessage());
    }

    $elapsed = number_format(microtime(true) - $start, 1) . 's';
    echo '<script>upd('
        . (int)$processed . ','
        . (int)count($rows) . ','
        . (int)$success . ','
        . (int)$failed . ','
        . json_encode($elapsed) . ','
        . json_encode($line)
        . ');</script>' . "\n";
    flush();
}

$GLOBALS['logger']->info('batch.end', [
    'rows' => count($rows),
    'dryRun' => $dryRun,
    'profileType' => $profileType,
    'success' => $success,
    'failed' => $failed,
]);
?>
<h2>Batch Result</h2>
<pre><?= h(json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?></pre>
</body>
</html>
