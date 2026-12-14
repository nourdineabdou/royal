/**
 * Client de l'API Laravel (/api). Le jeton de connexion est envoyé à chaque requête ;
 * les erreurs reviennent avec un message lisible en français.
 */
let baseUrl = '';
let token: string | null = null;
let onUnauthorized: (() => void) | null = null;

export function configureApi(opts: { baseUrl?: string; token?: string | null; onUnauthorized?: () => void }) {
  if (opts.baseUrl !== undefined) baseUrl = normalizeServer(opts.baseUrl);
  if (opts.token !== undefined) token = opts.token;
  if (opts.onUnauthorized) onUnauthorized = opts.onUnauthorized;
}

/** « royal.exemple.com » → « https://royal.exemple.com » (sans / final). */
export function normalizeServer(url: string): string {
  let u = url.trim().replace(/\/+$/, '').replace(/\/api$/, '');
  if (u && !/^https?:\/\//i.test(u)) u = 'https://' + u;
  return u;
}

export class ApiError extends Error {
  status: number;
  errors?: Record<string, string[]>;
  constructor(status: number, message: string, errors?: Record<string, string[]>) {
    super(message);
    this.status = status;
    this.errors = errors;
  }
}

type Options = { method?: 'GET' | 'POST' | 'PUT' | 'DELETE'; body?: unknown; timeout?: number };

export async function api<T = any>(path: string, { method = 'GET', body, timeout = 25000 }: Options = {}): Promise<T> {
  if (!baseUrl) throw new ApiError(0, 'Adresse du serveur non configurée.');
  const ctrl = new AbortController();
  const timer = setTimeout(() => ctrl.abort(), timeout);
  let res: Response;
  try {
    res = await fetch(baseUrl + '/api' + path, {
      method,
      signal: ctrl.signal,
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
      },
      body: body !== undefined ? JSON.stringify(body) : undefined,
    });
  } catch (e: any) {
    throw new ApiError(0, e?.name === 'AbortError'
      ? 'Le serveur met trop de temps à répondre. Vérifiez la connexion.'
      : 'Pas de connexion au serveur. Vérifiez internet ou l\'adresse du serveur.');
  } finally {
    clearTimeout(timer);
  }

  let data: any = null;
  try { data = await res.json(); } catch { /* réponse vide */ }

  if (!res.ok) {
    if (res.status === 401 && token && onUnauthorized) onUnauthorized();
    const errors = data?.errors as Record<string, string[]> | undefined;
    const lines = errors ? Object.values(errors).flat() : [];
    const message = lines.length ? lines.join('\n')
      : data?.message || (res.status === 403 ? 'Action non autorisée pour votre compte.' : `Erreur du serveur (${res.status}).`);
    throw new ApiError(res.status, message, errors);
  }
  return data as T;
}
