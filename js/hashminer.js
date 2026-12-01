import { getCurrentUtcDateString, getUtcDatePatterns } from './seeds.js';

const TORUS_SIZE = 16;
const TORUS_CELLS = TORUS_SIZE * TORUS_SIZE; // 256
const EXPLORER_MAX_GENS = 10000;
const MAX_CANDIDATE_POOL = 10; // Two columns of five slots

export function compareSgpi(a, b) {
  if (a.suite !== b.suite) return a.suite - b.suite;
  if (a.generations !== b.generations) return a.generations - b.generations;
  if (a.peak !== b.peak) return b.peak - a.peak; // lowest P wins
  if (a.index !== b.index) return a.index - b.index;
  return 0;
}

export function generateRandomSoup256() {
  const bytes = new Uint8Array(32);
  if (window.crypto && window.crypto.getRandomValues) {
    window.crypto.getRandomValues(bytes);
  } else {
    for (let i = 0; i < 32; i++) bytes[i] = Math.floor(Math.random() * 256);
  }
  const cells = new Uint8Array(TORUS_CELLS);
  let binaryStr = '';
  for (let idx = 0; idx < TORUS_CELLS; idx++) {
    const bit = (bytes[idx >> 3] >> (7 - (idx & 7))) & 1;
    cells[idx] = bit;
    binaryStr += bit ? '1' : '0';
  }
  return { cells, binaryStr };
}

export async function sha256Hex(message) {
  const enc = new TextEncoder().encode(message);
  if (window.crypto && window.crypto.subtle) {
    const digest = await window.crypto.subtle.digest('SHA-256', enc);
    const view = new Uint8Array(digest);
    let out = '';
    for (let i = 0; i < view.length; i++) {
      out += view[i].toString(16).padStart(2, '0');
    }
    return out;
  }
  return sha256FallbackHex(enc);
}

function sha256FallbackHex(bytes) {
  const K = new Uint32Array([
    0x428a2f98, 0x71374491, 0xb5c0fbcf, 0xe9b5dba5, 0x3956c25b, 0x59f111f1, 0x923f82a4, 0xab1c5ed5,
    0xd807aa98, 0x12835b01, 0x243185be, 0x550c7dc3, 0x72be5d74, 0x80deb1fe, 0x9bdc06a7, 0xc19bf174,
    0xe49b69c1, 0xefbe4786, 0x0fc19dc6, 0x240ca1cc, 0x2de92c6f, 0x4a7484aa, 0x5cb0a9dc, 0x76f988da,
    0x983e5152, 0xa831c66d, 0xb00327c8, 0xbf597fc7, 0xc6e00bf3, 0xd5a79147, 0x06ca6351, 0x14292967,
    0x27b70a85, 0x2e1b2138, 0x4d2c6dfc, 0x53380d13, 0x650a7354, 0x766a0abb, 0x81c2c92e, 0x92722c85,
    0xa2bfe8a1, 0xa81a664b, 0xc24b8b70, 0xc76c51a3, 0xd192e819, 0xd6990624, 0xf40e3585, 0x106aa070,
    0x19a4c116, 0x1e376c08, 0x2748774c, 0x34b0bcb5, 0x391c0cb3, 0x4ed8aa4a, 0x5b9cca4f, 0x682e6ff3,
    0x748f82ee, 0x78a5636f, 0x84c87814, 0x8cc70208, 0x90befffa, 0xa4506ceb, 0xbef9a3f7, 0xc67178f2
  ]);
  const rotr = (x, n) => (x >>> n) | (x << (32 - n));
  const bitLen = bytes.length * 8;
  const paddedLen = Math.ceil((bytes.length + 9) / 64) * 64;
  const msg = new Uint8Array(paddedLen);
  msg.set(bytes);
  msg[bytes.length] = 0x80;
  const view = new DataView(msg.buffer);
  view.setUint32(paddedLen - 4, bitLen >>> 0, false);

  let h0 = 0x6a09e667, h1 = 0xbb67ae85, h2 = 0x3c6ef372, h3 = 0xa54ff53a;
  let h4 = 0x510e527f, h5 = 0x9b05688c, h6 = 0x1f83d9ab, h7 = 0x5be0cd19;
  const w = new Uint32Array(64);

  for (let off = 0; off < paddedLen; off += 64) {
    for (let i = 0; i < 16; i++) w[i] = view.getUint32(off + i * 4, false);
    for (let i = 16; i < 64; i++) {
      const s0 = rotr(w[i - 15], 7) ^ rotr(w[i - 15], 18) ^ (w[i - 15] >>> 3);
      const s1 = rotr(w[i - 2], 17) ^ rotr(w[i - 2], 19) ^ (w[i - 2] >>> 10);
      w[i] = (w[i - 16] + s0 + w[i - 7] + s1) >>> 0;
    }
    let a = h0, b = h1, c = h2, d = h3, e = h4, f = h5, g = h6, h = h7;
    for (let i = 0; i < 64; i++) {
      const S1 = rotr(e, 6) ^ rotr(e, 11) ^ rotr(e, 25);
      const ch = (e & f) ^ (~e & g);
      const temp1 = (h + S1 + ch + K[i] + w[i]) >>> 0;
      const S0 = rotr(a, 2) ^ rotr(a, 13) ^ rotr(a, 22);
      const maj = (a & b) ^ (a & c) ^ (b & c);
      const temp2 = (S0 + maj) >>> 0;
      h = g; g = f; f = e; e = (d + temp1) >>> 0;
      d = c; c = b; b = a; a = (temp1 + temp2) >>> 0;
    }
    h0 = (h0 + a) >>> 0; h1 = (h1 + b) >>> 0; h2 = (h2 + c) >>> 0; h3 = (h3 + d) >>> 0;
    h4 = (h4 + e) >>> 0; h5 = (h5 + f) >>> 0; h6 = (h6 + g) >>> 0; h7 = (h7 + h) >>> 0;
  }

  return [h0, h1, h2, h3, h4, h5, h6, h7]
    .map(n => (n >>> 0).toString(16).padStart(8, '0'))
    .join('');
}

