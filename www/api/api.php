<?php
require_once __DIR__.'/../util.php';

define('DATA', 'data');
define('HTTP_GET', 'GET');
define('HTTP_POST', 'POST');
define('MESSAGE', 'message');

header('Content-Type: application/json');
$response = array(
	MESSAGE => '',
	DATA => []
);

/**
 * Performs an HTTP request without following redirections.
 * Returns ['status' => int (0 if no response), 'body' => string|false, 'errno' => curl error number, 'error' => curl error message].
 */
function httpRequest($method, $url, $headers = [], $data = [], $responseHeadersCallback = null) {
	$curl = curl_init();
	curl_setopt_array($curl, array(
		CURLOPT_URL => $url,
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_ENCODING => '',
		// Well below PHP max_execution_time (30 s by default), so that a pyLoad timeout is reported as such
		CURLOPT_CONNECTTIMEOUT => 5,
		CURLOPT_TIMEOUT => 15,
		CURLOPT_FOLLOWLOCATION => false,
		CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
		CURLOPT_CUSTOMREQUEST => $method,
		CURLOPT_HTTPHEADER => $headers
	));
	if ($method !== HTTP_GET) {
		// A string is sent as is (e.g. a JSON body), an array as form fields
		curl_setopt($curl, CURLOPT_POSTFIELDS, is_string($data) ? $data : http_build_query($data));
	}
	if (null != $responseHeadersCallback) {
		curl_setopt($curl, CURLOPT_HEADERFUNCTION, $responseHeadersCallback);
	}

	$body = curl_exec($curl);
	return array(
		'status' => (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
		'body' => $body,
		'errno' => curl_errno($curl),
		'error' => curl_error($curl)
	);
}

function saveSessionAndReturnResponse($response) {
	if (intdiv(http_response_code(), 100) == 2) {
		customSession_save();
	}
	echo json_encode($response);
	exit();
}

function rejectRequest($code, $message) {
	http_response_code($code);
	echo json_encode(array(MESSAGE => $message, DATA => []));
	exit();
}

function isSameOriginRequest() {
	if (!empty($_SERVER['HTTP_ORIGIN'])) {
		$originHost = parse_url($_SERVER['HTTP_ORIGIN'], PHP_URL_HOST);
		$originPort = parse_url($_SERVER['HTTP_ORIGIN'], PHP_URL_PORT);
		$origin = $originHost.($originPort ? ':'.$originPort : '');
		return isset($_SERVER['HTTP_HOST']) && is_string($originHost) && strcasecmp($origin, $_SERVER['HTTP_HOST']) === 0;
	}
	if (!empty($_SERVER['HTTP_SEC_FETCH_SITE'])) {
		return in_array($_SERVER['HTTP_SEC_FETCH_SITE'], ['same-origin', 'none'], true);
	}
	return true;
}

/**
 * Guards state-changing APIs against CSRF: POST method only, issued from this site.
 */
function requireSafePost() {
	if ($_SERVER['REQUEST_METHOD'] !== HTTP_POST) {
		header('Allow: '.HTTP_POST);
		rejectRequest(HTTP_METHOD_NOT_ALLOWED, 'Method not allowed');
	}
	if (!isSameOriginRequest()) {
		rejectRequest(HTTP_FORBIDDEN, 'Cross-origin request rejected');
	}
}