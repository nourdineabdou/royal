import * as SecureStore from 'expo-secure-store';
import * as Device from 'expo-device';
import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { api, configureApi, normalizeServer } from './api';
import { buildIndex, findCode, type CodeIndex } from './barcode';
import type { CatalogProduct, User } from './types';

const K_SERVER = 'royal.server';
const K_TOKEN = 'royal.token';

type Session = {
  ready: boolean;
  server: string;
  user: User | null;
  login: (server: string, login: string, password: string) => Promise<void>;
  logout: () => Promise<void>;
  setUser: (u: User) => void;
  refreshUser: () => Promise<void>;
  // Catalogue (scan / recherche), chargé une fois puis gardé en mémoire
  catalog: CatalogProduct[] | null;
  loadCatalog: (force?: boolean) => Promise<CatalogProduct[]>;
  lookup: (code: string) => Promise<ReturnType<typeof findCode>>;
};

const Ctx = createContext<Session | null>(null);

export function SessionProvider({ children }: { children: ReactNode }) {
  const [ready, setReady] = useState(false);
  const [server, setServer] = useState('');
  const [user, setUserState] = useState<User | null>(null);
  const [catalog, setCatalog] = useState<CatalogProduct[] | null>(null);
  const index = useRef<CodeIndex>(new Map());
  const loading = useRef<Promise<CatalogProduct[]> | null>(null);

  const clear = useCallback(async () => {
    await SecureStore.deleteItemAsync(K_TOKEN);
    configureApi({ token: null });
    setUserState(null);
    setCatalog(null);
    index.current = new Map();
  }, []);

  // Au démarrage : serveur et jeton mémorisés → profil
  useEffect(() => {
    (async () => {
      const [s, t] = await Promise.all([SecureStore.getItemAsync(K_SERVER), SecureStore.getItemAsync(K_TOKEN)]);
      configureApi({ baseUrl: s || '', token: t, onUnauthorized: () => { clear(); } });
      setServer(s || '');
      if (s && t) {
        try {
          const r = await api<{ user: User }>('/me');
          setUserState(r.user);
        } catch (e: any) {
          if (e?.status === 401) await clear();
          // Hors ligne : on garde le jeton, l'écran de connexion proposera de réessayer
        }
      }
      setReady(true);
    })();
  }, [clear]);

  const login = useCallback(async (srv: string, login: string, password: string) => {
    const s = normalizeServer(srv);
    configureApi({ baseUrl: s, token: null });
    const device = [Device.manufacturer, Device.modelName].filter(Boolean).join(' ') || 'Téléphone';
    const r = await api<{ token: string; user: User }>('/login', { method: 'POST', body: { login, password, device } });
    await SecureStore.setItemAsync(K_SERVER, s);
    await SecureStore.setItemAsync(K_TOKEN, r.token);
    configureApi({ token: r.token });
    setServer(s);
    setUserState(r.user);
  }, []);

  const logout = useCallback(async () => {
    try { await api('/logout', { method: 'POST' }); } catch { /* déjà expirée */ }
    await clear();
  }, [clear]);

  const refreshUser = useCallback(async () => {
    const r = await api<{ user: User }>('/me');
    setUserState(r.user);
  }, []);

  // Fonction stable (pas de dépendance à l'état) : les écrans peuvent l'appeler dans un useEffect
  // sans se recharger quand le catalogue arrive.
  const catalogRef = useRef<CatalogProduct[] | null>(null);
  catalogRef.current = catalog;
  const loadCatalog = useCallback(async (force = false) => {
    if (catalogRef.current && !force) return catalogRef.current;
    if (!loading.current || force) {
      loading.current = api<CatalogProduct[]>('/catalog').then(list => {
        index.current = buildIndex(list);
        catalogRef.current = list;
        setCatalog(list);
        return list;
      }).finally(() => { loading.current = null; });
    }
    return loading.current;
  }, []);

  /** Code scanné → produit + emballage ; si inconnu localement, demande au serveur (code ajouté ailleurs). */
  const lookup = useCallback(async (code: string) => {
    await loadCatalog();
    let hit = findCode(index.current, code);
    if (!hit) {
      try {
        const r = await api<{ found: boolean }>('/scan/lookup', { method: 'POST', body: { code } });
        if (r.found) hit = findCode(index.current = buildIndex(await loadCatalog(true)), code);
      } catch { /* pas d'accès au scan serveur : on reste sur le catalogue local */ }
    }
    return hit;
  }, [loadCatalog]);

  const value = useMemo<Session>(() => ({
    ready, server, user, login, logout, setUser: setUserState, refreshUser, catalog, loadCatalog, lookup,
  }), [ready, server, user, login, logout, refreshUser, catalog, loadCatalog, lookup]);

  return <Ctx.Provider value={value}>{children}</Ctx.Provider>;
}

export function useSession(): Session {
  const s = useContext(Ctx);
  if (!s) throw new Error('useSession hors SessionProvider');
  return s;
}
