<!DOCTYPE html>
<html lang="en">
    <head>
	<title><?=$title?></title>
		<meta charset="utf-8"/>
		<meta name="author" content="Maxime Vernusset"/>
		<meta name="copyright" content="Maxime Vernusset"/>
		<meta name="language" content="en"/>
		<meta name="robots" content="noindex, follow">
		<meta name="viewport" content="width=device-width, initial-scale=1"/>
		<meta name="description" content="vernusset.ovh"/>
        <link rel="icon" type="image/png" href="public/img/favicon.png" />
        <script>
            (() => {
                const theme = localStorage.getItem('theme') ?? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
                document.documentElement.setAttribute('data-bs-theme', theme);
            })();
        </script>
        <link rel="stylesheet" href="public/css/styles.css"/>
        <link rel="stylesheet" href="public/css/override.css"/>
        <script src="public/vendor/font-awesome/7.3.1/js/fontawesome.min.js"></script>
        <script src="public/vendor/font-awesome/7.3.1/js/solid.min.js"></script>
        <script src="public/vendor/bootstrap/5.3.9/js/bootstrap.bundle.min.js"></script>
    </head>
    <body class="sb-nav-fixed">
        <script>
            // Restore the collapsed side navigation before the first paint (desktop only: on small screens the same class opens it as an overlay)
            if (localStorage.getItem('sidenavCollapsed') === '1' && matchMedia('(min-width: 992px)').matches) {
                document.body.classList.add('sb-sidenav-toggled');
            }
        </script>
        <nav class="sb-topnav navbar navbar-expand navbar-dark bg-dark">
            <a class="navbar-brand ps-3" href="index.php">
				<i class="fa-solid fa-terminal" aria-hidden="true"></i>&nbsp;<code>vernusset.ovh</code>
			</a>
			<button class="btn btn-link btn-sm order-1 order-lg-0 me-4 me-lg-0" id="sidebarToggle" aria-label="Sidebar toggle">
				<i class="fa-solid fa-bars" aria-hidden="true"></i>
			</button>
            <ul class="navbar-nav ms-auto me-3 me-lg-4">
                <li class="nav-item">
                    <button id="themeToggle" class="btn btn-link nav-link" type="button" aria-label="Toggle dark mode" title="Toggle dark mode">
                        <i class="fa-solid fa-moon fa-fw theme-icon-dark" aria-hidden="true"></i>
                        <i class="fa-solid fa-sun fa-fw theme-icon-light" aria-hidden="true"></i>
                    </button>
                </li>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" id="userDropdown" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="User menu"><i class="fa-solid fa-user fa-fw" aria-hidden="true"></i></a>
                    <div class="dropdown-menu dropdown-menu-end" aria-labelledby="userDropdown">
                        <button class="dropdown-item" type="button" onclick="logout()"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>&nbsp;Logout</button>
                    </div>
                </li>
            </ul>
        </nav>
        <div id="layoutSidenav">
            <div id="layoutSidenav_nav">
                <nav class="sb-sidenav accordion sb-sidenav-dark" id="sidenavAccordion">
                    <div class="sb-sidenav-menu">
                        <div class="nav">
<?php if (hasAuthorities([PYLOAD])) { ?>
							<div class="sb-sidenav-menu-heading">pyLoad overlay</div>
                            <a class="nav-link" href="index.php?action=pyload/monitor">
								<div class="sb-nav-link-icon">
									<i class="fa-solid fa-gauge-high" aria-hidden="true"></i>
								</div>
                                Monitor
							</a>
                            <a class="nav-link" href="index.php?action=pyload/collect">
								<div class="sb-nav-link-icon">
									<i class="fa-solid fa-folder-plus" aria-hidden="true"></i>
								</div>
                                Collector
							</a>
<?php } ?>
<?php if (hasAuthorities([DEBUG])) { ?>
                            <div class="sb-sidenav-menu-heading">Administration</div>
                            <a class="nav-link collapsed" href="#" data-bs-toggle="collapse" data-bs-target="#collapseLayouts" aria-expanded="false" aria-controls="collapseLayouts">
								<div class="sb-nav-link-icon"><i class="fa-solid fa-bug" aria-hidden="true"></i></div>
                                Debug
                                <div class="sb-sidenav-collapse-arrow"><i class="fa-solid fa-angle-down" aria-hidden="true"></i></div>
							</a>
                            <div class="collapse" id="collapseLayouts" data-bs-parent="#sidenavAccordion">
                                <nav class="sb-sidenav-menu-nested nav">
									<a class="nav-link" href="index.php?action=admin/debug/var">Variables</a>
									<a class="nav-link" href="index.php?action=admin/debug/ip">IP</a>
								</nav>
                            </div>
<?php } ?>
                        </div>
                    </div>
                    <footer class="sb-sidenav-footer">
                        <div class="small">Logged in as:</div>
                        <?=getUser()?>
                    </footer>
                </nav>
            </div>
            <div id="layoutSidenav_content">
                <main class="container-fluid h-100 pt-2">
					<?php require_once $view; ?>
                </main>
                <footer class="py-4 bg-body-tertiary mt-auto">
                    <div class="container-fluid">
                        <div class="d-flex align-items-center justify-content-between small">
                            <div class="text-muted">Copyright &copy; Maxime Vernusset <?=date("Y")?></div>
                            <div>
                                <a href="https://vernusset.fr" target="_blank" rel="noopener noreferrer">Resume</a>
                                &middot;
                                <a href="https://github.com/MaximeVernusset" target="_blank" rel="noopener noreferrer">Github</a>
                                &middot;
                                <a href="https://www.linkedin.com/in/maximevernusset/" target="_blank" rel="noopener noreferrer">LinkedIn</a>
                            </div>
                        </div>
                    </div>
                </footer>
            </div>
        </div>
        <script src="public/js/scripts.js"></script>
    </body>
</html>
