<?php
require_once __DIR__.'/../api.php';

// pyload-ng API (/api/<function>): each function only accepts its own HTTP method (GET or POST)
define('API_ADD_FILES_TO_PACKAGE', '/api/add_files');
define('API_ADD_PACKAGE_WITH_NAME', '/api/add_package');
define('API_ADD_PACKAGE_WITHOUT_NAME', '/api/generate_and_add_packages');
define('API_CLEAN_QUEUE', '/api/delete_finished');
define('API_DELETE_FILES', '/api/delete_files');
define('API_GET_CURRENT_DOWNLOADS', '/api/status_downloads');
define('API_GET_QUEUE', '/api/get_queue');
define('API_GET_QUEUE_DATA', '/api/get_queue_data');
define('API_GET_SERVER_CONFIG', '/api/get_config');
define('API_GET_SERVER_STATUS', '/api/status_server');
define('API_PAUSE_DOWNLOAD', '/api/pause_server');
define('API_RESTART_FILE', '/api/restart_file');
define('API_RESTART_SERVER', '/api/restart');
define('API_SET_CONFIG_VALUE', '/api/set_config_value');
define('API_START_DOWNLOAD', '/api/unpause_server');
define('API_STOP_DOWNLOADS', '/api/stop_downloads');
define('API_KEY', 'apiKey');
define('API_KEY_HEADER', 'X-API-Key');
define('CURL_TIMEOUT_ERRNO', 28);
define('DESTINATION_QUEUE', 1);
define('FILE_ID', 'fileId');
define('LEGACY_PYLOAD_SESSION_KEYS', ['pyloadCookie', 'pyload_session']);
define('MAX_PARALLEL_DOWNLOADS', 'maxParallelDownloads');
define('NAME', 'name');
define('PACKAGE_ID', 'pid');
define('PACKAGES_IDS', 'packageIds');
define('SPEED_LIMIT', 'speedLimit');
define('SPLIT_REGEX', '/(\r\n)|\r|\n/');

class BadRequestException extends Exception {
}

/**
 * pyLoad could not be reached or did not answer properly. The code is the HTTP status to return to the client.
 */
class PyLoadException extends Exception {
	public function __construct($message, $httpCode = HTTP_BAD_GATEWAY) {
		parent::__construct($message, $httpCode);
	}
}

function getPyLoadConfig($name) {
	return getConfig($name, PYLOAD_CONFIG_FILE);
}

function buildHeader($name, $value) {
	return $name.': '.$value;
}

/**
 * Calls pyLoad, authenticated with the configured API key (pyload-ng no longer supports logging in through its API).
 * POST parameters are sent as a JSON body, so that pyLoad passes them as is to the API function.
 * Returns the decoded JSON response, throws a PyLoadException when pyLoad fails.
 */
