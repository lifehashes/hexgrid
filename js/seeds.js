const FNV1A_32_OFFSET = 0x811c9dc5;
const FNV1A_32_PRIME = 0x01000193;
export const SEED_ENDPOINT_URL = 'php/DailySeedSolver.php';

export const FACTION_ARCHETYPES = {
  RED: [
    { faction: 'RED', structure: 'Empire',   flavor: 'strong', designation: 'Autocracy' },
    { faction: 'RED', structure: 'Empire',   flavor: 'weak',   designation: 'Combine' },
    { faction: 'RED', structure: 'Republic', flavor: 'strong', designation: 'Hegemony' },
    { faction: 'RED', structure: 'Republic', flavor: 'weak',   designation: 'Commonwealth' }
  ],
  CYAN: [
    { faction: 'CYAN', structure: 'Federation', flavor: 'strong', designation: 'Union' },
    { faction: 'CYAN', structure: 'Federation', flavor: 'weak',   designation: 'League' },
    { faction: 'CYAN', structure: 'Coalition',  flavor: 'strong', designation: 'Confederation' },
    { faction: 'CYAN', structure: 'Coalition',  flavor: 'weak',   designation: 'Syndicate' }
  ]
};

export function getCurrentUtcDateString(dateObj = new Date()) {
  const y = dateObj.getUTCFullYear();
  const m = String(dateObj.getUTCMonth() + 1).padStart(2, '0');
  const d = String(dateObj.getUTCDate()).padStart(2, '0');
  return `${y}-${m}-${d}`;
}

export function getUtcDatePatterns(utcDateStr) {
  const parts = String(utcDateStr || getCurrentUtcDateString()).split('-');
  const yyyy = parts[0] || '2026';
  const mm = parts[1] || '01';
  const dd = parts[2] || '01';
  const yy = yyyy.slice(-2);
  return [
    { suite: 8, token: `${mm}${dd}${yyyy}` },
    { suite: 6, token: `${mm}${dd}${yy}` },
    { suite: 4, token: `${mm}${dd}` }
  ];
}

export function fnv1a32(input) {
  const bytes = new TextEncoder().encode(String(input));
  let hash = FNV1A_32_OFFSET >>> 0;

  for (let i = 0; i < bytes.length; i++) {
    hash ^= bytes[i];
    hash = Math.imul(hash, FNV1A_32_PRIME) >>> 0;
  }

  return hash >>> 0;
}

export function createMulberry32(seed32) {
  let s = (Number(seed32) >>> 0);
  return function nextRand() {
    s = (s + 0x6D2B79F5) >>> 0;
    let t = Math.imul(s ^ (s >>> 15), 1 | s);
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}

export function buildLocalFallbackSeedRecord(utcDateStr) {
  const fallbackSalt = `local-fallback:${utcDateStr}`;
  return {
    seed_date_utc: utcDateStr,
    nist_pulse_id: 0,
    salt_value: fallbackSalt,
    terrain_seed: fnv1a32(`hxgrd:v1:terrain:${fallbackSalt}`),
    resources_seed: fnv1a32(`hxgrd:v1:resources:${fallbackSalt}`),
    factions_seed: fnv1a32(`hxgrd:v1:factions:${fallbackSalt}`),
    _source: 'local-fallback'
  };
}

export async function fetchDailySeedFromBackend(utcDateStr) {
  const url = `${SEED_ENDPOINT_URL}?date=${encodeURIComponent(utcDateStr)}`;
  const resp = await fetch(url, {
    method: 'GET',
    headers: { 'Accept': 'application/json' },
    cache: 'no-store'
  });

  if (!resp.ok) {
    throw new Error(`Seed endpoint HTTP ${resp.status}`);
  }

  const data = await resp.json();
  if (!data || !data.ok || !data.seed) {
    throw new Error(data && data.error ? data.error : 'Malformed seed response');
  }

  return {
    seed_date_utc: String(data.seed.seed_date_utc),
    nist_pulse_id: Number(data.seed.nist_pulse_id),
    salt_value: String(data.seed.salt_value),
    terrain_seed: (Number(data.seed.terrain_seed) >>> 0),
    resources_seed: (Number(data.seed.resources_seed) >>> 0),
    factions_seed: (Number(data.seed.factions_seed) >>> 0),
    factions: data.factions || null,
    _source: 'backend'
  };
}

export function deriveFactionConfig(factionsSeed, backendFactions = null) {
  if (backendFactions && backendFactions.red && backendFactions.cyan) {
    return {
      factionsSeed: factionsSeed >>> 0,
      red: backendFactions.red,
      cyan: backendFactions.cyan
    };
  }

  const rand = createMulberry32(factionsSeed);
  const redList = FACTION_ARCHETYPES.RED;
  const cyanList = FACTION_ARCHETYPES.CYAN;
  return {
    factionsSeed: factionsSeed >>> 0,
    red: redList[Math.floor(rand() * redList.length)],
    cyan: cyanList[Math.floor(rand() * cyanList.length)]
  };
}