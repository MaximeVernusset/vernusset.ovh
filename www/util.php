<?php
define('ACTION', 'action');
define('ADMIN', 'admin');
define('AUTHORITIES', 'authorities');
define('CONFIG', 'config');
define('CONFIG_DIR', __DIR__.'/../config/');
define('CONTROLLER_DIR', __DIR__.'/controller/');
define('CUSTOM_SESSION', 'customSession');
define('CUSTOM_SESSION_COOKIE_PATH', '/');
define('CUSTOM_SESSION_ID', 'CSID');
define('DEBUG', 'debug');
define('DEFAULT_PAGE', 'index.php');
define('GENERAL_CONFIG_FILE', 'config.json');
define('HASH_ALGO', 'sha256');
define('HASHED_PASSWORD', 'hashedPassword');
define('HTTP_BAD_GATEWAY', 502);
define('HTTP_BAD_REQUEST', 400);
define('HTTP_FORBIDDEN', 403);
define('HTTP_GATEWAY_TIMEOUT', 504);
define('HTTP_INTERNAL_ERROR', 500);
define('HTTP_METHOD_NOT_ALLOWED', 405);
define('HTTP_NOT_FOUND', 404);
define('HTTP_OK', 200);
define('HTTP_SERVICE_UNAVAILABLE', 503);
define('HTTP_TOO_MANY_REQUESTS', 429);
define('HTTP_UNAUTHORIZED', 401);
define('IS_CONNECTED', 'isConnected');
define('LAST_REQUEST', 'lastRequest');
define('LINKS', 'links');
define('LOCATION_HEADER', 'location: ');
define('PACKAGE_NAME', 'name');
define('PASSWORD', 'password');
define('PYLOAD', 'pyload');
define('PYLOAD_CONFIG_FILE', 'pyload.json');
define('REDIRECT_URL', 'redirectUrl');
define('REQUESTED_URL', $_SERVER['REQUEST_URI']);
define('SESSION_TIMEOUT', 'sessionTimeOut');
define('SESSIONS_DIR', __DIR__.'/../sessions/');
define('STAY_CONNECTED', 'stayConnected');
define('URL', 'url');
define('USER', 'user');
define('USERS_FILE', 'users.json');
define('VIEW_DIR', __DIR__.'/view/');
define('VISITOR', 'visitor');

http_response_code(HTTP_NOT_FOUND);
customSession_start();

function customSession_start() {
	if (!file_exists(SESSIONS_DIR)) {
		mkdir(SESSIONS_DIR);
	}
	cleanExpiredCustomSessions();

	$cookieSid = isset($_COOKIE[CUSTOM_SESSION_ID]) ? $_COOKIE[CUSTOM_SESSION_ID] : null;
	if (isValidSessionId($cookieSid)) {
		$customSid = $cookieSid;
	} else {
		$customSid = generateSessionId();
		setSessionCookie($customSid, time() + getConfig(SESSION_TIMEOUT) * 60);
	}

	$GLOBALS[CUSTOM_SESSION] = array(CUSTOM_SESSION_ID => $customSid);
	$sessionFileName = SESSIONS_DIR.$customSid;
	if (is_file($sessionFileName)) {
		$session = openSessionFile($sessionFileName);
		if (is_array($session) && !isSessionExpired($session)) {
			$GLOBALS[CUSTOM_SESSION] = $session;
			$GLOBALS[CUSTOM_SESSION][CUSTOM_SESSION_ID] = $customSid;
		} else {
			@unlink($sessionFileName);
		}
	}
}

function isSessionExpired($session) {
	return !isset($session[LAST_REQUEST]) || !is_int($session[LAST_REQUEST])
		|| $session[LAST_REQUEST] + getConfig(SESSION_TIMEOUT) * 60 < time();
}

function generateSessionId() {
	return bin2hex(random_bytes(16));
}

function isValidSessionId($sid) {
	return is_string($sid) && preg_match('/^[0-9a-f]{32}$/', $sid) === 1;
}

function setSessionCookie($sid, $expires) {
	setcookie(CUSTOM_SESSION_ID, $sid, array(
		'expires' => $expires,
		'path' => CUSTOM_SESSION_COOKIE_PATH,
		'secure' => true,
		'httponly' => true,
		'samesite' => 'Lax'
	));
}

function customSession_save() {
	if (!isset($GLOBALS[CUSTOM_SESSION][CUSTOM_SESSION_ID]) || !isValidSessionId($GLOBALS[CUSTOM_SESSION][CUSTOM_SESSION_ID])) {
		return;
	}
	$sessionFileName = SESSIONS_DIR.$GLOBALS[CUSTOM_SESSION][CUSTOM_SESSION_ID];
	if (!isset($GLOBALS[CUSTOM_SESSION][LAST_REQUEST])) {
		// Anonymous session: nothing worth persisting
		if (is_file($sessionFileName)) {
			@unlink($sessionFileName);
		}
		return;
	}
	file_put_contents($sessionFileName, base64_encode(json_encode($GLOBALS[CUSTOM_SESSION])), LOCK_EX);
}

