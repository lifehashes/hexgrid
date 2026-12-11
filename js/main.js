import {
  buildLocalFallbackSeedRecord,
  fetchDailySeedFromBackend,
  getCurrentUtcDateString
} from './seeds.js';
import {
  createWorldCanvasPatterns,
  createWorldState,
  GRID_CONFIG,
  innerHexPath,
  populateWorldFromSeeds,
  screenToHex,
  SQRT3,
  triggerRouteScan,
  unitHexPath
} from './world.js';
import { createHashminerController } from './hashminer.js';
import { createUiController } from './ui-overlays.js';
import { createAeonController } from './eon.js';

const RESOLVE_ENDPOINT_URL = 'php/ResolveMinute.php';
const HEX_STATE_ENDPOINT_URL = 'php/GetHexState.php';
const CATCHUP_MAX_MINUTES = 15;

const canvas = document.getElementById('hexCanvas');
const ctx = canvas.getContext('2d', { alpha: false });
const btnReset = document.getElementById('btn-reset');
const btnRouteScan = document.getElementById('btn-route-scan');
const scoreRedEl = document.getElementById('score-red-value');
const scoreCyanEl = document.getElementById('score-cyan-value');

const TONES = ['#0c131a', '#0e1720', '#101b26', '#0b1118', '#0f1923'];
const { terrainPatterns, resourcePatterns } = createWorldCanvasPatterns(ctx);

const FACTION_PALETTE = {
  red: {
    soiFill: 'rgba(239, 68, 68, 0.08)',
    soiStroke: 'rgba(239, 68, 68, 0.55)',
    directFill: 'rgba(239, 68, 68, 0.25)',
    directStroke: '#ef4444'
  },
  cyan: {
    soiFill: 'rgba(56, 189, 248, 0.08)',
    soiStroke: 'rgba(56, 189, 248, 0.55)',
    directFill: 'rgba(56, 189, 248, 0.25)',
    directStroke: '#38bdf8'
  },
  neutral: {
    soiFill: 'rgba(148, 163, 184, 0.08)',
    soiStroke: 'rgba(148, 163, 184, 0.55)',
    directFill: 'rgba(148, 163, 184, 0.25)',
    directStroke: '#94a3b8'
  }
};

function getFactionClaimStyle(faction, isDirect) {
  const pal = FACTION_PALETTE[faction] || FACTION_PALETTE.neutral;
  if (isDirect) {
    return {
      fill: pal.directFill,
      stroke: pal.directStroke,
      baseLineWidth: 2.5
    };
  }
  return {
    fill: pal.soiFill,
    stroke: pal.soiStroke,
    baseLineWidth: 0.95
  };
}

const AEON_ROMAN_TO_NUM = {
  I: 1,
  II: 2,
  III: 3,
  IV: 4,
  V: 5,
  VI: 6
};

// Matches HXGRD_LOOKUP_TERRAIN_UNLOCK: OPEN=I.1, ROUGH=III.1, DENSE=IV.1, INACCESSIBLE=V.2
const TERRAIN_UNLOCK_MIN = {
  0: { aeonNum: 1, age: 1 }, // OPEN
  1: { aeonNum: 3, age: 1 }, // ROUGH
  2: { aeonNum: 4, age: 1 }, // DENSE
  3: { aeonNum: 5, age: 2 }  // INACCESSIBLE
};

function isCurrentHexTerrainUnlocked(terrainType, activeAeon) {
  const req = TERRAIN_UNLOCK_MIN[Number(terrainType) || 0] || TERRAIN_UNLOCK_MIN[0];
  const curAeonNum = Number(
    activeAeon?.aeon_num ?? AEON_ROMAN_TO_NUM[String(activeAeon?.aeon_roman || 'I').toUpperCase()] ?? 1
  );
  const curAge = Number(activeAeon?.age ?? 1);

  if (curAeonNum !== req.aeonNum) {
    return curAeonNum > req.aeonNum;
  }
  return curAge >= req.age;
}

