/* Cart interactions: progressive enhancement; native forms remain a fallback. */
(() => {
  'use strict';
  if (!document.querySelector('[data-ajax-cart-layout]')) return;
  const root = document.querySelector('main');
  let busy = false;
  let messageTimer = 0;
  const notify = (message, isError = false) => {
    let box = document.querySelector('[data-cart-live-message]');
    if (!box) {
      box = document.createElement('p');
      box.dataset.cartLiveMessage = '';
      box.setAttribute('role', 'status');
      box.setAttribute('aria-live', 'polite');
      document.querySelector('[data-ajax-cart-heading]')?.after(box);
    }
    box.className = 'cart-live-message' + (isError ? ' is-error' : '');
    box.textContent = message;
    clearTimeout(messageTimer);
    messageTimer = setTimeout(() => { box.textContent = ''; }, 5500);
  };
  const request = async (form, submitter) => {
    const data = new FormData(form);
    if (submitter?.name) data.set(submitter.name, submitter.value);
    const response = await fetch(form.action, {
      method: 'POST',
      body: data,
      credentials: 'same-origin',
      redirect: 'follow',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' }
    });
    if (!response.ok) throw new Error('O servidor não conseguiu concluir a alteração.');
    const redirected = new URL(response.url, location.href);
    if (redirected.origin !== location.origin || !redirected.pathname.endsWith('/carrinho')) {
      throw new Error('Não foi possível confirmar a atualização. Recarregue o carrinho antes de continuar.');
    }
    const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
    const layout = doc.querySelector('[data-ajax-cart-layout]');
    if (!layout) throw new Error('A atualização não retornou os dados do carrinho.');
    const error = doc.querySelector('.toast--error, .toast--guide');
    return { doc, layout, error: error?.textContent?.trim() || '' };
  };
  const apply = ({doc, layout, error}, focusKey = null) => {
    const oldLayout = document.querySelector('[data-ajax-cart-layout]');
    const oldHeading = document.querySelector('[data-ajax-cart-heading]');
    const newHeading = doc.querySelector('[data-ajax-cart-heading]');
    const mobile = document.querySelector('[data-ajax-mobile-cart]');
    const newMobile = doc.querySelector('[data-ajax-mobile-cart]');
    if (!oldLayout || !newHeading || !oldHeading) throw new Error('Carrinho não disponível para atualização.');
    oldLayout.replaceWith(layout);
    oldHeading.replaceWith(newHeading);
    if (mobile && newMobile) mobile.replaceWith(newMobile);
    const headerCount = doc.querySelector('[data-cart-count]');
    const currentHeaderCount = document.querySelector('[data-cart-count]');
    if (headerCount && currentHeaderCount) currentHeaderCount.textContent = headerCount.textContent;
    if (error) notify(error, true);
    if (focusKey !== null) {
      const item = document.querySelector('[data-cart-item-id="' + CSS.escape(String(focusKey)) + '"]');
      item?.querySelector('button[name="quantity"]:last-child')?.focus({preventScroll:true});
    }
  };
  root.addEventListener('submit', async event => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) return;
    const isQuantity = form.matches('[data-ajax-quantity-form]');
    const isShipping = form.matches('[data-ajax-shipping-form]');
    if (!isQuantity && !isShipping) return;
    event.preventDefault();
    if (busy) return;
    const submitter = event.submitter || (isShipping ? form.querySelector('[type="submit"]') : null);
    if (isQuantity && (!submitter || submitter.name !== 'quantity')) return;
    busy = true;
    const layout = document.querySelector('[data-ajax-cart-layout]');
    layout?.classList.add('is-cart-saving');
    const itemKey = isQuantity ? form.dataset.cartItemId : null;
    const output = isQuantity ? form.querySelector('output') : null;
    const previous = output?.textContent ?? '';
    const selected = isShipping ? form.querySelector('.cart-shipping-choice__button') : null;
    const priorSelected = selected ? [...root.querySelectorAll('.cart-shipping-choice__button.is-selected')] : [];
    if (isQuantity && output) output.textContent = submitter.value;
    if (isShipping) {
      root.querySelectorAll('.cart-shipping-choice__button').forEach(button => {
        button.classList.remove('is-selected');
        button.setAttribute('aria-pressed', 'false');
      });
      selected?.classList.add('is-selected');
      selected?.setAttribute('aria-pressed', 'true');
    }
    try {
      const result = await request(form, submitter);
      apply(result, itemKey);
      if (!result.error && isShipping) notify('Entrega selecionada. O total foi atualizado.');
    } catch (error) {
      if (output) output.textContent = previous;
      if (isShipping) {
        selected?.classList.remove('is-selected');
        priorSelected.forEach(button => button.classList.add('is-selected'));
      }
      notify(error instanceof Error ? error.message : 'Não foi possível atualizar o carrinho.', true);
    } finally {
      busy = false;
      document.querySelector('[data-ajax-cart-layout]')?.classList.remove('is-cart-saving');
    }
  });
})();