function pyLoadCall($method, $apiPath, $params = []) {
	$apiKey = getPyLoadConfig(API_KEY);
	if (!is_string($apiKey) || $apiKey === '') {
		throw new PyLoadException('pyLoad API key is not configured', HTTP_INTERNAL_ERROR);
	}
	$headers = [buildHeader(API_KEY_HEADER, $apiKey), buildHeader('Accept', 'application/json')];
	$body = '';
	if ($method !== HTTP_GET) {
		$headers[] = buildHeader('Content-Type', 'application/json');
		$body = json_encode((object) $params, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
	}

	$result = httpRequest($method, getPyLoadConfig(URL).$apiPath, $headers, $body);
	if ($result['body'] === false) {
		if ($result['errno'] === CURL_TIMEOUT_ERRNO) {
			throw new PyLoadException('pyLoad did not respond in time', HTTP_GATEWAY_TIMEOUT);
		}
		throw new PyLoadException('pyLoad is unreachable');
	}
	return decodePyLoadResponse($result);
}

function decodePyLoadResponse($result) {
	$status = $result['status'];
	if ($status === HTTP_UNAUTHORIZED) {
		// Invalid, expired or revoked API key, or a key whose user lacks the required permission
		throw new PyLoadException('pyLoad rejected the API key (invalid, expired or missing permission)');
	}
	if ($status === HTTP_TOO_MANY_REQUESTS) {
		throw new PyLoadException('pyLoad rate limit reached', HTTP_SERVICE_UNAVAILABLE);
	}
	if (intdiv($status, 100) !== 2) {
		throw new PyLoadException('pyLoad returned HTTP '.$status);
	}
	if (trim($result['body']) === '') {
		return null;
	}
	$decoded = json_decode($result['body'], true);
	if (json_last_error() !== JSON_ERROR_NONE) {
		throw new PyLoadException('Invalid response from pyLoad');
	}
	return $decoded;
}

/**
 * Runs a pyLoad overlay API endpoint and sends its JSON response.
 * $action returns [message, data]; it may throw a BadRequestException (400) or a PyLoadException.
 */
function handlePyLoadEndpoint($httpMethod, callable $action) {
	if ($httpMethod === HTTP_POST) {
		requireSafePost();
	} elseif ($_SERVER['REQUEST_METHOD'] !== $httpMethod) {
		header('Allow: '.$httpMethod);
		rejectRequest(HTTP_METHOD_NOT_ALLOWED, 'Method not allowed');
	}
	if (!isConnected()) {
		rejectRequest(HTTP_UNAUTHORIZED, 'Authentication required');
	}
	if (!hasAuthorities([PYLOAD])) {
		rejectRequest(HTTP_FORBIDDEN, 'Forbidden');
	}

	$response = array(MESSAGE => '', DATA => []);
	try {
		list($response[MESSAGE], $response[DATA]) = $action();
		http_response_code(HTTP_OK);
	} catch (BadRequestException $e) {
		http_response_code(HTTP_BAD_REQUEST);
		$response[MESSAGE] = $e->getMessage();
	} catch (PyLoadException $e) {
		http_response_code($e->getCode());
		$response[MESSAGE] = $e->getMessage();
	}
	// pyLoad session cookies stored by previous versions are useless now
	foreach (LEGACY_PYLOAD_SESSION_KEYS as $legacyKey) {
		unset($GLOBALS[CUSTOM_SESSION][$legacyKey]);
	}
	// Saved even on failure, to keep the last activity time
	customSession_save();
	echo json_encode($response);
	exit();
}

function requirePostedFileId() {
	if (!isset($_POST[FILE_ID]) || !is_string($_POST[FILE_ID]) || !ctype_digit($_POST[FILE_ID])) {
		throw new BadRequestException('Bad request');
	}
	return (int) $_POST[FILE_ID];
}

function requirePostedNumber($name, $allowEmpty = false) {
	$value = isset($_POST[$name]) ? $_POST[$name] : null;
	if (!is_string($value) || !(is_numeric($value) || ($allowEmpty && $value === ''))) {
		throw new BadRequestException('Bad request');
	}
	return $value;
}

function postDownloadLinks($links, $packageName = null) {
	if ($packageName == null) {
		return pyLoadCall(HTTP_POST, API_ADD_PACKAGE_WITHOUT_NAME, array(
			LINKS => $links,
			'dest' => DESTINATION_QUEUE
		));
	}

	$downloadQueue = pyLoadCall(HTTP_GET, API_GET_QUEUE);
	if (!is_array($downloadQueue)) {
		throw new PyLoadException('Invalid response from pyLoad');
	}
	$existingPackageWithSameName = array_filter($downloadQueue, function($package) use ($packageName) {
		return isset($package[NAME]) && $package[NAME] == $packageName;
	});

	if (count($existingPackageWithSameName) > 0) {
		$packageId = array_values($existingPackageWithSameName)[0][PACKAGE_ID];
		pyLoadCall(HTTP_POST, API_ADD_FILES_TO_PACKAGE, array(
			'package_id' => $packageId,
			LINKS => $links
		));
		return [$packageId];
	}
	return pyLoadCall(HTTP_POST, API_ADD_PACKAGE_WITH_NAME, array(
		NAME => $packageName,
		LINKS => $links,
		'dest' => DESTINATION_QUEUE
	));
}

function setPyLoadConfigValue($category, $option, $value) {
	return pyLoadCall(HTTP_POST, API_SET_CONFIG_VALUE, array(
		'category' => $category,
		'option' => $option,
		'value' => $value
	));
}

function getServerStatus() {
	return pyLoadCall(HTTP_GET, API_GET_SERVER_STATUS);
}

function getQueueData() {
	return pyLoadCall(HTTP_GET, API_GET_QUEUE_DATA);
}

function getPyloadServerConfig() {
	return pyLoadCall(HTTP_GET, API_GET_SERVER_CONFIG);
}

function getCurrentDownloads() {
	return pyLoadCall(HTTP_GET, API_GET_CURRENT_DOWNLOADS);
}

function startDownload() {
	return pyLoadCall(HTTP_POST, API_START_DOWNLOAD);
}

function pauseDownload() {
	return pyLoadCall(HTTP_POST, API_PAUSE_DOWNLOAD);
}

function restartServer() {
	return pyLoadCall(HTTP_POST, API_RESTART_SERVER);
}

function cleanQueue() {
	return pyLoadCall(HTTP_POST, API_CLEAN_QUEUE);
}

function abortDownload($fileId) {
	return pyLoadCall(HTTP_POST, API_STOP_DOWNLOADS, array('file_ids' => [$fileId]));
}

function deleteFile($fileId) {
	return pyLoadCall(HTTP_POST, API_DELETE_FILES, array('file_ids' => [$fileId]));
}

function restartFile($fileId) {
	return pyLoadCall(HTTP_POST, API_RESTART_FILE, array('file_id' => $fileId));
}

function getDownloadConfig() {
	$serverConfig = getPyloadServerConfig();
	if (!isset($serverConfig['download'])) {
		throw new PyLoadException('Invalid response from pyLoad');
	}
	return $serverConfig['download'];
}

function limitSpeed($speedLimit) {
	setPyLoadConfigValue('download', 'max_speed', $speedLimit);
	return setPyLoadConfigValue('download', 'limit_speed', $speedLimit > 0);
}

function setMaxParallelDownloads($maxParallelDownloads) {
	return setPyLoadConfigValue('download', 'max_downloads', $maxParallelDownloads);
}
