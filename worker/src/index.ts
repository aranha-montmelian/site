/**
 * Aranha Montmélian — Worker Cloudflare.
 *
 * - /auth et /callback : connexion GitHub de Sveltia CMS (/admin), selon le protocole « authorizing:github »
 *   des CMS Decap/Sveltia : la fenêtre de connexion ne transmet la clé qu'à un site de ALLOWED_DOMAINS.
 * - scheduled : déclenche chaque heure le workflow de déploiement (synchronisation Instagram, build, mise en ligne).
 */

export interface Env {
    GITHUB_CLIENT_ID: string;
    GITHUB_CLIENT_SECRET: string;
    GH_DISPATCH_TOKEN: string;
    GITHUB_REPO: string;
    WORKFLOW_FILE: string;
    ALLOWED_DOMAINS: string;
}

const STATE_COOKIE = 'aranha_oauth_state';

export function isAllowedHost(host: string, allowedDomains: string): boolean {
    const normalized = host.toLowerCase();
    return allowedDomains
        .split(',')
        .map((domain) => domain.trim().toLowerCase())
        .filter((domain) => domain !== '')
        .some((domain) =>
            domain.startsWith('*.') ? normalized.endsWith(domain.slice(1)) && normalized !== domain.slice(2) : normalized === domain,
        );
}

function siteHost(request: Request, url: URL): string | null {
    const siteId = url.searchParams.get('site_id');
    if (siteId) {
        return siteId;
    }
    const referer = request.headers.get('Referer');
    try {
        return referer ? new URL(referer).hostname : null;
    } catch {
        return null;
    }
}

function readCookie(request: Request, name: string): string | null {
    const cookies = request.headers.get('Cookie') ?? '';
    for (const part of cookies.split(';')) {
        const [key, ...value] = part.trim().split('=');
        if (key === name) {
            return value.join('=');
        }
    }
    return null;
}

function popupPage(status: 'success' | 'error', payload: Record<string, string>, allowedDomains: string): Response {
    const message = `authorization:github:${status}:${JSON.stringify({ provider: 'github', ...payload })}`;
    const json = (value: unknown) => JSON.stringify(value).replace(/</g, '\\u003c');
    const html = `<!DOCTYPE html><html lang="fr"><meta charset="utf-8"><title>Connexion</title><body><p>Connexion en cours…</p><script>
(() => {
  const message = ${json(message)};
  const allowed = ${json(allowedDomains.split(',').map((d) => d.trim().toLowerCase()).filter(Boolean))};
  const isAllowed = (origin) => {
    let host;
    try { host = new URL(origin).hostname.toLowerCase(); } catch { return false; }
    return allowed.some((d) => d.startsWith('*.') ? host.endsWith(d.slice(1)) && host !== d.slice(2) : host === d);
  };
  window.addEventListener('message', ({ data, origin }) => {
    if (data === 'authorizing:github' && isAllowed(origin)) {
      window.opener.postMessage(message, origin);
    }
  });
  window.opener && window.opener.postMessage('authorizing:github', '*');
})();
</script></body></html>`;

    return new Response(html, {
        status: status === 'success' ? 200 : 400,
        headers: {
            'Content-Type': 'text/html; charset=utf-8',
            'Cache-Control': 'no-store',
            'X-Frame-Options': 'DENY',
            'Content-Security-Policy': "frame-ancestors 'none'",
            'Set-Cookie': `${STATE_COOKIE}=; Path=/; Max-Age=0; HttpOnly; Secure; SameSite=Lax`,
        },
    });
}

export async function handleAuth(request: Request, env: Env): Promise<Response> {
    const url = new URL(request.url);
    const host = siteHost(request, url);
    if (url.searchParams.get('provider') !== 'github' || !host || !isAllowedHost(host, env.ALLOWED_DOMAINS)) {
        return new Response('Connexion refusée : ce site n’est pas autorisé.', { status: 403 });
    }

    const state = crypto.randomUUID();
    const authorize = new URL('https://github.com/login/oauth/authorize');
    authorize.searchParams.set('client_id', env.GITHUB_CLIENT_ID);
    authorize.searchParams.set('state', state);
    authorize.searchParams.set('redirect_uri', `${url.origin}/callback`);

    return new Response(null, {
        status: 302,
        headers: {
            Location: authorize.toString(),
            'Set-Cookie': `${STATE_COOKIE}=${state}; Path=/; Max-Age=600; HttpOnly; Secure; SameSite=Lax`,
            'Cache-Control': 'no-store',
        },
    });
}

export async function handleCallback(request: Request, env: Env, fetcher: typeof fetch = fetch): Promise<Response> {
    const url = new URL(request.url);
    const code = url.searchParams.get('code');
    const state = url.searchParams.get('state');
    const expected = readCookie(request, STATE_COOKIE);
    if (!code || !state || !expected || state !== expected) {
        return popupPage('error', { error: 'Connexion expirée ou invalide : réessayez.' }, env.ALLOWED_DOMAINS);
    }

    const response = await fetcher('https://github.com/login/oauth/access_token', {
        method: 'POST',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'User-Agent': 'aranha-montmelian-cms' },
        body: JSON.stringify({ client_id: env.GITHUB_CLIENT_ID, client_secret: env.GITHUB_CLIENT_SECRET, code }),
    });
    const data = (await response.json().catch(() => ({}))) as { access_token?: string };
    if (!response.ok || typeof data.access_token !== 'string' || data.access_token === '') {
        return popupPage('error', { error: 'GitHub a refusé la connexion.' }, env.ALLOWED_DOMAINS);
    }

    return popupPage('success', { token: data.access_token }, env.ALLOWED_DOMAINS);
}

export async function dispatchWorkflow(env: Env, fetcher: typeof fetch = fetch): Promise<void> {
    const response = await fetcher(
        `https://api.github.com/repos/${env.GITHUB_REPO}/actions/workflows/${env.WORKFLOW_FILE}/dispatches`,
        {
            method: 'POST',
            headers: {
                Accept: 'application/vnd.github+json',
                Authorization: `Bearer ${env.GH_DISPATCH_TOKEN}`,
                'User-Agent': 'aranha-montmelian-cron',
                'X-GitHub-Api-Version': '2022-11-28',
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({ ref: 'main' }),
        },
    );
    if (response.status !== 204) {
        throw new Error(`Déclenchement du workflow refusé par GitHub (HTTP ${response.status}) : vérifier GH_DISPATCH_TOKEN.`);
    }
}

export default {
    async fetch(request: Request, env: Env): Promise<Response> {
        const { pathname } = new URL(request.url);
        if (request.method === 'GET' && pathname === '/auth') {
            return handleAuth(request, env);
        }
        if (request.method === 'GET' && pathname === '/callback') {
            return handleCallback(request, env);
        }
        return new Response('Introuvable', { status: 404 });
    },

    async scheduled(_controller: ScheduledController, env: Env, ctx: ExecutionContext): Promise<void> {
        ctx.waitUntil(dispatchWorkflow(env));
    },
};
