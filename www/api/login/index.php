<?php
require_once __DIR__.'/../api.php';

requireSafePost();

define('LOGIN_FAILURE_WINDOW', 15 * 60);
define('LOGIN_MAX_FAILURES', 5);
define('LOGIN_THROTTLE_DIR', SESSIONS_DIR.'throttle/');
// Hash of a random value, verified when the user does not exist so that response time does not reveal valid usernames
define('DUMMY_PASSWORD_HASH', '$2y$12$46nlQp2i/umzcjcuq9jq0ec1dXXrxllVUm4/dijMz0Kx3MRdh4yG.');

$throttleFile = getLoginThrottleFile();
$failures = loadRecentLoginFailures($throttleFile);
if (count($failures) >= LOGIN_MAX_FAILURES) {
	header('Retry-After: '.max(1, min($failures) + LOGIN_FAILURE_WINDOW - time()));
	rejectRequest(HTTP_TOO_MANY_REQUESTS, 'Too many failed login attempts, try again later');
}

$user = isset($_POST[USER]) && is_string($_POST[USER]) ? $_POST[USER] : null;
$password = isset($_POST[PASSWORD]) && is_string($_POST[PASSWORD]) ? $_POST[PASSWORD] : null;

if ($user !== null && $password !== null && authenticate($user, $password)) {
	clearLoginFailures($throttleFile);
	http_response_code(HTTP_OK);
	$response[MESSAGE] = 'Logged in';
	$response[DATA][USER] = $GLOBALS[CUSTOM_SESSION][USER];
	$response[DATA][AUTHORITIES] = $GLOBALS[CUSTOM_SESSION][AUTHORITIES];
	$response[DATA][STAY_CONNECTED] = $GLOBALS[CUSTOM_SESSION][STAY_CONNECTED];
} else {
	recordLoginFailure($throttleFile, $failures);
	$response[MESSAGE] = 'Failed to log in';
	http_response_code(HTTP_FORBIDDEN);
}

saveSessionAndReturnResponse($response);

/**
 * $password is the SHA-256 of the user password, computed client side.
 * Stored hashes are either password_hash() of that value, or legacy sha256 of that value (upgraded on successful login).
 */
function authenticate($user, $password) {
	$users = loadUsers();
	$storedHash = isset($users[$user][HASHED_PASSWORD]) && is_string($users[$user][HASHED_PASSWORD]) ? $users[$user][HASHED_PASSWORD] : null;
	if ($storedHash === null) {
		password_verify($password, DUMMY_PASSWORD_HASH);
		return false;
	}

	if (!empty(password_get_info($storedHash)['algo'])) {
		$isValid = password_verify($password, $storedHash);
		$needsRehash = $isValid && password_needs_rehash($storedHash, PASSWORD_DEFAULT);
	} else {
		$isValid = hash_equals(strtolower($storedHash), hash(HASH_ALGO, $password));
		$needsRehash = $isValid;
	}
	if (!$isValid) {
		return false;
	}
	if ($needsRehash) {
		upgradePasswordHash($user, $password);
	}

	customSession_regenerate();
	$GLOBALS[CUSTOM_SESSION][USER] = $user;
	$GLOBALS[CUSTOM_SESSION][IS_CONNECTED] = true;
	$GLOBALS[CUSTOM_SESSION][STAY_CONNECTED] = isset($_POST[STAY_CONNECTED]) && filter_var($_POST[STAY_CONNECTED], FILTER_VALIDATE_BOOLEAN);
	$GLOBALS[CUSTOM_SESSION][AUTHORITIES] = $users[$user][AUTHORITIES];
	$GLOBALS[CUSTOM_SESSION][LAST_REQUEST] = time();
	return true;
}

/**
 * Replaces the user's stored hash by a password_hash() one. Failure is logged but does not prevent login.
 */
function upgradePasswordHash($user, $password) {
	$usersFile = CONFIG_DIR.USERS_FILE;
	$users = loadUsers();
	if (!is_array($users) || !isset($users[$user])) {
		return;
	}
	$users[$user][HASHED_PASSWORD] = password_hash($password, PASSWORD_DEFAULT);
	$json = json_encode($users, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

	$tmpFile = $usersFile.'.'.bin2hex(random_bytes(4)).'.tmp';
	$permissions = fileperms($usersFile);
	if ($json === false || file_put_contents($tmpFile, $json.PHP_EOL, LOCK_EX) === false) {
		error_log('Unable to upgrade password hash: cannot write '.$tmpFile);
		return;
	}
	if ($permissions !== false) {
		chmod($tmpFile, $permissions & 0777);
	}
	if (!rename($tmpFile, $usersFile)) {
		unlink($tmpFile);
		error_log('Unable to upgrade password hash: cannot replace '.$usersFile);
	}
}

function getLoginThrottleFile() {
	if (!is_dir(LOGIN_THROTTLE_DIR)) {
		mkdir(LOGIN_THROTTLE_DIR, 0700, true);
	}
	$clientIp = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : 'unknown';
	return LOGIN_THROTTLE_DIR.hash(HASH_ALGO, $clientIp);
}

function loadRecentLoginFailures($throttleFile) {
	if (!is_file($throttleFile)) {
		return [];
	}
	$failures = json_decode(file_get_contents($throttleFile), true);
	if (!is_array($failures)) {
		return [];
	}
	$windowStart = time() - LOGIN_FAILURE_WINDOW;
	return array_values(array_filter($failures, function($failureTime) use ($windowStart) {
		return is_int($failureTime) && $failureTime > $windowStart;
	}));
}

function recordLoginFailure($throttleFile, $failures) {
	$failures[] = time();
	file_put_contents($throttleFile, json_encode($failures), LOCK_EX);
	cleanExpiredLoginFailures();
}

function clearLoginFailures($throttleFile) {
	if (is_file($throttleFile)) {
		unlink($throttleFile);
	}
}

function cleanExpiredLoginFailures() {
	if (rand(0, 10) == 0) {
		$windowStart = time() - LOGIN_FAILURE_WINDOW;
		foreach (glob(LOGIN_THROTTLE_DIR.'*') as $file) {
			if (is_file($file) && filemtime($file) < $windowStart) {
				unlink($file);
			}
		}
	}
}