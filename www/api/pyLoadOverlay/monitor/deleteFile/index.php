<?php
require_once __DIR__.'/../monitor.php';

handlePyLoadEndpoint(HTTP_POST, function() {
	$fileId = requirePostedFileId();
	deleteFile($fileId);
	return ['File deleted', [FILE_ID => $fileId]];
});
