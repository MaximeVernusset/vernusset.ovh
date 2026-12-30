<?php
require_once __DIR__.'/../monitor.php';

handlePyLoadEndpoint(HTTP_POST, function() {
	$fileId = requirePostedFileId();
	restartFile($fileId);
	return ['File download restarted', [FILE_ID => $fileId]];
});
