<?php
require_once __DIR__.'/../monitor.php';

handlePyLoadEndpoint(HTTP_POST, function() {
	return ['Queue cleaned', [PACKAGES_IDS => cleanQueue()]];
});
