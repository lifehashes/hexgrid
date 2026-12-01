import { createMulberry32, deriveFactionConfig } from './seeds.js';

export const SQRT3 = Math.sqrt(3);

export const GRID_CONFIG = {
  cols: 48,
  rows: 30,
  total: 1440,
  radius: 18,
  label: '48 × 30 (1,440)'
};

export const TERRAIN_NAMES = ['OPEN', 'ROUGH', 'DENSE', 'INACCESSIBLE'];

export const RESOURCES = [
  { id: 1, name: 'HYDROCARBONS', family: 'energy', color: '#eab308', glyph: 'tri' },
  { id: 2, name: 'ISOTOPES', family: 'energy', color: '#eab308', glyph: 'quad' },
  { id: 3, name: 'CLATHRATES', family: 'energy', color: '#eab308', glyph: 'cross' },
  { id: 4, name: 'COBALT', family: 'metal', color: '#94a3b8', glyph: 'tri' },
  { id: 5, name: 'TITANIUM', family: 'metal', color: '#94a3b8', glyph: 'quad' },
  { id: 6, name: 'IRIDIUM', family: 'metal', color: '#94a3b8', glyph: 'cross' },
  { id: 7, name: 'SILICATES', family: 'composite', color: '#22c55e', glyph: 'tri' },
  { id: 8, name: 'POLYMERS', family: 'composite', color: '#22c55e', glyph: 'quad' },
  { id: 9, name: 'FERRITES', family: 'composite', color: '#22c55e', glyph: 'cross' },
  { id: 10, name: 'ANTIMATTER', family: 'exotic', color: '#c084fc', glyph: 'tri' },
  { id: 11, name: 'TACHYONS', family: 'exotic', color: '#c084fc', glyph: 'quad' },
  { id: 12, name: 'OMEGA', family: 'exotic', color: '#c084fc', glyph: 'cross' }
];

export const RESOURCE_BY_ID = {};
RESOURCES.forEach(r => { RESOURCE_BY_ID[r.id] = r; });

export const TIER_NAMES = ['', 'LOW [T1]', 'MODERATE [T2]', 'RICH [T3]'];

export const unitHexPath = new Path2D();
for (let i = 0; i < 6; i++) {
  const angle = (Math.PI / 180) * (60 * i - 30);
  const vx = Math.cos(angle);
  const vy = Math.sin(angle);
  if (i === 0) unitHexPath.moveTo(vx, vy);
  else unitHexPath.lineTo(vx, vy);
}
unitHexPath.closePath();

export const innerHexPath = new Path2D();
const innerScale = 0.74;
for (let i = 0; i < 6; i++) {
  const angle = (Math.PI / 180) * (60 * i - 30);
  const vx = Math.cos(angle) * innerScale;
  const vy = Math.sin(angle) * innerScale;
  if (i === 0) innerHexPath.moveTo(vx, vy);
  else innerHexPath.lineTo(vx, vy);
}
innerHexPath.closePath();

function createStripePattern(ctx, tileSize, lineWidth, strokeStyle, crossed) {
  const off = document.createElement('canvas');
  off.width = tileSize;
  off.height = tileSize;
  const octx = off.getContext('2d');
  octx.strokeStyle = strokeStyle;
  octx.lineWidth = lineWidth;
  octx.lineCap = 'square';

  octx.beginPath();
  octx.moveTo(-tileSize * 0.5, tileSize * 0.5);
  octx.lineTo(tileSize * 0.5, -tileSize * 0.5);
  octx.moveTo(0, tileSize);
  octx.lineTo(tileSize, 0);
  octx.moveTo(tileSize * 0.5, tileSize * 1.5);
  octx.lineTo(tileSize * 1.5, tileSize * 0.5);
  octx.stroke();

  if (crossed) {
    octx.beginPath();
    octx.moveTo(tileSize * 0.5, -tileSize * 0.5);
    octx.lineTo(tileSize * 1.5, tileSize * 0.5);
    octx.moveTo(0, 0);
    octx.lineTo(tileSize, tileSize);
    octx.moveTo(-tileSize * 0.5, tileSize * 0.5);
    octx.lineTo(tileSize * 0.5, tileSize * 1.5);
    octx.stroke();
  }
  return ctx.createPattern(off, 'repeat');
}

