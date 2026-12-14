import { useFocusEffect } from 'expo-router';
import { useCallback, useRef, useState } from 'react';
import { api } from './api';

type Page<T> = { data: T[]; next_page: number | null };

/**
 * Liste paginée rechargée à chaque retour sur l'écran : `url` sans le numéro de page
 * (ex : « /accounting/invoices?todo=to_pay »). Renvoie aussi la dernière réponse complète (compteurs…).
 */
export function usePaged<T, R extends Page<T> = Page<T>>(url: string) {
  const [items, setItems] = useState<T[] | null>(null);
  const [last, setLast] = useState<R | null>(null);
  const [next, setNext] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [refreshing, setRefreshing] = useState(false);
  const [loadingMore, setLoadingMore] = useState(false);
  const req = useRef(0);

  const load = useCallback(async (page = 1) => {
    const id = ++req.current;
    try {
      const r = await api<R>(`${url}${url.includes('?') ? '&' : '?'}page=${page}`);
      if (id !== req.current) return;
      setLast(r);
      setItems(old => page === 1 ? r.data : [...(old ?? []), ...r.data]);
      setNext(r.next_page);
      setError(null);
    } catch (e: any) { if (id === req.current) setError(e.message); }
  }, [url]);

  useFocusEffect(useCallback(() => { load(1); }, [load]));

  const refresh = useCallback(async () => { setRefreshing(true); await load(1); setRefreshing(false); }, [load]);
  const more = useCallback(async () => {
    if (!next || loadingMore) return;
    setLoadingMore(true); await load(next); setLoadingMore(false);
  }, [next, loadingMore, load]);
  const reset = useCallback(() => setItems(null), []);

  return { items, last, error, refreshing, loadingMore, refresh, more, reset, reload: () => load(1) };
}