const world = createWorldState();
world.activeUtcDate = getCurrentUtcDateString();
world.lastResolutionResult = null;
world.latestResolvedMinute = null;
world.directClaimSet = new Set();

function updateFactionScoreTally() {
  let redScore = 0;
  let cyanScore = 0;

  for (const [hexIdx, faction] of world.factionMap.entries()) {
    const pts = world.directClaimSet.has(hexIdx) ? 5 : 1;
    if (faction === 'red') {
      redScore += pts;
    } else if (faction === 'cyan') {
      cyanScore += pts;
    }
  }

  world.factionScores = { red: redScore, cyan: cyanScore };

  if (scoreRedEl) {
    scoreRedEl.textContent = redScore.toLocaleString('en-US');
  }
  if (scoreCyanEl) {
    scoreCyanEl.textContent = cyanScore.toLocaleString('en-US');
  }
}

const camera = {
  camX: 0,
  camY: 0,
  zoom: 1,
  isDragging: false,
  dragStartX: 0,
  dragStartY: 0
};

const pointer = {
  hoveredHex: null,
  mouseScreenX: -1000,
  mouseScreenY: -1000
};

function getCurrentTimeIndex(now = new Date()) {
  return now.getUTCHours() * 60 + now.getUTCMinutes();
}

const eonController = createAeonController({ world });
let minerController = null;
let lastObservedRolloverMinute = null;
let pendingBidPromise = null;
let isCatchingUpMinutes = false;

world.onMinuteBidSubmit = async (payload) => {
  const req = fetch('php/SubmitBid.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload)
  }).then(async (res) => {
    const json = await res.json().catch(() => null);
    if (!res.ok || !json || !json.ok) {
      throw new Error(json && json.error ? json.error : `SubmitBid HTTP ${res.status}`);
    }
    return json;
  });

  pendingBidPromise = req;
  try {
    return await req;
  } finally {
    if (pendingBidPromise === req) {
      pendingBidPromise = null;
    }
  }
};

function applyClaimedHexesToWorld(claimedHexes) {
  if (!Array.isArray(claimedHexes) || claimedHexes.length === 0) return;

  for (const entry of claimedHexes) {
    const hexIdx = Number(entry.affected_hex_index);
    if (!Number.isInteger(hexIdx) || hexIdx < 0 || hexIdx >= world.total) continue;

    const rawFaction = String(entry.new_owner_faction || '').toLowerCase();
    if (rawFaction === 'red' || rawFaction === 'cyan' || rawFaction === 'neutral') {
      world.factionMap.set(hexIdx, rawFaction);
      const dist = entry.soi_distance !== undefined && entry.soi_distance !== null
        ? Number(entry.soi_distance)
        : 0;
      const claimType = String(entry.claim_type || '').toUpperCase();
      if (dist === 0 || claimType === 'DIRECT') {
        world.directClaimSet.add(hexIdx);
      } else {
        world.directClaimSet.delete(hexIdx);
      }
    }
  }

  updateFactionScoreTally();
  pointer.hoveredHex = screenToHex(world, camera, pointer.mouseScreenX, pointer.mouseScreenY);
  ui.updateTooltip();
}

