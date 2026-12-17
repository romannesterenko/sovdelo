(() => {
  const format = new Intl.NumberFormat('ru-RU', { maximumFractionDigits: 3 });
  document.querySelectorAll('[data-cost-picker]').forEach(picker => {
    const form = picker.closest('form');
    const query = picker.querySelector('[data-cost-query]');
    const selected = picker.querySelector('input[name="catalog_id"]');
    const status = picker.querySelector('[data-cost-status]');
    const results = picker.querySelector('[data-cost-results]');
    const submit = form.querySelector('[data-cost-submit]');
    let timer, controller, revision = 0;
    const message = (text, chosen = false) => {
      status.textContent = text;
      status.classList.toggle('is-selected', chosen);
    };
    const close = () => {
      results.replaceChildren();
      results.hidden = true;
    };
    const clearSelection = () => {
      selected.value = '';
      submit.disabled = true;
    };
    const balanceText = item => `Остаток: ${format.format(item.balance)} → ${format.format(item.after)} ${item.unit}`;
    const search = async (term, current) => {
      controller = new AbortController();
      try {
        const response = await fetch(picker.dataset.url + '?' + new URLSearchParams({ q: term }), {
          headers: { Accept: 'application/json' },
          signal: controller.signal,
          cache: 'no-store'
        });
        if (!response.ok) throw new Error('search failed');
        const { items, more } = await response.json();
        if (current !== revision) return;
        close();
        if (!items.length) {
          message('Ничего не найдено. Проверьте название, артикул или штрихкод.');
          return;
        }
        for (const item of items) {
          const button = document.createElement('button');
          button.type = 'button';
          button.disabled = !item.available;
          const name = document.createElement('strong');
          name.textContent = item.name;
          const meta = document.createElement('small');
          meta.textContent = [item.sku && 'Артикул: ' + item.sku, item.barcode && 'Штрихкод: ' + item.barcode, '№' + item.id, balanceText(item), !item.available && 'Недостаточно остатка'].filter(Boolean).join(' · ');
          button.append(name, meta);
          button.addEventListener('click', () => {
            revision++;
            selected.value = item.id;
            query.value = item.name;
            close();
            message('Выбрано: ' + item.name + ' · №' + item.id + ' · ' + balanceText(item), true);
            submit.disabled = false;
          });
          results.append(button);
        }
        results.hidden = false;
        message(more ? 'Первые 25 результатов. Уточните запрос, если нужного товара нет.' : 'Найдено: ' + items.length + '. Выберите товар из результатов.');
      } catch (error) {
        if (current === revision && error.name !== 'AbortError') {
          close();
          message('Не удалось выполнить поиск. Измените запрос или нажмите Enter для повтора.');
        }
      }
    };
    const schedule = (immediate = false) => {
      clearTimeout(timer);
      controller?.abort();
      const current = ++revision;
      clearSelection();
      close();
      const term = query.value.trim();
      if (!term) {
        message('Введите название или код товара.');
        return;
      }
      message('Поиск…');
      timer = setTimeout(() => search(term, current), immediate ? 0 : 250);
    };
    query.addEventListener('input', () => schedule());
    query.addEventListener('keydown', event => {
      if (event.key === 'Enter') {
        event.preventDefault();
        if (!selected.value) schedule(true);
      }
    });
    form.addEventListener('submit', event => {
      if (!selected.value) {
        event.preventDefault();
        query.focus();
        message('Сначала выберите товар из результатов поиска.');
      }
    });
    clearSelection();
    query.value = '';
  });
})();
