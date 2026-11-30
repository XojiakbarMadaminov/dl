// Convert the pinned OCHA/HDX WGS84 shapefiles to the Results catalogue and GeoJSON.
// Usage: node tools/build-results-geography.cjs C:/tmp/dialog-results-geography
// Download URLs, provenance and license: database/data/results/SOURCE.md.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '..');
const input = process.argv[2];
if (!input) throw new Error('Pass the directory containing the extracted adm1 and adm2 folders.');
const source = {
  name: 'OCHA COD-AB / HDX: Uzbekistan administrative boundaries',
  url: 'https://data.humdata.org/dataset/cod-ab-uzb',
  version: 'uzb_admbnda_2018b; reviewed January 2024',
  license: 'CC BY 3.0 IGO',
  license_url: 'https://creativecommons.org/licenses/by/3.0/igo/legalcode',
  retrieved_at: '2026-11-30',
  attribution: 'OCHA; vetted by ITOS with funding from USAID; via Humanitarian Data Exchange',
};

function dbf(file) {
  const buffer = fs.readFileSync(file);
  const fields = [];
  for (let p = 32; buffer[p] !== 13; p += 32) {
    fields.push({ name: buffer.subarray(p, p + 11).toString().replace(/\0/g, ''), size: buffer[p + 16] });
  }
  const records = [];
  for (let i = 0; i < buffer.readUInt32LE(4); i++) {
    let p = buffer.readUInt16LE(8) + i * buffer.readUInt16LE(10);
    if (buffer[p++] === 42) throw new Error('Deleted DBF row would break geometry alignment.');
    const row = {};
    for (const field of fields) {
      row[field.name] = buffer.subarray(p, p + field.size).toString('utf8').trim();
      p += field.size;
    }
    records.push(row);
  }
  return records;
}

function signedArea(ring) {
  let area = 0;
  for (let i = 0; i < ring.length - 1; i++) area += ring[i][0] * ring[i + 1][1] - ring[i + 1][0] * ring[i][1];
  return area / 2;
}

function inside(point, ring) {
  let result = false;
  for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
    const [x, y] = ring[i];
    const [jx, jy] = ring[j];
    if ((y > point[1]) !== (jy > point[1]) && point[0] < (jx - x) * (point[1] - y) / (jy - y) + x) result = !result;
  }
  return result;
}

function shapes(file) {
  const buffer = fs.readFileSync(file);
  if (buffer.readInt32BE(0) !== 9994 || buffer.readInt32LE(32) !== 5) throw new Error('Expected Polygon shapefile.');
  const results = [];
  for (let p = 100; p < buffer.length;) {
    const bytes = buffer.readInt32BE(p + 4) * 2;
    const record = buffer.subarray(p + 8, p + 8 + bytes);
    p += 8 + bytes;
    if (record.readInt32LE(0) !== 5) throw new Error('Unexpected geometry record.');
    const parts = record.readInt32LE(36);
    const points = record.readInt32LE(40);
    const offsets = Array.from({ length: parts }, (_, i) => record.readInt32LE(44 + i * 4));
    offsets.push(points);
    const coordinates = Array.from({ length: points }, (_, i) => [record.readDoubleLE(44 + parts * 4 + i * 16), record.readDoubleLE(52 + parts * 4 + i * 16)]);
    if (coordinates.some(([x, y]) => !Number.isFinite(x) || !Number.isFinite(y) || x < -180 || x > 180 || y < -90 || y > 90)) throw new Error('Expected WGS84 coordinates.');
    const rings = offsets.slice(0, -1).map((start, i) => coordinates.slice(start, offsets[i + 1]));
    const outers = rings.filter(ring => signedArea(ring) < 0).map(ring => [ring.slice().reverse()]);
    for (const hole of rings.filter(ring => signedArea(ring) >= 0)) {
      const outer = outers.find(polygon => inside(hole[0], polygon[0]));
      if (!outer) throw new Error('Unassigned hole; inspect source geometry.');
      outer.push(hole.slice().reverse());
    }
    if (!outers.length) throw new Error('No polygon outer rings.');
    results.push({ type: 'MultiPolygon', coordinates: outers });
  }
  return results;
}

const areas = [];
const hashes = {};
fs.mkdirSync(path.join(root, 'database/data/results'), { recursive: true });
for (const level of [1, 2]) {
  const stem = path.join(input, 'adm' + level, 'uzb_admbnda_adm' + level + '_2018b');
  if (!fs.readFileSync(stem + '.prj', 'utf8').includes('GCS_WGS_1984')) throw new Error('Unsupported CRS.');
  const records = dbf(stem + '.dbf');
  const geometry = shapes(stem + '.shp');
  if (records.length !== geometry.length) throw new Error('Record/geometry count mismatch.');
  hashes['ADM' + level] = crypto.createHash('sha256').update(fs.readFileSync(stem + '.shp')).digest('hex');
  const features = records.map((row, i) => {
    const code = row['ADM' + level + '_PCODE'];
    const parent = level === 1 ? null : row.ADM1_PCODE;
    const type = level === 1 ? row.ADM1TYPE_U : row.ADM2TYPEUZ;
    const sourceName = row['ADM' + level + '_UZ'];
    const baseName = sourceName.replace(/\s+(?:sh|ш)\.$/iu, '');
    const suffix = /tuman/iu.test(type) ? 'tumani' : /shahar|shahri/iu.test(type) ? 'shahri' : type;
    const name = code === 'UZ35' ? "Qoraqalpog‘iston Respublikasi" : [baseName, suffix].filter(Boolean).join(' ');
    if (!code || !name || areas.some(area => area.code === code)) throw new Error('Invalid/duplicate source code.');
    if (parent && !areas.some(area => area.code === parent && area.level === 'region')) throw new Error('Unknown parent source code.');
    areas.push({ code, parent_code: parent, name, source_name: sourceName, source_type: type, level: level === 1 ? 'region' : 'local', geometry_id: code });
    return { type: 'Feature', id: code, properties: { area_code: code, parent_code: parent, name }, geometry: geometry[i] };
  });
  fs.writeFileSync(path.join(root, 'database/data/results/adm' + level + '.geojson'), JSON.stringify({ type: 'FeatureCollection', source, features }) + '\n');
}
if (areas.filter(area => area.level === 'region').length !== 14 || areas.filter(area => area.level === 'local').length !== 199) throw new Error('Unexpected pinned source counts.');
fs.writeFileSync(path.join(root, 'database/data/results/areas.json'), JSON.stringify({ source: { ...source, shapefile_sha256: hashes }, areas }, null, 2) + '\n');
process.stdout.write(JSON.stringify({ regions: 14, local_areas: 199, hashes }) + '\n');
