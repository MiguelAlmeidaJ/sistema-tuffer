(() => {
  let panel = document.querySelector('[data-pix-live]');
  if (!panel) return;
  let state = panel.dataset.pixLive;
  let started = Date.now();
  let stopped = false;
  const page = new URL(window.location.href);
  page.searchParams.delete('pix_status');
  const statusUrl = new URL(page);
  statusUrl.searchParams.set('pix_status', '1');
  const delay = ms => new Promise(resolve => setTimeout(resolve, ms));
  async function request(url) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 10000);
    try {
      const response = await fetch(url, {credentials:'same-origin', cache:'no-store', signal:controller.signal, redirect:'error'});
      if (!response.ok) throw new Error('Consulta indisponível');
      return await response.text();
    } finally { clearTimeout(timer); }
  }
  async function updatePanel(expected) {
    const doc = new DOMParser().parseFromString(await request(page), 'text/html');
    const next = doc.querySelector('[data-checkout-payment]');
    if (!next) throw new Error('Pedido indisponível');
    if (expected === 'ready' && next.dataset.pixLive !== 'ready') return;
    if ((expected === 'paid' || expected === 'closed') && next.hasAttribute('data-pix-live')) return;
    const hero = document.querySelector('[data-checkout-order-hero]');
    const nextHero = doc.querySelector('[data-checkout-order-hero]');
    if (hero && nextHero && !next.hasAttribute('data-pix-live')) hero.replaceWith(nextHero);
    panel.replaceWith(next);
    panel = next;
    state = next.dataset.pixLive || 'closed';
    started = Date.now();
    const button = panel.querySelector('[data-copy-target]');
    const code = panel.querySelector('#checkout-pix-code');
    if (button && code) button.addEventListener('click', async () => {
      try { await navigator.clipboard.writeText(code.value); button.textContent = 'Copiado'; }
      catch { code.focus(); code.select(); }
    });
    if (state === 'closed') stopped = true;
  }
  function delayed(failed) {
    if (state !== 'preparing') return;
    const elapsed = Date.now() - started;
    const message = panel.querySelector('[data-pix-message]');
    const loader = panel.querySelector('.pix-generation-status');
    if (!message) return;
    if (failed || elapsed >= 60000) {
      message.textContent = 'Seu pedido continua salvo. Se precisar, use Verificar pagamento para tentar recuperar o Pix, sem criar outro pedido.';
      loader?.classList.add('is-delayed');
    } else if (elapsed >= 30000) {
      message.textContent = 'A geração está demorando um pouco mais. Continuamos verificando automaticamente.';
    }
  }
  async function poll() {
    while (!stopped) {
      await delay(state === 'ready' ? 5000 : 3000);
      if (stopped) break;
      if (document.hidden) continue;
      try {
        const status = JSON.parse(await request(statusUrl));
        if (['ready','paid','closed','preparing'].includes(status.state) && status.state !== state) {
          await updatePanel(status.state);
        }
        delayed(status.job_failed);
      } catch { delayed(false); }
      // Limita consultas automáticas após 30 minutos; a consulta manual continua disponível.
      if (Date.now() - started >= 30 * 60 * 1000) {
        delayed(true);
        stopped = true;
      }
    }
  }
  window.addEventListener('pagehide', () => { stopped = true; });
  poll();
})();
