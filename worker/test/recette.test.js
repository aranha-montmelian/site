import { describe, expect, it } from 'vitest';
import recette from '../recette/_worker.js';

const call = (password, authorization) =>
  recette.fetch(new Request('https://recette.test/', { headers: authorization ? { Authorization: authorization } : {} }), {
    RECETTE_PASSWORD: password,
    ASSETS: { fetch: async () => new Response('site') },
  });
const basic = (text) => `Basic ${Buffer.from(text).toString('base64')}`;

describe('recette protégée par mot de passe', () => {
  it('reste fermée sans mot de passe configuré', async () => {
    expect((await call(undefined, basic('aranha:undefined'))).status).toBe(503);
  });

  it.each([undefined, 'Basic', basic('aranha:faux'), basic('autre:sésame')])('refuse %s', async (authorization) => {
    const response = await call('sésame', authorization);
    expect(response.status).toBe(401);
    expect(response.headers.get('WWW-Authenticate')).toContain('Basic');
    expect(await response.text()).not.toContain('site');
  });

  it('sert le site avec le bon mot de passe, accents compris', async () => {
    const response = await call('sésame', basic('aranha:sésame'));
    expect(response.status).toBe(200);
    expect(await response.text()).toBe('site');
  });
});
