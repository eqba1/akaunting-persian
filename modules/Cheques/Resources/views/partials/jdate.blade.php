{{-- Jalali date picker for the module's plain HTML forms: <input class="chq-input chq-jdate" name="due_at" value="1405/07/04"> --}}
@once
@push('css')
<style>
    .chq-jdate-pop { position: absolute; z-index: 60; background: #fff; border: 1px solid #d1d5db; border-radius: 10px; box-shadow: 0 10px 25px rgba(0,0,0,.12); padding: 10px; width: 260px; direction: rtl; font-size: 13px; }
    .chq-jdate-pop header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; font-weight: 600; }
    .chq-jdate-pop header button { border: 0; background: #f3f4f6; border-radius: 6px; width: 28px; height: 28px; cursor: pointer; }
    .chq-jdate-pop table { width: 100%; border-collapse: collapse; text-align: center; }
    .chq-jdate-pop th { color: #6b7280; font-weight: 500; padding: 4px 0; }
    .chq-jdate-pop td button { width: 32px; height: 30px; border: 0; background: transparent; border-radius: 6px; cursor: pointer; }
    .chq-jdate-pop td button:hover { background: #eef2ff; }
    .chq-jdate-pop td button.today { border: 1px solid #55588b; }
    .chq-jdate-pop td button.selected { background: #55588b; color: #fff; }
    .chq-jdate-pop footer { display: flex; justify-content: space-between; margin-top: 8px; }
    .chq-jdate-pop footer button { border: 0; background: transparent; color: #55588b; cursor: pointer; }
    .chq-jdate { direction: ltr; text-align: right; }
</style>
@endpush

@push('scripts_end')
<script type="text/javascript">
(function () {
    'use strict';

    // Conversion: jalaali-js algorithm (https://github.com/jalaali/jalaali-js)
    var breaks = [-61, 9, 38, 199, 426, 686, 756, 818, 1111, 1181, 1210, 1635, 2060, 2097, 2192, 2262, 2324, 2394, 2456, 3178];
    function div(a, b) { return ~~(a / b); }
    function mod(a, b) { return a - ~~(a / b) * b; }
    function jalCal(jy, withoutLeap) {
        var bl = breaks.length, gy = jy + 621, leapJ = -14, jp = breaks[0], jm, jump, leap, leapG, march, n, i;
        for (i = 1; i < bl; i += 1) { jm = breaks[i]; jump = jm - jp; if (jy < jm) break; leapJ = leapJ + div(jump, 33) * 8 + div(mod(jump, 33), 4); jp = jm; }
        n = jy - jp;
        leapJ = leapJ + div(n, 33) * 8 + div(mod(n, 33) + 3, 4);
        if (mod(jump, 33) === 4 && jump - n === 4) leapJ += 1;
        leapG = div(gy, 4) - div((div(gy, 100) + 1) * 3, 4) - 150;
        march = 20 + leapJ - leapG;
        if (withoutLeap) return { gy: gy, march: march };
        if (jump - n < 6) n = n - jump + div(jump + 4, 33) * 33;
        leap = mod(mod(n + 1, 33) - 1, 4);
        if (leap === -1) leap = 4;
        return { leap: leap, gy: gy, march: march };
    }
    function g2d(gy, gm, gd) {
        var d = div((gy + div(gm - 8, 6) + 100100) * 1461, 4) + div(153 * mod(gm + 9, 12) + 2, 5) + gd - 34840408;
        return d - div(div(gy + 100100 + div(gm - 8, 6), 100) * 3, 4) + 752;
    }
    function d2g(jdn) {
        var j = 4 * jdn + 139361631, i, gd, gm, gy;
        j = j + div(div(4 * jdn + 183187720, 146097) * 3, 4) * 4 - 3908;
        i = div(mod(j, 1461), 4) * 5 + 308;
        gd = div(mod(i, 153), 5) + 1; gm = mod(div(i, 153), 12) + 1; gy = div(j, 1461) - 100100 + div(8 - gm, 6);
        return [gy, gm, gd];
    }
    function j2d(jy, jm, jd) { var r = jalCal(jy, true); return g2d(r.gy, 3, r.march) + (jm - 1) * 31 - div(jm, 7) * (jm - 7) + jd - 1; }
    function d2j(jdn) {
        var gy = d2g(jdn)[0], jy = gy - 621, r = jalCal(jy, false), k = jdn - g2d(gy, 3, r.march);
        if (k >= 0) { if (k <= 185) return [jy, 1 + div(k, 31), mod(k, 31) + 1]; k -= 186; }
        else { jy -= 1; k += 179; if (r.leap === 1) k += 1; }
        return [jy, 7 + div(k, 30), mod(k, 30) + 1];
    }
    function monthLength(jy, jm) { return jm <= 6 ? 31 : (jm <= 11 ? 30 : (jalCal(jy, false).leap === 0 ? 30 : 29)); }

    var months = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
    var weekdays = ['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج'];
    // Shown digits only; the stored value keeps Latin digits.
    function shown(n) { return {{ use_persian_digits() ? 'true' : 'false' }} ? String(n).replace(/\d/g, function (c) { return '۰۱۲۳۴۵۶۷۸۹'[c]; }) : n; }
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function fmt(j) { return j[0] + '/' + pad(j[1]) + '/' + pad(j[2]); }
    function today() { var d = new Date(); return d2j(g2d(d.getFullYear(), d.getMonth() + 1, d.getDate())); }
    function parse(value) {
        var m = (value || '').replace(/[۰-۹]/g, function (c) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(c); }).match(/^\s*(1[0-4]\d{2})[\/\-.](\d{1,2})[\/\-.](\d{1,2})\s*$/);
        return m ? [+m[1], +m[2], +m[3]] : null;
    }

    var pop = null, target = null, view = null;

    function close() { if (pop) { pop.remove(); pop = null; target = null; } }

    function render() {
        var selected = parse(target.value), now = today();
        var jy = view[0], jm = view[1];
        // weekday of the 1st, Saturday = 0
        var g = d2g(j2d(jy, jm, 1)), dow = (new Date(g[0], g[1] - 1, g[2]).getDay() + 1) % 7;
        var html = '<header><button type="button" data-nav="1">&rsaquo;</button><span>' + months[jm - 1] + ' ' + shown(jy) + '</span><button type="button" data-nav="-1">&lsaquo;</button></header><table><tr>';
        weekdays.forEach(function (w) { html += '<th>' + w + '</th>'; });
        html += '</tr><tr>';
        for (var i = 0; i < dow; i++) html += '<td></td>';
        for (var d = 1; d <= monthLength(jy, jm); d++) {
            var cls = (selected && selected[0] === jy && selected[1] === jm && selected[2] === d) ? 'selected' : '';
            if (now[0] === jy && now[1] === jm && now[2] === d) cls += ' today';
            html += '<td><button type="button" class="' + cls + '" data-day="' + d + '">' + shown(d) + '</button></td>';
            if ((d + dow) % 7 === 0) html += '</tr><tr>';
        }
        html += '</tr></table><footer><button type="button" data-today="1">امروز</button><button type="button" data-clear="1">پاک کردن</button></footer>';
        pop.innerHTML = html;
    }

    function open(input) {
        close();
        target = input;
        var current = parse(input.value) || today();
        view = [current[0], current[1]];
        pop = document.createElement('div');
        pop.className = 'chq-jdate-pop';
        document.body.appendChild(pop);
        var rect = input.getBoundingClientRect();
        pop.style.top = (window.scrollY + rect.bottom + 4) + 'px';
        pop.style.left = Math.max(8, window.scrollX + rect.right - 260) + 'px';
        render();
        pop.addEventListener('mousedown', function (e) { e.preventDefault(); });
        pop.addEventListener('click', function (e) {
            var b = e.target.closest('button');
            if (! b) return;
            if (b.dataset.nav) {
                var index = view[0] * 12 + view[1] - 1 + parseInt(b.dataset.nav, 10);
                view = [Math.floor(index / 12), (index % 12) + 1];
                render();
                return;
            }
            if (b.dataset.day) target.value = fmt([view[0], view[1], parseInt(b.dataset.day, 10)]);
            if (b.dataset.today) target.value = fmt(today());
            if (b.dataset.clear) target.value = '';
            target.dispatchEvent(new Event('change', { bubbles: true }));
            close();
        });
    }

    // Gregorian calendar selected in settings: use the browser's native date input instead
    if (! {{ use_jalali() ? 'true' : 'false' }}) {
        var nativeInputs = function () {
            document.querySelectorAll('input.chq-jdate').forEach(function (input) {
                input.type = 'date';
                input.classList.remove('chq-jdate');
            });
        };

        document.addEventListener('DOMContentLoaded', nativeInputs);
        new MutationObserver(nativeInputs).observe(document.documentElement, { childList: true, subtree: true });

        return;
    }

    document.addEventListener('focusin', function (e) {
        if (e.target.classList && e.target.classList.contains('chq-jdate')) open(e.target);
    });
    document.addEventListener('mousedown', function (e) {
        if (pop && ! pop.contains(e.target) && e.target !== target) close();
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
})();
</script>
@endpush
@endonce
