<?php
require_once __DIR__.'/../pyLoadOverlay.php';

handlePyLoadEndpoint(HTTP_POST, function() {
	$links = isset($_POST[LINKS]) && is_string($_POST[LINKS]) ? parseAndSanitizeInputLinks($_POST[LINKS]) : [];
	if (count($links) === 0) {
		throw new BadRequestException('Invalid given links');
	}
	$packageName = isset($_POST[PACKAGE_NAME]) && is_string($_POST[PACKAGE_NAME]) && $_POST[PACKAGE_NAME] !== '' ? htmlentities($_POST[PACKAGE_NAME]) : null;
	$packageIds = postDownloadLinks($links, $packageName);
	if (!is_array($packageIds) && $packageIds !== null) {
		$packageIds = array($packageIds);
	}
	return ['Links collected', [LINKS => $links, PACKAGES_IDS => $packageIds]];
});

function parseAndSanitizeInputLinks($links) {
	$sanitized = array();
	$links = preg_split(SPLIT_REGEX, $links);
	foreach ($links as $link) {
		$sanitizedLink = filter_var(htmlentities($link), FILTER_VALIDATE_URL);
		if (!empty($sanitizedLink)) {
			$sanitized[] = $sanitizedLink;
		}
	}
	return $sanitized;
}