function createResourceDotPattern(ctx, color, glyph, tier) {
  const tileSize = tier === 1 ? 14 : (tier === 2 ? 9 : 6);
  const off = document.createElement('canvas');
  off.width = tileSize;
  off.height = tileSize;
  const octx = off.getContext('2d');
  octx.fillStyle = color;
  octx.globalAlpha = tier === 1 ? 0.55 : (tier === 2 ? 0.75 : 0.95);

  const r = tier === 1 ? 0.85 : (tier === 2 ? 0.95 : 1.05);
  const c = tileSize * 0.5;
  const d = tileSize * 0.24;

  function drawDot(x, y) {
    octx.beginPath();
    octx.arc(x, y, r, 0, Math.PI * 2);
    octx.fill();
  }

  if (glyph === 'tri') {
    drawDot(c, c - d);
    drawDot(c - d, c + d * 0.8);
    drawDot(c + d, c + d * 0.8);
  } else if (glyph === 'quad') {
    drawDot(c - d, c - d);
    drawDot(c + d, c - d);
    drawDot(c - d, c + d);
    drawDot(c + d, c + d);
  } else {
    drawDot(c, c);
    drawDot(c - d * 1.1, c);
    drawDot(c + d * 1.1, c);
    drawDot(c, c - d * 1.1);
    drawDot(c, c + d * 1.1);
  }
  return ctx.createPattern(off, 'repeat');
}

export function createWorldCanvasPatterns(ctx) {
  const terrainPatterns = {
    1: createStripePattern(ctx, 10, 0.75, 'rgba(148, 163, 184, 0.22)', false),
    2: createStripePattern(ctx, 5, 0.75, 'rgba(148, 163, 184, 0.28)', false),
    3: createStripePattern(ctx, 7, 0.80, 'rgba(148, 163, 184, 0.34)', true)
  };

  const resourcePatterns = {};
  RESOURCES.forEach(res => {
    resourcePatterns[res.id] = {
      1: createResourceDotPattern(ctx, res.color, res.glyph, 1),
      2: createResourceDotPattern(ctx, res.color, res.glyph, 2),
      3: createResourceDotPattern(ctx, res.color, res.glyph, 3)
    };
  });

  return { terrainPatterns, resourcePatterns };
}

export function generateTerrainShuffleMapping(totalCount, terrainSeed) {
  const rand = createMulberry32(terrainSeed);
  const arr = new Array(totalCount);
  for (let i = 0; i < totalCount; i++) arr[i] = i;
  for (let i = totalCount - 1; i > 0; i--) {
    const j = Math.floor(rand() * (i + 1));
    [arr[i], arr[j]] = [arr[j], arr[i]];
  }
  return arr;
}

export function createWorldState() {
  const { cols, rows, total, radius } = GRID_CONFIG;
  return {
    cols,
    rows,
    total,
    hexRadius: radius,
    currentFaction: 'neutral',
    activeOverlay: null,
    activeUtcDate: null,
    activeSeedState: null,
    activeDailyFactions: null,
    randomizedMapping: [],
    inverseRandomMapping: [],
    factionMap: new Map(),
    terrainMap: new Uint8Array(total),
    resourceData: new Uint8Array(total),
    activeResourceFilters: new Set(),
    routes: []
  };
}

