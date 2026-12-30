<?php
require_once __DIR__.'/../monitor.php';

handlePyLoadEndpoint(HTTP_POST, function() {
	$speedLimit = requirePostedNumber(SPEED_LIMIT, true);
	limitSpeed(intval($speedLimit));
	return ['Speed limit set', [SPEED_LIMIT => $speedLimit]];
});
