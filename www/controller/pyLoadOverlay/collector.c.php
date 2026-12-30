<?php
checkIsConnected();

$title = 'Collector';
$view = 'pyLoadOverlay/collector.v.php';
if (!hasAuthorities([PYLOAD])) {
	httpCode(HTTP_FORBIDDEN, $title, $view);
} else {
	$packageName = isset($_GET[PACKAGE_NAME]) && is_string($_GET[PACKAGE_NAME]) ? $_GET[PACKAGE_NAME] : '';
	$links = array();
	if (isset($_GET[LINKS])) {
		$linksTmp = is_string($_GET[LINKS]) ? json_decode($_GET[LINKS]) : null;
		if (is_array($linksTmp) && count($linksTmp) > 0 && count(array_filter($linksTmp, 'is_string')) === count($linksTmp)) {
			$links = $linksTmp;
		} else {
			httpCode(HTTP_BAD_REQUEST, $title, $view);
		}
	}
}
