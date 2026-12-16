'use strict';
const tree = document.querySelector('[data-tree]');
if (tree) {
    const key = 'sovdelo.catalog.tree.' + tree.dataset.tree;
    let closed = new Set();
    try { closed = new Set(JSON.parse(localStorage.getItem(key) || '[]')); } catch (_) {}
    const rows = [...tree.querySelectorAll('.folder-row')];
    const byId = new Map(rows.map(row => [row.dataset.id, row]));
    const active = tree.querySelector('.folder-row [aria-current]');
    if (active) {
        let parent = active.closest('.folder-row').dataset.parent;
        const seen = new Set();
        while (parent && byId.has(parent) && !seen.has(parent)) {
            seen.add(parent); closed.delete(parent); parent = byId.get(parent).dataset.parent;
        }
    }
    const search = document.getElementById("category-search");
    function render() {
        const term = (search?.value || "").trim().toLocaleLowerCase();
        const matches = new Set();
        if (term) for (const row of rows) if (row.dataset.name.toLocaleLowerCase().includes(term)) {
            let id = row.dataset.id; while (id && byId.has(id) && !matches.has(id)) { matches.add(id); id = byId.get(id).dataset.parent; }
        }
        for (const row of rows) {
            let parent = row.dataset.parent, hidden = false;
            const seen = new Set();
            while (parent && byId.has(parent) && !seen.has(parent)) {
                seen.add(parent); if (closed.has(parent)) { hidden = true; break; }
                parent = byId.get(parent).dataset.parent;
            }
            row.hidden = term ? !matches.has(row.dataset.id) : hidden;
            const toggle = row.querySelector('.folder-toggle');
            if (toggle) { const open = !closed.has(row.dataset.id); toggle.setAttribute('aria-expanded', String(open)); toggle.textContent = open ? '▾' : '▸'; }
        }
    }
    tree.addEventListener('click', event => {
        const button = event.target.closest('.folder-toggle'); if (!button) return;
        const id = button.closest('.folder-row').dataset.id;
        if (closed.has(id)) closed.delete(id); else closed.add(id);
        try { localStorage.setItem(key, JSON.stringify([...closed])); } catch (_) {}
        render();
    });
    search?.addEventListener('input', render);
    function setAll(collapse) {
        closed = new Set(collapse ? rows.filter(r => r.querySelector('.folder-toggle')).map(r => r.dataset.id) : []);
        try { localStorage.setItem(key, JSON.stringify([...closed])); } catch (_) {}
        render();
    }
    document.querySelector('[data-tree-expand]')?.addEventListener('click', () => setAll(false));
    document.querySelector('[data-tree-collapse]')?.addEventListener('click', () => setAll(true));
    render();
}
const all = document.getElementById('catalog-select-all');
const selected = [...document.querySelectorAll('input[form="bulk-category"][type="checkbox"]')];
const count = document.getElementById('catalog-selected');
const submit = document.getElementById('catalog-bulk-submit');
function selection() {
    const n = selected.filter(box => box.checked).length;
    if (all) { all.checked = selected.length > 0 && n === selected.length; all.indeterminate = n > 0 && n < selected.length; all.disabled = !selected.length; }
    if (count) count.textContent = 'Выбрано: ' + n;
    if (submit) submit.disabled = n === 0;
}
if (all) all.addEventListener('change', () => { selected.forEach(box => { box.checked = all.checked; }); selection(); });
selected.forEach(box => box.addEventListener('change', selection));
selection();

function openCategory(detail) {
    if (!detail) return;
    document.getElementById('categories').open = true;
    detail.open = true;
    detail.scrollIntoView({block:'nearest'});
    detail.querySelector('input[name="name"]')?.focus();
}
document.querySelector('[data-new-category]')?.addEventListener('click', () => openCategory(document.getElementById('new-category')));
document.querySelectorAll('[data-category-edit]').forEach(button => button.addEventListener('click', () => openCategory([...document.querySelectorAll('[data-category-settings]')].find(d => d.dataset.categorySettings === button.dataset.categoryEdit))));
const bulk = document.getElementById('bulk-category');
const categorySearch = document.getElementById('bulk-category-search');
const categorySelect = bulk?.querySelector('select[name="category_id"]');
if (categorySelect && categorySearch) {
    const options = [...categorySelect.options];
    categorySearch.addEventListener('input', () => {
        const term = categorySearch.value.trim().toLocaleLowerCase();
        const value = categorySelect.value;
        categorySelect.replaceChildren(...options.filter(o => !o.value || o.textContent.toLocaleLowerCase().includes(term)));
        categorySelect.value = [...categorySelect.options].some(o => o.value === value) ? value : '';
    });
    document.querySelectorAll('[data-quick-category]').forEach(button => button.addEventListener('click', () => {
        selected.forEach(box => { box.checked = box.value === button.dataset.quickCategory; });
        selection(); bulk.scrollIntoView({block:'nearest'}); categorySearch.focus();
    }));
}
