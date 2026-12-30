<?php
require_once __DIR__.'/../monitor.php';

handlePyLoadEndpoint(HTTP_POST, function() {
	return [pauseDownload() ? 'Download paused' : 'Still downloading', []];
});
