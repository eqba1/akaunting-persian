{{-- Phone view. Below 860px it replaces the desktop interface; every tab is one server-rendered fragment. Only due dates can be changed. --}}
<div id="as-mobile" dir="rtl" data-src="{{ route('sms-notifications.compact', ['tab' => request()->routeIs('sms-notifications.calendar') ? 'dates' : 'home']) }}">
    <p role="status">در حال دریافت اطلاعات…</p>
</div>
<script>
(() => {
    const root = document.getElementById('as-mobile');
    const narrow = window.matchMedia('(max-width: 860px)');
    let pending, typing, current = new URL(root.dataset.src, document.baseURI);
    const endpoint = current.pathname;

    async function navigate(url, keepFocus = false) {
        if (url.origin !== location.origin || url.pathname !== endpoint) return;
        clearTimeout(typing);
        pending?.abort();
        current = url;
        const request = new AbortController();
        pending = request;
        root.setAttribute('aria-busy', 'true');
        const timer = setTimeout(() => request.abort(), 15000);
        try {
            const response = await fetch(url, {
                signal: request.signal, credentials: 'same-origin', cache: 'no-store',
                headers: {'X-Requested-With': 'XMLHttpRequest'}
            });
            if (!response.ok || response.headers.get('X-Ashkra-Compact') !== '1') throw Error('session');
            const fragment = await response.text();
            if (request !== pending || !narrow.matches) return;
            root.innerHTML = fragment;
            if (keepFocus) {
                const input = root.querySelector('[data-search]');
                input?.focus();
                input?.setSelectionRange(input.value.length, input.value.length);
            } else {
                window.scrollTo(0, 0);
            }
        } catch (err) {
            if (request === pending) root.innerHTML = '<p role="alert">اطلاعات دریافت نشد.</p><button type="button" class="as-act as-primary">تلاش دوباره</button> <button type="button" class="as-act as-white" data-refresh>تازه‌سازی صفحه</button>';
        } finally {
            clearTimeout(timer);
            if (request === pending) root.removeAttribute('aria-busy');
        }
    }

    function search(input) {
        const url = new URL(input.dataset.search, document.baseURI);
        if (input.value.trim()) url.searchParams.set('q', input.value.trim());
        navigate(url, true);
    }

    async function save(form) {
        const button = form.querySelector('[type=submit]');
        const alert = form.querySelector('[role=alert]');
        if (button.disabled) return;
        button.disabled = true;
        alert.hidden = true;
        let message = 'پاسخی از سرور نرسید. اینترنت را بررسی کنید و دوباره بزنید؛ سررسید دو بار ثبت نمی‌شود.';
        try {
            const response = await fetch(form.action, {
                method: 'POST', body: new FormData(form), credentials: 'same-origin',
                headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}
            });
            const result = await response.json().catch(() => ({}));
            if (response.ok && result.url) {
                await navigate(new URL(result.url, document.baseURI));
                const note = document.createElement('p');
                note.setAttribute('role', 'status');
                note.className = 'as-saved';
                note.textContent = result.message;
                root.querySelector('.as-heading')?.before(note);
                note.scrollIntoView({block: 'center'});
                return;
            }
            message = result.errors ? Object.values(result.errors)[0][0]
                : response.status === 419 ? 'نشست شما تمام شده است. صفحه را تازه کنید.'
                : response.status === 403 ? 'اجازهٔ این کار را ندارید.'
                : response.status === 404 ? 'این سند دیگر باز نیست. صفحه را تازه کنید.'
                : 'ثبت نشد. دوباره امتحان کنید.';
        } catch (err) { /* the message above covers a lost connection */ }
        alert.textContent = message;
        alert.hidden = false;
        button.disabled = false;
    }

    root.addEventListener('submit', (event) => {
        event.preventDefault();
        save(event.target);
    });
    root.addEventListener('input', (event) => {
        if (event.target.matches('[data-amount]') && !event.isComposing) {
            // Groups whole numbers while typing at the end; anything else is left as typed.
            const field = event.target;
            const digits = field.value.replace(/[۰-۹]/g, (d) => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d)).replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/[,٬،\s]/g, '');
            if (/^\d{1,15}$/.test(digits) && field.selectionStart === field.value.length) field.value = Number(digits).toLocaleString('fa-IR');
            return;
        }
        if (!event.target.matches('[data-search]') || event.isComposing) return;
        clearTimeout(typing);
        typing = setTimeout(() => search(event.target), 500);
    });
    root.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && event.target.matches('[data-search]')) search(event.target);
    });
    root.addEventListener('click', (event) => {
        // An open "more" menu closes on any tap outside it.
        root.querySelectorAll('.as-more[open]').forEach((menu) => { if (!menu.contains(event.target)) menu.open = false; });
        const link = event.target.closest('a');
        if (link) {
            if (link.hasAttribute('data-leave')) return;
            event.preventDefault();
            navigate(new URL(link.href));
        } else if (event.target.closest('[data-refresh]')) location.reload();
        else if (event.target.closest('button') && !event.target.closest('form')) navigate(current);
    });

    function resize() {
        if (narrow.matches) navigate(current);
        else { clearTimeout(typing); pending?.abort(); pending = null; root.textContent = ''; }
    }
    narrow.addEventListener('change', resize);
    window.addEventListener('pageshow', (event) => { if (event.persisted) resize(); });
    resize();
})();
</script>
