<?php
require_once __DIR__ . '/php/hxgrd_auth.php';

$auth = hxgrd_get_auth_state('hexgrid.php');
if ($auth['authenticated']) {
    hxgrd_log_visit_if_authenticated($pdo, 'CHRONOHEX');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>ChronoHex // Temporal Tessellation Viewport</title>
  <link rel="stylesheet" href="styles.css">
  <style>
    .spectator-bid-gate {
      width: 100%;
      margin-top: 4px;
      padding: 5px 8px;
      border: 1px dashed rgba(234, 179, 8, 0.45);
      background: rgba(234, 179, 8, 0.06);
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
      font-size: 10px;
      letter-spacing: 0.05em;
    }
    .spectator-bid-label {
      color: var(--text-dim, #94a3b8);
    }
    .spectator-login-link {
      color: #eab308;
      text-decoration: none;
      font-weight: 700;
      white-space: nowrap;
      padding: 2px 6px;
      border: 1px solid rgba(234, 179, 8, 0.55);
      background: rgba(234, 179, 8, 0.12);
    }
    .spectator-login-link:hover {
      background: rgba(234, 179, 8, 0.24);
      color: #fde047;
    }
  </style>
  <script>
    window.__HXGRD_AUTH__ = <?php echo json_encode([
      'authenticated' => $auth['authenticated'],
      'username'      => $auth['username'],
      'logoutUrl'     => 'php/hxgrd_auth.php?action=logout',
      'loginUrl'      => $auth['login_url']
    ], JSON_UNESCAPED_SLASHES); ?>;
  </script>
</head>
<body>
  <div class="hud">
    <div class="hud-header">
      <span class="title">CHRONOHEX // GRID</span>
      <div style="display: flex; align-items: center; gap: 6px;">
        <span id="grid-stats">48 &times; 30 (1,440)</span>
        <button id="btn-reset" class="btn-fit" title="Reset Camera">FIT</button>
      </div>
    </div>

    <div class="hud-header" style="border-bottom: none; padding-bottom: 0;">
      <span class="hud-section-label">UTC Time</span>
      <span id="utc-clock" class="utc-clock">00:00:00 UTC</span>
    </div>

    <div class="faction-matchup" id="daily-faction-matchup" aria-live="polite">
      <span id="matchup-red-designation" class="faction-matchup-red">SYNCING</span>
      <span class="faction-matchup-vs">vs</span>
      <span id="matchup-cyan-designation" class="faction-matchup-cyan">SYNCING</span>
    </div>

    <div class="faction-matchup" id="faction-score-tally" aria-live="polite" style="margin-top: -2px; padding-top: 4px; padding-bottom: 4px;">
      <span id="score-red-value" class="faction-matchup-red">0</span>
      <span class="faction-matchup-vs">:</span>
      <span id="score-cyan-value" class="faction-matchup-cyan">0</span>
    </div>

    <div class="hud-section-header">
      <span class="hud-section-label">Active Faction</span>
    </div>
    <div class="mode-switch">
      <button id="btn-fac-red" class="faction-red" data-faction="red">RED</button>
      <button id="btn-fac-neutral" class="faction-neutral active" data-faction="neutral">NEUTRAL</button>
      <button id="btn-fac-cyan" class="faction-cyan" data-faction="cyan">CYAN</button>
    </div>

    <div class="hud-section-header">
      <span class="hud-section-label">Hashminer // S.G.P.I.</span>
      <span id="miner-date-tag" class="hud-section-label" style="color: var(--gold);">UTC</span>
    </div>
    <div class="miner-box">
      <div class="miner-nodes">
        <div class="miner-node">
          <span class="miner-node-label">Seeker (16&times;16)</span>
          <canvas id="seekerCanvas" class="miner-canvas" width="112" height="112"></canvas>
          <span id="seeker-status" class="miner-node-sub">H:00000000</span>
        </div>
        <div class="miner-node">
          <span class="miner-node-label">Explorer (B3/S23)</span>
          <canvas id="explorerCanvas" class="miner-canvas" width="112" height="112"></canvas>
          <span id="explorer-status" class="miner-node-sub">G:0 &bull; P:0</span>
        </div>
      </div>
      <div class="miner-controls">
        <button id="btn-miner-toggle" class="miner-btn-toggle running">PAUSE</button>
        <button id="btn-miner-clear" class="miner-btn-toggle" title="Clear Candidate Pool">CLEAR</button>
        <span id="miner-rate" class="miner-rate">0 h/s &bull; 0 hits</span>
      </div>
      <?php if ($auth['authenticated']): ?>
        <div class="miner-controls" id="bid-controls-row" style="margin-top: 4px;">
          <button id="btn-bid-lock" class="miner-btn-toggle" title="Lock Selected Glyph for Current Minute">LOCK BID</button>
          <button id="btn-bid-auto" class="miner-btn-toggle" title="Auto-Select Top SGPI Glyph Each Minute">AUTO: OFF</button>
          <span id="bid-queue-status" class="miner-rate">NO BID QUEUED</span>
        </div>
      <?php else: ?>
        <div class="spectator-bid-gate" id="spectator-bid-gate">
          <span class="spectator-bid-label">SPECTATOR // LOGIN REQUIRED TO BID</span>
          <a class="spectator-login-link" href="<?php echo htmlspecialchars($auth['login_url'], ENT_QUOTES); ?>">[ LOG IN ]</a>
        </div>
      <?php endif; ?>
      <div id="candidate-pool" class="candidate-pool" aria-label="SGPI Candidate Pool (2x5)"></div>
    </div>

    <div class="hud-section-header">
      <span class="hud-section-label">Logistics</span>
    </div>
    <button id="btn-route-scan" class="btn-action">ROUTE SCAN [COMPUTE]</button>

    <div class="hud-section-header">
      <span class="hud-section-label">Resource Scanners</span>
      <div class="hud-mini-actions">
        <span id="btn-res-all" class="hud-mini-link">ALL</span>
        <span style="color: var(--border);">|</span>
        <span id="btn-res-none" class="hud-mini-link">NONE</span>
      </div>
    </div>
    <div class="resource-grid" id="resource-toggles"></div>

    <div class="hud-section-header">
      <span class="hud-section-label">Info Overlays</span>
      <span id="active-overlay-readout" class="hud-section-label" style="color: var(--accent);">NONE</span>
    </div>
    <div class="overlay-dock" id="overlay-toggles">
      <button class="overlay-btn" data-overlay="USR" title="User Session & Logout">USR</button>
      <button class="overlay-btn" data-overlay="SED" title="Seed & Entropy Telemetry">SED</button>
      <button class="overlay-btn" data-overlay="CNT" title="Contention & Bidding">CNT</button>
      <button class="overlay-btn" data-overlay="MKT" title="Neutral Market & Options">MKT</button>
      <button class="overlay-btn" data-overlay="POL" title="Faction Politics & Votes">POL</button>
      <button class="overlay-btn" data-overlay="PRJ" title="Alliance Mega-Project">PRJ</button>
      <button class="overlay-btn" data-overlay="EON" title="Eon & Age Timeline">EON</button>
      <button class="overlay-btn" data-overlay="PLY" title="Daily Player Activity & Faction Standings">PLY</button>
    </div>

    <div class="hud-meta" style="margin-top: 2px; border-top: 1px solid var(--border); padding-top: 6px;">
      <span>DBL-CLICK: CLAIM &bull; DRAG: PAN</span>
      <span id="zoom-readout">100%</span>
    </div>
  </div>

  <div id="overlay-panel" class="overlay-panel" aria-live="polite">
    <div class="hud-header" style="padding-bottom: 6px; margin-bottom: 2px;">
      <span id="overlay-panel-title" class="title">OVERLAY // NONE</span>
      <button id="btn-close-overlay" class="btn-fit" title="Close Overlay">ESC / X</button>
    </div>
    <div id="overlay-panel-body"></div>
  </div>

  <div id="tooltip"></div>
  <canvas id="hexCanvas"></canvas>

  <script type="module" src="js/main.js"></script>
</body>
</html>