import { getCurrentUtcDateString } from './seeds.js';

export const AEON_ENDPOINT_URL = 'php/AeonSchedule.php';

export const DEFAULT_AEON_SCHEDULE = [
  { aeon_num: 1, aeon_roman: 'I',   age: 1, start_minute:    0, duration_minutes: 120, end_minute:  119, start_time: '00:00', end_time: '01:59', label: 'Mists of Time' },
  { aeon_num: 1, aeon_roman: 'I',   age: 2, start_minute:  120, duration_minutes: 120, end_minute:  239, start_time: '02:00', end_time: '03:59', label: 'Early Watch' },
  { aeon_num: 1, aeon_roman: 'I',   age: 3, start_minute:  240, duration_minutes: 120, end_minute:  359, start_time: '04:00', end_time: '05:59', label: 'Gray Dawn' },
  { aeon_num: 2, aeon_roman: 'II',  age: 1, start_minute:  360, duration_minutes: 120, end_minute:  479, start_time: '06:00', end_time: '07:59', label: 'First Light' },
  { aeon_num: 2, aeon_roman: 'II',  age: 2, start_minute:  480, duration_minutes: 120, end_minute:  599, start_time: '08:00', end_time: '09:59', label: 'Morning Ascent' },
  { aeon_num: 2, aeon_roman: 'II',  age: 3, start_minute:  600, duration_minutes: 120, end_minute:  719, start_time: '10:00', end_time: '11:59', label: 'High Forenoon' },
  { aeon_num: 3, aeon_roman: 'III', age: 1, start_minute:  720, duration_minutes: 120, end_minute:  839, start_time: '12:00', end_time: '13:59', label: 'Zenith Drift' },
  { aeon_num: 3, aeon_roman: 'III', age: 2, start_minute:  840, duration_minutes: 120, end_minute:  959, start_time: '14:00', end_time: '15:59', label: 'Afternoon Surge' },
  { aeon_num: 4, aeon_roman: 'IV',  age: 1, start_minute:  960, duration_minutes:  60, end_minute: 1019, start_time: '16:00', end_time: '16:59', label: 'First Shift' },
  { aeon_num: 4, aeon_roman: 'IV',  age: 2, start_minute: 1020, duration_minutes:  60, end_minute: 1079, start_time: '17:00', end_time: '17:59', label: 'Second Shift' },
  { aeon_num: 4, aeon_roman: 'IV',  age: 3, start_minute: 1080, duration_minutes:  60, end_minute: 1139, start_time: '18:00', end_time: '18:59', label: 'Third Shift' },
  { aeon_num: 4, aeon_roman: 'IV',  age: 4, start_minute: 1140, duration_minutes:  60, end_minute: 1199, start_time: '19:00', end_time: '19:59', label: 'Fourth Shift' },
  { aeon_num: 5, aeon_roman: 'V',   age: 1, start_minute: 1200, duration_minutes:  60, end_minute: 1259, start_time: '20:00', end_time: '20:59', label: 'Dusk Convergence' },
  { aeon_num: 5, aeon_roman: 'V',   age: 2, start_minute: 1260, duration_minutes:  60, end_minute: 1319, start_time: '21:00', end_time: '21:59', label: 'Twilight Pressure' },
  { aeon_num: 6, aeon_roman: 'VI',  age: 1, start_minute: 1320, duration_minutes:  30, end_minute: 1349, start_time: '22:00', end_time: '22:29', label: 'Final Sprint I' },
  { aeon_num: 6, aeon_roman: 'VI',  age: 2, start_minute: 1350, duration_minutes:  30, end_minute: 1379, start_time: '22:30', end_time: '22:59', label: 'Final Sprint II' },
  { aeon_num: 6, aeon_roman: 'VI',  age: 3, start_minute: 1380, duration_minutes:  30, end_minute: 1409, start_time: '23:00', end_time: '23:29', label: 'Final Sprint III' },
  { aeon_num: 6, aeon_roman: 'VI',  age: 4, start_minute: 1410, duration_minutes:  30, end_minute: 1439, start_time: '23:30', end_time: '23:59', label: 'Midnight Reckoning' }
];

function formatDurationMMSS(totalSeconds) {
  const clamped = Math.max(0, Math.floor(totalSeconds));
  const mins = Math.floor(clamped / 60);
  const secs = clamped % 60;
  return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
}

