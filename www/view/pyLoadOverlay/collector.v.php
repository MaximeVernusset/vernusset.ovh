<div id="pyLoadOverlay-collector-section">
    <div class="row">
        <form id="collector-form" class="w-100">
            <div class="mb-3">
                <input id="<?=PACKAGE_NAME?>" class="form-control" name="<?=PACKAGE_NAME?>" placeholder="Package name" value="<?=htmlspecialchars($packageName, ENT_QUOTES)?>">
            </div>
            <div class="mb-3">
                <textarea id="<?=LINKS?>" class="form-control" name="<?=LINKS?>" placeholder="Links" rows="<?=count($links) + 1?>" autofocus><?=htmlspecialchars(join(PHP_EOL, $links), ENT_QUOTES)?></textarea>
                <div class="form-text">List of download links (<code>http(s)://...</code>)</div>
            </div>
            <input type="submit" id="submitButton" class="btn btn-primary" value="Submit">
        </form>
    </div>
    <div class="row">
        <p id="toast" class="text-body-secondary"></p>
    </div>

    <script>
        document.getElementById('collector-form').addEventListener('submit', event => {
            event.preventDefault();
            const submitButton = document.getElementById('submitButton');
            callApi('POST', 'api/pyLoadOverlay/collect/', new FormData(event.target))
                .then(() => {
                    submitButton.classList.add('btn-success');
                    setTimeout(() => {
                        document.location = 'index.php?action=pyload/monitor';
                    }, 400);
                })
                .catch(error => {
                    const toastSection = document.getElementById('toast');
                    toastSection.textContent = error.message;
                    submitButton.classList.add('btn-danger');
                    setTimeout(() => {
                        submitButton.classList.remove('btn-danger');
                        toastSection.textContent = '';
                    }, 2500);
                });
        });
    </script>
</div>
