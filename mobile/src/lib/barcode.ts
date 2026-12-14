import type { CatalogProduct, Pack } from './types';

/**
 * Même règle que le site (App\Support\Barcode) : un même article peut être lu en UPC-A (12),
 * EAN-13 (avec un 0 devant) ou GTIN-14 ; on compare les variantes avec / sans zéros de tête.
 */
export function codeVariants(code: string): string[] {
  const c = (code || '').replace(/\s+/g, '');
  if (!c) return [];
  const out = new Set([c]);
  if (/^\d+$/.test(c)) {
    const core = c.replace(/^0+/, '');
    [8, 12, 13, 14].forEach(len => { if (core.length <= len) out.add(core.padStart(len, '0')); });
    if (core) out.add(core);
  }
  return [...out];
}

export type CodeIndex = Map<string, { product: CatalogProduct; pack: Pack }>;

export function buildIndex(catalog: CatalogProduct[]): CodeIndex {
  const idx: CodeIndex = new Map();
  catalog.forEach(product => product.packagings.forEach(pack => {
    if (pack.barcode) codeVariants(pack.barcode).forEach(v => { if (!idx.has(v)) idx.set(v, { product, pack }); });
  }));
  return idx;
}

export function findCode(idx: CodeIndex, code: string) {
  for (const v of codeVariants(code)) {
    const hit = idx.get(v);
    if (hit) return hit;
  }
  return null;
}
