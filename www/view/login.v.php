<div id="login-section" class="container">
    <div class="row justify-content-center">
        <div class="col-lg-5">
            <div class="card shadow-lg border-0 rounded-lg mt-5">
                <div class="card-header"><h3 class="text-center fw-light my-4">Login</h3></div>
                <div class="card-body">
                    <form id="login-form" method="post">
                        <div class="mb-3">
							<input type="text" id="<?=USER?>" class="form-control form-control-lg" name="<?=USER?>" placeholder="Username" autocomplete="username" autofocus>
						</div>
                        <div class="mb-3">
							<input type="password" id="<?=PASSWORD?>" class="form-control form-control-lg" name="<?=PASSWORD?>" placeholder="Password" autocomplete="current-password">
						</div>
                        <div class="mb-3">
                            <div class="form-check">
								<input type="checkbox" class="form-check-input" id="<?=STAY_CONNECTED?>" name="<?=STAY_CONNECTED?>" checked>
								<label class="form-check-label" for="<?=STAY_CONNECTED?>">Stay connected <small>(for <?=formatSessionTimeout()?>)</small></label>
							</div>
                        </div>
                        <div class="d-flex align-items-center justify-content-between mt-4 mb-0">
							<input type="submit" id="submitButton" class="btn btn-primary w-100" value="Log in" onclick="login(event)">
						</div>
                    </form>
                </div>
                <div class="card-footer text-center">
                    <div class="small">Contact administrator to get an account</div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    async function login(event) {
        event.preventDefault();
        const formData = new FormData();
		formData.append('<?=USER?>', document.getElementById('<?=USER?>').value);
		formData.append('<?=PASSWORD?>', await sha256(document.getElementById('<?=PASSWORD?>').value));
        formData.append('<?=STAY_CONNECTED?>', document.getElementById('<?=STAY_CONNECTED?>').checked);
        fetch('api/login/', {
			method: 'POST',
			body: formData
		}).then(response => {
            if (response.ok) {
                location.reload();
            } else {
                document.getElementById('<?=PASSWORD?>').classList.add('is-invalid');
            }
        });
    }

    async function sha256(message) {
        const msgBuffer = new TextEncoder('utf-8').encode(message);
        const hashBuffer = await crypto.subtle.digest('SHA-256', msgBuffer);
        const hashArray = Array.from(new Uint8Array(hashBuffer));
        const hashHex = hashArray.map(b => ('00' + b.toString(16)).slice(-2)).join('');
        return hashHex;
    }
</script>