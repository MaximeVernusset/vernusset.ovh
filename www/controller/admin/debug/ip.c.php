<?php
checkIsConnected();

$title = 'Debug';
$view = 'admin/debug/ip.v.php';
if (!hasAuthorities([DEBUG])) {
	httpCode(HTTP_FORBIDDEN, $title, $view);
} else {
	$egressIp = getEgressIp();
}

function getEgressIp() {
	$ch = curl_init('https://api.ipify.org');
	curl_setopt_array($ch, [
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
		CURLOPT_CONNECTTIMEOUT => 3,
		CURLOPT_TIMEOUT => 5
	]);
	$ip = curl_exec($ch);
	curl_close($ch);
	return htmlspecialchars($ip ?: 'Unavailable', ENT_QUOTES, 'UTF-8');
}