async function syncHexStateFromBackend(utcDateStr) {
  try {
    const url = `${HEX_STATE_ENDPOINT_URL}?date=${encodeURIComponent(utcDateStr)}`;
    const resp = await fetch(url, {
      method: 'GET',
      headers: { 'Accept': 'application/json' },
      cache: 'no-store'
    });
    if (!resp.ok) {
      throw new Error(`GetHexState HTTP ${resp.status}`);
    }

    const data = await resp.json();
    if (!data || !data.ok || !Array.isArray(data.hexes)) {
      throw new Error(data && data.error ? data.error : 'Malformed GetHexState response');
    }

    world.factionMap.clear();
    world.directClaimSet.clear();
    for (const row of data.hexes) {
      const hexIdx = Number(row.hex_index);
      if (!Number.isInteger(hexIdx) || hexIdx < 0 || hexIdx >= world.total) continue;

      const rawFaction = String(row.owner_faction || '').toLowerCase();
      if (rawFaction === 'red' || rawFaction === 'cyan' || rawFaction === 'neutral') {
        world.factionMap.set(hexIdx, rawFaction);
        const claimType = String(row.claim_type || '').toUpperCase();
        if (!claimType || claimType === 'DIRECT') {
          world.directClaimSet.add(hexIdx);
        }
      }
    }

    if (data.latest_resolved_minute) {
      world.latestResolvedMinute = data.latest_resolved_minute;
    }

    world.activePlayerSummary = Array.isArray(data.player_summary)
      ? data.player_summary
      : [];

    updateFactionScoreTally();
    pointer.hoveredHex = screenToHex(world, camera, pointer.mouseScreenX, pointer.mouseScreenY);
    ui.updateTooltip();

    if (world.activeOverlay === 'CNT' || world.activeOverlay === 'PLY') {
      ui.renderOverlayPanel();
    }

    updateFactionScoreTally();
    pointer.hoveredHex = screenToHex(world, camera, pointer.mouseScreenX, pointer.mouseScreenY);
    ui.updateTooltip();

    if (world.activeOverlay === 'CNT') {
      ui.renderOverlayPanel();
    }

    return data;
  } catch (err) {
    console.warn(`[HexSync] Could not hydrate hex state for ${utcDateStr}:`, err);
    return null;
  }
}

async function resolveClosedMinute(seedDateUtc, minuteOfDay, { applyLocally = true } = {}) {
  if (pendingBidPromise) {
    try {
      await pendingBidPromise;
    } catch (err) {
      console.warn('[MinuteSync] Queued bid submission error before resolution:', err);
    }
  }

  const resp = await fetch(RESOLVE_ENDPOINT_URL, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      seed_date_utc: seedDateUtc,
      minute_of_day: minuteOfDay
    })
  });

  if (!resp.ok) {
    throw new Error(`ResolveMinute HTTP ${resp.status}`);
  }

  const data = await resp.json();
  if (!data || !data.ok) {
    throw new Error(data && data.error ? data.error : 'Malformed ResolveMinute response');
  }

  world.lastResolutionResult = data;
  if (applyLocally) {
    applyClaimedHexesToWorld(data.claimed_hexes);
  }

  if (world.activeOverlay === 'CNT') {
    ui.renderOverlayPanel();
  }

  return data;
}

async function catchUpUnresolvedMinutes(utcDateStr, now = new Date()) {
  if (isCatchingUpMinutes) return;
  if (getCurrentUtcDateString(now) !== utcDateStr) return;

  const currentMinute = getCurrentTimeIndex(now);
  if (currentMinute <= 0) return;

  isCatchingUpMinutes = true;
  try {
    const startMinute = Math.max(0, currentMinute - CATCHUP_MAX_MINUTES);
    let resolvedAny = false;

    for (let m = startMinute; m < currentMinute; m++) {
      try {
        const res = await resolveClosedMinute(utcDateStr, m, { applyLocally: false });
        if (res && !res.already_resolved) {
          resolvedAny = true;
        }
      } catch (err) {
        console.warn(`[MinuteCatchup] Minute ${m} on ${utcDateStr} skipped:`, err);
      }
    }

    if (resolvedAny) {
      await syncHexStateFromBackend(utcDateStr);
    }
  } finally {
    isCatchingUpMinutes = false;
  }
}

const ui = createUiController({
  world,
  pointer,
  eonController,
  getCurrentTimeIndex,
  isPoolTooltipActive: () => Boolean(minerController && minerController.state.hoveredPoolEntry)
});

minerController = createHashminerController({ world, ui });