export function matchDateSuites(hashHex, utcDateStr) {
  const suites = getUtcDatePatterns(utcDateStr);
  let best = null;
  for (const item of suites) {
    const idx = hashHex.indexOf(item.token);
    if (idx !== -1) {
      if (
        !best ||
        item.suite > best.suite ||
        (item.suite === best.suite && idx > best.index)
      ) {
        best = {
          suite: item.suite,
          token: item.token,
          index: idx
        };
      }
    }
  }
  return best;
}

export function stepConwayTorus(currCells, nextCells, aliveSteps) {
  for (let r = 0; r < TORUS_SIZE; r++) {
    const rPrev = (r + TORUS_SIZE - 1) & 15;
    const rNext = (r + 1) & 15;
    const rowBase = r << 4;
    const prevBase = rPrev << 4;
    const nextBase = rNext << 4;

    for (let c = 0; c < TORUS_SIZE; c++) {
      const cPrev = (c + TORUS_SIZE - 1) & 15;
      const cNext = (c + 1) & 15;
      const idx = rowBase + c;

      const neighbors =
        currCells[prevBase + cPrev] + currCells[prevBase + c] + currCells[prevBase + cNext] +
        currCells[rowBase + cPrev]  +                          currCells[rowBase + cNext] +
        currCells[nextBase + cPrev] + currCells[nextBase + c] + currCells[nextBase + cNext];

      const isAlive = currCells[idx] === 1;
      const bornOrSurvive = (isAlive && (neighbors === 2 || neighbors === 3)) || (!isAlive && neighbors === 3);
      const nextAlive = bornOrSurvive ? 1 : 0;
      nextCells[idx] = nextAlive;
      if (nextAlive === 1) {
        aliveSteps[idx] += 1;
      }
    }
  }
}

function packBoardBinary(cells) {
  let s = '';
  for (let i = 0; i < TORUS_CELLS; i++) {
    s += cells[i] ? '1' : '0';
  }
  return s;
}

export function evolveExplorerPattern(seedCells, hashHex, suiteMatch, utcDateStr) {
  let curr = new Uint8Array(seedCells);
  let next = new Uint8Array(TORUS_CELLS);
  const aliveSteps = new Uint16Array(TORUS_CELLS);

  for (let i = 0; i < TORUS_CELLS; i++) {
    if (curr[i] === 1) aliveSteps[i] = 1;
  }

  const seenStates = new Set([packBoardBinary(curr)]);
  let generations = 0;
  let repeated = false;

  for (let gen = 1; gen <= EXPLORER_MAX_GENS; gen++) {
    stepConwayTorus(curr, next, aliveSteps);
    const packed = packBoardBinary(next);
    generations = gen;

    if (seenStates.has(packed)) {
      repeated = true;
      curr = new Uint8Array(next);
      break;
    }
    seenStates.add(packed);
    const tmp = curr;
    curr = next;
    next = tmp;
  }

  let peak = 0;
  for (let i = 0; i < TORUS_CELLS; i++) {
    if (aliveSteps[i] > peak) peak = aliveSteps[i];
  }

  return {
    id: `${Date.now()}-${Math.random().toString(36).slice(2, 7)}`,
    utcDate: utcDateStr,
    seedCells: new Uint8Array(seedCells),
    finalCells: new Uint8Array(curr),
    hashHex,
    matchedToken: suiteMatch.token,
    suite: suiteMatch.suite,
    generations,
    peak,
    index: suiteMatch.index,
    repeated
  };
}

