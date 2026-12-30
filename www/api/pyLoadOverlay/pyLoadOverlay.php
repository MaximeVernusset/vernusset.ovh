<?php
require_once __DIR__.'/../api.php';

// pyload APIs: https://github.com/pyload/pyload/wiki/module.Api.Api
define('API_ABORT_DOWNLOAD', '/json/abort_link?id=%d');
define('API_ADD_FILES_TO_PACKAGE', '/api/add_files/%s');
define('API_ADD_PACKAGE_WITH_NAME', '/api/add_package');
define('API_ADD_PACKAGE_WITHOUT_NAME', '/api/generateAndAddPackages');
define('API_CLEAN_QUEUE', '/api/delete_finished');
define('API_DELETE_FILE', '/api/delete_files/[%d]');
define('API_GET_CURRENT_DOWNLOADS', '/api/statusDownloads');
define('API_GET_QUEUE', '/api/getQueue');
define('API_GET_QUEUE_DATA', '/api/getQueueData');
define('API_GET_SERVER_CONFIG', '/api/getConfig');
define('API_GET_SERVER_STATUS', '/api/statusServer');
define('API_LOGIN', '/api/login');
define('API_MOVE_PACKAGE', '/json/move_package?id=%d&dest=%d');
define('API_PAUSE_DOWNLOAD', '/api/pauseServer');
define('API_POST_CONFIG', '/json/save_config?category=core');
define('API_RESTART_FILE', '/api/restart_file/%d');
define('API_RESTART_SERVER', '/api/restart');
define('API_START_DOWNLOAD', '/api/unpauseServer');
define('API_KEY', 'apiKey');
define('API_KEY_HEADER', 'X-API-Key');
define('AUTHENTICATED', 'authenticated');
define('CURL_TIMEOUT_ERRNO', 28);
define('FILE_ID', 'fileId');
define('HEADER_SET_COOKIE', 'Set-Cookie:');
define('LEGACY_PYLOAD_SESSION', 'pyload_session');
define('MAX_PARALLEL_DOWNLOADS', 'maxParallelDownloads');
define('NAME', 'name');
define('PACKAGE_ID', 'pid');
define('PACKAGES_IDS', 'packageIds');
define('PARAM_LIMIT_SPEED', 'download|limit_speed');
define('PARAM_MAX_DOWNLOADS', 'download|max_downloads');
define('PARAM_SPEED_LIMIT', 'download|max_speed');
define('PYLOAD_COOKIE', 'pyloadCookie');
define('PYLOAD_SESSION_COOKIE_PREFIX', 'pyload_session');
define('SPEED_LIMIT', 'speedLimit');
define('SPLIT_REGEX', '/(\r\n)|\r|\n/');
define('USERNAME', 'username');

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
 * Keeps the pyLoad session cookie ("name=value") whenever pyLoad sets or renews it.
 */
function extractPyLoadSessionCookie($header) {
	if (stripos($header, HEADER_SET_COOKIE) !== 0) {
		return;
	}
	$cookie = trim(explode(';', substr($header, strlen(HEADER_SET_COOKIE)), 2)[0]);
	$cookieParts = explode('=', $cookie, 2);
	if (count($cookieParts) === 2 && strpos($cookieParts[0], PYLOAD_SESSION_COOKIE_PREFIX) === 0) {
		if ($cookieParts[1] === '') {
			unset($GLOBALS[CUSTOM_SESSION][PYLOAD_COOKIE]);
		} else {
			$GLOBALS[CUSTOM_SESSION][PYLOAD_COOKIE] = $cookie;
		}
	}
}

function pyLoadRequest($method, $apiPath, $data, $headers) {
	$result = httpRequest($method, getPyLoadConfig(URL).$apiPath, $headers, $data, function($curl, $header) {
		extractPyLoadSessionCookie($header);
		return strlen($header);
	});
	if ($result['body'] === false) {
		if ($result['errno'] === CURL_TIMEOUT_ERRNO) {
			throw new PyLoadException('pyLoad did not respond in time', HTTP_GATEWAY_TIMEOUT);
		}
		throw new PyLoadException('pyLoad is unreachable');
	}
	if ($result['status'] === HTTP_TOO_MANY_REQUESTS) {
		throw new PyLoadException('pyLoad rate limit reached', HTTP_SERVICE_UNAVAILABLE);
	}
	return $result;
}

function isPyLoadAuthenticationFailure($result) {
	// pyLoad answers 401/403 on its API and redirects to its login page on its web routes
	return in_array($result['status'], [HTTP_UNAUTHORIZED, HTTP_FORBIDDEN], true) || intdiv($result['status'], 100) === 3;
}

