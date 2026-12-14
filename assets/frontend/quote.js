/* global wcptQuoteSettings, jQuery */
(() => {
  'use strict';

  const config = wcptQuoteSettings;
  const select = (root, selector) => root.querySelector(selector);
  const all = (root, selector) => [...root.querySelectorAll(selector)];
  const listSelector = '[data-wcpt-raq-list]';
  const addSelector = '[data-wcpt-raq-add]';
  const bulkSelector = '[data-wcpt-raq-bulk]';
  const quoteCheckbox = '[data-wcpt-raq-select]';
  const tabKey = 'wcpt-raq-invalidate';
  const edits = new Map();
  const submitKeys = new WeakMap();
  let state;
  let loading;
  let queue = Promise.resolve();
  let trigger;
  let returnTo;
  let toastTimer;
  let toastHideTimer;

  async function request(payload) {
    const response = await fetch(config.url, {
      method: 'POST',
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { 'Content-Type': 'application/json', 'X-WCPT-Quote': '1' },
      body: JSON.stringify(payload),
    });
    const result = await response.json().catch(() => null);
    if (!response.ok || !result?.success) {
      const error = new Error(result?.data?.message || config.error);
      error.status = response.status;
      throw error;
    }
    return result.data;
  }

  function accept(result) {
    const previousCount = state?.count;
    state = result;
    render();
    if (previousCount !== state.count) {
      document.dispatchEvent(new CustomEvent('wcpt:quote-list-updated', { detail: { count: state.count } }));
    }
    return result;
  }

  function hydrate(force = false) {
    if (loading) return loading;
    if (state && !force) return Promise.resolve(state);
    loading = request({ operation: 'state' }).then(accept).finally(() => { loading = null; });
    return loading;
  }

  function schedule(work) {
    const next = queue.then(work);
    queue = next.catch(() => {});
    return next;
  }

  async function mutate(operation, payload) {
    await hydrate();
    try {
      const data = await request({ ...payload, operation, nonce: state.nonce, revision: state.revision });
      accept(data);
      try { localStorage.setItem(tabKey, `${Date.now()}-${Math.random()}`); } catch { /* Optional cross-tab sync. */ }
      return data;
    } catch (error) {
      if (error.status === 403 || error.status === 409) await hydrate(true).catch(() => {});
      throw error;
    }
  }

  function itemSelection(button, includeQuantity = false) {
    const row = button.closest('.wcpt-row');
    const { id, type } = button.dataset;
    const form = button.closest('[data-wcpt-raq-options], form.cart');
    let attributes = {};
    try { attributes = JSON.parse(button.dataset.attributes || '{}'); } catch { /* Neutral markup may omit attributes. */ }
    let productId = Number(id || row?.dataset.wcptVariationId || row?.dataset.wcptProductId);
    if (row && (type === 'variable' || row.classList.contains('wcpt-product-type-variable'))) {
      const rowState = jQuery(row).data();
      productId = rowState.wcpt_complete_match ? Number(rowState.wcpt_variation_id) : 0;
      attributes = rowState.wcpt_attributes || {};
    } else if (form && type === 'variable') {
      attributes = Object.fromEntries(all(form, 'select[name^="attribute_"]').map(field => [field.name, field.value]));
      if (!Object.keys(attributes).length || Object.values(attributes).some(value => !value)) productId = 0;
      else productId = Number(select(form, 'input.variation_id')?.value) || productId;
    }
    const qty = includeQuantity && all(row || form || button, 'input.qty:not(:disabled), select.wcpt-qty-select:not(:disabled)')
      .find(field => field.getClientRects().length);
    // The cart can have a disabled or zero quantity (e.g. unavailable stock); a quote starts at one.
    return { id: productId, attributes, quantity: Number(qty?.value) > 0 ? qty.value : 1, hasQty: Boolean(qty) };
  }

  function bulkSelection(table) {
    return all(table, `${quoteCheckbox}:checked:not(:disabled)`).filter(box => box.getClientRects().length && box.closest('.wcpt') === table);
  }

  function updateBulk(table) {
    if (!table || !select(table, bulkSelector)) return;
    const count = bulkSelection(table).length;
    all(table, bulkSelector).forEach(button => {
      button.disabled = !count || button.getAttribute('aria-busy') === 'true';
      const badge = select(button, '[data-raq-selected]');
      badge.hidden = !count;
      badge.textContent = count || '';
    });
  }

  function matchingLine(selection) {
    return state?.items.find(line => (line.id === selection.id || line.parent_id === selection.id) &&
      Object.entries(line.attributes).every(([key, value]) => selection.attributes[key] === value));
  }

  function renderButtons(root = document) {
    all(root, addSelector).forEach(button => {
      const line = matchingLine(itemSelection(button));
      const badge = select(button, '[data-wcpt-raq-badge]');
      const spinner = select(button, '[data-wcpt-raq-spinner]');
      const label = select(button, '[data-wcpt-raq-label], .wcpt-text');
      const busy = button.getAttribute('aria-busy') === 'true';
      button.dataset.wcptRaqState = busy ? 'adding' : (line ? 'added' : 'default');
      if (spinner) spinner.hidden = !busy;
      if (badge) {
        badge.hidden = busy || !line;
        badge.textContent = line?.quantity ?? '';
      }
      if (label) label.textContent = busy ? button.dataset.addingLabel : (line ? button.dataset.addedLabel : button.dataset.label);
    });
    if (!state) return;
    all(root, '[data-wcpt-raq-count]').forEach(badge => {
      badge.hidden = !state.count;
      badge.textContent = state.count || '';
      if (badge.parentElement.hasAttribute('data-wcpt-raq-hide-empty')) badge.parentElement.hidden = !state.count;
    });
  }

  function renderReceipt(container, details) {
    container.replaceChildren();
    if (!details?.reference) {
      container.textContent = config.received.replace(/\{reference\}|%s/g, String(details?.reference || ''));
      return;
    }
    const itemLabel = (details.item_count === 1 ? config.itemOne : config.itemMany).replace('%d', String(details.item_count));
    const intro = document.createElement('div');
    intro.className = 'wcpt-raq-receipt__intro';
    const title = document.createElement('p');
    title.className = 'wcpt-raq-receipt__title';
    title.textContent = config.receivedTitle || 'Thank you!';
    const lead = document.createElement('p');
    lead.className = 'wcpt-raq-receipt__lead';
    lead.textContent = config.receivedLead || config.received.replace(/\{reference\}|%s/g, `#${details.reference}`);
    intro.append(title, lead);
    const summary = document.createElement('dl');
    summary.className = 'wcpt-raq-receipt__summary';
    const addRow = (label, value, options = {}) => {
      if (!value) return;
      const term = document.createElement('dt');
      term.textContent = label;
      const def = document.createElement('dd');
      if (options.emphasis) {
        def.className = 'wcpt-raq-receipt__value--emphasis';
      }
      def.textContent = value;
      summary.append(term, def);
    };
    addRow(config.receivedReference || 'Reference', `#${details.reference}`, { emphasis: true });
    addRow(config.receivedItems || 'Products', itemLabel);
    (details.rows || []).forEach(row => addRow(row.label, row.value));
    container.append(intro, summary);
  }

  function renderList(view) {
    select(view, '[data-raq-loading]').hidden = true;
    if (state.count) select(view, '[data-raq-receipt]').hidden = true;
    select(view, '[data-raq-empty]').hidden = state.count > 0 || !select(view, '[data-raq-receipt]').hidden;
    const subtotal = select(view, '[data-raq-subtotal]');
    subtotal.hidden = !state.subtotal;
    select(subtotal, 'strong').textContent = state.subtotal;
    const list = select(view, '[data-raq-items]');
    const current = new Map([...list.children].map(element => [element.dataset.key, element]));
    let position = list.firstElementChild;
    for (const line of state.items) {
      const element = current.get(line.key) || select(view, '[data-raq-line]').content.firstElementChild.cloneNode(true);
      element.dataset.key = line.key;
      const name = select(element, '[data-raq-name]');
      name.textContent = line.name;
      if (line.url) name.href = line.url;
      else name.removeAttribute('href');
      select(element, '[data-raq-options]').textContent = line.options;
      const unitPrice = select(element, '[data-raq-unit-price]');
      if (unitPrice) {
        unitPrice.hidden = !line.unit_price;
        unitPrice.textContent = line.unit_price ? config.each.replace(/\{price\}|%s/g, line.unit_price) : '';
      }
      const lineTotal = select(element, '[data-raq-line-total]');
      if (lineTotal) {
        lineTotal.hidden = !line.line_total;
        lineTotal.textContent = line.line_total || '';
      }
      const image = select(element, 'img');
      image.hidden = !line.image;
      if (line.image && image.getAttribute('src') !== line.image) image.src = line.image;
      const quantity = select(element, '[data-raq-quantity]');
      const note = select(element, '[data-raq-note]');
      const draft = edits.get(line.key);
      quantity.max = line.max;
      quantity.disabled = note.disabled = !line.available;
      quantity.value = draft?.data.quantity ?? line.quantity;
      note.value = draft?.data.note ?? line.note;
      if (position !== element) list.insertBefore(element, position);
      position = element.nextElementSibling;
      current.delete(line.key);
    }
    current.forEach(element => element.remove());
    const form = select(view, '[data-raq-form]');
    form.hidden = !state.count;
    const manage = select(view, '[data-raq-manage]');
    if (manage) manage.hidden = !state.count;
    const actions = select(view, '[data-raq-actions]');
    if (actions && state.count) actions.hidden = false;
    if (!form.dataset.prefilled) {
      Object.entries(state.prefill || {}).forEach(([key, value]) => {
        const field = form.elements.namedItem(key);
        if (field && !field.value) field.value = field.defaultValue = value;
      });
      form.dataset.prefilled = 'true';
    }
  }

  function render() {
    renderButtons();
    all(document, listSelector).forEach(renderList);
    const summary = select(document, '[data-raq-summary-count]');
    if (summary && state) {
      summary.hidden = !state.count;
      const countText = (state.count === 1 ? config.itemOne : config.itemMany).replace('%d', String(state.count));
      summary.textContent = state.subtotal ? `${countText} · ${state.subtotal}` : countText;
    }
  }

  function setFloatingSuppressed(suppressed) {
    all(document, '.wcpt-raq-floating').forEach(node => node.classList.toggle('wcpt-raq-floating--suppressed', suppressed));
  }

  function clearToast(immediate = false) {
    clearTimeout(toastTimer);
    clearTimeout(toastHideTimer);
    const nodes = all(document, '[data-wcpt-raq-error], [data-wcpt-raq-toast], [data-raq-message]');
    const finish = () => {
      nodes.forEach(node => {
        const text = select(node, '[data-wcpt-raq-toast-text]');
        if (text) text.textContent = '';
        else node.textContent = '';
        node.classList.remove('wcpt-raq-visible');
        node.hidden = true;
      });
    };
    if (immediate) {
      finish();
      setFloatingSuppressed(false);
      return;
    }
    const anyVisible = nodes.some(node => !node.hidden);
    if (!anyVisible) {
      setFloatingSuppressed(false);
      return;
    }
    nodes.forEach(node => node.classList.remove('wcpt-raq-visible'));
    setFloatingSuppressed(false);
    toastHideTimer = setTimeout(finish, 220);
  }

  function notify(message, error = false) {
    const visibleDrawer = select(document, '[data-wcpt-raq-drawer][open]');
    const target = visibleDrawer
      ? select(visibleDrawer, '[data-raq-message]')
      : select(document, error ? '[data-wcpt-raq-error]' : '[data-wcpt-raq-toast]');
    if (!target) return;
    clearToast(true);
    const clean = !error && typeof message === 'string' ? message.replace(/\.+$/, '') : message;
    const text = select(target, '[data-wcpt-raq-toast-text]');
    if (text) text.textContent = clean;
    else target.textContent = clean;
    target.classList.remove('wcpt-raq-visible');
    target.hidden = false;
    if (!visibleDrawer) setFloatingSuppressed(true);
    requestAnimationFrame(() => {
      requestAnimationFrame(() => target.classList.add('wcpt-raq-visible'));
    });
    toastTimer = setTimeout(() => {
      target.classList.remove('wcpt-raq-visible');
      if (!visibleDrawer) setFloatingSuppressed(false);
      toastHideTimer = setTimeout(() => {
        if (text) text.textContent = '';
        else target.textContent = '';
        target.hidden = true;
      }, 220);
    }, error ? 8000 : 3600);
  }

  let closeTimer;

  function closeDrawer(drawer) {
    if (!drawer?.open) return;
    drawer.classList.remove('wcpt-raq-open');
    clearTimeout(closeTimer);
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      drawer.close();
      return;
    }
    closeTimer = setTimeout(() => { if (drawer.open) drawer.close(); }, 165);
  }

  async function open(button, fallback) {
    const drawer = select(document, '[data-wcpt-raq-drawer]');
    if (!drawer?.showModal) {
      if (config.page) window.location.assign(config.page);
      return;
    }
    clearTimeout(closeTimer);
    if (!drawer.open) {
      trigger = button;
      returnTo = fallback;
      drawer.showModal();
    }
    requestAnimationFrame(() => drawer.classList.add('wcpt-raq-open'));
    await hydrate();
  }

  function flush(key) {
    const draft = edits.get(key);
    if (!draft) return Promise.resolve();
    if (draft.job) return draft.job;
    clearTimeout(draft.timer);
    const payload = { key, ...draft.data };
    draft.job = schedule(() => mutate('update', payload)).finally(() => {
      if (edits.get(key) === draft) edits.delete(key);
      if (state) all(document, listSelector).forEach(renderList);
    });
    return draft.job;
  }

  function bind() {
    const drawer = select(document, '[data-wcpt-raq-drawer]');
    drawer?.addEventListener('close', () => {
      drawer.classList.remove('wcpt-raq-open');
      const target = [trigger, returnTo, ...all(document, '[data-wcpt-raq-open], [data-raq-empty]')]
        .find(node => node?.isConnected && !node.disabled && node.getClientRects().length);
      target?.focus();
      trigger = returnTo = null;
    });
    drawer?.addEventListener('keydown', event => {
      if (event.key === 'Escape' && drawer.open) {
        event.preventDefault();
        closeDrawer(drawer);
      }
    });
    drawer?.addEventListener('click', event => {
      if (event.target === drawer) closeDrawer(drawer);
    });
    document.addEventListener('keydown', event => {
      if ((event.key === 'Enter' || event.key === ' ') && event.target.matches('[data-wcpt-raq-open], [data-raq-remove], [data-wcpt-raq-close], [data-raq-clear], [data-raq-step]')) {
        event.preventDefault();
        event.target.click();
      }
    });

    document.addEventListener('click', event => {
      const control = event.target.closest(`${addSelector}, ${bulkSelector}, [data-wcpt-raq-open], [data-wcpt-raq-toast], [data-wcpt-raq-copy], [data-wcpt-raq-close], [data-raq-remove], [data-raq-clear], [data-raq-step]`);
      if (!control) return;
      event.preventDefault();
      // WCPT and its addons delegate row/button clicks to the page body.
      event.stopPropagation();
      if (control.matches('[data-wcpt-raq-close]')) { closeDrawer(drawer); return; }
      if (control.matches('[data-wcpt-raq-toast]')) { clearToast(); open(select(document, '.wcpt-raq-floating') || control).catch(error => notify(error.message, true)); return; }
      if (control.matches('[data-wcpt-raq-open]')) { open(control).catch(error => notify(error.message, true)); return; }
      if (control.matches('[data-raq-step]')) {
        const input = select(control.closest('.wcpt-raq-qty-stepper'), '[data-raq-quantity]');
        if (!input || input.disabled) return;
        const delta = Number(control.dataset.raqStep) || 0;
        const next = Math.max(1, Math.min(Number(input.max) || 9999, (parseFloat(input.value) || 0) + delta));
        input.value = String(next);
        input.dispatchEvent(new Event('input', { bubbles: true }));
        return;
      }
      if (control.matches('[data-raq-clear]') && !window.confirm(config.clearConfirm)) {
        return;
      }
      if (control.disabled || control.getAttribute('aria-busy') === 'true') return;
      control.disabled = true;
      control.setAttribute('aria-busy', 'true');
      let action;
      if (control.matches(addSelector)) {
        control.dataset.wcptRaqState = 'adding';
        const spinner = select(control, '[data-wcpt-raq-spinner]');
        const badge = select(control, '[data-wcpt-raq-badge]');
        const label = select(control, '[data-wcpt-raq-label], .wcpt-text');
        if (spinner) spinner.hidden = false;
        if (badge) badge.hidden = true;
        if (label) label.textContent = control.dataset.addingLabel;
        const selection = itemSelection(control, true);
        action = schedule(async () => {
          if (!selection.id || Object.values(selection.attributes).some(value => !value)) throw new Error(config.choose);
          await hydrate();
          if (config.openExisting && !selection.hasQty && matchingLine(selection)) return open(control);
          await mutate('add', selection);
          const addedLine = matchingLine(selection);
          notify(addedLine?.name ? config.addedNamed.replace(/\{product\}|%s/g, addedLine.name) : config.addedText);
        });
      } else if (control.matches('[data-wcpt-raq-copy]')) {
        action = schedule(async () => { await mutate('copy', {}); await open(control); notify(config.copied); });
      } else if (control.matches(bulkSelector)) {
        const table = control.closest('.wcpt');
        const boxes = table ? bulkSelection(table) : [];
        const selections = new Map(boxes.map(box => {
          const selection = itemSelection(box, true);
          return [JSON.stringify([selection.id, selection.attributes]), selection];
        }));
        action = schedule(async () => {
          if (!selections.size || [...selections.values()].some(item => !item.id || Object.values(item.attributes).some(value => !value))) {
            throw new Error(config.bulkChoose);
          }
          await mutate('bulk_add', { items: [...selections.values()] });
          boxes.forEach(box => { box.checked = false; });
          await open(control, boxes[0]);
          notify(config.bulkAdded);
        });
      } else {
        const clearing = control.matches('[data-raq-clear]');
        const key = control.closest('[data-key]')?.dataset.key;
        const view = control.closest(listSelector);
        for (const draftKey of clearing ? edits.keys() : [key]) {
          clearTimeout(edits.get(draftKey)?.timer);
          edits.delete(draftKey);
        }
        action = schedule(async () => {
          await mutate(clearing ? 'clear' : 'remove', { key });
          if (clearing && drawer?.contains(view)) {
            closeDrawer(drawer);
            return;
          }
          if (clearing) notify(config.cleared);
          const next = select(view, '[data-raq-remove], [data-raq-empty]:not([hidden])');
          if (next) next.focus();
        });
      }
      action.catch(error => notify(error.message, true)).finally(() => {
        control.disabled = false;
        control.removeAttribute('aria-busy');
        if (control.matches(addSelector)) renderButtons(control.parentElement || document);
        if (control.matches(bulkSelector)) updateBulk(control.closest('.wcpt'));
      });
    }, true);

    document.addEventListener('input', event => {
      const field = event.target;
      if (!field.matches('[data-raq-quantity], [data-raq-note]')) return;
      const key = field.closest('[data-key]').dataset.key;
      const previous = edits.get(key);
      clearTimeout(previous?.timer);
      const draft = { data: { ...previous?.data, [field.matches('[data-raq-note]') ? 'note' : 'quantity']: field.value } };
      edits.set(key, draft);
      if (field.validity.valid) draft.timer = setTimeout(() => flush(key).catch(error => notify(error.message, true)), 300);
    });

    document.addEventListener('submit', async event => {
      const form = event.target.closest('[data-raq-form]');
      if (!form) return;
      event.preventDefault();
      const button = select(form, 'button[type="submit"]');
      if (button.disabled) return;
      const view = form.closest(listSelector);
      const status = select(view, '[data-raq-message]');
      status.textContent = '';
      status.classList.remove('wcpt-raq-visible');
      status.hidden = true;
      const invalid = all(view, '[data-raq-quantity]').find(field => !field.validity.valid);
      if (invalid) { invalid.reportValidity(); return; }
      button.disabled = true;
      const values = Object.fromEntries(new FormData(form));
      const requestId = submitKeys.get(form) || [...crypto.getRandomValues(new Uint8Array(16))].map(byte => byte.toString(16).padStart(2, '0')).join('');
      submitKeys.set(form, requestId);
      try {
        await Promise.all([...edits.keys()].map(flush));
        const result = await schedule(() => mutate('submit', { fields: values, request_id: requestId }));
        submitKeys.delete(form);
        form.reset();
        const receipt = select(view, '[data-raq-receipt]');
        const actions = select(view, '[data-raq-actions]');
        if (actions) actions.hidden = true;
        select(view, '[data-raq-empty]').hidden = true;
        receipt.hidden = false;
        renderReceipt(receipt, result.receipt_details || { reference: result.receipt });
        receipt.focus();
      } catch (error) {
        status.classList.remove('wcpt-raq-visible');
        status.hidden = false;
        status.textContent = error.message || config.error;
        requestAnimationFrame(() => requestAnimationFrame(() => status.classList.add('wcpt-raq-visible')));
      } finally {
        button.disabled = false;
      }
    });

    jQuery(document.body).on('wcpt_after_every_load', '.wcpt', function () {
      renderButtons(this);
      updateBulk(this);
      if (!state && select(this, `${addSelector}, [data-wcpt-raq-count]`)) hydrate().catch(error => notify(error.message, true));
    }).on('select_variation', '.wcpt-row', function () {
      renderButtons(this);
    }).on('found_variation reset_data change', 'form.variations_form, [data-wcpt-raq-options]', function () {
      renderButtons(this);
    }).on('change', quoteCheckbox, function () {
      updateBulk(this.closest('.wcpt'));
    });
    const refreshBulk = () => new Set(all(document, bulkSelector).map(button => button.closest('.wcpt'))).forEach(updateBulk);
    refreshBulk();
    window.addEventListener('resize', refreshBulk, { passive: true });
    window.addEventListener('storage', event => {
      if (event.key === tabKey && state) schedule(() => hydrate(true)).catch(() => {});
    });
    if (select(document, `${addSelector}, [data-wcpt-raq-count], ${listSelector}:not(dialog *)`)) {
      hydrate().catch(error => {
        all(document, listSelector).forEach(view => { select(view, '[data-raq-loading]').hidden = true; });
        notify(error.message, true);
      });
    }
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bind, { once: true });
  else bind();
})();
