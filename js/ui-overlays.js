import { GRID_CONFIG, RESOURCES, RESOURCE_BY_ID, TERRAIN_NAMES, TIER_NAMES } from './world.js';

export function formatTimeLabel(index) {
  const total = GRID_CONFIG.total;
  const wrapped = (index + total) % total;
  const hh = String(Math.floor(wrapped / 60)).padStart(2, '0');
  const mm = String(wrapped % 60).padStart(2, '0');
  return `${hh}:${mm}`;
}

export function createUiController({ world, pointer, eonController, getCurrentTimeIndex, isPoolTooltipActive }) {
  const tooltip = document.getElementById('tooltip');
  const gridStatsEl = document.getElementById('grid-stats');
  const utcClockEl = document.getElementById('utc-clock');
  const matchupRedEl = document.getElementById('matchup-red-designation');
  const matchupCyanEl = document.getElementById('matchup-cyan-designation');
  const overlayPanelEl = document.getElementById('overlay-panel');
  const overlayPanelTitleEl = document.getElementById('overlay-panel-title');
  const overlayPanelBodyEl = document.getElementById('overlay-panel-body');
  const btnCloseOverlay = document.getElementById('btn-close-overlay');
  const zoomReadoutEl = document.getElementById('zoom-readout');
  const resourceTogglesEl = document.getElementById('resource-toggles');
  const btnResAll = document.getElementById('btn-res-all');
  const btnResNone = document.getElementById('btn-res-none');
  const overlayTogglesEl = document.getElementById('overlay-toggles');
  const activeOverlayReadoutEl = document.getElementById('active-overlay-readout');
  const btnFacRed = document.getElementById('btn-fac-red');
  const btnFacNeutral = document.getElementById('btn-fac-neutral');
  const btnFacCyan = document.getElementById('btn-fac-cyan');

  function renderOverlayPanel() {
    if (!world.activeOverlay) {
      overlayPanelEl.classList.remove('open');
      return;
    }

    overlayPanelEl.classList.add('open');

    if (world.activeOverlay === 'EON') {
      overlayPanelTitleEl.textContent = 'EON & AGES // TELEMETRY';
      if (eonController) {
        eonController.renderPanelBody(overlayPanelBodyEl, renderOverlayPanel);
      } else {
        const rec = world.activeSeedState;
        const isBackend = rec && rec._source === 'backend';
        const sourceLabel = !rec
          ? 'SYNCING...'
          : (isBackend ? 'HXGRD_SEEDS (NIST)' : 'LOCAL FALLBACK');
        const sourceClass = !rec ? '' : (isBackend ? 'live' : 'fallback');
        const shortSalt = rec && rec.salt_value
          ? (rec.salt_value.length > 24 ? `${rec.salt_value.slice(0, 12)}…${rec.salt_value.slice(-10)}` : rec.salt_value)
          : '—';

        overlayPanelBodyEl.innerHTML = `
          <div class="overlay-kv"><span class="overlay-k">UTC DATE</span><span class="overlay-v gold">${rec ? rec.seed_date_utc : world.activeUtcDate}</span></div>
          <div class="overlay-kv"><span class="overlay-k">SEED SOURCE</span><span class="overlay-v ${sourceClass}">${sourceLabel}</span></div>
          <div class="overlay-kv"><span class="overlay-k">NIST PULSE ID</span><span class="overlay-v ${sourceClass}">${rec && isBackend ? '#' + rec.nist_pulse_id : '—'}</span></div>
          <div class="overlay-kv"><span class="overlay-k">SALT PAYLOAD</span><span class="overlay-v" title="${rec ? rec.salt_value : ''}">${shortSalt}</span></div>
          <div class="overlay-kv"><span class="overlay-k">TERRAIN SEED</span><span class="overlay-v">${rec ? rec.terrain_seed : '—'}</span></div>
          <div class="overlay-kv"><span class="overlay-k">RESOURCES SEED</span><span class="overlay-v">${rec ? rec.resources_seed : '—'}</span></div>
          <div class="overlay-kv"><span class="overlay-k">FACTIONS SEED</span><span class="overlay-v">${rec ? rec.factions_seed : '—'}</span></div>
          <div class="overlay-note">48&times;30 shuffle and terrain derive from <strong>terrain_seed</strong>; resource deposits derive from <strong>resources_seed</strong>; political alignment derives from <strong>factions_seed</strong>.</div>
        `;
      }
      return;
    }

    if (world.activeOverlay === 'SED') {
      overlayPanelTitleEl.textContent = 'SEED & ENTROPY // TELEMETRY';
      overlayPanelBodyEl.innerHTML = renderSeedTelemetryHtml();
      return;
    }

    if (world.activeOverlay === 'PLY') {
      overlayPanelTitleEl.textContent = 'PLAYER ACTIVITY // PLY';
      overlayPanelBodyEl.innerHTML = renderPlayerSummaryHtml();
      return;
    }

    if (world.activeOverlay === 'USR') {
      overlayPanelTitleEl.textContent = 'OPERATOR SESSION // USR';
      const auth = window.__HXGRD_AUTH__ || {
        authenticated: false,
        username: null,
        loginUrl: 'index.php?return=hexgrid.php',
        logoutUrl: 'php/hxgrd_auth.php?action=logout'
      };

      const safeUsername = auth.username
        ? String(auth.username).replace(/[&<>"']/g, ch => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
          }[ch]))
        : '—';

      if (auth.authenticated) {
        overlayPanelBodyEl.innerHTML = `
          <div class="overlay-kv"><span class="overlay-k">STATUS</span><span class="overlay-v live">AUTHENTICATED</span></div>
          <div class="overlay-kv"><span class="overlay-k">OPERATOR</span><span class="overlay-v gold">${safeUsername}</span></div>
          <div style="margin-top: 10px; display: flex; justify-content: flex-end;">
            <a href="${auth.logoutUrl}" class="spectator-login-link">[ LOG OUT ]</a>
          </div>
          <div class="overlay-note">Active <strong>lifehashes</strong> session grants bidding and minute-lock actions on ChronoHex.</div>
        `;
      } else {
        overlayPanelBodyEl.innerHTML = `
          <div class="overlay-kv"><span class="overlay-k">STATUS</span><span class="overlay-v" style="color: #eab308;">SPECTATOR</span></div>
          <div class="overlay-kv"><span class="overlay-k">OPERATOR</span><span class="overlay-v">GUEST (READ-ONLY)</span></div>
          <div style="margin-top: 10px; display: flex; justify-content: flex-end;">
            <a href="${auth.loginUrl}" class="spectator-login-link">[ LOG IN ]</a>
          </div>
          <div class="overlay-note">Sign in with your <strong>lifehashes</strong> operator account to queue and lock bids.</div>
        `;
      }
      return;
    }

    const stubDescriptions = {
      CNT: 'Minute-by-minute Contention bidding status, 60s submission throttle, and S.G.P.I. evaluation log will appear here.',
      MKT: 'Neutral market order book, options/puts/calls speculation, and border tariff telemetry will appear here.',
      POL: 'Faction political structure, active decrees, and voting telemetry will appear here.',
      PRJ: 'Multi-stage Alliance Mega-Project resource commitments and logistics progress will appear here.'
    };

    overlayPanelTitleEl.textContent = `OVERLAY // ${world.activeOverlay}`;
    if (world.activeOverlay === 'POL' && world.activeDailyFactions) {
      overlayPanelBodyEl.innerHTML = `
        <div class="overlay-kv"><span class="overlay-k">RED STRUCTURE</span><span class="overlay-v" style="color: var(--red);">${world.activeDailyFactions.red.structure} (${world.activeDailyFactions.red.flavor})</span></div>
        <div class="overlay-kv"><span class="overlay-k">RED DESIGNATION</span><span class="overlay-v" style="color: var(--red);">${world.activeDailyFactions.red.designation}</span></div>
        <div class="overlay-kv"><span class="overlay-k">CYAN STRUCTURE</span><span class="overlay-v live">${world.activeDailyFactions.cyan.structure} (${world.activeDailyFactions.cyan.flavor})</span></div>
        <div class="overlay-kv"><span class="overlay-k">CYAN DESIGNATION</span><span class="overlay-v live">${world.activeDailyFactions.cyan.designation}</span></div>
        <div class="overlay-note">Selected deterministically from <strong>hxgrd_factions</strong> via <strong>factions_seed</strong> (${world.activeDailyFactions.factionsSeed}).</div>
      `;
    } else {
      overlayPanelBodyEl.innerHTML = `<div class="overlay-note">${stubDescriptions[world.activeOverlay] || 'Overlay module pending.'}</div>`;
    }

    function escapeHtml(value) {
      return String(value ?? '').replace(/[&<>"']/g, ch => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;'
      }[ch]));
    }

    function renderPlayerSummaryHtml() {
      const rows = Array.isArray(world.activePlayerSummary) ? world.activePlayerSummary : [];
      const buckets = {
        RED: [],
        CYAN: [],
        NEUTRAL: []
      };

      for (const row of rows) {
        const faction = String(row.faction_code || 'NEUTRAL').toUpperCase();
        const targetBucket = buckets[faction] || buckets.NEUTRAL;
        targetBucket.push({
          playerKey: String(row.player_key || 'UNKNOWN'),
          bidCount: Number(row.bid_count) || 0,
          wonCount: Number(row.won_count) || 0,
          soiCount: Number(row.soi_count) || 0
        });
      }

      const sortPlayers = (a, b) =>
        b.soiCount - a.soiCount ||
        b.wonCount - a.wonCount ||
        b.bidCount - a.bidCount ||
        a.playerKey.localeCompare(b.playerKey);

      const sections = [
        { key: 'RED', label: 'RED FACTION', color: 'var(--red)' },
        { key: 'CYAN', label: 'CYAN FACTION', color: 'var(--cyan, #22d3ee)' },
        { key: 'NEUTRAL', label: 'NEUTRAL', color: 'var(--text-dim, #94a3b8)' }
      ];

      const utcLabel = escapeHtml(
        (world.activeSeedState && world.activeSeedState.seed_date_utc) || world.activeUtcDate || 'UTC'
      );

      const sectionsHtml = sections.map(({ key, label, color }) => {
        const list = [...buckets[key]].sort(sortPlayers);
        if (list.length === 0) {
          return `
            <div class="hud-section-header" style="margin-top: 8px;">
              <span class="hud-section-label" style="color: ${color};">${label} (0)</span>
            </div>
            <div class="overlay-note" style="margin-top: 2px;">No recorded player activity for ${utcLabel}.</div>
          `;
        }

        const itemsHtml = list.map(p => `
          <div class="overlay-kv" style="gap: 8px;">
            <span class="overlay-k" style="color: ${color}; font-weight: 600;">${escapeHtml(p.playerKey)}</span>
            <span class="overlay-v">B:${p.bidCount} &bull; W:${p.wonCount} &bull; SOI:${p.soiCount}</span>
          </div>
        `).join('');

        return `
          <div class="hud-section-header" style="margin-top: 8px;">
            <span class="hud-section-label" style="color: ${color};">${label} (${list.length})</span>
          </div>
          <div>${itemsHtml}</div>
        `;
      }).join('');

      return `
        <div class="overlay-kv"><span class="overlay-k">UTC DATE</span><span class="overlay-v gold">${utcLabel}</span></div>
        <div class="overlay-note" style="margin-top: 2px;">Metrics: <strong>B</strong> = Bid Hexes, <strong>W</strong> = Won Hexes, <strong>SOI</strong> = SOI Hexes.</div>
        ${sectionsHtml}
      `;
    }

  }

  function renderSeedTelemetryHtml() {
    const rec = world.activeSeedState;
    const isBackend = rec && rec._source === 'backend';
    const sourceLabel = !rec
      ? 'SYNCING...'
      : (isBackend ? 'HXGRD_SEEDS (NIST)' : 'LOCAL FALLBACK');
    const sourceClass = !rec ? '' : (isBackend ? 'live' : 'fallback');
    const shortSalt = rec && rec.salt_value
      ? (rec.salt_value.length > 24 ? `${rec.salt_value.slice(0, 12)}…${rec.salt_value.slice(-10)}` : rec.salt_value)
      : '—';

    return `
      <div class="overlay-kv"><span class="overlay-k">UTC DATE</span><span class="overlay-v gold">${rec ? rec.seed_date_utc : world.activeUtcDate}</span></div>
      <div class="overlay-kv"><span class="overlay-k">SEED SOURCE</span><span class="overlay-v ${sourceClass}">${sourceLabel}</span></div>
      <div class="overlay-kv"><span class="overlay-k">NIST PULSE ID</span><span class="overlay-v ${sourceClass}">${rec && isBackend ? '#' + rec.nist_pulse_id : '—'}</span></div>
      <div class="overlay-kv"><span class="overlay-k">SALT PAYLOAD</span><span class="overlay-v" title="${rec ? rec.salt_value : ''}">${shortSalt}</span></div>
      <div class="overlay-kv"><span class="overlay-k">TERRAIN SEED</span><span class="overlay-v">${rec ? rec.terrain_seed : '—'}</span></div>
      <div class="overlay-kv"><span class="overlay-k">RESOURCES SEED</span><span class="overlay-v">${rec ? rec.resources_seed : '—'}</span></div>
      <div class="overlay-kv"><span class="overlay-k">FACTIONS SEED</span><span class="overlay-v">${rec ? rec.factions_seed : '—'}</span></div>
      <div class="overlay-note">48&times;30 shuffle and terrain derive from <strong>terrain_seed</strong>; resource deposits derive from <strong>resources_seed</strong>; political alignment derives from <strong>factions_seed</strong>.</div>
    `;
  }

  function updateFactionMatchupDisplay() {
    if (!world.activeDailyFactions) {
      matchupRedEl.textContent = '—';
      matchupCyanEl.textContent = '—';
      return;
    }
    matchupRedEl.textContent = world.activeDailyFactions.red.designation;
    matchupCyanEl.textContent = world.activeDailyFactions.cyan.designation;
    if (world.activeOverlay === 'POL') {
      renderOverlayPanel();
    }
  }

  function updateTooltip() {
    if (isPoolTooltipActive && isPoolTooltipActive()) return;
    if (!pointer.hoveredHex) {
      tooltip.classList.remove('visible');
      return;
    }

    const { col, row, assignedIndex, faction, terrain, resId, resTier } = pointer.hoveredHex;
    const currentTimeIndex = getCurrentTimeIndex();
    const nextTimeIndex = (currentTimeIndex + 1) % GRID_CONFIG.total;

    const targetTimeIndex = assignedIndex;
    const isLive = targetTimeIndex === currentTimeIndex;
    const isNext = targetTimeIndex === nextTimeIndex;

    const timeStr = formatTimeLabel(targetTimeIndex);
    const tag = isLive ? ' [CURRENT]' : (isNext ? ' [NEXT]' : '');
    const factionStr = faction ? ` [${faction.toUpperCase()}]` : ' [EMPTY]';
    const terrainStr = TERRAIN_NAMES[terrain];

    let resRowHtml = '';
    if (resId > 0 && world.activeResourceFilters.has(resId)) {
      const resObj = RESOURCE_BY_ID[resId];
      resRowHtml = `<div class="tt-row"><span class="tt-label">DEPOSIT</span><span class="tt-val res-${resObj.family}">${resObj.name} ${TIER_NAMES[resTier]}</span></div>`;
    }

    tooltip.innerHTML = `
      <div class="tt-row"><span class="tt-label">GRID POS</span><span class="tt-val">[${col}, ${row}]${factionStr}</span></div>
      <div class="tt-row"><span class="tt-label">TERRAIN</span><span class="tt-val">${terrainStr}</span></div>
      ${resRowHtml}
      <div class="tt-row"><span class="tt-label">MAPPED TIME</span><span class="tt-val ${isLive ? 'live' : (isNext ? 'next' : '')}">${timeStr} UTC (#${targetTimeIndex})${tag}</span></div>
    `;

    const rect = tooltip.getBoundingClientRect();
    let tx = pointer.mouseScreenX + 14;
    let ty = pointer.mouseScreenY + 14;
    if (tx + rect.width > window.innerWidth - 12) tx = pointer.mouseScreenX - rect.width - 14;
    if (ty + rect.height > window.innerHeight - 12) ty = pointer.mouseScreenY - rect.height - 14;

    tooltip.style.left = `${tx}px`;
    tooltip.style.top = `${ty}px`;
    tooltip.classList.add('visible');
  }

  function buildResourceUI() {
    resourceTogglesEl.innerHTML = '';
    RESOURCES.forEach(res => {
      const btn = document.createElement('button');
      btn.className = `res-btn res-${res.family}`;
      btn.dataset.resId = res.id;
      btn.innerHTML = `<span class="res-dot"></span><span>${res.name}</span>`;
      btn.addEventListener('click', () => {
        if (world.activeResourceFilters.has(res.id)) {
          world.activeResourceFilters.delete(res.id);
          btn.classList.remove('active');
        } else {
          world.activeResourceFilters.add(res.id);
          btn.classList.add('active');
        }
        updateTooltip();
      });
      resourceTogglesEl.appendChild(btn);
    });
  }

  function closeOverlayPanel() {
    world.activeOverlay = null;
    overlayTogglesEl.querySelectorAll('.overlay-btn').forEach(b => b.classList.remove('active'));
    activeOverlayReadoutEl.textContent = 'NONE';
    renderOverlayPanel();
  }

  function initOverlayDock() {
    overlayTogglesEl.querySelectorAll('.overlay-btn').forEach(btn => {
      btn.addEventListener('click', () => {
        const key = btn.dataset.overlay;
        if (world.activeOverlay === key) {
          closeOverlayPanel();
        } else {
          world.activeOverlay = key;
          overlayTogglesEl.querySelectorAll('.overlay-btn').forEach(b => b.classList.remove('active'));
          btn.classList.add('active');
          activeOverlayReadoutEl.textContent = key;
          renderOverlayPanel();
        }
      });
    });
    btnCloseOverlay.addEventListener('click', closeOverlayPanel);
  }

  btnResAll.addEventListener('click', () => {
    RESOURCES.forEach(r => world.activeResourceFilters.add(r.id));
    resourceTogglesEl.querySelectorAll('.res-btn').forEach(b => b.classList.add('active'));
    updateTooltip();
  });

  btnResNone.addEventListener('click', () => {
    world.activeResourceFilters.clear();
    resourceTogglesEl.querySelectorAll('.res-btn').forEach(b => b.classList.remove('active'));
    updateTooltip();
  });

  function setFaction(faction) {
    world.currentFaction = faction;
    btnFacRed.classList.toggle('active', faction === 'red');
    btnFacNeutral.classList.toggle('active', faction === 'neutral');
    btnFacCyan.classList.toggle('active', faction === 'cyan');
  }

  btnFacRed.addEventListener('click', () => setFaction('red'));
  btnFacNeutral.addEventListener('click', () => setFaction('neutral'));
  btnFacCyan.addEventListener('click', () => setFaction('cyan'));

  function init() {
    gridStatsEl.textContent = GRID_CONFIG.label;
    buildResourceUI();
    initOverlayDock();
  }

  return {
    init,
    tooltip,
    utcClockEl,
    zoomReadoutEl,
    renderOverlayPanel,
    updateFactionMatchupDisplay,
    updateTooltip
  };
}