{{-- Finds menu pages, and hands the text over to the document lists. --}}
@php
    $targets = array_filter([
        'فاکتورهای فروش' => user()->can('read-sales-invoices') ? route('invoices.index') : null,
        'صورت‌حساب‌های خرید' => user()->can('read-purchases-bills') ? route('bills.index') : null,
        'تراکنش‌ها' => user()->can('read-banking-transactions') ? route('transactions.index') : null,
    ]);
@endphp
<div class="as-find" data-quick-search data-targets="{{ json_encode($targets, JSON_UNESCAPED_UNICODE) }}">
    <label>{{ \App\Utilities\Ashkra::icon('search') }}<input type="search" placeholder="جست‌وجو در Akaunting" aria-label="جست‌وجو در Akaunting" autocomplete="off" maxlength="60"></label>
    <div class="as-find-list" hidden></div>
</div>
<script>
(() => {
    const box = document.querySelector('[data-quick-search]');
    const input = box.querySelector('input');
    const list = box.querySelector('.as-find-list');
    const targets = JSON.parse(box.dataset.targets);
    const plain = (text) => text.replace(/[يى]/g, 'ی').replace(/ك/g, 'ک').replace(/\u200c/g, ' ').replace(/\s+/g, ' ').trim();

    function link(text, href) {
        const a = document.createElement('a');
        a.href = href;
        a.textContent = text;
        list.append(a);
    }

    function show() {
        const phrase = input.value.trim();
        list.textContent = '';
        const seen = new Set();
        document.querySelectorAll('.js-menu .main-menu a[href], .js-menu .user-menu a[href]').forEach((a) => {
            const copy = a.cloneNode(true);
            copy.querySelectorAll('.material-icons, .material-icons-outlined, svg').forEach((icon) => icon.remove());
            const name = plain(copy.textContent);
            if (!name || seen.has(a.href) || !name.includes(plain(phrase)) || seen.size >= 7) return;
            seen.add(a.href);
            link(name, a.href);
        });
        if (phrase) {
            // The lists read their own search syntax: "text"
            Object.entries(targets).forEach(([name, url]) => link(`«${phrase}» در ${name}`,
                `${url}?search=${encodeURIComponent(`"${phrase.replace(/"/g, '')}"`)}`));
        }
        list.hidden = !list.children.length;
    }

    input.addEventListener('input', show);
    input.addEventListener('focus', show);
    box.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') { list.hidden = true; input.blur(); }
        if (event.key === 'Enter' && list.firstChild && event.target === input) list.firstChild.click();
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            const links = [...list.children];
            const at = links.indexOf(document.activeElement) + (event.key === 'ArrowDown' ? 1 : -1);
            (links[at] || input).focus();
            event.preventDefault();
        }
    });
    document.addEventListener('click', (event) => { if (!box.contains(event.target)) list.hidden = true; });

    // Sidebar "settings" opens the same panel as the header button.
    document.addEventListener('click', (event) => {
        const opener = event.target.closest('[data-open-menu]');
        if (opener) document.querySelector(`.menu-button[data-menu="${opener.dataset.openMenu}"]`)?.click();
    });
})();
</script>
