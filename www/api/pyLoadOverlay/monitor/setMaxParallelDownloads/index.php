<?php
require_once __DIR__.'/../monitor.php';

handlePyLoadEndpoint(HTTP_POST, function() {
	$maxParallelDownloads = requirePostedNumber(MAX_PARALLEL_DOWNLOADS);
	setMaxParallelDownloads(intval($maxParallelDownloads));
	return ['Max parallel downloads set', [MAX_PARALLEL_DOWNLOADS => $maxParallelDownloads]];
});
