<?php
require_once __DIR__.'/../monitor.php';

handlePyLoadEndpoint(HTTP_GET, function() {
	return ['Queue data', ['queue' => getQueueData()]];
});