export function resolveAeonStateFromDate(schedule, dateObj = new Date()) {
  const list = Array.isArray(schedule) && schedule.length > 0 ? schedule : DEFAULT_AEON_SCHEDULE;
  const secOfDay = dateObj.getUTCHours() * 3600 + dateObj.getUTCMinutes() * 60 + dateObj.getUTCSeconds();
  const minuteOfDay = Math.floor(secOfDay / 60);

  let slotIndex = 0;
  let activeSlot = list[0];
  for (let i = 0; i < list.length; i++) {
    const row = list[i];
    if (minuteOfDay >= Number(row.start_minute) && minuteOfDay <= Number(row.end_minute)) {
      activeSlot = row;
      slotIndex = i;
      break;
    }
  }

  const startSec = Number(activeSlot.start_minute) * 60;
  const durationSec = Math.max(60, Number(activeSlot.duration_minutes) * 60);
  const elapsedSec = Math.max(0, Math.min(durationSec, secOfDay - startSec));
  const remainingSec = Math.max(0, durationSec - elapsedSec);

  return {
    slotIndex,
    aeon_num: Number(activeSlot.aeon_num),
    aeon_roman: String(activeSlot.aeon_roman),
    age: Number(activeSlot.age),
    code: `${activeSlot.aeon_roman}.${activeSlot.age}`,
    label: activeSlot.label || '',
    start_time: activeSlot.start_time,
    end_time: activeSlot.end_time,
    duration_minutes: Number(activeSlot.duration_minutes),
    elapsed_seconds: elapsedSec,
    remaining_seconds: remainingSec,
    progress: elapsedSec / durationSec
  };
}

export async function fetchAeonScheduleFromBackend(utcDateStr) {
  const url = `${AEON_ENDPOINT_URL}?date=${encodeURIComponent(utcDateStr)}`;
  const resp = await fetch(url, {
    method: 'GET',
    headers: { 'Accept': 'application/json' },
    cache: 'no-store'
  });

  if (!resp.ok) {
    throw new Error(`Aeon endpoint HTTP ${resp.status}`);
  }

  const data = await resp.json();
  if (!data || !data.ok || !Array.isArray(data.aeons) || data.aeons.length === 0) {
    throw new Error(data && data.error ? data.error : 'Malformed aeon schedule response');
  }

  return {
    schedule: data.aeons,
    source: data.aeon_source || 'backend'
  };
}