export function formatHashWithGoldDate(hashHex, entry) {
  const patterns = getUtcDatePatterns(entry && entry.utcDate);
  const candidates = [];
  if (entry && entry.matchedToken) candidates.push(entry.matchedToken);
  for (const p of patterns) {
    if (!candidates.includes(p.token)) candidates.push(p.token);
  }

  let hitToken = null;
  let hitIdx = -1;
  for (const tok of candidates) {
    const found = hashHex.indexOf(tok);
    if (found !== -1) {
      hitToken = tok;
      hitIdx = found;
      break;
    }
  }

  if (!hitToken || hitIdx === -1) {
    return `<span class="pool-tip-hash">${hashHex}</span>`;
  }
  const before = hashHex.slice(0, hitIdx);
  const match = hashHex.slice(hitIdx, hitIdx + hitToken.length);
  const after = hashHex.slice(hitIdx + hitToken.length);
  return `<span class="pool-tip-hash">${before}<span class="pool-tip-date-hit">${match}</span>${after}</span>`;
}

export function drawTorusCanvas(targetCanvas, targetCtx, cells, accentColor) {
  if (!targetCanvas || !targetCtx || !cells) return;
  const size = targetCanvas.width;
  const cellPx = size / TORUS_SIZE;

  targetCtx.fillStyle = '#06090c';
  targetCtx.fillRect(0, 0, size, size);

  targetCtx.fillStyle = accentColor;
  for (let r = 0; r < TORUS_SIZE; r++) {
    const rowBase = r << 4;
    for (let c = 0; c < TORUS_SIZE; c++) {
      if (cells[rowBase + c] === 1) {
        targetCtx.fillRect(
          Math.floor(c * cellPx) + 0.5,
          Math.floor(r * cellPx) + 0.5,
          Math.max(1, Math.ceil(cellPx) - 1),
          Math.max(1, Math.ceil(cellPx) - 1)
        );
      }
    }
  }
}

