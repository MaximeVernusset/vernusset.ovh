// ==UserScript==
// @name         dl-protect - links grabber
// @namespace    http://tampermonkey.net/
// @version      0.2
// @description  Récupère les liens DL-Protect et les envoie vers PyLoad
// @author       Maxime Vernusset
// @match        https://dl-protect.link/*
// @grant        none
// @run-at       document-idle
// ==/UserScript==

(function() {
    'use strict';

    const collectorUrl = 'https://vernusset.ovh/index.php?action=pyload/collect';

    let submitted = false;
    let redirected = false;

    function collectLinks() {
        const links = new Set();

        document.querySelectorAll('a.dest-url, .urls li a')
            .forEach(a => {
                if (a.href && /^https?:\/\//i.test(a.href)) {
                    links.add(a.href);
                }
            });

        return [...links];
    }

    function collectTitle() {
        return document.querySelector('h3')?.textContent.trim()
            || document.title
            || '';
    }

    function processLinks() {
        if (redirected) return;

        const links = collectLinks();

        if (!links.length) return;

        redirected = true;

        const url = new URL(collectorUrl);
        url.searchParams.set('links', JSON.stringify(links));
        url.searchParams.set('name', collectTitle());

        console.log('[DL-Protect] Liens récupérés :', links);

        window.location.replace(url.toString());
    }

    function submitWhenVerified() {
        if (submitted || redirected) return;

        const button = document.getElementById('subButton');
        const response = document.querySelector(
            'input[name="cf-turnstile-response"]'
        );

        if (!button || !response) return;

        // Attendre un jeton Turnstile valide côté interface.
        if (!response.value.trim() || button.disabled) return;

        submitted = true;

        console.log('[DL-Protect] CAPTCHA validé, continuation...');

        button.click();
    }

    function checkPage() {
        processLinks();
        submitWhenVerified();
    }

    // Vérification initiale
    checkPage();

    // Surveiller les changements du DOM
    const observer = new MutationObserver(checkPage);

    observer.observe(document.body, {
        childList: true,
        subtree: true,
        attributes: true,
        attributeFilter: ['value', 'disabled']
    });

    // Vérifier aussi les propriétés modifiées par JavaScript
    const interval = setInterval(() => {
        if (redirected || submitted) {
            clearInterval(interval);
            observer.disconnect();
            return;
        }

        checkPage();
    }, 500);

    setTimeout(() => {
        clearInterval(interval);
        observer.disconnect();
    }, 120000);
})();
