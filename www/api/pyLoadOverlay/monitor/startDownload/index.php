<?php
require_once __DIR__.'/../monitor.php';

requireSafePost();

if (isConnected() && hasAuthorities([PYLOAD])) {
	http_response_code(HTTP_OK);
	if (startDownload()) {
		$response[MESSAGE] = 'Downloading';
	} else {
		$response[MESSAGE] = 'Not downloading';
	}
}

saveSessionAndReturnResponse($response);