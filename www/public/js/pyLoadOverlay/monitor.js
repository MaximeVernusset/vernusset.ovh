'use strict';

(() => {
    // Adaptive polling: fast while something is downloading, slower when idle or when pyLoad is unreachable
    const ACTIVE_FETCH_INTERVAL = 1500;
    const IDLE_FETCH_INTERVAL = 5000;
    const ERROR_FETCH_INTERVAL = 5000;
    const QUEUE_FETCH_INTERVAL = 5000;
    const SERVER_BOOT_TIME = 5000;
    const FEEDBACK_DURATION = 1500;
    const MB_DIVIDER = 2 ** 20;
    const SPEED_HISTORY_DURATION = 60 * 1000;
    const SORT_STORAGE_KEY = 'pyLoadOverlay.monitor.queueSort';
    const BYTE_UNITS = ['B', 'KB', 'MB', 'GB', 'TB'];

    // pyLoad DownloadStatus codes: https://github.com/pyload/pyload/wiki/module.Api.Api
    const STATUS_VARIANT = {
        0: 'success',    // finished
        1: 'danger',     // offline
        2: 'info',       // online
        3: 'info',       // queued
        4: 'warning',    // skipped
        5: 'info',       // waiting
        6: 'warning',    // temp. offline
        7: 'info',       // starting
        8: 'danger',     // failed
        9: 'warning',    // aborted
        10: 'info',      // decrypting
        11: 'secondary', // custom
        12: 'primary',   // downloading
        13: 'info',      // processing
        14: 'secondary'  // unknown
    };
    // Order used when sorting the queue by status: most "active" statuses first
    const STATUS_SORT_RANK = Object.fromEntries([12, 7, 13, 10, 5, 3, 2, 6, 4, 9, 8, 1, 0, 11, 14].map((status, rank) => [status, rank]));

    const collator = new Intl.Collator(undefined, {numeric: true, sensitivity: 'base'});
    const QUEUE_SORTERS = {
        name: (a, b) => collator.compare(a.name, b.name),
        package: (a, b) => collator.compare(a.packageName, b.packageName),
        size: (a, b) => a.size - b.size,
        status: (a, b) => (STATUS_SORT_RANK[a.status] ?? Infinity) - (STATUS_SORT_RANK[b.status] ?? Infinity)
    };

    const byId = id => document.getElementById(id);
    const els = {
        section: byId('pyLoadOverlay-monitor-section'),
        playButton: byId('play-button'),
        pauseButton: byId('pause-button'),
        restartButton: byId('restart-button'),
        cleanButton: byId('clean-button'),
        speedLimit: byId('speed-limit'),
        maxDownloads: byId('max-downloads'),
        serverState: byId('server-state'),
        serverCounts: byId('server-counts'),
        connectionState: byId('connection-state'),
        downloads: byId('current-downloads'),
        downloadsCount: byId('current-downloads-count'),
        downloadsEmpty: byId('current-downloads-empty'),
        downloadTemplate: byId('download-template'),
        currentSpeed: byId('current-speed'),
        speedCanvas: byId('download-speed'),
        queueHead: document.querySelector('#queue-table thead'),
        queueBody: byId('queue-body'),
        queueCount: byId('queue-count'),
        queueEmpty: byId('queue-empty'),
        queueFilter: byId('queue-filter'),
        queueRowTemplate: byId('queue-row-template'),
        toastContainer: byId('toast-container')
    };

    const state = {
        activeDownloads: new Map(), // fid -> pyLoad DownloadInfo
        downloadCards: new Map(),   // fid -> {root, fields}
        queue: new Map(),           // fid -> {row, fields, data, searchText}
        sort: loadSort(),
        filter: '',
        connectionLost: false,
        serverRestarting: false
    };

    // ---------- Helpers ----------

    function api(method, name, params = {}) {
        return callApi(method, `api/pyLoadOverlay/monitor/${name}/`, params);
    }

    function setText(element, value) {
        const text = String(value ?? '');
        if (element.textContent !== text) {
            element.textContent = text;
        }
    }

    function setAttribute(element, name, value) {
        const text = String(value ?? '');
        if (element.getAttribute(name) !== text) {
            element.setAttribute(name, text);
        }
    }

    function setClassName(element, className) {
        if (element.className !== className) {
            element.className = className;
        }
    }

    function formatBytes(bytes) {
        if (!Number.isFinite(bytes) || bytes <= 0) {
            return '0 B';
        }
        const unit = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), BYTE_UNITS.length - 1);
        return `${(bytes / 1024 ** unit).toFixed(unit === 0 ? 0 : 2)} ${BYTE_UNITS[unit]}`;
    }

    function safeHttpUrl(url) {
        try {
            const parsed = new URL(url);
            return ['http:', 'https:'].includes(parsed.protocol) ? parsed.href : null;
        } catch {
            return null;
        }
    }

    function asArray(value) {
        return Array.isArray(value) ? value : [];
    }

    function cloneTemplate(template) {
        const root = template.content.firstElementChild.cloneNode(true);
        const fields = Object.fromEntries([...root.querySelectorAll('[data-field]')].map(element => [element.dataset.field, element]));
        return {root, fields};
    }

    function setStatusBadge(element, status, message) {
        setClassName(element, `badge text-bg-${STATUS_VARIANT[status] ?? 'secondary'}`);
        setText(element, message);
    }

    // Keeps `elements` as the children of `container`, in this order, moving only misplaced nodes
    function syncChildrenOrder(container, elements) {
        elements.forEach((element, index) => {
            const current = container.children[index];
            if (current !== element) {
                container.insertBefore(element, current ?? null);
            }
        });
    }

    function notify(message, variant = 'success') {
        const toast = document.createElement('div');
        toast.className = `toast align-items-center text-bg-${variant} border-0`;
        toast.setAttribute('role', variant === 'danger' ? 'alert' : 'status');
        toast.setAttribute('aria-live', variant === 'danger' ? 'assertive' : 'polite');
        toast.setAttribute('aria-atomic', 'true');

        const wrapper = document.createElement('div');
        wrapper.className = 'd-flex';
        const body = document.createElement('div');
        body.className = 'toast-body';
        body.textContent = message;
        const closeButton = document.createElement('button');
        closeButton.type = 'button';
        closeButton.className = `btn-close ${['warning', 'info', 'light'].includes(variant) ? '' : 'btn-close-white'} me-2 m-auto`;
        closeButton.setAttribute('data-bs-dismiss', 'toast');
        closeButton.setAttribute('aria-label', 'Close');
        wrapper.append(body, closeButton);
        toast.append(wrapper);

        els.toastContainer.append(toast);
        toast.addEventListener('hidden.bs.toast', () => toast.remove());
        bootstrap.Toast.getOrCreateInstance(toast, {delay: variant === 'danger' ? 6000 : 3000}).show();
    }

    function flash(element, className) {
        element.classList.add(className);
        setTimeout(() => element.classList.remove(className), FEEDBACK_DURATION);
    }

    /**
     * Disables the button while the request runs and notifies the result.
     * Resolves with the API response, or null on failure.
     */
    async function runAction(button, request, successMessage, errorMessage) {
        button.disabled = true;
        try {
            const response = await request();
            notify(successMessage ?? response?.message ?? 'Done', 'success');
            return response ?? {};
        } catch (error) {
            notify(`${errorMessage}: ${error.message}`, 'danger');
            return null;
        } finally {
            button.disabled = false;
        }
    }

    // ---------- Download speed chart ----------

    function cssVariable(name) {
        return getComputedStyle(document.documentElement).getPropertyValue(name).trim();
    }

    const timeFormat = new Intl.DateTimeFormat(undefined, {hour: '2-digit', minute: '2-digit', second: '2-digit'});

    const speedChart = new Chart(els.speedCanvas, {
        type: 'line',
        data: {
            datasets: [{
                label: 'Download speed',
                data: [],
                borderWidth: 2,
                pointRadius: 0,
                tension: 0.25,
                fill: 'origin'
            }]
        },
        options: {
            animation: false,
            maintainAspectRatio: false,
            parsing: false,
            interaction: {mode: 'nearest', axis: 'x', intersect: false},
            scales: {
                x: {type: 'linear', display: false},
                y: {
                    beginAtZero: true,
                    suggestedMax: 1,
                    ticks: {callback: value => `${value} MB/s`}
                }
            },
            plugins: {
                legend: {display: false},
                tooltip: {
                    callbacks: {
                        title: ([context]) => context ? timeFormat.format(context.parsed.x) : '',
                        label: context => `${context.parsed.y.toFixed(2)} MB/s`
                    }
                }
            }
        }
    });

    function applyChartTheme() {
        const successRgb = cssVariable('--bs-success-rgb');
        const dataset = speedChart.data.datasets[0];
        dataset.borderColor = `rgb(${successRgb})`;
        dataset.backgroundColor = `rgba(${successRgb}, 0.15)`;
        speedChart.options.color = cssVariable('--bs-secondary-color');
        speedChart.options.scales.y.ticks.color = cssVariable('--bs-secondary-color');
        speedChart.options.scales.y.grid = {color: cssVariable('--bs-border-color-translucent')};
        speedChart.update('none');
    }

    function pushSpeed(bytesPerSecond) {
        const speed = bytesPerSecond / MB_DIVIDER;
        const now = Date.now();
        const {data} = speedChart.data.datasets[0];
        data.push({x: now, y: speed});
        // Keep one point older than the window so that the line starts at the left edge
        while (data.length > 2 && data[1].x <= now - SPEED_HISTORY_DURATION) {
            data.shift();
        }
        speedChart.options.scales.x.min = now - SPEED_HISTORY_DURATION;
        speedChart.options.scales.x.max = now;
        speedChart.update('none');
        setText(els.currentSpeed, `${speed.toFixed(2)} MB/s`);
    }

    // ---------- Server status ----------

    function setQueueRunning(running) {
        els.playButton.disabled = running;
        els.pauseButton.disabled = !running;
    }

    function renderServerStatus(serverStatus) {
        if (!serverStatus) {
            return;
        }
        pushSpeed(Number(serverStatus.speed) || 0);
        const running = Boolean(serverStatus.download);
        setQueueRunning(running);
        setText(els.serverState, running ? 'Running' : 'Paused');
        setClassName(els.serverState, `badge text-bg-${running ? 'success' : 'warning'}`);
        setText(els.serverCounts, `${serverStatus.active ?? 0} active · ${serverStatus.queue ?? 0} queued · ${serverStatus.total ?? 0} total`);
    }

    function setConnectionLost(lost, error) {
        els.connectionState.hidden = !lost;
        els.section.classList.toggle('stale', lost);
        if (lost === state.connectionLost) {
            return;
        }
        state.connectionLost = lost;
        if (lost) {
            notify(`Lost connection to pyLoad${error ? `: ${error.message}` : ''}`, 'danger');
        } else {
            notify('Connection to pyLoad restored', 'success');
        }
    }

    // ---------- Active downloads ----------

    function updateDownloadCard({fields}, download) {
        const percent = Math.max(0, Math.min(100, Math.round(Number(download.percent) || 0)));
        setText(fields.name, download.name);
        setAttribute(fields.name, 'title', download.name);
        setText(fields.package, download.packageName);
        setAttribute(fields.package, 'title', download.packageName);
        setStatusBadge(fields.status, download.status, download.statusmsg);
        setAttribute(fields.progress, 'aria-valuenow', percent);
        if (fields.bar.style.width !== `${percent}%`) {
            fields.bar.style.width = `${percent}%`;
        }
        setText(fields.bar, `${percent}%`);
        setText(fields.speed, `${formatBytes(download.speed)}/s`);
        setText(fields.size, `${formatBytes(download.size - download.bleft)} / ${formatBytes(download.size)}`);
        setText(fields.eta, download.status === 5 && download.format_wait ? `wait ${download.format_wait}` : download.format_eta);
    }

    function renderDownloads(downloads) {
        state.activeDownloads = new Map(downloads.map(download => [download.fid, download]));
        const cards = downloads.map(download => {
            let card = state.downloadCards.get(download.fid);
            if (!card) {
                card = cloneTemplate(els.downloadTemplate);
                card.root.dataset.fid = download.fid;
                state.downloadCards.set(download.fid, card);
            }
            updateDownloadCard(card, download);
            return card.root;
        });
        for (const [fid, card] of state.downloadCards) {
            if (!state.activeDownloads.has(fid)) {
                card.root.remove();
                state.downloadCards.delete(fid);
            }
        }
        syncChildrenOrder(els.downloads, cards);
        setText(els.downloadsCount, downloads.length);
        els.downloadsEmpty.hidden = downloads.length > 0;
        refreshRestartButtons();
    }

    function removeDownloadCard(fid) {
        state.downloadCards.get(fid)?.root.remove();
        state.downloadCards.delete(fid);
        state.activeDownloads.delete(fid);
        setText(els.downloadsCount, state.downloadCards.size);
        els.downloadsEmpty.hidden = state.downloadCards.size > 0;
    }

    // ---------- Queue ----------

    function refreshRestartButtons() {
        for (const entry of state.queue.values()) {
            const downloading = (state.activeDownloads.get(entry.data.fid)?.speed ?? 0) > 0;
            if (entry.fields.restart.disabled !== downloading) {
                entry.fields.restart.disabled = downloading;
            }
        }
    }

    function updateQueueRow(entry) {
        const {data, fields} = entry;
        setText(fields.name, data.name);
        const href = safeHttpUrl(data.url);
        if (href) {
            setAttribute(fields.name, 'href', href);
        } else {
            fields.name.removeAttribute('href');
        }
        setAttribute(fields.name, 'title', data.url);
        setText(fields.package, data.packageName);
        setText(fields.size, formatBytes(data.size));
        setStatusBadge(fields.status, data.status, data.statusmsg);
        entry.searchText = `${data.name} ${data.packageName}`.toLowerCase();
    }

    function renderQueue(packages) {
        const seen = new Set();
        let order = 0;
        for (const pyLoadPackage of packages) {
            for (const link of asArray(pyLoadPackage.links)) {
                seen.add(link.fid);
                let entry = state.queue.get(link.fid);
                if (!entry) {
                    const {root, fields} = cloneTemplate(els.queueRowTemplate);
                    root.dataset.fid = link.fid;
                    entry = {row: root, fields};
                    state.queue.set(link.fid, entry);
                }
                entry.data = {
                    fid: link.fid,
                    name: String(link.name ?? ''),
                    url: String(link.url ?? ''),
                    packageName: String(pyLoadPackage.name ?? ''),
                    size: Number(link.size) || 0,
                    status: link.status,
                    statusmsg: link.statusmsg,
                    order: order++
                };
                updateQueueRow(entry);
            }
        }
        for (const [fid, entry] of state.queue) {
            if (!seen.has(fid)) {
                entry.row.remove();
                state.queue.delete(fid);
            }
        }
        refreshRestartButtons();
        applyQueueSort();
        applyQueueFilter();
    }

    function removeQueueRow(fid) {
        state.queue.get(fid)?.row.remove();
        state.queue.delete(fid);
        applyQueueFilter();
    }

    function applyQueueSort() {
        const {key, direction} = state.sort;
        const sorter = QUEUE_SORTERS[key];
        const factor = direction === 'desc' ? -1 : 1;
        const entries = [...state.queue.values()].sort((a, b) =>
            (sorter ? sorter(a.data, b.data) * factor : 0) || a.data.order - b.data.order);
        syncChildrenOrder(els.queueBody, entries.map(entry => entry.row));
    }

    function applyQueueFilter() {
        let visible = 0;
        for (const entry of state.queue.values()) {
            const show = !state.filter || entry.searchText.includes(state.filter);
            if (entry.row.hidden === show) {
                entry.row.hidden = !show;
            }
            if (show) {
                visible++;
            }
        }
        setText(els.queueCount, state.filter ? `${visible} / ${state.queue.size}` : state.queue.size);
        els.queueEmpty.hidden = visible > 0;
        setText(els.queueEmpty, state.queue.size === 0 ? 'Queue is empty' : 'No file matches the filter');
    }

    function loadSort() {
        try {
            const sort = JSON.parse(localStorage.getItem(SORT_STORAGE_KEY));
            if (sort && sort.key in QUEUE_SORTERS && ['asc', 'desc'].includes(sort.direction)) {
                return sort;
            }
        } catch {
            // Ignore invalid stored value
        }
        return {key: null, direction: null};
    }

    function updateSortHeaders() {
        els.queueHead.querySelectorAll('th[data-sort-key]').forEach(header => {
            const sorted = header.dataset.sortKey === state.sort.key;
            setAttribute(header, 'aria-sort', sorted ? (state.sort.direction === 'asc' ? 'ascending' : 'descending') : 'none');
        });
    }

    // Cycles ascending -> descending -> pyLoad order
    function toggleSort(key) {
        if (state.sort.key !== key) {
            state.sort = {key, direction: 'asc'};
        } else if (state.sort.direction === 'asc') {
            state.sort = {key, direction: 'desc'};
        } else {
            state.sort = {key: null, direction: null};
        }
        localStorage.setItem(SORT_STORAGE_KEY, JSON.stringify(state.sort));
        updateSortHeaders();
        applyQueueSort();
    }

    // ---------- Polling ----------

    async function refresh(withQueue) {
        const results = await Promise.allSettled([
            api('GET', 'getCurrentDownloads'),
            api('GET', 'getServerStatus'),
            withQueue ? api('GET', 'getQueue') : Promise.resolve(null)
        ]);
        const [downloads, serverStatus, queue] = results;
        if (downloads.status === 'fulfilled') {
            renderDownloads(asArray(downloads.value?.data?.currentDownloads));
        }
        if (serverStatus.status === 'fulfilled') {
            renderServerStatus(serverStatus.value?.data?.serverStatus);
        }
        if (withQueue && queue.status === 'fulfilled') {
            renderQueue(asArray(queue.value?.data?.queue));
        }
        const failure = results.find(result => result.status === 'rejected');
        setConnectionLost(Boolean(failure), failure?.reason);
    }

    // Chained timeouts: a new refresh is only scheduled once the previous one has completed
    const poller = {
        timer: null,
        active: false,
        inFlight: false,
        refreshRequested: false,
        lastQueueFetch: 0,

        nextDelay() {
            if (state.connectionLost) {
                return ERROR_FETCH_INTERVAL;
            }
            return state.activeDownloads.size > 0 ? ACTIVE_FETCH_INTERVAL : IDLE_FETCH_INTERVAL;
        },

        // Small tolerance so that a queue refresh is not skipped because of timer jitter
        queueDue() {
            return Date.now() - this.lastQueueFetch >= QUEUE_FETCH_INTERVAL - 250;
        },

        start() {
            if (this.active) {
                return;
            }
            this.active = true;
            if (this.inFlight) {
                this.refreshRequested = true;
            } else {
                this.run(true);
            }
        },

        stop() {
            this.active = false;
            clearTimeout(this.timer);
        },

        refreshNow() {
            if (!this.active) {
                return;
            }
            if (this.inFlight) {
                this.refreshRequested = true;
            } else {
                this.run(true);
            }
        },

        async run(forceQueue = false) {
            clearTimeout(this.timer);
            this.inFlight = true;
            try {
                const withQueue = forceQueue || this.queueDue();
                if (withQueue) {
                    this.lastQueueFetch = Date.now();
                }
                await refresh(withQueue);
            } catch (error) {
                console.error('Monitor refresh failed', error);
            } finally {
                this.inFlight = false;
                if (this.active) {
                    const immediate = this.refreshRequested;
                    this.refreshRequested = false;
                    this.timer = setTimeout(() => this.run(immediate), immediate ? 0 : this.nextDelay());
                }
            }
        }
    };

    // ---------- Actions ----------

    async function loadDownloadConfig() {
        try {
            const response = await api('GET', 'getDownloadConfig');
            const items = asArray(response?.data?.downloadConfig?.items);
            const valueOf = name => items.find(item => item.name === name)?.value ?? '';
            els.speedLimit.value = valueOf('max_speed');
            els.maxDownloads.value = valueOf('max_downloads');
        } catch (error) {
            notify(`Failed to load download configuration: ${error.message}`, 'danger');
        }
    }

    els.playButton.addEventListener('click', async () => {
        if (await runAction(els.playButton, () => api('POST', 'startDownload'), 'Queue started', 'Failed to start queue')) {
            setQueueRunning(true);
            poller.refreshNow();
        }
    });

    els.pauseButton.addEventListener('click', async () => {
        if (await runAction(els.pauseButton, () => api('POST', 'pauseDownload'), 'Queue paused', 'Failed to pause queue')) {
            setQueueRunning(false);
            poller.refreshNow();
        }
    });

    els.restartButton.addEventListener('click', async () => {
        if (!confirm('Restart pyLoad server?')) {
            return;
        }
        if (await runAction(els.restartButton, () => api('POST', 'restartServer'), null, 'Failed to restart server')) {
            state.serverRestarting = true;
            els.restartButton.disabled = true;
            poller.stop();
            setTimeout(() => {
                state.serverRestarting = false;
                els.restartButton.disabled = false;
                if (!document.hidden) {
                    poller.start();
                }
            }, SERVER_BOOT_TIME);
        }
    });

    els.cleanButton.addEventListener('click', async () => {
        if (await runAction(els.cleanButton, () => api('POST', 'cleanQueue'), 'Finished files removed from queue', 'Failed to clean queue')) {
            poller.refreshNow();
        }
    });

    document.querySelectorAll('#pyLoadOverlay-monitor-section form[data-setting]').forEach(form => {
        form.addEventListener('submit', async event => {
            event.preventDefault();
            const button = form.querySelector('button[type="submit"]');
            const response = await runAction(button, () => api('POST', form.dataset.setting, new FormData(form)), form.dataset.successMessage, 'Failed to save setting');
            flash(button, response ? 'btn-success' : 'btn-danger');
        });
    });

    els.downloads.addEventListener('click', async event => {
        const button = event.target.closest('button[data-action="abort"]');
        if (!button) {
            return;
        }
        const fid = Number(button.closest('[data-fid]').dataset.fid);
        const name = state.activeDownloads.get(fid)?.name ?? fid;
        if (await runAction(button, () => api('POST', 'abortDownload', {fileId: fid}), `Download of "${name}" aborted`, 'Failed to abort download')) {
            removeDownloadCard(fid);
            poller.refreshNow();
        }
    });

    els.queueBody.addEventListener('click', async event => {
        const button = event.target.closest('button[data-action]');
        if (!button) {
            return;
        }
        const fid = Number(button.closest('[data-fid]').dataset.fid);
        const name = state.queue.get(fid)?.data.name ?? fid;
        if (button.dataset.action === 'restart') {
            if (await runAction(button, () => api('POST', 'restartDownload', {fileId: fid}), `"${name}" restarted`, 'Failed to restart file')) {
                poller.refreshNow();
            }
        } else if (button.dataset.action === 'delete') {
            if (await runAction(button, () => api('POST', 'deleteFile', {fileId: fid}), `"${name}" deleted`, 'Failed to delete file')) {
                removeQueueRow(fid);
                poller.refreshNow();
            }
        }
    });

    els.queueHead.addEventListener('click', event => {
        const header = event.target.closest('th[data-sort-key]');
        if (header && event.target.closest('.sort-button')) {
            toggleSort(header.dataset.sortKey);
        }
    });

    els.queueFilter.addEventListener('input', () => {
        state.filter = els.queueFilter.value.trim().toLowerCase();
        applyQueueFilter();
    });

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            poller.stop();
        } else if (!state.serverRestarting) {
            poller.start();
        }
    });

    document.addEventListener('themechange', applyChartTheme);

    // ---------- Init ----------

    applyChartTheme();
    updateSortHeaders();
    applyQueueFilter();
    loadDownloadConfig();
    if (!document.hidden) {
        poller.start();
    }
})();