function resizeCanvas() {
  const dpr = window.devicePixelRatio || 1;
  canvas.width = window.innerWidth * dpr;
  canvas.height = window.innerHeight * dpr;
  ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
}

function fitGridToScreen() {
  const { cols, rows, hexRadius } = world;
  const hexW = SQRT3 * hexRadius;
  const hexH = 1.5 * hexRadius;

  const worldW = (cols + 0.5) * hexW;
  const worldH = rows * hexH + 0.5 * hexRadius;

  const padding = 48;
  const scaleX = (window.innerWidth - padding * 2) / worldW;
  const scaleY = (window.innerHeight - padding * 2) / worldH;
  camera.zoom = Math.min(scaleX, scaleY);

  camera.camX = (window.innerWidth - worldW * camera.zoom) * 0.5;
  camera.camY = (window.innerHeight - worldH * camera.zoom) * 0.5;
  ui.zoomReadoutEl.textContent = `${Math.round(camera.zoom * 100)}%`;
}

async function applyDailySeedForUtcDate(utcDateStr) {
  world.activeUtcDate = utcDateStr;
  world.latestResolvedMinute = null;
  if (world.activeOverlay === 'EON') {
    ui.renderOverlayPanel();
  }

  await eonController.refreshSchedule(utcDateStr);

  let record;
  try {
    record = await fetchDailySeedFromBackend(utcDateStr);
  } catch (err) {
    console.warn(`[DailySeed] Falling back to deterministic local seed for ${utcDateStr}:`, err);
    record = buildLocalFallbackSeedRecord(utcDateStr);
  }

  world.activeSeedState = record;
  if (world.activeOverlay === 'EON' || world.activeOverlay === 'SED') {
    ui.renderOverlayPanel();
  }
  world.factionMap.clear();
  world.directClaimSet.clear();
  populateWorldFromSeeds(world, record);
  updateFactionScoreTally();
  await syncHexStateFromBackend(utcDateStr);
  await catchUpUnresolvedMinutes(utcDateStr, new Date());
  ui.updateFactionMatchupDisplay();
  pointer.hoveredHex = screenToHex(world, camera, pointer.mouseScreenX, pointer.mouseScreenY);
  ui.updateTooltip();
}

function handleMinuteRollover(now, activeUtcDate) {
  const currentMinute = getCurrentTimeIndex(now);
  if (lastObservedRolloverMinute === null) {
    lastObservedRolloverMinute = currentMinute;
    if (minerController && typeof minerController.tickMinuteBoundary === 'function') {
      minerController.tickMinuteBoundary(now);
    }
    return;
  }

  if (currentMinute !== lastObservedRolloverMinute) {
    const closedMinute = lastObservedRolloverMinute;
    lastObservedRolloverMinute = currentMinute;

    const seedDateUtc = (world.activeSeedState && world.activeSeedState.seed_date_utc)
      ? world.activeSeedState.seed_date_utc
      : activeUtcDate;

    if (minerController && typeof minerController.tickMinuteBoundary === 'function') {
      minerController.tickMinuteBoundary(now);
    }

    resolveClosedMinute(seedDateUtc, closedMinute).catch((err) => {
      console.warn(`[MinuteSync] Failed to resolve UTC minute ${closedMinute} on ${seedDateUtc}:`, err);
    });
  }
}

function updateUTCClockDisplay() {
  const now = new Date();
  const hh = String(now.getUTCHours()).padStart(2, '0');
  const mm = String(now.getUTCMinutes()).padStart(2, '0');
  const ss = String(now.getUTCSeconds()).padStart(2, '0');
  ui.utcClockEl.textContent = `${hh}:${mm}:${ss} UTC`;

  const currentUtcDate = getCurrentUtcDateString(now);
  if (currentUtcDate !== world.activeUtcDate) {
    applyDailySeedForUtcDate(currentUtcDate);
  }

  handleMinuteRollover(now, currentUtcDate);

  const ageChanged = eonController.syncClock(now);
  if (world.activeOverlay === 'EON' && ageChanged) {
    ui.renderOverlayPanel();
  } else if (world.activeOverlay === 'EON') {
    const cdEl = document.querySelector('#overlay-panel-body .eon-countdown');
    if (cdEl) {
      const rem = Math.max(0, Math.floor(eonController.state.active.remaining_seconds));
      const cmm = String(Math.floor(rem / 60)).padStart(2, '0');
      const css = String(rem % 60).padStart(2, '0');
      cdEl.textContent = `-${cmm}:${css}`;
    }
  }
}