function decodePyLoadResponse($result) {
	if (intdiv($result['status'], 100) !== 2) {
		throw new PyLoadException('pyLoad returned HTTP '.$result['status']);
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

function loginPyLoad() {
	unset($GLOBALS[CUSTOM_SESSION][PYLOAD_COOKIE], $GLOBALS[CUSTOM_SESSION][LEGACY_PYLOAD_SESSION]);
	$result = pyLoadRequest(HTTP_POST, API_LOGIN, array(
		USERNAME => getPyLoadConfig(USERNAME),
		PASSWORD => getPyLoadConfig(PASSWORD)
	), []);
	$response = $result['status'] === HTTP_OK ? json_decode($result['body'], true) : null;
	if (!is_array($response) || empty($response[AUTHENTICATED]) || empty($GLOBALS[CUSTOM_SESSION][PYLOAD_COOKIE])) {
		unset($GLOBALS[CUSTOM_SESSION][PYLOAD_COOKIE]);
		throw new PyLoadException('pyLoad authentication failed');
	}
}

/**
 * Calls pyLoad, authenticated with the configured API key, or else with a pyLoad session (logged in again once if it expired).
 * Returns the decoded JSON response, throws a PyLoadException when pyLoad fails.
 */
function pyLoadCall($method, $apiPath, $data = []) {
	$apiKey = getPyLoadConfig(API_KEY);
	if (!empty($apiKey)) {
		$result = pyLoadRequest($method, $apiPath, $data, [buildHeader(API_KEY_HEADER, $apiKey)]);
	} else {
		if (empty($GLOBALS[CUSTOM_SESSION][PYLOAD_COOKIE])) {
			loginPyLoad();
		}
		$result = pyLoadRequest($method, $apiPath, $data, [buildHeader('Cookie', $GLOBALS[CUSTOM_SESSION][PYLOAD_COOKIE])]);
		if (isPyLoadAuthenticationFailure($result)) {
			loginPyLoad();
			$result = pyLoadRequest($method, $apiPath, $data, [buildHeader('Cookie', $GLOBALS[CUSTOM_SESSION][PYLOAD_COOKIE])]);
		}
	}
	if (isPyLoadAuthenticationFailure($result)) {
		throw new PyLoadException('pyLoad authentication failed');
	}
	return decodePyLoadResponse($result);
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
	// Saved even on failure, to keep the last activity time and a renewed pyLoad session cookie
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
	$apiToCall = API_ADD_PACKAGE_WITHOUT_NAME;
	$needToMovePackageToQueue = true;
	$formData = [];

	if ($packageName != null) {
		$downloadQueue = pyLoadCall(HTTP_POST, API_GET_QUEUE);
		if (!is_array($downloadQueue)) {
			throw new PyLoadException('Invalid response from pyLoad');
		}
		$existingPackageWithSameName = array_filter($downloadQueue, function($package) use ($packageName) {
			return isset($package[NAME]) && $package[NAME] == $packageName;
		});

		if (count($existingPackageWithSameName) > 0) {
			$apiToCall = sprintf(API_ADD_FILES_TO_PACKAGE, array_values($existingPackageWithSameName)[0][PACKAGE_ID]);
		} else {
			$apiToCall = API_ADD_PACKAGE_WITH_NAME;
			$formData[NAME] = '"'.$packageName.'"';
		}
		$needToMovePackageToQueue = false;
	}

	$formData[LINKS] = json_encode($links, JSON_UNESCAPED_SLASHES);
	$packageIds = pyLoadCall(HTTP_POST, $apiToCall, $formData);
	if ($needToMovePackageToQueue && is_array($packageIds) && isset($packageIds[0])) {
		movePackageToQueue($packageIds[0]);
	}
	return $packageIds;
}

function postPyLoadConfig($params = []) {
	return pyLoadCall(HTTP_POST, API_POST_CONFIG, $params);
}

function simpleCommand($apiToCall) {
	return pyLoadCall(HTTP_GET, $apiToCall);
}

function movePackageToQueue($packageId) {
	return simpleCommand(sprintf(API_MOVE_PACKAGE, $packageId, 1));
}

function getServerStatus() {
	return simpleCommand(API_GET_SERVER_STATUS);
}

function getQueueData() {
	return simpleCommand(API_GET_QUEUE_DATA);
}

function getPyloadServerConfig() {
	return simpleCommand(API_GET_SERVER_CONFIG);
}

function getCurrentDownloads() {
	return simpleCommand(API_GET_CURRENT_DOWNLOADS);
}

function startDownload() {
	return simpleCommand(API_START_DOWNLOAD);
}

function pauseDownload() {
	return simpleCommand(API_PAUSE_DOWNLOAD);
}

function restartServer() {
	return simpleCommand(API_RESTART_SERVER);
}

function cleanQueue() {
	return simpleCommand(API_CLEAN_QUEUE);
}

function abortDownload($fileId) {
	return simpleCommand(sprintf(API_ABORT_DOWNLOAD, $fileId));
}

function deleteFile($fileId) {
	return simpleCommand(sprintf(API_DELETE_FILE, $fileId));
}

function restartFile($fileId) {
	return simpleCommand(sprintf(API_RESTART_FILE, $fileId));
}

function getDownloadConfig() {
	$serverConfig = getPyloadServerConfig();
	if (!isset($serverConfig['download'])) {
		throw new PyLoadException('Invalid response from pyLoad');
	}
	return $serverConfig['download'];
}

function limitSpeed($speedLimit) {
	return postPyLoadConfig(array(
		PARAM_SPEED_LIMIT => $speedLimit,
		PARAM_LIMIT_SPEED => $speedLimit > 0
	));
}

function setMaxParallelDownloads($maxParallelDownloads) {
	return postPyLoadConfig(array(
		PARAM_MAX_DOWNLOADS => $maxParallelDownloads
	));
}