export function populateWorldFromSeeds(world, seedRecord) {
  const { cols, total, terrainMap, resourceData, routes } = world;
  resourceData.fill(0);
  routes.length = 0;

  world.randomizedMapping = generateTerrainShuffleMapping(total, seedRecord.terrain_seed);
  world.inverseRandomMapping = new Array(total);
  for (let gridIdx = 0; gridIdx < total; gridIdx++) {
    world.inverseRandomMapping[world.randomizedMapping[gridIdx]] = gridIdx;
  }

  const terrainRand = createMulberry32(seedRecord.terrain_seed);
  const phase1 = terrainRand() * Math.PI * 2;
  const phase2 = terrainRand() * Math.PI * 2;
  const jitter1 = (terrainRand() - 0.5) * 0.08;
  const jitter2 = (terrainRand() - 0.5) * 0.08;

  for (let i = 0; i < total; i++) {
    const r = Math.floor(i / cols);
    const c = i % cols;

    const n1 = Math.sin(c * (0.23 + jitter1) + Math.cos(r * 0.19 + phase1) * 1.7);
    const n2 = Math.cos(r * (0.29 + jitter2) - Math.sin(c * 0.17 + phase2) * 1.4);
    const field = (n1 + n2) * 0.5;

    let tType = 0;
    if (field > 0.62) tType = 3;
    else if (field > 0.34) tType = 2;
    else if (field > 0.08) tType = 1;
    terrainMap[i] = tType;
  }

  const resourceRand = createMulberry32(seedRecord.resources_seed);
  const resPhaseA = resourceRand() * Math.PI * 2;
  const resPhaseB = resourceRand() * Math.PI * 2;

  for (let i = 0; i < total; i++) {
    const r = Math.floor(i / cols);
    const c = i % cols;
    const rand1 = resourceRand();

    if (rand1 < 0.22) {
      const wave = Math.sin(c * 0.15 + r * 0.13 + resPhaseA) + Math.cos(c * 0.11 - r * 0.18 + resPhaseB);
      const normWave = (wave + 2) / 4;
      const mixed = (normWave * 0.65 + (rand1 / 0.22) * 0.35) % 1;
      const resId = Math.min(12, Math.floor(mixed * 12) + 1);

      const rand2 = resourceRand();
      const tier = rand2 < 0.55 ? 1 : (rand2 < 0.85 ? 2 : 3);
      resourceData[i] = (resId << 2) | tier;
    }
  }

  world.activeDailyFactions = deriveFactionConfig(seedRecord.factions_seed, seedRecord.factions || null);
}

export function indexToAxial(index, cols) {
  const r = Math.floor(index / cols);
  const c = index % cols;
  const q = c - ((r - (r & 1)) >> 1);
  return { q, r };
}

export function axialToIndex(q, r, cols, rows) {
  const col = q + ((r - (r & 1)) >> 1);
  if (col < 0 || col >= cols || r < 0 || r >= rows) return -1;
  return r * cols + col;
}

export function getNeighbors(index, cols, rows) {
  const { q, r } = indexToAxial(index, cols);
  const directionsEven = [
    { dq: 1, dr: 0 }, { dq: 0, dr: 1 }, { dq: -1, dr: 1 },
    { dq: -1, dr: 0 }, { dq: -1, dr: -1 }, { dq: 0, dr: -1 }
  ];
  const directionsOdd = [
    { dq: 1, dr: 0 }, { dq: 1, dr: 1 }, { dq: 0, dr: 1 },
    { dq: -1, dr: 0 }, { dq: 0, dr: -1 }, { dq: 1, dr: -1 }
  ];
  const dirs = (r & 1) ? directionsOdd : directionsEven;
  const neighbors = [];
  for (const d of dirs) {
    const nIdx = axialToIndex(q + d.dq, r + d.dr, cols, rows);
    if (nIdx !== -1) neighbors.push(nIdx);
  }
  return neighbors;
}

export function getSettlementInfluenceRadius() {
  return 1;
}

export function computeSpheresOfInfluence(world) {
  const { total, cols, rows, factionMap } = world;
  const influenceMap = new Map();

  for (let i = 0; i < total; i++) {
    const fac = factionMap.get(i);
    if (!fac) continue;

    const maxSteps = getSettlementInfluenceRadius(i);
    const visited = new Set([i]);
    const queue = [{ idx: i, dist: 0 }];

    while (queue.length > 0) {
      const { idx, dist } = queue.shift();
      if (dist >= maxSteps) continue;

      for (const nIdx of getNeighbors(idx, cols, rows)) {
        if (!visited.has(nIdx)) {
          visited.add(nIdx);
          const nextDist = dist + 1;
          queue.push({ idx: nIdx, dist: nextDist });

          const existing = influenceMap.get(nIdx);
          const tierVal = maxSteps - nextDist + 1;
          if (!existing || tierVal > existing.tierVal) {
            influenceMap.set(nIdx, { faction: fac, tierVal });
          }
        }
      }
    }
  }
  return influenceMap;
}

function heuristic(idxA, idxB, cols) {
  const a = indexToAxial(idxA, cols);
  const b = indexToAxial(idxB, cols);
  return (Math.abs(a.q - b.q) + Math.abs(a.q + a.r - b.q - b.r) + Math.abs(a.r - b.r)) / 2;
}