function customSession_destroy() {
	if (isset($GLOBALS[CUSTOM_SESSION][CUSTOM_SESSION_ID]) && isValidSessionId($GLOBALS[CUSTOM_SESSION][CUSTOM_SESSION_ID])) {
		$sessionFileName = SESSIONS_DIR.$GLOBALS[CUSTOM_SESSION][CUSTOM_SESSION_ID];
		if (is_file($sessionFileName)) {
			unlink($sessionFileName);
		}
	}
	unset($GLOBALS[CUSTOM_SESSION]);
}

/**
 * Issues a new session id (to prevent session fixation) while keeping the session data.
 */
function customSession_regenerate() {
	$oldSessionFileName = SESSIONS_DIR.$GLOBALS[CUSTOM_SESSION][CUSTOM_SESSION_ID];
	if (is_file($oldSessionFileName)) {
		unlink($oldSessionFileName);
	}
	$newSid = generateSessionId();
	$GLOBALS[CUSTOM_SESSION][CUSTOM_SESSION_ID] = $newSid;
	setSessionCookie($newSid, time() + getConfig(SESSION_TIMEOUT) * 60);
}

function openSessionFile($sessionFileName) {
	return json_decode(base64_decode(file_get_contents($sessionFileName)), true);
}

function cleanExpiredCustomSessions() {
	$rand = rand(0, 10);
	if ($rand == 0) {
		foreach (scandir(SESSIONS_DIR) as $sid) {
			$sessionFileName = SESSIONS_DIR.$sid;
			if (isValidSessionId($sid) && is_file($sessionFileName)) {
				$session = openSessionFile($sessionFileName);
				if (!is_array($session) || isSessionExpired($session)) {
					unlink($sessionFileName);
				}
			}
		}
	}
}

function loadConfig($configFile) {
	static $cache = [];
	if ($configFile === USERS_FILE) {
		return null;
	}
	if (!array_key_exists($configFile, $cache)) {
		$cache[$configFile] = json_decode(file_get_contents(CONFIG_DIR.$configFile), true);
	}
	return $cache[$configFile];
}

function clearSessionAndCookie() {
	customSession_destroy();
	setSessionCookie('', time() - 3600);
}

function askToLogin() {
	header(LOCATION_HEADER.'?action=login&redirectUrl='.urlencode(REQUESTED_URL));
	clearSessionAndCookie();
	exit;
}

/**
 * Only allows redirections to a relative location of this site (no scheme, no host, no protocol-relative URL).
 */
function isSafeRedirect($url) {
	if (!is_string($url) || $url === '' || preg_match('/[\x00-\x1F\x7F\\\\]/', $url) || strpos($url, '//') === 0) {
		return false;
	}
	$parsedUrl = parse_url($url);
	if ($parsedUrl === false || isset($parsedUrl['scheme']) || isset($parsedUrl['host'])) {
		return false;
	}
	return $url[0] === '/' || $url[0] === '?' || strpos($url, DEFAULT_PAGE) === 0;
}

function renewSessionCookie($lifetime) {
	setSessionCookie($GLOBALS[CUSTOM_SESSION][CUSTOM_SESSION_ID], time() + $lifetime);
}

function isConnected() {
	$isConnected = !empty($GLOBALS[CUSTOM_SESSION][IS_CONNECTED]);
	if (!$isConnected || isSessionExpired($GLOBALS[CUSTOM_SESSION])) {
		if ($isConnected) {
			// Never let an expired session be revived (and saved) by a later request
			$GLOBALS[CUSTOM_SESSION] = array(CUSTOM_SESSION_ID => $GLOBALS[CUSTOM_SESSION][CUSTOM_SESSION_ID]);
		}
		return false;
	}
	if (!empty($GLOBALS[CUSTOM_SESSION][STAY_CONNECTED])) {
		renewSessionCookie(getConfig(SESSION_TIMEOUT) * 60);
	}
	$GLOBALS[CUSTOM_SESSION][LAST_REQUEST] = time();
	return true;
}

function checkIsConnected() {
	if (!isConnected()) {
		askToLogin();
	}
}

function getUser() {
	return isset($GLOBALS[CUSTOM_SESSION][USER]) ? $GLOBALS[CUSTOM_SESSION][USER] : VISITOR;
}

function loadUsers() {
	return json_decode(file_get_contents(CONFIG_DIR.USERS_FILE), true);
}

function getConfig($name, $configFile = GENERAL_CONFIG_FILE) {
	$config = loadConfig($configFile);
	return isset($config[$name]) ? $config[$name] : null;
}

function hasAuthorities($authorities) {
	$hasAuthorities = isset($GLOBALS[CUSTOM_SESSION][AUTHORITIES]);
	if ($hasAuthorities && !in_array(ADMIN, $GLOBALS[CUSTOM_SESSION][AUTHORITIES])) {
		foreach ($authorities as $authority) {
			$hasAuthorities &= in_array($authority, $GLOBALS[CUSTOM_SESSION][AUTHORITIES]);
		}
	}
	return $hasAuthorities;
}

function httpCode($code, &$title, &$view) {
	http_response_code($code);
	$title = $code;
	$view = sprintf(VIEW_DIR.'errors/%d.html', $code);
}