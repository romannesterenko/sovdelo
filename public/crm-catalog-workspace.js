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
    function render() {
        for (const row of rows) {
            let parent = row.dataset.parent, hidden = false;
            const seen = new Set();
            while (parent && byId.has(parent) && !seen.has(parent)) {
                seen.add(parent); if (closed.has(parent)) { hidden = true; break; }
                parent = byId.get(parent).dataset.parent;
            }
            row.hidden = hidden;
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
