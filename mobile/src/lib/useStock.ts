import { useCallback, useEffect, useState } from 'react';
import { api } from './api';
import type { StockSummary } from './types';

/** Nom du magasin et quantités actuelles par produit (unité de base). */
export function useStockLevels(id: string | undefined) {
  const [name, setName] = useState('');
  const [levels, setLevels] = useState<Record<string, number> | null>(null);
  const [error, setError] = useState<string | null>(null);

  const reload = useCallback(async () => {
    if (!id) return;
    try {
      const [l, s] = await Promise.all([
        api<Record<string, number>>(`/stocks/${id}/levels`),
        api<{ stocks: StockSummary[] }>('/stocks'),
      ]);
      setLevels(Array.isArray(l) ? {} : l);
      setName(s.stocks.find(x => String(x.id) === String(id))?.name ?? '');
      setError(null);
    } catch (e: any) { setError(e.message); }
  }, [id]);
  useEffect(() => { reload(); }, [reload]);

  return { name, levels, error, reload };
}
