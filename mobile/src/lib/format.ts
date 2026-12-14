/** Quantités : le stock est tenu en unité de base (g, mL, pièce) ; affichage en kg / L. */
export function displayUnit(symbol: string): { label: string; factor: number } {
  const s = (symbol || '').toLowerCase();
  if (s === 'g') return { label: 'kg', factor: 1000 };
  if (s === 'ml') return { label: 'L', factor: 1000 };
  return { label: symbol || 'unité', factor: 1 };
}

/** 1234.5 → « 1 234,5 » (3 décimales au plus). */
export function num(n: number, decimals = 3): string {
  if (!isFinite(n)) return '0';
  const r = Math.round(n * 10 ** decimals) / 10 ** decimals;
  const [int, dec] = Math.abs(r).toFixed(decimals).split('.');
  const intFmt = int.replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
  const decFmt = (dec || '').replace(/0+$/, '');
  return (r < 0 ? '-' : '') + intFmt + (decFmt ? ',' + decFmt : '');
}

export function fmtQty(base: number, symbol: string): string {
  const d = displayUnit(symbol);
  if (d.factor > 1 && Math.abs(base) >= d.factor) return `${num(base / d.factor)} ${d.label}`;
  return `${num(base)} ${symbol}`.trim();
}

/** Saisie : « 2,5 » ou « 2.5 » → 2.5 */
export function parseNum(s: string | number | null | undefined): number {
  if (typeof s === 'number') return s;
  const n = parseFloat(String(s ?? '').replace(/\s/g, '').replace(',', '.'));
  return isFinite(n) ? n : 0;
}

/** Nom court d'un emballage : « Carton de 12 boîtes » → « Carton ». */
export function shortName(name: string): string {
  return (name || '').trim().split(/\s+(?:de|d'|\(|·)\s*/)[0] || name;
}

/** Pluriel simple : bocal → bocaux, carton → cartons. */
export function plural(name: string, n: number): string {
  const w = shortName(name).toLowerCase();
  if (n < 2) return w;
  return w.split(' ').map((x, i) => {
    if (i > 0 && ['de', 'en', 'à'].includes(x)) return x;
    if (/[sxz]$/.test(x)) return x;
    if (/al$/.test(x)) return x.slice(0, -2) + 'aux';
    if (/(eau|eu)$/.test(x)) return x + 'x';
    return x + 's';
  }).join(' ');
}

export function fmtDate(iso: string): string {
  const d = new Date(iso);
  const p = (n: number) => String(n).padStart(2, '0');
  return `${p(d.getDate())}/${p(d.getMonth() + 1)} ${p(d.getHours())}:${p(d.getMinutes())}`;
}

/** Quantité de base → saisie en kg / L (« 2,5 »). */
export function toInput(base: number | null | undefined, symbol: string): string {
  if (!base) return '';
  const v = Math.round((base / displayUnit(symbol).factor) * 1000) / 1000;
  return String(v).replace('.', ',');
}

/** Saisie en kg / L → quantité de base (g, mL…). */
export function fromInput(s: string, symbol: string): number {
  return Math.round(parseNum(s) * displayUnit(symbol).factor * 100) / 100;
}