export function findPath(world, startIdx, goalIdx, opposingFaction) {
  const { cols, rows, factionMap } = world;
  const openSet = [startIdx];
  const cameFrom = new Map();
  const gScore = new Map();
  const fScore = new Map();

  gScore.set(startIdx, 0);
  fScore.set(startIdx, heuristic(startIdx, goalIdx, cols));

  while (openSet.length > 0) {
    let lowestIdx = 0;
    let lowestScore = fScore.get(openSet[0]) ?? Infinity;
    for (let i = 1; i < openSet.length; i++) {
      const score = fScore.get(openSet[i]) ?? Infinity;
      if (score < lowestScore) {
        lowestScore = score;
        lowestIdx = i;
      }
    }

    const current = openSet.splice(lowestIdx, 1)[0];
    if (current === goalIdx) {
      const path = [current];
      let curr = current;
      while (cameFrom.has(curr)) {
        curr = cameFrom.get(curr);
        path.unshift(curr);
      }
      return path;
    }

    for (const neighbor of getNeighbors(current, cols, rows)) {
      const owner = factionMap.get(neighbor);
      if (opposingFaction && owner === opposingFaction) {
        continue;
      }

      const tentativeG = (gScore.get(current) ?? Infinity) + 1;
      if (tentativeG < (gScore.get(neighbor) ?? Infinity)) {
        cameFrom.set(neighbor, current);
        gScore.set(neighbor, tentativeG);
        fScore.set(neighbor, tentativeG + heuristic(neighbor, goalIdx, cols));
        if (!openSet.includes(neighbor)) {
          openSet.push(neighbor);
        }
      }
    }
  }
  return null;
}

export function triggerRouteScan(world) {
  const { total, factionMap, currentFaction, routes } = world;
  const factionHexes = [];
  for (let i = 0; i < total; i++) {
    if (factionMap.get(i) === currentFaction) {
      factionHexes.push(i);
    }
  }

  if (factionHexes.length < 2) {
    console.log('Need at least 2 faction-aligned hexagons to compute routes.');
    return;
  }

  const opposingFaction = currentFaction === 'red' ? 'cyan' : (currentFaction === 'cyan' ? 'red' : null);
  routes.length = 0;

  for (let i = 0; i < factionHexes.length; i++) {
    for (let j = i + 1; j < factionHexes.length; j++) {
      const path = findPath(world, factionHexes[i], factionHexes[j], opposingFaction);
      if (path) {
        routes.push({ faction: currentFaction, path });
      }
    }
  }
  console.log(`Route scan complete. Established trade links: ${routes.length}`);
}

export function screenToHex(world, camera, sx, sy) {
  const { cols, rows, hexRadius, randomizedMapping, factionMap, terrainMap, resourceData } = world;
  const { camX, camY, zoom } = camera;

  const wx = (sx - camX) / zoom;
  const wy = (sy - camY) / zoom;

  const q = ((SQRT3 / 3) * wx - (1 / 3) * wy) / hexRadius;
  const r = ((2 / 3) * wy) / hexRadius;

  let x = q;
  let z = r;
  let y = -x - z;

  let rx = Math.round(x);
  let ry = Math.round(y);
  let rz = Math.round(z);

  const xDiff = Math.abs(rx - x);
  const yDiff = Math.abs(ry - y);
  const zDiff = Math.abs(rz - z);

  if (xDiff > yDiff && xDiff > zDiff) {
    rx = -ry - rz;
  } else if (yDiff > zDiff) {
    ry = -rx - rz;
  } else {
    rz = -rx - ry;
  }

  const row = rz;
  const col = rx + ((rz - (rz & 1)) >> 1);

  if (col < 0 || col >= cols || row < 0 || row >= rows) return null;

  const gridIndex = row * cols + col;
  const assignedIndex = randomizedMapping[gridIndex] ?? gridIndex;
  const faction = factionMap.get(gridIndex) || null;
  const terrain = terrainMap[gridIndex] || 0;
  const packedRes = resourceData[gridIndex] || 0;
  const resId = packedRes >> 2;
  const resTier = packedRes & 3;

  return { col, row, index: gridIndex, assignedIndex, faction, terrain, resId, resTier };
}