function render() {
  updateUTCClockDisplay();

  const { cols, rows, hexRadius, terrainMap, resourceData, activeResourceFilters, routes, factionMap, inverseRandomMapping } = world;
  const { camX, camY, zoom } = camera;

  const nowTime = performance.now();
  const w = window.innerWidth;
  const h = window.innerHeight;

  ctx.fillStyle = '#070a0d';
  ctx.fillRect(0, 0, w, h);

  const hexW = SQRT3 * hexRadius;
  const hexH = 1.5 * hexRadius;

  const worldLeft = -camX / zoom;
  const worldTop = -camY / zoom;
  const worldRight = (w - camX) / zoom;
  const worldBottom = (h - camY) / zoom;

  const minCol = Math.max(0, Math.floor(worldLeft / hexW) - 2);
  const maxCol = Math.min(cols - 1, Math.ceil(worldRight / hexW) + 2);
  const minRow = Math.max(0, Math.floor(worldTop / hexH) - 2);
  const maxRow = Math.min(rows - 1, Math.ceil(worldBottom / hexH) + 2);

  const drawRadius = hexRadius + 0.5 / zoom;

  ctx.save();
  ctx.translate(camX, camY);
  ctx.scale(zoom, zoom);

  const buckets = [[], [], [], [], []];
  const terrainBuckets = [[], [], [], []];
  const visibleResources = [];

  const hasActiveResFilters = activeResourceFilters.size > 0;

  for (let r = minRow; r <= maxRow; r++) {
    const rowOffset = (r & 1) ? hexW * 0.5 : 0;
    const cy = r * hexH;
    const rowBase = r * cols;
    for (let c = minCol; c <= maxCol; c++) {
      const cx = c * hexW + rowOffset;
      const toneIdx = ((r * 3 + (c % 5)) % 5 + 5) % 5;
      buckets[toneIdx].push(cx, cy);

      const gridIdx = rowBase + c;
      const tType = terrainMap[gridIdx];
      if (tType > 0) {
        terrainBuckets[tType].push(cx, cy);
      }

      if (hasActiveResFilters) {
        const packedRes = resourceData[gridIdx];
        if (packedRes > 0) {
          const resId = packedRes >> 2;
          if (activeResourceFilters.has(resId)) {
            visibleResources.push(cx, cy, resId, packedRes & 3);
          }
        }
      }
    }
  }

  for (let b = 0; b < buckets.length; b++) {
    const coords = buckets[b];
    if (coords.length === 0) continue;

    ctx.fillStyle = TONES[b];
    for (let i = 0; i < coords.length; i += 2) {
      ctx.save();
      ctx.translate(coords[i], coords[i + 1]);
      ctx.scale(drawRadius, drawRadius);
      ctx.fill(unitHexPath);
      ctx.restore();
    }
  }

  for (let t = 1; t <= 3; t++) {
    const coords = terrainBuckets[t];
    if (coords.length === 0) continue;

    const pat = terrainPatterns[t];
    if (pat && pat.setTransform) {
      pat.setTransform(new DOMMatrix().scale(1 / hexRadius, 1 / hexRadius));
    }
    ctx.fillStyle = pat;

    for (let i = 0; i < coords.length; i += 2) {
      ctx.save();
      ctx.translate(coords[i], coords[i + 1]);
      ctx.scale(hexRadius, hexRadius);
      ctx.fill(unitHexPath);
      ctx.restore();
    }
  }

  if (visibleResources.length > 0) {
    const invScaleMatrix = new DOMMatrix().scale(1 / hexRadius, 1 / hexRadius);
    for (let i = 0; i < visibleResources.length; i += 4) {
      const cx = visibleResources[i];
      const cy = visibleResources[i + 1];
      const resId = visibleResources[i + 2];
      const tier = visibleResources[i + 3];

      const pat = resourcePatterns[resId][tier];
      if (pat && pat.setTransform) {
        pat.setTransform(invScaleMatrix);
      }

      ctx.save();
      ctx.translate(cx, cy);
      ctx.scale(hexRadius, hexRadius);
      ctx.fillStyle = pat;
      ctx.fill(innerHexPath);
      ctx.restore();
    }
  }

  routes.forEach(route => {
    if (route.path.length < 2) return;
    ctx.save();
    ctx.lineWidth = Math.max(1.8 / zoom, 0.4);
    ctx.strokeStyle = route.faction === 'red' ? '#ef4444' : (route.faction === 'cyan' ? '#38bdf8' : '#94a3b8');
    ctx.shadowColor = ctx.strokeStyle;
    ctx.shadowBlur = 6;

    ctx.beginPath();
    for (let k = 0; k < route.path.length; k++) {
      const idx = route.path[k];
      const r = Math.floor(idx / cols);
      const c = idx % cols;
      const rowOffset = (r & 1) ? hexW * 0.5 : 0;
      const cx = c * hexW + rowOffset;
      const cy = r * hexH;

      if (k === 0) ctx.moveTo(cx, cy);
      else ctx.lineTo(cx, cy);
    }
    ctx.stroke();
    ctx.restore();
  });

  // Pass 1: Soft Sphere of Influence hexes
  for (let r = minRow; r <= maxRow; r++) {
    const rowOffset = (r & 1) ? hexW * 0.5 : 0;
    const cy = r * hexH;
    for (let c = minCol; c <= maxCol; c++) {
      const gridIdx = r * cols + c;
      const faction = factionMap.get(gridIdx);
      if (!faction || world.directClaimSet.has(gridIdx)) continue;

      const style = getFactionClaimStyle(faction, false);
      const cx = c * hexW + rowOffset;
      ctx.save();
      ctx.translate(cx, cy);
      ctx.scale(hexRadius, hexRadius);
      ctx.fillStyle = style.fill;
      ctx.strokeStyle = style.stroke;
      ctx.fill(unitHexPath);
      ctx.lineWidth = Math.max(style.baseLineWidth / (hexRadius * zoom), 0.15);
      ctx.stroke(unitHexPath);
      ctx.restore();
    }
  }

  // Pass 2: Directly awarded hexes (prominent border & stronger fill)
  for (let r = minRow; r <= maxRow; r++) {
    const rowOffset = (r & 1) ? hexW * 0.5 : 0;
    const cy = r * hexH;
    for (let c = minCol; c <= maxCol; c++) {
      const gridIdx = r * cols + c;
      const faction = factionMap.get(gridIdx);
      if (!faction || !world.directClaimSet.has(gridIdx)) continue;

      const style = getFactionClaimStyle(faction, true);
      const cx = c * hexW + rowOffset;
      ctx.save();
      ctx.translate(cx, cy);
      ctx.scale(hexRadius, hexRadius);
      ctx.fillStyle = style.fill;
      ctx.strokeStyle = style.stroke;
      ctx.fill(unitHexPath);
      ctx.lineWidth = Math.max(style.baseLineWidth / (hexRadius * zoom), 0.3);
      ctx.stroke(unitHexPath);
      ctx.restore();
    }
  }

  const currentTimeIndex = getCurrentTimeIndex();
  const nextTimeIndex = (currentTimeIndex + 1) % GRID_CONFIG.total;

  function getHexCoord(timeIdx) {
    const targetGridIdx = inverseRandomMapping[timeIdx];
    if (targetGridIdx !== undefined && targetGridIdx >= 0 && targetGridIdx < GRID_CONFIG.total) {
      const r = Math.floor(targetGridIdx / cols);
      const c = targetGridIdx % cols;
      const rowOffset = (r & 1) ? hexW * 0.5 : 0;
      return { cx: c * hexW + rowOffset, cy: r * hexH };
    }
    return null;
  }

  const nextCoord = getHexCoord(nextTimeIndex);
  if (nextCoord) {
    const pulse = 0.5 + 0.5 * Math.sin(nowTime * 0.0025);
    const dynamicScale = hexRadius * (1.0 + 0.025 * pulse);
    const dynamicAlpha = 0.12 + 0.18 * pulse;

    ctx.save();
    ctx.translate(nextCoord.cx, nextCoord.cy);
    ctx.scale(dynamicScale, dynamicScale);
    ctx.fillStyle = `rgba(217, 119, 6, ${dynamicAlpha})`;
    ctx.fill(unitHexPath);

    ctx.lineWidth = Math.max(1.0 / (dynamicScale * zoom), 0.35);
    ctx.strokeStyle = '#d97706';
    ctx.setLineDash([]);
    ctx.stroke(unitHexPath);
    ctx.restore();
  }

  const currentTargetGridIdx = inverseRandomMapping[currentTimeIndex];
  const currentCoord = getHexCoord(currentTimeIndex);
  if (currentCoord) {
    const currentTerrain = (currentTargetGridIdx !== undefined && currentTargetGridIdx >= 0)
      ? (terrainMap[currentTargetGridIdx] ?? 0)
      : 0;
    const isUnlocked = isCurrentHexTerrainUnlocked(currentTerrain, eonController.state.active);

    ctx.save();
    ctx.translate(currentCoord.cx, currentCoord.cy);
    ctx.scale(hexRadius, hexRadius);

    // Keep the gold rotating/marching current-minute marker
    ctx.fillStyle = 'rgba(234, 179, 8, 0.22)';
    ctx.fill(unitHexPath);

    ctx.lineWidth = Math.max(1.2 / (hexRadius * zoom), 0.35);
    ctx.strokeStyle = '#eab308';
    const dashLen = 3 / zoom;
    const gapLen = 2 / zoom;
    ctx.setLineDash([dashLen, gapLen]);
    ctx.lineDashOffset = -(nowTime * 0.008);
    ctx.stroke(unitHexPath);

    // Overlay a bold gold X when the current hex's terrain is locked in this Aeon/Age
    if (!isUnlocked) {
      ctx.setLineDash([]);
      ctx.lineCap = 'round';
      ctx.lineWidth = Math.max(2.6 / (hexRadius * zoom), 0.14);
      ctx.strokeStyle = '#eab308';
      ctx.beginPath();
      ctx.moveTo(-0.26, -0.26);
      ctx.lineTo(0.26, 0.26);
      ctx.moveTo(0.26, -0.26);
      ctx.lineTo(-0.26, 0.26);
      ctx.stroke();
    }

    ctx.restore();
  }

  if (pointer.hoveredHex) {
    const { col, row } = pointer.hoveredHex;
    const rowOffset = (row & 1) ? hexW * 0.5 : 0;
    const cx = col * hexW + rowOffset;
    const cy = row * hexH;

    ctx.save();
    ctx.translate(cx, cy);
    ctx.scale(hexRadius, hexRadius);
    ctx.fillStyle = 'rgba(255, 255, 255, 0.12)';
    ctx.fill(unitHexPath);
    ctx.lineWidth = Math.max(1.0 / (hexRadius * zoom), 0.1);
    ctx.strokeStyle = '#ffffff';
    ctx.setLineDash([]);
    ctx.stroke(unitHexPath);
    ctx.restore();
  }

  ctx.restore();
  requestAnimationFrame(render);
}

