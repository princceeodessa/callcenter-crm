{{--
    Страницы владельца (сводки «Потолки», «Кроссовки», SMM-контент) — в дизайн-системе дашборда «БлагоДар»
    (public/css/blagodar-dashboard.css — CSS дизайнера как есть, blagodar-dashboard-crm.css — дополнения под CRM).
    Отдельный шаблон без Bootstrap: у дизайн-системы короткие общие классы (.card, .nav, .badge), с CRM они бы спорили.
    Тема — data-theme на <html>, запоминается в браузере; графики — Chart.js (window.bdCharts.draw()).
--}}
@php
    $ownerUser = auth()->user();
    $ownerFirst = trim(explode(' ', trim((string) ($ownerUser?->name ?? '')))[0] ?? '');
    $hour = (int) now()->format('G');
    $greeting = $hour < 5 ? 'Доброй ночи' : ($hour < 12 ? 'Доброе утро' : ($hour < 18 ? 'Добрый день' : 'Добрый вечер'));
    $css = fn (string $f) => asset('css/'.$f).'?v='.(@filemtime(public_path('css/'.$f)) ?: 1);
    $roleLabel = ['sneaker_owner' => 'Владелец · БлагоДар', 'sneaker_head' => 'Руководитель · Кроссовки', 'smm' => 'SMM-специалист'][$ownerUser?->role] ?? 'Сотрудник';
    // SMM-специалисту — без поиска по сделкам и клиентам и без уведомлений о событиях CRM (только его страницы)
    $headFeed = $ownerUser?->role !== 'smm';
    // страницы кроссовок (@section('brand', 'shag')) — логотип и название магазина «Шаговый»
    $isShag = trim($__env->yieldContent('brand')) === 'shag';
    $brandName = $isShag ? 'Шаговый' : 'БлагоДар';
@endphp
<!doctype html>
<html lang="ru" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Сводка') · {{ $brandName }}</title>
    <script>try{var t=localStorage.getItem('bdTheme');if(t==='dark'||t==='light'){document.documentElement.setAttribute('data-theme',t);}}catch(e){}</script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ $css('blagodar-dashboard.css') }}">
    <link rel="stylesheet" href="{{ $css('blagodar-dashboard-crm.css') }}">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"
            integrity="sha512-CQBWl4fJHWbryGE+Pc7UAxWMUMNMWzWxF4SQo9CgkJIN1kx6djDQZjh3Y8SZ1d+6I+1zze6Z7kHXO7q3UyZAWw=="
            crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    @stack('head')
