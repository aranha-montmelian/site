// Protège la recette par mot de passe. « app:build » ne l'ajoute au site que s'il n'est pas indexable : la production
// n'en contient jamais. Identifiant : « aranha » ; mot de passe : secret RECETTE_PASSWORD du projet Cloudflare Pages.
const USER = 'aranha';

const digest = async (text) => new Uint8Array(await crypto.subtle.digest('SHA-256', new TextEncoder().encode(text)));

// Comparing digests byte by byte, without early exit, leaks nothing about the expected value.
async function sameText(a, b) {
  const [x, y] = await Promise.all([digest(a), digest(b)]);
  return x.reduce((diff, byte, i) => diff | (byte ^ y[i]), 0) === 0;
}

const refuse = (status, message, headers = {}) =>
  new Response(message, {
    status,
    headers: {
      'Content-Type': 'text/plain; charset=utf-8',
      'Cache-Control': 'no-store',
      'X-Robots-Tag': 'noindex, nofollow',
      ...headers,
    },
  });

export default {
  async fetch(request, env) {
    if (!env.RECETTE_PASSWORD) {
      return refuse(503, 'Site de recette fermé : le secret RECETTE_PASSWORD n\'est pas configuré.');
    }

    const bytes = new TextEncoder().encode(`${USER}:${env.RECETTE_PASSWORD}`);
    const expected = `Basic ${btoa(String.fromCharCode(...bytes))}`;
    if (!(await sameText(request.headers.get('Authorization') ?? '', expected))) {
      return refuse(401, 'Identifiant et mot de passe requis.', {
        'WWW-Authenticate': 'Basic realm="Recette Aranha", charset="UTF-8"',
      });
    }

    return env.ASSETS.fetch(request);
  },
};