btnReset.addEventListener('click', fitGridToScreen);
btnRouteScan.addEventListener('click', () => triggerRouteScan(world));

canvas.addEventListener('mousedown', (e) => {
  if (e.button !== 0) return;
  camera.isDragging = true;
  camera.dragStartX = e.clientX - camera.camX;
  camera.dragStartY = e.clientY - camera.camY;
});

window.addEventListener('mouseup', () => {
  camera.isDragging = false;
});

window.addEventListener('mousemove', (e) => {
  pointer.mouseScreenX = e.clientX;
  pointer.mouseScreenY = e.clientY;

  if (camera.isDragging) {
    camera.camX = e.clientX - camera.dragStartX;
    camera.camY = e.clientY - camera.dragStartY;
  }

  const hit = screenToHex(world, camera, e.clientX, e.clientY);
  const changed =
    (hit === null && pointer.hoveredHex !== null) ||
    (hit !== null && pointer.hoveredHex === null) ||
    (hit !== null && pointer.hoveredHex !== null && hit.index !== pointer.hoveredHex.index);

  if (changed) {
    pointer.hoveredHex = hit;
  }

  ui.updateTooltip();
});

canvas.addEventListener('dblclick', (e) => {
  if (e.button !== 0) return;
  const hit = screenToHex(world, camera, e.clientX, e.clientY);
  if (!hit) return;

  const gridIdx = hit.index;
  const currentAssignment = world.factionMap.get(gridIdx);

  if (currentAssignment === world.currentFaction) {
    world.factionMap.delete(gridIdx);
    world.directClaimSet.delete(gridIdx);
  } else {
    world.factionMap.set(gridIdx, world.currentFaction);
    world.directClaimSet.add(gridIdx);
  }

  updateFactionScoreTally();
  pointer.hoveredHex = screenToHex(world, camera, e.clientX, e.clientY);
  ui.updateTooltip();
});