export function createAeonController({ world }) {
  const state = {
    schedule: DEFAULT_AEON_SCHEDULE.slice(),
    source: 'default-fallback',
    active: resolveAeonStateFromDate(DEFAULT_AEON_SCHEDULE, new Date()),
    inspectedAeonNum: null
  };

  function groupScheduleByAeon() {
    const groups = [];
    const byNum = new Map();

    for (const row of state.schedule) {
      const num = Number(row.aeon_num);
      let entry = byNum.get(num);
      if (!entry) {
        entry = {
          aeon_num: num,
          aeon_roman: String(row.aeon_roman),
          start_time: row.start_time,
          end_time: row.end_time,
          ages: []
        };
        byNum.set(num, entry);
        groups.push(entry);
      }
      entry.end_time = row.end_time;
      entry.ages.push(row);
    }

    return groups;
  }

  function syncClock(dateObj = new Date()) {
    const prevCode = state.active ? state.active.code : null;
    const prevAeonNum = state.active ? state.active.aeon_num : null;
    state.active = resolveAeonStateFromDate(state.schedule, dateObj);

    // Follow active Aeon automatically when the active Aeon changes
    if (prevAeonNum !== state.active.aeon_num || state.inspectedAeonNum === null) {
      state.inspectedAeonNum = state.active.aeon_num;
    }

    return prevCode !== state.active.code;
  }

  async function refreshSchedule(utcDateStr = getCurrentUtcDateString()) {
    try {
      const res = await fetchAeonScheduleFromBackend(utcDateStr);
      state.schedule = res.schedule;
      state.source = res.source;
    } catch (err) {
      console.warn(`[AeonSchedule] Using fallback schedule for ${utcDateStr}:`, err);
      state.schedule = DEFAULT_AEON_SCHEDULE.slice();
      state.source = 'default-fallback';
    }
    syncClock(new Date());
  }

  function renderPanelBody(containerEl, onUpdate) {
    if (!containerEl) return;
    const active = state.active;
    const groups = groupScheduleByAeon();
    const displayedAeonNum = state.inspectedAeonNum ?? active.aeon_num;
    const displayedGroup = groups.find(g => g.aeon_num === displayedAeonNum) || groups[0];
    const pct = Math.round(Math.max(0, Math.min(1, active.progress)) * 100);

    const rec = world.activeSeedState;
    const isBackendSeed = rec && rec._source === 'backend';
    const seedSourceLabel = !rec ? 'SYNCING...' : (isBackendSeed ? 'HXGRD_SEEDS (NIST)' : 'LOCAL FALLBACK');
    const seedSourceClass = !rec ? '' : (isBackendSeed ? 'live' : 'fallback');

    const aeonButtonsHtml = groups.map(g => {
      const isCurrentAeon = g.aeon_num === active.aeon_num;
      const isSelectedAeon = g.aeon_num === displayedGroup.aeon_num;
      const cls = [
        'eon-aeon-btn',
        isCurrentAeon ? 'current' : '',
        isSelectedAeon ? 'selected' : ''
      ].filter(Boolean).join(' ');

      return `<button type="button" class="${cls}" data-aeon-num="${g.aeon_num}" title="${g.start_time}–${g.end_time} UTC">AEON ${g.aeon_roman}</button>`;
    }).join('');

    const agesRowsHtml = displayedGroup ? displayedGroup.ages.map(row => {
      const isCurrentAge = Number(row.aeon_num) === active.aeon_num && Number(row.age) === active.age;
      const rowCls = isCurrentAge ? 'eon-age-row current' : 'eon-age-row';
      return `
        <div class="${rowCls}">
          <div class="eon-age-main">
            <span class="eon-age-code">${row.aeon_roman}.${row.age}</span>
            <span class="eon-age-label">${row.label || 'Age'}</span>
          </div>
          <div class="eon-age-meta">
            <span class="eon-age-window">${row.start_time}–${row.end_time}</span>
            <span class="eon-age-badge">${isCurrentAge ? 'ACTIVE' : `${row.duration_minutes}m`}</span>
          </div>
        </div>
      `;
    }).join('') : '';

    containerEl.innerHTML = `
      <div class="eon-fixed-layout">
        <div class="eon-section">
          <div class="eon-section-head">
            <span>AEONS (00:00–23:59 UTC)</span>
            <span class="eon-live-tag">ACTIVE: ${active.code}</span>
          </div>
          <div class="eon-aeons-bar" id="eon-aeons-bar">${aeonButtonsHtml}</div>
        </div>

        <div class="eon-section">
          <div class="eon-section-head">
            <span>AGES // AEON ${displayedGroup ? displayedGroup.aeon_roman : active.aeon_roman}</span>
            <span class="eon-countdown">-${formatDurationMMSS(active.remaining_seconds)}</span>
          </div>
          <div class="eon-progress-track" aria-hidden="true">
            <div class="eon-progress-fill" style="width: ${pct}%;"></div>
          </div>
          <div class="eon-ages-list" id="eon-ages-list">${agesRowsHtml}</div>
        </div>
      </div>

      <div class="overlay-kv" style="margin-top: 8px;"><span class="overlay-k">UTC DATE</span><span class="overlay-v gold">${rec ? rec.seed_date_utc : world.activeUtcDate}</span></div>
      <div class="overlay-kv"><span class="overlay-k">AEON SOURCE</span><span class="overlay-v ${state.source === 'database' ? 'live' : 'fallback'}">${state.source.toUpperCase()}</span></div>
      <div class="overlay-kv"><span class="overlay-k">SEED SOURCE</span><span class="overlay-v ${seedSourceClass}">${seedSourceLabel}</span></div>
    `;

    const barEl = containerEl.querySelector('#eon-aeons-bar');
    if (barEl) {
      barEl.querySelectorAll('.eon-aeon-btn').forEach(btn => {
        btn.addEventListener('click', () => {
          state.inspectedAeonNum = Number(btn.dataset.aeonNum);
          if (typeof onUpdate === 'function') onUpdate();
        });
      });
    }
  }

  return {
    state,
    syncClock,
    refreshSchedule,
    renderPanelBody
  };
}