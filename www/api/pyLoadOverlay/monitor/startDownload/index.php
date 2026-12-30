<?php
require_once __DIR__.'/../monitor.php';

handlePyLoadEndpoint(HTTP_POST, function() {
	return [startDownload() ? 'Downloading' : 'Not downloading', []];
});