export function createHashminerController({ world, ui }) {
  const seekerCanvas = document.getElementById('seekerCanvas');
  const seekerCtx = seekerCanvas ? seekerCanvas.getContext('2d', { alpha: false }) : null;
  const explorerCanvas = document.getElementById('explorerCanvas');
  const explorerCtx = explorerCanvas ? explorerCanvas.getContext('2d', { alpha: false }) : null;
  const seekerStatusEl = document.getElementById('seeker-status');
  const explorerStatusEl = document.getElementById('explorer-status');
  const btnMinerToggle = document.getElementById('btn-miner-toggle');
  const btnMinerClear = document.getElementById('btn-miner-clear');
  const btnBidLock = document.getElementById('btn-bid-lock');
  const btnBidAuto = document.getElementById('btn-bid-auto');
  const bidQueueStatusEl = document.getElementById('bid-queue-status');
  const minerRateEl = document.getElementById('miner-rate');
  const minerDateTagEl = document.getElementById('miner-date-tag');
  const candidatePoolEl = document.getElementById('candidate-pool');

  const state = {
    running: true,
    hashCount: 0,
    hitCount: 0,
    lastRateSampleTime: performance.now(),
    lastRateSampleHashes: 0,
    hashesPerSec: 0,
    lastSeekerCells: new Uint8Array(TORUS_CELLS),
    lastSeekerHex: '00000000',
    activeExplorerState: null,
    selectedCandidateId: null,
    lockedCandidateId: null,
    autoBidEnabled: false,
    lastObservedMinute: null,
    hoveredPoolEntry: null,
    candidatePool: []
  };

  function sortCandidatePool() {
    state.candidatePool.sort((a, b) => compareSgpi(b, a));
  }

  function syncAutoBidSelection() {
    if (!state.autoBidEnabled) return;
    sortCandidatePool();
    const top = state.candidatePool[0] || null;
    state.selectedCandidateId = top ? top.id : null;
    state.activeExplorerState = top || null;
    if (top) {
      drawTorusCanvas(explorerCanvas, explorerCtx, top.finalCells, '#38bdf8');
      if (explorerStatusEl) explorerStatusEl.textContent = `G:${top.generations} • P:${top.peak}`;
    }
  }

  function getEffectiveBidCandidate() {
    sortCandidatePool();
    if (state.autoBidEnabled) {
      return state.candidatePool[0] || null;
    }
    if (state.lockedCandidateId) {
      return state.candidatePool.find((item) => item.id === state.lockedCandidateId) || null;
    }
    return null;
  }

  function renderBidControls() {
    const candidate = getEffectiveBidCandidate();
    if (btnBidLock) {
      const isLocked = !state.autoBidEnabled && Boolean(state.lockedCandidateId);
      btnBidLock.classList.toggle('running', isLocked);
      btnBidLock.textContent = isLocked ? 'LOCKED' : 'LOCK BID';
    }
    if (btnBidAuto) {
      btnBidAuto.classList.toggle('running', state.autoBidEnabled);
      btnBidAuto.textContent = state.autoBidEnabled ? 'AUTO: ON' : 'AUTO: OFF';
    }
    if (bidQueueStatusEl) {
      if (!candidate) {
        bidQueueStatusEl.textContent = state.autoBidEnabled ? 'AUTO WAITING' : 'NO BID QUEUED';
      } else {
        const modeTag = state.autoBidEnabled ? 'AUTO' : 'MAN';
        bidQueueStatusEl.textContent = `${modeTag} S${candidate.suite}/G${candidate.generations}`;
      }
    }
  }

  function submitToCandidatePool(candidate) {
    sortCandidatePool();
    if (state.candidatePool.length < MAX_CANDIDATE_POOL) {
      state.candidatePool.push(candidate);
      sortCandidatePool();
      return true;
    }
    const lowestIdx = state.candidatePool.length - 1;
    const lowestEntry = state.candidatePool[lowestIdx];
    if (compareSgpi(candidate, lowestEntry) > 0) {
      state.candidatePool[lowestIdx] = candidate;
      sortCandidatePool();
      return true;
    }
    return false;
  }

  function showPoolEntryTooltip(entry, clientX, clientY) {
    if (!entry) {
      ui.tooltip.classList.remove('visible');
      return;
    }
    ui.tooltip.innerHTML = `
      <div class="tt-row"><span class="tt-label">SGPI</span><span class="tt-val live">S${entry.suite}/G${entry.generations}/P${entry.peak}/I${entry.index}</span></div>
      <div style="margin-top: 4px;">${formatHashWithGoldDate(entry.hashHex, entry)}</div>
    `;
    const rect = ui.tooltip.getBoundingClientRect();
    let tx = clientX + 14;
    let ty = clientY + 14;
    if (tx + rect.width > window.innerWidth - 12) tx = clientX - rect.width - 14;
    if (ty + rect.height > window.innerHeight - 12) ty = clientY - rect.height - 14;
    ui.tooltip.style.left = `${Math.max(8, tx)}px`;
    ui.tooltip.style.top = `${Math.max(8, ty)}px`;
    ui.tooltip.classList.add('visible');
  }

  function renderCandidatePool() {
    if (!candidatePoolEl) return;
    syncAutoBidSelection();
    sortCandidatePool();
    candidatePoolEl.innerHTML = '';

    for (let slotIdx = 0; slotIdx < MAX_CANDIDATE_POOL; slotIdx++) {
      const slotEl = document.createElement('div');
      slotEl.className = 'candidate-slot';

      const item = state.candidatePool[slotIdx];
      if (item) {
        const itemEl = document.createElement('div');
        itemEl.className = 'candidate-item' + (item.id === state.selectedCandidateId ? ' selected' : '');
        itemEl.dataset.candId = item.id;

        const labelEl = document.createElement('span');
        labelEl.className = 'candidate-sgpi';
        labelEl.textContent = `S${item.suite}/G${item.generations}/P${item.peak}/I${item.index}`;
        itemEl.appendChild(labelEl);

        itemEl.addEventListener('click', () => {
          state.selectedCandidateId = item.id;
          state.activeExplorerState = item;
          if (!state.autoBidEnabled && state.lockedCandidateId !== null) {
            state.lockedCandidateId = item.id;
          }
          drawTorusCanvas(explorerCanvas, explorerCtx, item.finalCells, '#38bdf8');
          if (explorerStatusEl) explorerStatusEl.textContent = `G:${item.generations} • P:${item.peak}`;
          renderCandidatePool();
        });

        itemEl.addEventListener('mouseenter', (ev) => {
          state.hoveredPoolEntry = item;
          showPoolEntryTooltip(item, ev.clientX, ev.clientY);
        });

        itemEl.addEventListener('mousemove', (ev) => {
          if (state.hoveredPoolEntry && state.hoveredPoolEntry.id === item.id) {
            showPoolEntryTooltip(item, ev.clientX, ev.clientY);
          }
        });

        itemEl.addEventListener('mouseleave', () => {
          if (state.hoveredPoolEntry && state.hoveredPoolEntry.id === item.id) {
            state.hoveredPoolEntry = null;
            ui.tooltip.classList.remove('visible');
          }
        });

        slotEl.appendChild(itemEl);
      }

      candidatePoolEl.appendChild(slotEl);
    }

    renderBidControls();
  }

  async function dispatchMinuteBid({ seedDateUtc, minuteOfDay, candidate, submissionMode }) {
    if (!candidate || !candidate.seedCells) return null;
    const originBinary = packBoardBinary(candidate.seedCells);
    if (originBinary.length !== TORUS_CELLS) return null;

    const activeFaction = (
      world.activeFaction ||
      document.querySelector('.mode-switch .active')?.dataset?.faction ||
      'neutral'
    ).toUpperCase();
    const playerKey = world.playerKey || localStorage.getItem('hxgrd_player_key') || 'anon-local';

    const payload = {
      seed_date_utc: seedDateUtc,
      minute_of_day: minuteOfDay,
      player_key: playerKey,
      faction_code: activeFaction,
      submission_mode: submissionMode,
      origin_binary: originBinary
    };

    if (typeof world.onMinuteBidSubmit === 'function') {
      return world.onMinuteBidSubmit(payload);
    }

    const res = await fetch('php/SubmitBid.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    return res.ok ? res.json() : null;
  }

  function tickMinuteBoundary(nowUtc = new Date()) {
    const utcDateStr = (world.activeSeedState && world.activeSeedState.seed_date_utc)
      ? world.activeSeedState.seed_date_utc
      : getCurrentUtcDateString(nowUtc);
    const currentMinute = nowUtc.getUTCHours() * 60 + nowUtc.getUTCMinutes();

    if (state.lastObservedMinute === null) {
      state.lastObservedMinute = currentMinute;
      return;
    }

    if (currentMinute !== state.lastObservedMinute) {
      const closedMinute = state.lastObservedMinute;
      state.lastObservedMinute = currentMinute;

      const candidate = getEffectiveBidCandidate();
      if (candidate) {
        const submissionMode = state.autoBidEnabled ? 'AUTO' : 'MANUAL';
        dispatchMinuteBid({
          seedDateUtc: utcDateStr,
          minuteOfDay: closedMinute,
          candidate,
          submissionMode
        }).catch((err) => {
          console.warn('[Hashminer] Minute bid dispatch failed:', err);
        });
        removeCandidateById(candidate.id);
      }
    }
  }

  async function runMinerBatch(batchSize = 16) {
    if (!state.running) return;
    const activeUtcDate = world.activeUtcDate || getCurrentUtcDateString();
    const saltValue = (world.activeSeedState && world.activeSeedState.salt_value)
      ? world.activeSeedState.salt_value
      : `local-fallback:${activeUtcDate}`;
    const utcDateStr = (world.activeSeedState && world.activeSeedState.seed_date_utc)
      ? world.activeSeedState.seed_date_utc
      : activeUtcDate;

    if (minerDateTagEl) {
      minerDateTagEl.textContent = `UTC ${utcDateStr.slice(5)}`;
    }

    let poolChanged = false;

    for (let b = 0; b < batchSize; b++) {
      if (!state.running) break;
      const { cells, binaryStr } = generateRandomSoup256();
      const hashHex = await sha256Hex(`${binaryStr}${saltValue}`);

      state.hashCount += 1;
      state.lastSeekerCells = cells;
      state.lastSeekerHex = hashHex;

      const suiteMatch = matchDateSuites(hashHex, utcDateStr);
      if (suiteMatch) {
        state.hitCount += 1;
        const result = evolveExplorerPattern(cells, hashHex, suiteMatch, utcDateStr);
        const accepted = submitToCandidatePool(result);
        if (accepted) {
          poolChanged = true;
          if (!state.selectedCandidateId || (!state.autoBidEnabled && state.candidatePool[0] && state.candidatePool[0].id === result.id)) {
            state.selectedCandidateId = result.id;
            state.activeExplorerState = result;
            drawTorusCanvas(explorerCanvas, explorerCtx, result.finalCells, '#38bdf8');
            if (explorerStatusEl) explorerStatusEl.textContent = `G:${result.generations} • P:${result.peak}`;
          }
        }
      }
    }

    if (poolChanged) {
      renderCandidatePool();
    }

    drawTorusCanvas(seekerCanvas, seekerCtx, state.lastSeekerCells, '#eab308');
    if (seekerStatusEl) seekerStatusEl.textContent = `H:${state.lastSeekerHex.slice(0, 8)}`;

    const nowMs = performance.now();
    const dtSec = (nowMs - state.lastRateSampleTime) / 1000;
    if (dtSec >= 0.5) {
      state.hashesPerSec = Math.round((state.hashCount - state.lastRateSampleHashes) / dtSec);
      state.lastRateSampleTime = nowMs;
      state.lastRateSampleHashes = state.hashCount;
    }
    if (minerRateEl) minerRateEl.textContent = `${state.hashesPerSec} h/s • ${state.hitCount} hits`;
  }

  if (btnBidLock) {
    btnBidLock.addEventListener('click', () => {
      if (state.autoBidEnabled) {
        state.autoBidEnabled = false;
      }
      if (state.lockedCandidateId) {
        state.lockedCandidateId = null;
      } else {
        const targetId = state.selectedCandidateId || (state.candidatePool[0] && state.candidatePool[0].id) || null;
        state.lockedCandidateId = targetId;
      }
      renderBidControls();
    });
  }

  if (btnBidAuto) {
    btnBidAuto.addEventListener('click', () => {
      state.autoBidEnabled = !state.autoBidEnabled;
      if (state.autoBidEnabled) {
        state.lockedCandidateId = null;
        syncAutoBidSelection();
      }
      renderCandidatePool();
    });
  }

  if (btnMinerToggle) {
    btnMinerToggle.addEventListener('click', () => {
      state.running = !state.running;
      btnMinerToggle.textContent = state.running ? 'PAUSE' : 'RESUME';
      btnMinerToggle.classList.toggle('running', state.running);
      if (state.running) {
        state.lastRateSampleTime = performance.now();
        state.lastRateSampleHashes = state.hashCount;
      }
    });
  }

  if (btnMinerClear) {
    btnMinerClear.addEventListener('click', () => {
      state.candidatePool.length = 0;
      state.selectedCandidateId = null;
      state.lockedCandidateId = null;
      state.activeExplorerState = null;
      state.hoveredPoolEntry = null;
      state.hitCount = 0;
      ui.tooltip.classList.remove('visible');
      if (explorerCtx && explorerCanvas) {
        explorerCtx.fillStyle = '#06090c';
        explorerCtx.fillRect(0, 0, explorerCanvas.width, explorerCanvas.height);
      }
      if (explorerStatusEl) explorerStatusEl.textContent = 'G:0 • P:0';
      renderCandidatePool();
    });
  }

  function removeCandidateById(candidateId) {
    if (!candidateId) return;
    const idx = state.candidatePool.findIndex((c) => c.id === candidateId);
    if (idx !== -1) {
      state.candidatePool.splice(idx, 1);
    }
    if (state.lockedCandidateId === candidateId) {
      state.lockedCandidateId = null;
    }
    if (state.selectedCandidateId === candidateId) {
      const fallback = state.candidatePool[0] || null;
      state.selectedCandidateId = fallback ? fallback.id : null;
      state.activeExplorerState = fallback;
      if (fallback) {
        drawTorusCanvas(explorerCanvas, explorerCtx, fallback.finalCells, '#38bdf8');
        if (explorerStatusEl) explorerStatusEl.textContent = `G:${fallback.generations} • P:${fallback.peak}`;
      } else {
        if (explorerCtx && explorerCanvas) {
          explorerCtx.fillStyle = '#06090c';
          explorerCtx.fillRect(0, 0, explorerCanvas.width, explorerCanvas.height);
        }
        if (explorerStatusEl) explorerStatusEl.textContent = 'G:0 • P:0';
      }
    }
    renderCandidatePool();
  }

  renderCandidatePool();

  return {
    state,
    runMinerBatch,
    renderCandidatePool,
    tickMinuteBoundary,
    getEffectiveBidCandidate
  };
}