</head>
<body>
<div class="app">
    <div class="side-backdrop" id="bdSideBack"></div>
    <aside class="side" id="bdSide">
        <div class="brand">
            @if($isShag)
                <span class="logo-sq shag"><img src="{{ asset('icons/sneaker-touch-icon-180.png') }}" alt="Шаговый"></span>
            @else
                <span class="logo-sq">@include('owner._brand_logo')</span>
            @endif
            <span class="brand-tx">{{ $brandName }}<small>{{ $headFeed ? 'Сводка бизнеса' : 'SMM-контент' }}</small></span>
        </div>
        <nav class="nav" id="bdNav">
            @yield('nav')
        </nav>
        <div class="foot">@yield('side-foot')</div>
    </aside>

    <main class="main">
        <div class="wrap">
            <div class="top">
                <div>
                    <div class="m-brand" style="margin-bottom:10px">@if($isShag)<span class="logo-sq shag sm"><img src="{{ asset('icons/sneaker-touch-icon-180.png') }}" alt="Шаговый"></span>@else @include('owner._brand_mark')@endif</div>
                    <h1 class="hello">{{ $greeting }}@if($ownerFirst !== ''), <span class="name">{{ $ownerFirst }}</span>@endif
                        <img class="emoji" src="https://cdn.jsdelivr.net/npm/emoji-datasource-apple@14.0.0/img/apple/64/1f44b.png" alt="👋"></h1>
                    <p class="hsub">@yield('subtitle')</p>
                </div>
                <div class="top-right">
                    {{-- на телефоне меню слева скрыто — открывается этой кнопкой --}}
                    <button class="iconbtn m-menu" id="bdMenu" type="button" title="Меню" aria-label="Меню" aria-controls="bdSide" aria-expanded="false">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                    </button>
                    @if($headFeed)
                    {{-- поиск по сделкам и клиентам (на телефоне — кнопкой, поле открывается поверх) --}}
                    <div class="searchbox" id="bdSearchBox">
                        <label class="search" title="Поиск по сделкам и клиентам">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4-4"/></svg>
                            <input id="bdSearch" type="search" autocomplete="off" spellcheck="false" placeholder="Поиск по сделкам, клиентам" aria-label="Поиск по сделкам и клиентам">
                        </label>
                        <div class="search-pop" id="bdSearchPop" hidden></div>
                    </div>
                    @endif
                    <button class="iconbtn" id="bdTheme" type="button" title="Светлая / тёмная тема">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z"/></svg>
                    </button>
                    @if($headFeed)
                    <div class="pop-wrap">
                        <button class="iconbtn" id="bdBell" type="button" title="Уведомления" aria-label="Уведомления"><span class="dot" id="bdBellDot" hidden></span><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 00-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 01-3.4 0"/></svg></button>
                        <div class="menu-pop notif-pop" id="bdNotifPop" hidden>
                            <div class="notif-head"><span>Уведомления</span><button class="notif-read" id="bdNotifRead" type="button" disabled>Прочитать все</button></div>
                            <div class="notif-list" id="bdNotifList"><div class="sr-empty">Загружаю…</div></div>
                        </div>
                    </div>
                    @endif
                    <div class="pop-wrap">
                        <button class="avatar" id="bdAvatar" type="button" title="{{ $ownerUser?->name }}">{{ mb_strtoupper(mb_substr($ownerFirst !== '' ? $ownerFirst : 'В', 0, 1)) }}</button>
                        <div class="menu-pop acc-pop" id="bdAccPop" hidden>
                            <div class="acc-head">
                                <span class="acc-ava">{{ mb_strtoupper(mb_substr($ownerFirst !== '' ? $ownerFirst : 'В', 0, 1)) }}</span>
                                <div><div class="acc-name">{{ $ownerUser?->name }}</div><div class="acc-mail">{{ $roleLabel }}</div></div>
                            </div>
                            <div class="menu-list">
                                @yield('account-links')
                                <form method="POST" action="{{ route('logout') }}" class="menu-form">
                                    @csrf
                                    <button class="menu-item danger" type="submit">
                                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><path d="M16 17l5-5-5-5M21 12H9"/></svg> Выйти
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            @yield('content')
        </div>
    </main>
</div>

{{-- плеер клипа VK (кнопки .watch в таблицах клипов) --}}
<div class="cm" id="bdClip" hidden>
    <div class="cm-back" data-cm-close></div>
    <div class="cm-card" role="dialog" aria-modal="true" aria-labelledby="bdClipTtl">
        <button class="cm-x" type="button" data-cm-close aria-label="Закрыть">✕</button>
        <div class="cm-frame"><iframe id="bdClipFrame" title="Клип VK" allow="autoplay; encrypted-media; fullscreen; picture-in-picture"></iframe></div>
        <div class="cm-ttl" id="bdClipTtl">Клип</div>
        <p class="cm-sub" id="bdClipSub">VK Клип · БлагоДар</p>
        <div class="cm-act"><a class="cm-btn pri" id="bdClipVk" target="_blank" rel="noopener">Открыть в VK ↗</a></div>
    </div>
</div>

{{-- карточка сделки или клиента из поиска и уведомлений (только просмотр) --}}
<div class="cm" id="bdCard" hidden>
    <div class="cm-back" data-cm-close></div>
    <div class="cm-card dc-card" role="dialog" aria-modal="true" aria-label="Карточка">
        <button class="cm-x" type="button" data-cm-close aria-label="Закрыть">✕</button>
        <div id="bdCardBody"></div>
    </div>
</div>

