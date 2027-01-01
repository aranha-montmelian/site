import { describe, expect, it, vi } from 'vitest';
import worker, { dispatchWorkflow, handleAuth, handleCallback, isAllowedHost, type Env } from '../src/index';

const env: Env = {
    GITHUB_CLIENT_ID: 'client-id',
    GITHUB_CLIENT_SECRET: 'client-secret',
    GH_DISPATCH_TOKEN: 'automation-token',
    GITHUB_REPO: 'aranha-montmelian/site',
    WORKFLOW_FILE: 'deploy.yml',
    ALLOWED_DOMAINS: 'aranha-montmelian.pages.dev, *.aranha-montmelian.pages.dev',
};

describe('isAllowedHost', () => {
    it('accepte le domaine exact et les sous-domaines déclarés par joker', () => {
        expect(isAllowedHost('aranha-montmelian.pages.dev', env.ALLOWED_DOMAINS)).toBe(true);
        expect(isAllowedHost('abc123.aranha-montmelian.pages.dev', env.ALLOWED_DOMAINS)).toBe(true);
    });

    it('refuse les domaines voisins', () => {
        expect(isAllowedHost('evil-aranha-montmelian.pages.dev', env.ALLOWED_DOMAINS)).toBe(false);
        expect(isAllowedHost('aranha-montmelian.pages.dev.evil.com', env.ALLOWED_DOMAINS)).toBe(false);
        expect(isAllowedHost('example.com', '')).toBe(false);
    });
});

describe('/auth', () => {
    it('refuse un site non autorisé', async () => {
        const response = await handleAuth(new Request('https://cms.example/auth?provider=github&site_id=evil.com'), env);
        expect(response.status).toBe(403);
    });

    it('redirige vers GitHub avec un state et pose le cookie correspondant', async () => {
        const response = await handleAuth(new Request('https://cms.example/auth?provider=github&site_id=aranha-montmelian.pages.dev'), env);
        expect(response.status).toBe(302);
        const location = new URL(response.headers.get('Location') ?? '');
        expect(location.origin + location.pathname).toBe('https://github.com/login/oauth/authorize');
        expect(location.searchParams.get('client_id')).toBe('client-id');
        expect(location.searchParams.get('redirect_uri')).toBe('https://cms.example/callback');
        const state = location.searchParams.get('state');
        expect(state).toBeTruthy();
        expect(response.headers.get('Set-Cookie')).toContain(`aranha_oauth_state=${state}`);
        expect(response.headers.get('Set-Cookie')).toContain('HttpOnly');
    });
});

describe('/callback', () => {
    const callback = (state: string, cookie: string) =>
        new Request(`https://cms.example/callback?code=abc&state=${state}`, { headers: { Cookie: `aranha_oauth_state=${cookie}` } });

    it('refuse un state qui ne correspond pas au cookie, sans appeler GitHub', async () => {
        const fetcher = vi.fn();
        const response = await handleCallback(callback('attaque', 'legitime'), env, fetcher as unknown as typeof fetch);
        expect(response.status).toBe(400);
        expect(fetcher).not.toHaveBeenCalled();
        expect(await response.text()).not.toContain('"token"');
    });

    it('échange le code et ne transmet la clé qu’aux domaines autorisés', async () => {
        const fetcher = vi.fn(async () => Response.json({ access_token: 'gho_secret</script>' }));
        const response = await handleCallback(callback('s1', 's1'), env, fetcher as unknown as typeof fetch);
        const html = await response.text();
        expect(response.status).toBe(200);
        expect(fetcher).toHaveBeenCalledWith('https://github.com/login/oauth/access_token', expect.objectContaining({ method: 'POST' }));
        expect(html).toContain('authorization:github:success:');
        expect(html).toContain('aranha-montmelian.pages.dev');
        expect(html).not.toContain('</script>"');
        expect(html).toContain('\\u003c/script>');
        expect(response.headers.get('X-Frame-Options')).toBe('DENY');
    });

    it('signale un refus de GitHub', async () => {
        const fetcher = vi.fn(async () => Response.json({ error: 'bad_verification_code' }));
        const response = await handleCallback(callback('s1', 's1'), env, fetcher as unknown as typeof fetch);
        expect(response.status).toBe(400);
        expect(await response.text()).toContain('authorization:github:error:');
    });
});

describe('déclenchement horaire', () => {
    it('appelle l’API workflow_dispatch du bon dépôt avec le jeton', async () => {
        const fetcher = vi.fn(async () => new Response(null, { status: 204 }));
        await dispatchWorkflow(env, fetcher as unknown as typeof fetch);
        expect(fetcher).toHaveBeenCalledWith(
            'https://api.github.com/repos/aranha-montmelian/site/actions/workflows/deploy.yml/dispatches',
            expect.objectContaining({
                method: 'POST',
                body: JSON.stringify({ ref: 'main' }),
                headers: expect.objectContaining({ Authorization: 'Bearer automation-token' }),
            }),
        );
    });

    it('échoue clairement si GitHub refuse', async () => {
        const fetcher = vi.fn(async () => new Response(null, { status: 401 }));
        await expect(dispatchWorkflow(env, fetcher as unknown as typeof fetch)).rejects.toThrow('GH_DISPATCH_TOKEN');
    });
});

describe('routes', () => {
    it('répond 404 ailleurs', async () => {
        const response = await worker.fetch(new Request('https://cms.example/autre'), env);
        expect(response.status).toBe(404);
    });
});
