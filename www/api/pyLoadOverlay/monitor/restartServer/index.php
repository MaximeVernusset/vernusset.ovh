<?php
require_once __DIR__.'/../monitor.php';

handlePyLoadEndpoint(HTTP_POST, function() {
	return ['Server restarted', restartServer()];
});