<script src="{{ asset('js/bd-daterange.js') }}?v={{ @filemtime(public_path('js/bd-daterange.js')) ?: 1 }}"></script>
<script>window.bdFeedUrl = @json($headFeed ? route('owner.dashboard') : null);</script>
<script src="{{ asset('js/bd-owner-head.js') }}?v={{ @filemtime(public_path('js/bd-owner-head.js')) ?: 1 }}"></script>
<script>
/* Графики дизайн-системы: <canvas data-spark='{"data":[…],"labels":[…],"unit":["замер","замера","замеров"]}' data-on-accent="1">
   (линия внизу KPI-карточки) и <canvas data-bars='{"labels":[…],"sets":[{"label":"…","data":[…],"color":"--blue"}]}'>
   (у столбцов ещё "stacked":true, "suffix":" ₽", "limit":{"label":"…","value":3000} — пунктир лимита).
   Столбцы от 8 штук можно увеличивать: «+»/«−» и жест двумя пальцами (zoomable).
   draw() перерисовывает всё на странице: при загрузке, смене темы и после автообновления сводки. */
window.bdCharts = (function () {
    const reg = new Map();
    const zoomState = new Map(); // id графика → масштаб и прокрутка: переживают автообновление сводки
    const cssv = n => getComputedStyle(document.documentElement).getPropertyValue(n).trim();
    const fmt = n => Number(n).toLocaleString('ru-RU');
    const isDark = () => document.documentElement.getAttribute('data-theme') === 'dark';
    const plural = (n, f) => { const d = Math.abs(n) % 100, d1 = d % 10; return d > 10 && d < 20 ? f[2] : (d1 > 1 && d1 < 5 ? f[1] : (d1 === 1 ? f[0] : f[2])); };
    const unitText = (v, u) => !u ? fmt(v) : (typeof u === 'string' ? fmt(v) + ' ' + u : fmt(v) + ' ' + plural(v, u));
    const color = c => c && c.indexOf('--') === 0 ? cssv(c) : (c || cssv('--accent'));
    function tooltip(extra) {
        return Object.assign({ backgroundColor: cssv('--tip'), titleColor: cssv('--tip-ink'), bodyColor: cssv('--tip-ink'), padding: 10, cornerRadius: 10 }, extra || {});
    }
    function spark(el) {
        const d = JSON.parse(el.dataset.spark || '{}');
        const onAccent = el.dataset.onAccent === '1';
        const line = onAccent ? '#ffffff' : cssv('--accent');
        const fill = onAccent ? 'rgba(255,255,255,.22)' : (isDark() ? 'rgba(36,185,116,.20)' : 'rgba(31,174,99,.14)');
        return new Chart(el, { type: 'line',
            data: { labels: d.labels || d.data.map((_, i) => i + 1), datasets: [{ data: d.data, borderColor: line, borderWidth: 2.4, fill: true, backgroundColor: fill,
                cubicInterpolationMode: 'monotone', pointRadius: 0, pointHoverRadius: 4, pointHoverBorderWidth: 2, pointHoverBackgroundColor: line, pointHoverBorderColor: onAccent ? cssv('--accent') : '#fff' }] },
            options: { responsive: true, maintainAspectRatio: false, layout: { padding: { top: 8, bottom: 0 } }, interaction: { mode: 'index', intersect: false },
                plugins: { legend: { display: false }, tooltip: tooltip({ displayColors: false, padding: 8, cornerRadius: 8, titleFont: { size: 11 }, bodyFont: { size: 13, weight: '700' },
                    callbacks: { label: c => unitText(c.raw, d.unit) } }) },
                scales: { x: { display: false }, y: { display: false, beginAtZero: true, grace: '12%' } } } });
    }
    function bars(el) {
        const d = JSON.parse(el.dataset.bars || '{}');
        const grid = cssv('--line'), muted = cssv('--muted'), suffix = d.suffix || '', stacked = !!d.stacked;
        const sets = d.sets.map(s => ({ label: s.label, data: s.data, backgroundColor: color(s.color), borderRadius: stacked ? 4 : 7, maxBarThickness: 22, order: 2 }));
        if (d.limit) {
            sets.push({ type: 'line', label: d.limit.label, data: d.labels.map(() => d.limit.value), borderColor: cssv('--neg'), borderWidth: 1.5,
                borderDash: [5, 4], pointRadius: 0, pointHoverRadius: 0, fill: false, order: 1 });
        }
        return new Chart(el, { type: 'bar',
            data: { labels: d.labels, datasets: sets },
            options: { responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
                layout: { padding: { right: el.closest('.chart-zoom') ? 42 : 0 } },
                plugins: { legend: { display: false }, tooltip: tooltip({ callbacks: { title: it => (d.titles || d.labels)[it[0].dataIndex], label: c => ' ' + c.dataset.label + ': ' + fmt(c.raw) + suffix } }) },
                scales: { x: { stacked, grid: { display: false }, border: { display: false }, ticks: { color: muted, font: { size: 11 }, autoSkip: true, maxRotation: 0 } },
                    y: { stacked, beginAtZero: true, grid: { color: grid }, border: { display: false }, ticks: { color: muted, font: { size: 11 }, maxTicksLimit: 5, precision: 0 } } } } });
    }
    // масштаб: график внутри полосы прокрутки, ширина = масштаб × экран; якорь (центр или точка между пальцами) остаётся на месте
    function zoomable(el) {
        const box = el.parentElement;
        const n = (JSON.parse(el.dataset.bars || '{}').labels || []).length;
        if (!box || !box.classList.contains('chart-h') || el.closest('.chart-zoom') || n < 8) return;
        const wrap = document.createElement('div');
        wrap.className = 'chart-zoom';
        wrap.innerHTML = '<div class="cz-scroll"><div class="cz-inner"></div></div>'
            + '<div class="cz-btns"><button type="button" data-z="in" title="Крупнее" aria-label="Увеличить график">+</button>'
            + '<button type="button" data-z="out" title="Мельче" aria-label="Уменьшить график">−</button></div>';
        box.insertBefore(wrap, el);
        const scroll = wrap.querySelector('.cz-scroll'), inner = wrap.querySelector('.cz-inner');
        const bIn = wrap.querySelector('[data-z="in"]'), bOut = wrap.querySelector('[data-z="out"]');
        inner.appendChild(el);
        const key = el.id || ('z' + n), max = Math.max(2, Math.min(8, n / 5));
        const st = zoomState.get(key) || { z: 1, left: 0 };
        zoomState.set(key, st);
        const apply = () => {
            inner.style.width = (st.z * 100) + '%';
            bIn.disabled = st.z >= max;
            bOut.disabled = st.z <= 1;
            const chart = reg.get(el);
            if (chart) chart.resize();
        };
        function set(z, a) {
            z = Math.min(max, Math.max(1, z));
            const w = scroll.clientWidth, pos = (scroll.scrollLeft + w * a) / (w * st.z);
            st.z = z;
            apply();
            scroll.scrollLeft = Math.max(0, pos * w * z - w * a);
            st.left = scroll.scrollLeft;
        }
        apply();
        scroll.scrollLeft = st.left;
        scroll.addEventListener('scroll', () => { st.left = scroll.scrollLeft; }, { passive: true });
        bIn.addEventListener('click', () => set(st.z * 1.5, .5));
        bOut.addEventListener('click', () => set(st.z / 1.5, .5));
        let pinch = null;
        const dist = t => Math.hypot(t[0].clientX - t[1].clientX, t[0].clientY - t[1].clientY);
        scroll.addEventListener('touchstart', e => {
            if (e.touches.length !== 2) return;
            const r = scroll.getBoundingClientRect();
            pinch = { d: dist(e.touches) || 1, z: st.z, a: Math.min(1, Math.max(0, ((e.touches[0].clientX + e.touches[1].clientX) / 2 - r.left) / r.width)) };
        }, { passive: true });
        scroll.addEventListener('touchmove', e => {
            if (!pinch || e.touches.length !== 2) return;
            e.preventDefault();
            set(pinch.z * dist(e.touches) / pinch.d, pinch.a);
        }, { passive: false });
        scroll.addEventListener('touchend', e => { if (e.touches.length < 2) pinch = null; });
    }
    // крупные цифры плиток — одной строкой: если сумма не влезает в карточку (телефон), шрифт чуть меньше, «₽» не отрывается
    function fit() {
        document.querySelectorAll('.kpi .val, .mini .val, .cc .val').forEach(el => {
            el.style.fontSize = '';
            let s = parseFloat(getComputedStyle(el).fontSize);
            while (el.scrollWidth > el.clientWidth + 1 && s > 15) { s -= 1; el.style.fontSize = s + 'px'; }
        });
    }
    let fitTimer = null;
    window.addEventListener('resize', () => { clearTimeout(fitTimer); fitTimer = setTimeout(fit, 150); });
    function draw() {
        fit();
        if (typeof Chart === 'undefined') return;
        reg.forEach((chart, el) => { chart.destroy(); reg.delete(el); });
        document.querySelectorAll('canvas[data-spark], canvas[data-bars]').forEach(el => {
            try {
                if (!el.dataset.spark) zoomable(el);
                reg.set(el, el.dataset.spark ? spark(el) : bars(el));
            } catch (e) { console.warn('chart skipped', e); }
        });
    }
    return { draw };
})();