canvas.addEventListener('mouseleave', () => {
  pointer.hoveredHex = null;
  if (!minerController.state.hoveredPoolEntry) {
    ui.tooltip.classList.remove('visible');
  }
});

canvas.addEventListener('wheel', (e) => {
  e.preventDefault();
  const zoomFactor = e.deltaY < 0 ? 1.15 : 1 / 1.15;
  const newZoom = Math.min(Math.max(camera.zoom * zoomFactor, 0.25), 28);

  camera.camX = e.clientX - (e.clientX - camera.camX) * (newZoom / camera.zoom);
  camera.camY = e.clientY - (e.clientY - camera.camY) * (newZoom / camera.zoom);
  camera.zoom = newZoom;

  ui.zoomReadoutEl.textContent = `${Math.round(camera.zoom * 100)}%`;

  pointer.hoveredHex = screenToHex(world, camera, e.clientX, e.clientY);
  ui.updateTooltip();
}, { passive: false });

window.addEventListener('resize', () => {
  resizeCanvas();
});

document.addEventListener('visibilitychange', () => {
  if (document.visibilityState === 'visible' && world.activeUtcDate) {
    syncHexStateFromBackend(world.activeUtcDate).then(() => {
      catchUpUnresolvedMinutes(world.activeUtcDate, new Date());
    });
  }
});

function initWorld() {
  ui.init();
  const initialRecord = buildLocalFallbackSeedRecord(world.activeUtcDate);
  world.activeSeedState = initialRecord;
  populateWorldFromSeeds(world, initialRecord);
  updateFactionScoreTally();
  ui.updateFactionMatchupDisplay();
  applyDailySeedForUtcDate(world.activeUtcDate);
  window.__HXGRD_WORLD__ = world;
}

initWorld();
resizeCanvas();
fitGridToScreen();
requestAnimationFrame(render);

setInterval(() => {
  minerController.runMinerBatch(16);
}, 90);