<?php
require_once __DIR__.'/../monitor.php';

requireSafePost();

define('FILE_ID', 'fileId');

if (isConnected() && hasAuthorities([PYLOAD])) {
	if (isset($_POST[FILE_ID]) && is_string($_POST[FILE_ID]) && ctype_digit($_POST[FILE_ID])) {
		abortDownload((int) $_POST[FILE_ID]);
		http_response_code(HTTP_OK);
		$response[MESSAGE] = 'File download aborted';
		$response[DATA][FILE_ID] = (int) $_POST[FILE_ID];
	} else {
		http_response_code(HTTP_BAD_REQUEST);
		$response[MESSAGE] = 'Bad request';
	}
}

saveSessionAndReturnResponse($response);