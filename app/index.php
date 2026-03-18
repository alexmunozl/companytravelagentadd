<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
auth_require_login();

function h(string $v): string { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width,initial-scale=1" />
<title>OHIP Batch Profile Attach</title>
<style>
body{font-family:system-ui;margin:24px;max-width:1100px}
input,select{width:100%;padding:10px;box-sizing:border-box;margin-top:6px}
label{display:block;margin-top:12px;font-weight:600}
.row{display:flex;gap:16px;flex-wrap:wrap}.col{flex:1;min-width:260px}
.btn{margin-top:12px;padding:10px 14px;cursor:pointer;font-weight:700}
.hint{color:#555;font-size:13px}
code{background:#f6f6f6;padding:2px 6px;border-radius:6px}
.box{background:#f8f8f8;padding:14px;border-radius:12px;margin-top:12px}
</style>
</head>
<body>
<h1>Batch attach Reservation Profiles</h1>
<p class="hint">
  <a href="settings.php">Settings</a>
  · <a href="health.php">Health</a> · <a href="logout.php">Logout</a> · <a href="test-token.php">Test token</a>
  · <a href="test-put.php?dry=1&reservationId=R&profileId=P&profileType=Company">Test Company PUT</a>
  · <a href="test-put.php?dry=1&reservationId=R&profileId=P&profileType=TravelAgent">Test TravelAgent PUT</a>
  <?php if (!env_flag('LOG_STDOUT', false)): ?>
    · <a href="logs.php">Logs</a>
  <?php endif; ?>
</p>

<div class="box">
  <strong>CSV headers</strong>
  <p class="hint">
    Preferred: <code>reservationId</code>, <code>profileId</code>, optional <code>profileName</code>.<br>
    Also accepted for compatibility: <code>companyProfileId</code>, <code>travelAgentProfileId</code>, <code>companyName</code>, <code>travelAgentName</code>.
  </p>
</div>

<form method="post" action="update.php" enctype="multipart/form-data">
  <div class="row">
    <div class="col">
      <label>Update type</label>
      <select name="profile_type">
        <option value="Company">Company</option>
        <option value="TravelAgent">Travel Agent</option>
      </select>
    </div>
    <div class="col">
      <label>Dry run</label>
      <select name="dry_run">
        <option value="1">Yes</option>
        <option value="0">No</option>
      </select>
    </div>
    <div class="col">
      <label>CSV file</label>
      <input type="file" name="csv" accept=".csv,text/csv" required />
      <p class="hint">Use the generic template for both Company and Travel Agent updates.</p>
    </div>
  </div>

  <button class="btn" type="submit">Run batch</button>
</form>
<hr style="margin:18px 0">
<p class="hint">APP_VERSION: <code><?php echo htmlspecialchars(trim(@file_get_contents(__DIR__ . '/VERSION.txt'))); ?></code></p>
</body>
</html>
