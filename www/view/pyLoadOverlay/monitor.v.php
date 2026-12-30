<div id="pyLoadOverlay-monitor-section">
    <div class="row g-3">
        <div class="col-xl-7 d-flex flex-column gap-3">
            <section class="card" aria-labelledby="controls-title">
                <div class="card-header d-flex flex-wrap align-items-center gap-2" aria-live="polite">
                    <h2 id="controls-title" class="h6 mb-0 me-1">Server</h2>
                    <span id="server-state" class="badge text-bg-secondary">Connecting…</span>
                    <span id="server-counts" class="small text-body-secondary"></span>
                    <span id="connection-state" class="badge text-bg-danger" hidden><i class="fa-solid fa-plug-circle-xmark" aria-hidden="true"></i>&nbsp;Disconnected</span>
                </div>
                <div class="card-body">
                    <div class="btn-toolbar gap-2" role="toolbar" aria-label="Controls">
                        <div class="btn-group btn-group-sm" role="group" aria-label="Play/pause queue">
                            <button type="button" id="play-button" class="btn btn-outline-success"><i class="fa-solid fa-play" aria-hidden="true"></i>&nbsp;Start queue</button>
                            <button type="button" id="pause-button" class="btn btn-outline-warning"><i class="fa-solid fa-pause" aria-hidden="true"></i>&nbsp;Pause queue</button>
                        </div>
                        <button type="button" id="restart-button" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i>&nbsp;Restart server</button>
                        <button type="button" id="clean-button" class="btn btn-sm btn-outline-info"><i class="fa-solid fa-eraser" aria-hidden="true"></i>&nbsp;Clean queue</button>
                        <form class="input-group input-group-sm w-auto" data-setting="limitDownloadSpeed" data-success-message="Speed limit saved">
                            <label class="input-group-text" for="speed-limit">Speed limit (kB/s)</label>
                            <input type="number" id="speed-limit" name="speedLimit" class="form-control" min="0" step="1">
                            <button type="submit" class="btn btn-secondary" aria-label="Apply speed limit" title="Apply speed limit"><i class="fa-solid fa-check" aria-hidden="true"></i></button>
                        </form>
                        <form class="input-group input-group-sm w-auto" data-setting="setMaxParallelDownloads" data-success-message="Max parallel downloads saved">
                            <label class="input-group-text" for="max-downloads">Max downloads</label>
                            <input type="number" id="max-downloads" name="maxParallelDownloads" class="form-control" min="1" step="1">
                            <button type="submit" class="btn btn-secondary" aria-label="Apply maximum parallel downloads" title="Apply maximum parallel downloads"><i class="fa-solid fa-check" aria-hidden="true"></i></button>
                        </form>
                    </div>
                </div>
            </section>
            <section class="card flex-grow-1" aria-labelledby="downloads-title">
                <div class="card-header">
                    <h2 id="downloads-title" class="h6 mb-0">Active downloads <span id="current-downloads-count" class="badge rounded-pill text-bg-secondary">0</span></h2>
                </div>
                <div class="card-body">
                    <div id="current-downloads"></div>
                    <p id="current-downloads-empty" class="text-body-secondary small fst-italic mb-0">No active download</p>
                </div>
            </section>
        </div>
        <div class="col-xl-5">
            <section class="card h-100" aria-labelledby="speed-title">
                <div class="card-header">
                    <h2 id="speed-title" class="h6 mb-0">Download speed <span id="current-speed" class="badge text-bg-success">0.00 MB/s</span></h2>
                </div>
                <div class="card-body d-flex">
                    <div class="speed-chart flex-grow-1">
                        <canvas id="download-speed" aria-label="Download speed over the last minute" role="img"></canvas>
                    </div>
                </div>
                <div class="card-footer text-center small">
                    <a href="<?=htmlspecialchars((string)getConfig(URL, PYLOAD_CONFIG_FILE))?>"><i class="fa-solid fa-sliders" aria-hidden="true"></i>&nbsp;pyLoad interface</a>
                </div>
            </section>
        </div>
    </div>

    <section id="queue" class="card mt-3" aria-labelledby="queue-title">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <h2 id="queue-title" class="h6 mb-0">Queue <span id="queue-count" class="badge rounded-pill text-bg-secondary">0</span></h2>
            <input type="search" id="queue-filter" class="form-control form-control-sm ms-auto" placeholder="Filter by file or package name" aria-label="Filter queue">
        </div>
        <div class="table-responsive">
            <table id="queue-table" class="table table-sm table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col" class="text-nowrap"><span class="visually-hidden">Actions</span></th>
                        <th scope="col" data-sort-key="name" aria-sort="none"><button type="button" class="sort-button">Name</button></th>
                        <th scope="col" data-sort-key="package" aria-sort="none"><button type="button" class="sort-button">Package</button></th>
                        <th scope="col" data-sort-key="size" aria-sort="none" class="text-end"><button type="button" class="sort-button">Size</button></th>
                        <th scope="col" data-sort-key="status" aria-sort="none"><button type="button" class="sort-button">Status</button></th>
                    </tr>
                </thead>
                <tbody id="queue-body"></tbody>
            </table>
        </div>
        <p id="queue-empty" class="text-body-secondary small fst-italic m-3" hidden></p>
    </section>

    <div id="toast-container" class="toast-container position-fixed bottom-0 end-0 p-3"></div>

    <template id="download-template">
        <div class="download-card card border-0 bg-body-tertiary mb-2">
            <div class="card-body p-2">
                <div class="d-flex align-items-center gap-2 mb-1">
                    <button type="button" class="btn btn-sm btn-link link-danger p-0" data-action="abort" title="Abort download" aria-label="Abort download"><i class="fa-solid fa-xmark fa-fw" aria-hidden="true"></i></button>
                    <span class="file-name text-truncate flex-grow-1" data-field="name"></span>
                    <span class="badge" data-field="status"></span>
                </div>
                <div class="progress" role="progressbar" aria-label="Download progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" data-field="progress">
                    <div class="progress-bar progress-bar-striped progress-bar-animated" data-field="bar"></div>
                </div>
                <div class="d-flex flex-wrap justify-content-between gap-2 small text-body-secondary mt-1">
                    <span class="text-truncate" data-field="package"></span>
                    <span class="text-nowrap"><span data-field="speed"></span> · <span data-field="size"></span> · <span data-field="eta"></span></span>
                </div>
            </div>
        </div>
    </template>

    <template id="queue-row-template">
        <tr>
            <td class="text-nowrap">
                <button type="button" class="btn btn-sm btn-link link-success p-0 me-2" data-action="restart" data-field="restart" title="Restart file" aria-label="Restart file"><i class="fa-solid fa-rotate-right fa-fw" aria-hidden="true"></i></button>
                <button type="button" class="btn btn-sm btn-link link-danger p-0" data-action="delete" title="Delete file" aria-label="Delete file"><i class="fa-solid fa-trash-can fa-fw" aria-hidden="true"></i></button>
            </td>
            <td class="text-break"><a data-field="name" target="_blank" rel="noopener noreferrer"></a></td>
            <td class="text-break small" data-field="package"></td>
            <td class="text-nowrap text-end" data-field="size"></td>
            <td class="text-nowrap"><span class="badge" data-field="status"></span></td>
        </tr>
    </template>

    <script src="public/vendor/chartjs/4.6.4/chart.umd.min.js" defer></script>
    <script src="public/js/pyLoadOverlay/monitor.js" defer></script>
</div>