(function () {
    const root = document.documentElement;
    document.getElementById('bdTheme').addEventListener('click', function () {
        const dark = root.getAttribute('data-theme') !== 'dark';
        root.setAttribute('data-theme', dark ? 'dark' : 'light');
        try { localStorage.setItem('bdTheme', dark ? 'dark' : 'light'); } catch (e) {}
        window.bdCharts.draw();
    });
    // всплывашки шапки: личный кабинет и уведомления — открыта одна, закрываются кликом мимо и Esc
    const pops = [['bdAvatar', 'bdAccPop'], ['bdBell', 'bdNotifPop']].map(([b, p]) => ({ btn: document.getElementById(b), pop: document.getElementById(p) }))
        .filter(m => m.btn && m.pop); // у SMM-специалиста колокольчика нет
    const closePops = except => pops.forEach(m => { if (m.pop !== except) m.pop.hidden = true; });
    pops.forEach(m => m.btn.addEventListener('click', e => {
        e.stopPropagation();
        const open = m.pop.hidden;
        closePops(m.pop);
        window.bdHead.closeSearch();
        m.pop.hidden = !open;
        if (open && m.btn.id === 'bdBell') window.bdHead.loadNotifs();
    }));
    document.addEventListener('click', e => pops.forEach(m => { if (!m.pop.hidden && !m.pop.contains(e.target)) m.pop.hidden = true; }));
    document.addEventListener('keydown', e => { if (e.key === 'Escape') closePops(null); });

    // телефон: меню слева выезжает по кнопке, закрывается по пункту меню, по фону и Esc
    const menuBtn = document.getElementById('bdMenu'), back = document.getElementById('bdSideBack');
    const setSide = open => { document.body.classList.toggle('side-open', open); menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false'); };
    menuBtn.addEventListener('click', e => { e.stopPropagation(); setSide(! document.body.classList.contains('side-open')); });
    back.addEventListener('click', () => setSide(false));
    document.querySelectorAll('#bdSide .nav a').forEach(a => a.addEventListener('click', () => setSide(false)));
    document.addEventListener('keydown', e => { if (e.key === 'Escape') setSide(false); });

    // меню слева — якоря блоков страницы: плавная прокрутка и подсветка текущего блока
    const links = [...document.querySelectorAll('#bdNav a[href^="#"]')];
    links.forEach(a => a.addEventListener('click', e => {
        const t = document.getElementById(a.getAttribute('href').slice(1));
        // сводки плашками: пункт меню открывает свой блок (window.bdOv ниже), а не прокручивает к скрытому
        if (!t || document.querySelector('[data-panel="' + a.getAttribute('href').slice(1) + '"]')) return;
        e.preventDefault();
        t.scrollIntoView({ behavior: 'smooth', block: 'start' });
        history.replaceState(null, '', a.getAttribute('href'));
    }));
    if (links.length && 'IntersectionObserver' in window) {
        const io = new IntersectionObserver(entries => {
            entries.forEach(en => {
                if (!en.isIntersecting) return;
                links.forEach(a => a.classList.toggle('active', a.getAttribute('href') === '#' + en.target.id));
            });
        }, { rootMargin: '-15% 0px -70% 0px' });
        links.forEach(a => { const t = document.getElementById(a.getAttribute('href').slice(1)); if (t) io.observe(t); });
    }
    // таблицы .sortable: клик по заголовку — сортировка (числа — по значению, текст — по алфавиту), «Итого» внизу.
    // data-sorted="N" — столбец, по которому сервер уже отсортировал (по убыванию): на нём стрелка.
    const num = s => { const m = String(s).replace(/\u00a0/g, ' ').match(/-?\d[\d\s]*(?:[.,]\d+)?/); return m ? parseFloat(m[0].replace(/\s/g, '').replace(',', '.')) : null; };
    function sortable(t) {
        if (t.dataset.sortReady) return;
        t.dataset.sortReady = '1';
        const ths = [...t.tHead.rows[0].cells];
        const mark = (i, dir) => ths.forEach((th, j) => th.dataset.dir = j === i ? dir : '');
        if (t.dataset.sorted !== undefined) mark(+t.dataset.sorted, 'desc');
        ths.forEach((th, i) => {
            th.classList.add('th-sort');
            th.addEventListener('click', () => {
                const dir = th.dataset.dir === 'desc' ? 'asc' : 'desc';
                const body = t.tBodies[0];
                const rows = [...body.rows].filter(r => !r.classList.contains('grp'));
                const tail = [...body.rows].filter(r => r.classList.contains('grp'));
                const val = r => { const c = r.cells[i]; return c ? (c.dataset.v !== undefined ? +c.dataset.v : (num(c.textContent) ?? c.textContent.trim().toLowerCase())) : ''; };
                rows.sort((a, b) => {
                    const x = val(a), y = val(b);
                    const cmp = typeof x === 'number' && typeof y === 'number' ? x - y : String(x).localeCompare(String(y), 'ru');
                    return dir === 'asc' ? cmp : -cmp;
                });
                rows.concat(tail).forEach(r => body.appendChild(r));
                mark(i, dir);
            });
        });
    }
    window.bdSortable = () => document.querySelectorAll('table.sortable').forEach(sortable);
    window.bdSortable();
    window.bdCharts.draw();
    window.bdDateRange.init();
})();
// Сводки плашками (07.12.2026, владелец: «не листать далеко, быстро находить»). Плашка [data-ov="key"] открывает блок
// [data-panel="key"] под плашками — один за раз; повторный клик или «Свернуть» закрывает. Пока блок открыт, сверху
// закреплена строка переключения блоков (.ov-strip — из подписей плашек). Длинный блок — вкладками:
// [data-subtabs="k"] > .ov-tabs [data-sub-btn="v"] и > [data-sub="v"]. Открытый блок — в адресе (#profit), пункты
// меню (#key) открывают свой блок; window.bdOvApply() — вернуть всё после автообновления сводки и догрузки блоков.
// Цифры плашек блоков, которые приходят позже (CRM БлагоДар), — из <i data-tile-src="key" data-val data-sub> в блоке.
(() => {
    let open = null;
    const subs = {};
    const $$ = s => [...document.querySelectorAll(s)];
    const anim = el => { el.classList.remove('ov-anim'); void el.offsetWidth; el.classList.add('ov-anim'); el.addEventListener('animationend', () => el.classList.remove('ov-anim'), { once: true }); };
    const fill = () => $$('[data-tile-src]').forEach(src => {
        const t = document.querySelector('[data-ov="' + src.dataset.tileSrc + '"]');
        if (!t) return;
        const v = t.querySelector('[data-tile-val]'), s = t.querySelector('[data-tile-sub]');
        if (v) { v.textContent = src.dataset.val; v.classList.toggle('neg', src.dataset.tone === 'neg'); }
        if (s) s.textContent = src.dataset.sub;
    });
    const strip = () => {
        const host = document.querySelector('.ov-panels');
        if (!host) return null;
        let s = host.previousElementSibling;
        if (!s || !s.classList.contains('ov-strip')) {
            s = document.createElement('nav');
            s.className = 'ov-strip';
            s.setAttribute('aria-label', 'Блоки сводки');
            $$('[data-ov]').forEach(t => {
                const b = document.createElement('button');
                b.type = 'button';
                b.dataset.ovChip = t.dataset.ov;
                b.textContent = (t.dataset.ovName || t.querySelector('.lbl')?.textContent || t.dataset.ov).trim();
                s.appendChild(b);
            });
            const x = document.createElement('button');
            x.type = 'button'; x.className = 'ov-strip-x'; x.dataset.ovClose = ''; x.textContent = 'Свернуть ✕';
            s.appendChild(x);
            host.parentNode.insertBefore(s, host);
        }
        return s;
    };
    const applySubs = () => $$('[data-subtabs]').forEach(box => {
        const k = box.dataset.subtabs;
        const btns = [...box.querySelectorAll(':scope > .ov-tabs [data-sub-btn]')];
        if (!btns.length) return;
        const cur = btns.some(b => b.dataset.subBtn === subs[k]) ? subs[k] : btns[0].dataset.subBtn;
        btns.forEach(b => { const on = b.dataset.subBtn === cur; b.classList.toggle('on', on); b.setAttribute('aria-selected', on ? 'true' : 'false'); });
        box.querySelectorAll(':scope > [data-sub]').forEach(p => { p.hidden = p.dataset.sub !== cur; });
    });
    const apply = scroll => {
        let shown = null;
        $$('[data-panel]').forEach(p => { const on = p.dataset.panel === open; p.hidden = !on; if (on) shown = p; });
        $$('[data-ov]').forEach(t => { const on = t.dataset.ov === open; t.classList.toggle('ov-on', on); t.setAttribute('aria-expanded', on ? 'true' : 'false'); });
        const s = strip();
        if (s) { s.hidden = !open; s.querySelectorAll('[data-ov-chip]').forEach(b => b.classList.toggle('on', b.dataset.ovChip === open)); }
        if (open) $$('#bdNav a[href^="#"]').forEach(a => a.classList.toggle('active', a.getAttribute('href') === '#' + open));
        fill();
        applySubs();
        if (shown) {
            window.bdCharts.draw();
            // мягкое появление — только когда открыли сами (автообновление раз в 30 с не мигает)
            if (scroll) { anim(shown); shown.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
            // активную кнопку — в середину строки, не трогая прокрутку страницы (scrollIntoView сбил бы её)
            const chip = s && s.querySelector('[data-ov-chip].on');
            if (chip) s.scrollLeft = chip.offsetLeft - (s.clientWidth - chip.offsetWidth) / 2;
        }
    };
    const set = (key, scroll) => {
        open = key && document.querySelector('[data-panel="' + key + '"]') ? key : null;
        try { history.replaceState(null, '', location.pathname + location.search + (open ? '#' + open : '')); } catch (e) {}
        apply(scroll);
    };
    document.addEventListener('click', e => {
        const tile = e.target.closest('[data-ov]');
        if (tile && !e.target.closest('a, input, select, textarea, label, form')) { set(open === tile.dataset.ov ? null : tile.dataset.ov, true); return; }
        const chip = e.target.closest('[data-ov-chip]');
        if (chip) { set(chip.dataset.ovChip, true); return; }
        if (e.target.closest('[data-ov-close]')) {
            const was = open;
            set(null, false);
            const t = was && document.querySelector('[data-ov="' + was + '"]');
            if (t) t.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }
        const sb = e.target.closest('[data-sub-btn]');
        if (sb) {
            const box = sb.closest('[data-subtabs]');
            if (box) {
                subs[box.dataset.subtabs] = sb.dataset.subBtn;
                applySubs();
                window.bdCharts.draw();
                const pane = box.querySelector(':scope > [data-sub="' + sb.dataset.subBtn + '"]');
                if (pane) anim(pane);
            }
            return;
        }
        const a = e.target.closest('a[href^="#"]');
        if (a && !a.hasAttribute('data-months-open') && document.querySelector('[data-panel]')) {
            const k = a.getAttribute('href').slice(1);
            if (k === 'top') { set(null, false); return; }
            if (document.querySelector('[data-panel="' + k + '"]')) { e.preventDefault(); set(k, true); }
        }
    });
    document.addEventListener('keydown', e => {
        const t = e.target.closest && e.target.closest('[data-ov]');
        if (t && e.target === t && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); set(open === t.dataset.ov ? null : t.dataset.ov, true); }
    });
    window.bdOvApply = () => apply(false);
    if (document.querySelector('[data-panel]')) set(location.hash.slice(1), !!location.hash);
    else applySubs();
})();
</script>
@stack('scripts')
</body>
</html>
