<?php
require_once __DIR__.'/../monitor.php';

handlePyLoadEndpoint(HTTP_POST, function() {
	$fileId = requirePostedFileId();
	abortDownload($fileId);
	return ['File download aborted', [FILE_ID => $fileId]];
});
